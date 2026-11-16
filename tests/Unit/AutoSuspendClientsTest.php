<?php

namespace Tests\Unit;

use App\Console\Commands\AutoReactivateClients;
use App\Console\Commands\AutoSuspendClients;
use App\Models\Access_Point;
use App\Models\Client;
use App\Models\Contracts;
use App\Models\Payments;
use App\Models\Quota;
use App\Services\Payments\MpPricingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AutoSuspendClientsTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();

        config(['payments.auto_suspend_enabled' => true]);
        config(['payments.auto_suspend_days' => 30]);

        $this->client = $this->makeClient();
    }

    public function test_suspends_client_with_overdue_payment_beyond_threshold(): void
    {
        $this->makePayment([
            'estado' => 0,
            'estado_cobro' => 'vencido',
            'fecha_vencimiento' => now()->subDays(31)->toDateString(),
        ]);

        $this->artisan(AutoSuspendClients::class)->assertExitCode(0);

        $this->client->refresh();
        $this->assertTrue($this->client->is_banned);
    }

    public function test_does_not_suspend_when_auto_suspend_disabled(): void
    {
        config(['payments.auto_suspend_enabled' => false]);

        $this->makePayment([
            'estado' => 0,
            'estado_cobro' => 'vencido',
            'fecha_vencimiento' => now()->subDays(31)->toDateString(),
        ]);

        $this->artisan(AutoSuspendClients::class)->assertExitCode(0);

        $this->client->refresh();
        $this->assertFalse($this->client->is_banned);
    }

    public function test_does_not_suspend_when_payment_not_over_threshold(): void
    {
        $this->makePayment([
            'estado' => 0,
            'estado_cobro' => 'vencido',
            'fecha_vencimiento' => now()->subDays(20)->toDateString(),
        ]);

        $this->artisan(AutoSuspendClients::class)->assertExitCode(0);

        $this->client->refresh();
        $this->assertFalse($this->client->is_banned);
    }

    public function test_does_not_suspend_already_banned_client_again(): void
    {
        $this->client->update(['is_banned' => 1]);

        $this->makePayment([
            'estado' => 0,
            'estado_cobro' => 'vencido',
            'fecha_vencimiento' => now()->subDays(31)->toDateString(),
        ]);

        $this->artisan(AutoSuspendClients::class)->assertExitCode(0);

        // Already banned, no change needed
        $this->client->refresh();
        $this->assertTrue($this->client->is_banned);
    }

    public function test_reactivates_client_when_overdue_payment_is_paid(): void
    {
        $this->client->update(['is_banned' => 1]);

        $payment = $this->makePayment([
            'estado' => 0,
            'estado_cobro' => 'vencido',
            'fecha_vencimiento' => now()->subDays(31)->toDateString(),
        ]);

        // Pay the overdue payment
        $payment->update([
            'estado' => 1,
            'estado_cobro' => 'pagado',
            'abonado' => $payment->costo,
        ]);

        $this->artisan(AutoReactivateClients::class)->assertExitCode(0);

        $this->client->refresh();
        $this->assertFalse($this->client->is_banned);
    }

    public function test_does_not_reactivate_client_with_unpaid_overdue(): void
    {
        $this->client->update(['is_banned' => 1]);

        $this->makePayment([
            'estado' => 0,
            'estado_cobro' => 'vencido',
            'fecha_vencimiento' => now()->subDays(31)->toDateString(),
        ]);

        $this->artisan(AutoReactivateClients::class)->assertExitCode(0);

        $this->client->refresh();
        $this->assertTrue($this->client->is_banned);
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
