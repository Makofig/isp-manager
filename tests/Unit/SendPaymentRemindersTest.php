<?php

namespace Tests\Unit;

use App\Console\Commands\SendPaymentReminders;
use App\Models\Access_Point;
use App\Models\Client;
use App\Models\Contracts;
use App\Models\PaymentRecordatorio;
use App\Models\Payments;
use App\Models\Quota;
use App\Services\Payments\MpPricingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class SendPaymentRemindersTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();

        $this->client = $this->makeClient();
    }

    public function test_sends_due_reminder_for_payment_due_today(): void
    {
        $payment = $this->makePayment([
            'estado' => 0,
            'estado_cobro' => 'pendiente',
            'fecha_vencimiento' => now()->toDateString(),
        ]);

        $this->artisan(SendPaymentReminders::class)->assertExitCode(0);

        // Recordatorio creado
        $this->assertDatabaseHas('payment_recordatorios', [
            'id_pago' => $payment->id,
            'reminder_type' => 'due',
        ]);
    }

    public function test_does_not_send_due_reminder_for_paid_payment(): void
    {
        $payment = $this->makePayment([
            'estado' => 1,
            'estado_cobro' => 'pagado',
            'fecha_vencimiento' => now()->toDateString(),
        ]);

        $this->artisan(SendPaymentReminders::class)->assertExitCode(0);

        // No recordatorio for paid payments
        $this->assertDatabaseMissing('payment_recordatorios', [
            'id_pago' => $payment->id,
        ]);
    }

    public function test_does_not_duplicate_reminder_for_same_type(): void
    {
        $payment = $this->makePayment([
            'estado' => 0,
            'estado_cobro' => 'pendiente',
            'fecha_vencimiento' => now()->toDateString(),
        ]);

        // Run command twice
        $this->artisan(SendPaymentReminders::class)->assertExitCode(0);
        $this->artisan(SendPaymentReminders::class)->assertExitCode(0);

        // Only one recordatorio
        $this->assertEquals(1, PaymentRecordatorio::where('id_pago', $payment->id)->count());
    }

    public function test_sends_over3_reminder_for_payment_3_days_overdue(): void
    {
        $payment = $this->makePayment([
            'estado' => 0,
            'estado_cobro' => 'vencido',
            'fecha_vencimiento' => now()->subDays(3)->toDateString(),
        ]);

        $this->artisan(SendPaymentReminders::class)->assertExitCode(0);

        $this->assertDatabaseHas('payment_recordatorios', [
            'id_pago' => $payment->id,
            'reminder_type' => 'over3',
        ]);
    }

    public function test_sends_over7_reminder_for_payment_7_days_overdue(): void
    {
        $payment = $this->makePayment([
            'estado' => 0,
            'estado_cobro' => 'vencido',
            'fecha_vencimiento' => now()->subDays(7)->toDateString(),
        ]);

        $this->artisan(SendPaymentReminders::class)->assertExitCode(0);

        $this->assertDatabaseHas('payment_recordatorios', [
            'id_pago' => $payment->id,
            'reminder_type' => 'over7',
        ]);
    }

    private function makeClient(): Client
    {
        $plan = Contracts::create(['nombre' => 'Plan Test', 'megabytes' => 100, 'costo' => 10000]);
        $ap = Access_Point::create([
            'ssid' => 'AP Test', 'frecuencia' => '5GHz', 'ip_ap' => '192.168.1.50', 'localidad' => 'Sucursal',
        ]);

        return Client::create([
            'id_plan' => $plan->id,
            'id_point' => $ap->id,
            'nombre' => 'Ana',
            'apellido' => 'Test',
            'email' => 'ana@example.com',
            'telefono' => '1155550000',
        ]);
    }

    private function makePayment(array $overrides = []): Payments
    {
        $quota = Quota::create(['numero' => 11, 'year' => 2026]);

        return Payments::create(array_merge([
            'id_cliente' => $this->client->id,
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
