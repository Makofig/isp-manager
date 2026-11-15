<?php

namespace Tests\Unit;

use App\Jobs\ProcessMercadoPagoWebhook;
use App\Models\Access_Point;
use App\Models\Client;
use App\Models\Contracts;
use App\Models\Payments;
use App\Models\Quota;
use App\Services\MercadoPago\MercadoPagoGateway;
use App\Services\Payments\MpPricingService;
use App\Services\Payments\PaymentApplicationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ProcessMercadoPagoWebhookTest extends TestCase
{
    use RefreshDatabase;

    private const API = 'https://api.mercadopago.test';

    private Payments $payment;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();

        config([
            'services.mercadopago.access_token' => 'TEST-TOKEN',
            'services.mercadopago.api_base' => self::API,
            'services.mercadopago.currency' => 'ARS',
        ]);

        $this->payment = $this->makePayment();

        // Pre-register webhook event so the job can mark it as processed
        DB::table('webhook_eventos')->insert([
            'proveedor' => 'mercadopago',
            'topic' => 'payment',
            'resource_id' => 'MP-TEST-1',
            'payload' => json_encode(['test' => true]),
            'estado' => 'recibido',
        ]);
    }

    public function test_processes_approved_payment_webhook(): void
    {
        Http::fake([
            self::API . '/v1/payments/MP-TEST-1' => Http::response([
                'id' => 'MP-TEST-1',
                'status' => 'approved',
                'status_detail' => 'accredited',
                'external_reference' => "pago:{$this->payment->id}",
                'transaction_amount' => $this->payment->saldoPendiente(),
                'currency_id' => 'ARS',
                'payment_method_id' => 'visa',
                'payment_type_id' => 'credit_card',
                'date_approved' => '2026-11-14T10:00:00.000-03:00',
                'date_created' => '2026-11-14T09:59:00.000-03:00',
            ], 200),
        ]);

        $job = new ProcessMercadoPagoWebhook('MP-TEST-1');
        $job->handle(app(MercadoPagoGateway::class), app(PaymentApplicationService::class));

        $this->payment->refresh();

        $this->assertSame('pagado', $this->payment->estado_cobro);
        $this->assertTrue($this->payment->estado);

        // Webhook event marked as processed
        $this->assertDatabaseHas('webhook_eventos', [
            'resource_id' => 'MP-TEST-1',
            'estado' => 'procesado',
        ]);
    }

    public function test_rejects_payment_with_wrong_currency(): void
    {
        Http::fake([
            self::API . '/v1/payments/MP-TEST-1' => Http::response([
                'id' => 'MP-TEST-1',
                'status' => 'approved',
                'status_detail' => 'accredited',
                'external_reference' => "pago:{$this->payment->id}",
                'transaction_amount' => $this->payment->saldoPendiente(),
                'currency_id' => 'USD',
                'payment_method_id' => 'visa',
                'payment_type_id' => 'credit_card',
                'date_approved' => '2026-11-14T10:00:00.000-03:00',
                'date_created' => '2026-11-14T09:59:00.000-03:00',
            ], 200),
        ]);

        $job = new ProcessMercadoPagoWebhook('MP-TEST-1');
        $job->handle(app(MercadoPagoGateway::class), app(PaymentApplicationService::class));

        // Payment should remain unchanged
        $this->payment->refresh();
        $this->assertNotSame('pagado', $this->payment->estado_cobro);

        // Webhook event marked as rejected
        $event = DB::table('webhook_eventos')->where('resource_id', 'MP-TEST-1')->first();
        $this->assertSame('rechazado', $event->estado);
        $this->assertStringContainsString('Currency mismatch', $event->error);
    }

    public function test_rejects_payment_with_wrong_amount(): void
    {
        Http::fake([
            self::API . '/v1/payments/MP-TEST-1' => Http::response([
                'id' => 'MP-TEST-1',
                'status' => 'approved',
                'status_detail' => 'accredited',
                'external_reference' => "pago:{$this->payment->id}",
                'transaction_amount' => 99999, // Way too much
                'currency_id' => 'ARS',
                'payment_method_id' => 'visa',
                'payment_type_id' => 'credit_card',
                'date_approved' => '2026-11-14T10:00:00.000-03:00',
                'date_created' => '2026-11-14T09:59:00.000-03:00',
            ], 200),
        ]);

        $job = new ProcessMercadoPagoWebhook('MP-TEST-1');
        $job->handle(app(MercadoPagoGateway::class), app(PaymentApplicationService::class));

        // Payment should remain unchanged
        $this->payment->refresh();
        $this->assertNotSame('pagado', $this->payment->estado_cobro);

        // Webhook event marked as rejected
        $event = DB::table('webhook_eventos')->where('resource_id', 'MP-TEST-1')->first();
        $this->assertSame('rechazado', $event->estado);
        $this->assertStringContainsString('Amount mismatch', $event->error);
    }

    public function test_ignores_webhook_for_nonexistent_payment(): void
    {
        Http::fake([
            self::API . '/v1/payments/MP-TEST-1' => Http::response([
                'id' => 'MP-TEST-1',
                'status' => 'approved',
                'status_detail' => 'accredited',
                'external_reference' => 'pago:999999',
                'transaction_amount' => 10000,
                'currency_id' => 'ARS',
                'payment_method_id' => 'visa',
                'payment_type_id' => 'credit_card',
                'date_approved' => '2026-11-14T10:00:00.000-03:00',
                'date_created' => '2026-11-14T09:59:00.000-03:00',
            ], 200),
        ]);

        $job = new ProcessMercadoPagoWebhook('MP-TEST-1');
        $job->handle(app(MercadoPagoGateway::class), app(PaymentApplicationService::class));

        // Payment remains untouched
        $this->payment->refresh();
        $this->assertNotSame('pagado', $this->payment->estado_cobro);

        // Webhook event NOT marked as processed (no payment to apply to)
        $event = DB::table('webhook_eventos')->where('resource_id', 'MP-TEST-1')->first();
        $this->assertNotSame('procesado', $event->estado);
    }

    public function test_processes_rejected_status(): void
    {
        Http::fake([
            self::API . '/v1/payments/MP-TEST-1' => Http::response([
                'id' => 'MP-TEST-1',
                'status' => 'rejected',
                'status_detail' => 'cc_rejected',
                'external_reference' => "pago:{$this->payment->id}",
                'transaction_amount' => $this->payment->saldoPendiente(),
                'currency_id' => 'ARS',
                'payment_method_id' => 'visa',
                'payment_type_id' => 'credit_card',
                'date_approved' => null,
                'date_created' => '2026-11-14T09:59:00.000-03:00',
            ], 200),
        ]);

        $job = new ProcessMercadoPagoWebhook('MP-TEST-1');
        $job->handle(app(MercadoPagoGateway::class), app(PaymentApplicationService::class));

        $this->payment->refresh();
        $this->assertSame('rechazado', $this->payment->estado_cobro);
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
}
