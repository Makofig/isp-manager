<?php

namespace Tests\Feature;

use App\Jobs\GenerateQuotaPayments;
use App\Livewire\QuotaCreate;
use App\Models\Access_Point;
use App\Models\Client;
use App\Models\Contracts;
use App\Models\Payments;
use App\Models\Quota;
use App\Services\Payments\QuotaProgress;
use App\Services\QuotaGenerationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class QuotaGenerationProgressTest extends TestCase
{
    use RefreshDatabase;

    private int $clientSequence = 0;

    private function makeClient(string $nombre = 'Juan', string $apellido = 'Pérez'): Client
    {
        $this->clientSequence++;
        $sequence = $this->clientSequence;

        $contract = Contracts::create([
            'nombre' => 'Plan ' . $nombre . ' ' . $sequence,
            'megabytes' => 50,
            'costo' => 20000,
        ]);

        $accessPoint = Access_Point::create([
            'ssid' => 'AP ' . $nombre . ' ' . $sequence,
            'frecuencia' => '5GHz',
            'ip_ap' => '192.168.1.' . (100 + $sequence),
            'localidad' => 'Sucursal',
        ]);

        return Client::create([
            'id_plan' => $contract->id,
            'id_point' => $accessPoint->id,
            'nombre' => $nombre,
            'apellido' => $apellido,
            'email' => "client{$sequence}@example.com",
            'direccion' => 'Calle 123',
            'telefono' => '555-0000',
            'ip' => '10.0.0.' . $sequence,
        ]);
    }

    public function test_job_reports_progress_and_completes_for_every_client(): void
    {
        $this->makeClient('Juan', 'Pérez');
        $this->makeClient('María', 'Gómez');

        $quota = Quota::create(['numero' => 3, 'year' => 2026]);

        GenerateQuotaPayments::dispatchSync($quota->id, 2);

        $state = QuotaProgress::get($quota->id);

        $this->assertSame(QuotaProgress::STATUS_SUCCESS, $state['status']);
        $this->assertSame(2, $state['total']);
        $this->assertSame(2, $state['processed']);
        $this->assertSame(100, $state['percentage']);
        $this->assertSame(2, Payments::where('id_cuota', $quota->id)->count());
    }

    public function test_job_failure_marks_progress_as_failed(): void
    {
        QuotaProgress::queued(20, 2);

        (new GenerateQuotaPayments(20, 2))->failed(new RuntimeException('Worker crashed'));

        $state = QuotaProgress::get(20);

        $this->assertSame(QuotaProgress::STATUS_FAILED, $state['status']);
        $this->assertSame('Worker crashed', $state['message']);
    }

    public function test_existing_quota_without_payments_resumes_generation(): void
    {
        Queue::fake();
        $this->makeClient();
        $quota = Quota::create(['numero' => 7, 'year' => 2026]);

        $result = app(QuotaGenerationService::class)->handle(2026, 7);

        $this->assertFalse($result['created']);
        $this->assertTrue($result['resumed']);
        $this->assertSame($quota->id, $result['quota']->id);
        Queue::assertPushed(
            GenerateQuotaPayments::class,
            fn (GenerateQuotaPayments $job) => $job->quotaId === $quota->id && $job->clientCount === 1
        );

        $state = QuotaProgress::get($quota->id);
        $this->assertSame(QuotaProgress::STATUS_QUEUED, $state['status']);
        $this->assertSame(1, $state['total']);
    }

    public function test_existing_quota_with_all_payments_does_not_dispatch_again(): void
    {
        Queue::fake();
        $client = $this->makeClient();
        $quota = Quota::create(['numero' => 8, 'year' => 2026]);
        Payments::create([
            'id_cliente' => $client->id,
            'id_cuota' => $quota->id,
            'costo' => 20000,
            'abonado' => 0,
            'estado' => 0,
            'estado_cobro' => 'pendiente',
        ]);

        $result = app(QuotaGenerationService::class)->handle(2026, 8);

        $this->assertFalse($result['created']);
        $this->assertFalse($result['resumed']);
        Queue::assertNotPushed(GenerateQuotaPayments::class);
    }

    public function test_save_creates_quota_and_dispatches_generation(): void
    {
        Queue::fake();
        $this->makeClient();

        Livewire::test(QuotaCreate::class)
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('loading', true)
            ->assertSet('total', 1);

        $quota = Quota::firstOrFail();

        $this->assertSame(now()->month, $quota->numero);
        Queue::assertPushed(GenerateQuotaPayments::class, fn ($job) => $job->quotaId === $quota->id);
    }

    public function test_save_resumes_payments_when_quota_already_exists(): void
    {
        Queue::fake();
        $this->makeClient();
        $quota = Quota::create(['numero' => now()->month, 'year' => now()->year]);

        Livewire::test(QuotaCreate::class)
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('loading', true)
            ->assertSet('quotaId', $quota->id)
            ->assertSet('total', 1);

        Queue::assertPushed(GenerateQuotaPayments::class, fn ($job) => $job->quotaId === $quota->id);
    }

    public function test_progress_view_shows_percentage_total_and_current_client(): void
    {
        QuotaProgress::queued(10, 4);
        QuotaProgress::advance(10, 2, 4, 'Juan Pérez');

        Livewire::test(QuotaCreate::class)
            ->set('quotaId', 10)
            ->set('loading', true)
            ->call('checkProgress')
            ->assertSet('status', 'processing')
            ->assertSet('progress', 50)
            ->assertSet('total', 4)
            ->assertSet('processed', 2)
            ->assertSet('currentClient', 'Juan Pérez')
            ->assertSee('50%')
            ->assertSee('2 of 4 clients')
            ->assertSee('Juan Pérez');
    }

    public function test_failed_job_shows_error_state(): void
    {
        QuotaProgress::queued(11, 3);
        QuotaProgress::fail(11, 'SQLSTATE[HY000]: General error: 1364');

        Livewire::test(QuotaCreate::class)
            ->set('quotaId', 11)
            ->set('loading', true)
            ->call('checkProgress')
            ->assertSet('status', 'failed')
            ->assertSee('Quota generation failed')
            ->assertSee('SQLSTATE[HY000]: General error: 1364');
    }

    public function test_queued_job_without_worker_shows_worker_warning(): void
    {
        Cache::put(QuotaProgress::key(12), [
            'status' => QuotaProgress::STATUS_QUEUED,
            'total' => 2,
            'processed' => 0,
            'client' => null,
            'percentage' => 0,
            'message' => null,
            'updated_at' => now()->subSeconds(60)->toIso8601String(),
        ], now()->addMinutes(30));

        Livewire::test(QuotaCreate::class)
            ->set('quotaId', 12)
            ->set('loading', true)
            ->call('checkProgress')
            ->assertSee('queue worker');
    }
}
