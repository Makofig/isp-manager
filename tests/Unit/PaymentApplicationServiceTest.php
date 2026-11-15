<?php

namespace Tests\Unit;

use App\Models\Access_Point;
use App\Models\Client;
use App\Models\Contracts;
use App\Models\Payments;
use App\Models\Quota;
use App\Services\MercadoPago\PaymentResult;
use App\Services\Payments\MpPricingService;
use App\Services\Payments\PaymentApplicationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaymentApplicationServiceTest extends TestCase
{
    use RefreshDatabase;

    private Payments $payment;

    protected function setUp(): void
    {
        parent::setUp();

        $this->payment = $this->makePayment();
    }

    public function test_applies_approved_payment_and_updates_state(): void
    {
        $result = $this->makeApprovedResult(
            id: 'MP-999',
            amount: $this->payment->saldoPendiente(),
            externalReference: "pago:{$this->payment->id}",
        );

        app(PaymentApplicationService::class)->applyApprovedPayment($this->payment, $result);

        $this->payment->refresh();

        $this->assertSame('pagado', $this->payment->estado_cobro);
        $this->assertTrue($this->payment->estado);
        $this->assertSame('MP-999', $this->payment->mp_payment_id);
        $this->assertSame('mercadopago', $this->payment->canal_cobro);
        $this->assertNotNull($this->payment->pagado_en);

        // Attempt recorded
        $this->assertDatabaseHas('pagos_intentos', [
            'id_pago' => $this->payment->id,
            'mp_payment_id' => 'MP-999',
            'mp_status' => 'approved',
        ]);
    }

    public function test_is_idempotent_for_already_paid_payment(): void
    {
        $result = $this->makeApprovedResult(
            id: 'MP-999',
            amount: $this->payment->saldoPendiente(),
            externalReference: "pago:{$this->payment->id}",
        );

        // First application
        app(PaymentApplicationService::class)->applyApprovedPayment($this->payment, $result);

        // Second application with different amount — should be ignored due to idempotency
        $differentResult = $this->makeApprovedResult(
            id: 'MP-DIFFERENT',
            amount: 999999,
            externalReference: "pago:{$this->payment->id}",
        );

        app(PaymentApplicationService::class)->applyApprovedPayment($this->payment, $differentResult);

        $this->payment->refresh();

        // State should be unchanged
        $this->assertSame('MP-999', $this->payment->mp_payment_id);
        $this->assertEquals(10000.0, (float) $this->payment->abonado);

        // Only one attempt recorded for the original payment
        $this->assertDatabaseCount('pagos_intentos', 1);
    }

    public function test_registers_rejected_payment(): void
    {
        $result = $this->makeResult(
            id: 'MP-REJECTED',
            status: 'rejected',
            statusDetail: 'cc_rejected',
            amount: $this->payment->saldoPendiente(),
            externalReference: "pago:{$this->payment->id}",
        );

        app(PaymentApplicationService::class)->applyRejectedPayment($this->payment, $result);

        $this->payment->refresh();

        $this->assertSame('rechazado', $this->payment->estado_cobro);

        $this->assertDatabaseHas('pagos_intentos', [
            'id_pago' => $this->payment->id,
            'mp_payment_id' => 'MP-REJECTED',
            'mp_status' => 'rejected',
        ]);
    }

    public function test_registers_refund_and_resets_payment(): void
    {
        // First mark as paid
        $this->payment->update([
            'estado_cobro' => 'pagado',
            'estado' => 1,
            'abonado' => $this->payment->costo,
        ]);

        $result = $this->makeResult(
            id: 'MP-REFUND',
            status: 'refunded',
            statusDetail: 'refund_processed',
            amount: $this->payment->costo,
            externalReference: "pago:{$this->payment->id}",
        );

        app(PaymentApplicationService::class)->applyRefund($this->payment, $result);

        $this->payment->refresh();

        $this->assertSame('reembolsado', $this->payment->estado_cobro);
        $this->assertFalse($this->payment->estado);
        $this->assertEquals(0.0, (float) $this->payment->abonado);

        $this->assertDatabaseHas('pagos_intentos', [
            'id_pago' => $this->payment->id,
            'mp_payment_id' => 'MP-REFUND',
            'mp_status' => 'refunded',
        ]);
    }

    private function makePayment(array $overrides = []): Payments
    {
        $plan = Contracts::create(['nombre' => 'Plan Test', 'megabytes' => 100, 'costo' => 10000]);
        $ap = Access_Point::create([
            'ssid' => 'AP Test', 'frecuencia' => '5GHz', 'ip_ap' => '192.168.1.50', 'localidad' => 'Sucursal',
        ]);
        $client = Client::create([
            'id_plan' => $plan->id,
            'id_point' => $ap->id,
            'nombre' => 'Ana',
            'apellido' => 'Test',
            'email' => 'ana@example.com',
            'telefono' => '1155550000',
        ]);
        $quota = Quota::create(['numero' => 11, 'year' => 2026]);

        return Payments::create(array_merge([
            'id_cliente' => $client->id,
            'id_cuota' => $quota->id,
            'costo' => 10000,
            'abonado' => 0,
            'monto_mp' => app(MpPricingService::class)->grossFor(10000),
            'estado' => 0,
            'estado_cobro' => 'pendiente',
            'token' => 'token-test-123',
        ], $overrides));
    }

    private function makeApprovedResult(
        string $id,
        float $amount,
        string $externalReference,
        ?string $dateApproved = null,
    ): PaymentResult {
        return PaymentResult::fromArray([
            'id' => $id,
            'status' => 'approved',
            'status_detail' => 'accredited',
            'external_reference' => $externalReference,
            'transaction_amount' => $amount,
            'currency_id' => 'ARS',
            'payment_method_id' => 'visa',
            'payment_type_id' => 'credit_card',
            'date_approved' => $dateApproved ?? '2026-11-14T10:00:00.000-03:00',
            'date_created' => '2026-11-14T09:59:00.000-03:00',
        ]);
    }

    private function makeResult(
        string $id,
        string $status,
        string $statusDetail,
        float $amount,
        string $externalReference,
    ): PaymentResult {
        return PaymentResult::fromArray([
            'id' => $id,
            'status' => $status,
            'status_detail' => $statusDetail,
            'external_reference' => $externalReference,
            'transaction_amount' => $amount,
            'currency_id' => 'ARS',
            'payment_method_id' => 'visa',
            'payment_type_id' => 'credit_card',
            'date_approved' => '2026-11-14T10:00:00.000-03:00',
            'date_created' => '2026-11-14T09:59:00.000-03:00',
        ]);
    }
}
