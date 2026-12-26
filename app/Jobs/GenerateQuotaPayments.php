<?php

namespace App\Jobs;

use App\Models\Client;
use App\Models\Payments;
use App\Models\Quota;
use App\Models\User;
use App\Notifications\QuotaGenerated;
use App\Services\Payments\DueDateCalculator;
use App\Services\Payments\MpPricingService;
use App\Services\Payments\PaymentLinkService;
use App\Services\Payments\QuotaProgress;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

class GenerateQuotaPayments implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Create a new job instance.
     *
     * @param  int  $quotaId  The ID of the quota to generate payments for
     * @param  int  $clientCount  Total number of clients (for notification payload)
     */
    public function __construct(
        public int $quotaId,
        public int $clientCount
    ) {}

    /**
     * Execute the job.
     *
     * Creates one payment per client for the given quota,
     * then dispatches the QuotaGenerated notification.
     */
    public function handle(): void
    {
        $quota = Quota::find($this->quotaId);

        if (! $quota) {
            QuotaProgress::fail($this->quotaId, "Quota #{$this->quotaId} not found.");

            return;
        }

        $dueDate = app(DueDateCalculator::class)->forQuota($quota)->toDateString();
        $pricing = app(MpPricingService::class);
        $links = app(PaymentLinkService::class);
        $processed = 0;
        $total = Client::count();

        QuotaProgress::processing($this->quotaId, $total);

        // Chunked processing for large client lists
        Client::with('contract')
            ->chunk(100, function ($clients) use (&$processed, $quota, $dueDate, $pricing, $links, $total) {
                foreach ($clients as $client) {
                    $base = (float) ($client->contract?->costo ?? 0);

                    // Prefer the price stored on the plan; fall back to
                    // recalculating it when the plan predates the column.
                    $gross = $client->contract?->costo_mp !== null
                        ? (float) $client->contract->costo_mp
                        : $pricing->grossFor($base);

                    // firstOrCreate keeps the job idempotent: re-running it
                    // never duplicates a client's debt for the same quota.
                    Payments::firstOrCreate(
                        [
                            'id_cliente' => $client->id,
                            'id_cuota' => $quota->id,
                        ],
                        [
                            'costo' => $base,
                            'abonado' => 0,
                            'recargo_mp' => round($gross - $base, 2),
                            'monto_mp' => $gross,
                            'estado' => 0,
                            'estado_cobro' => 'pendiente',
                            'fecha_vencimiento' => $dueDate,
                            'fecha_pago' => null,
                            'comentario' => null,
                            'token' => $links->newToken(),
                        ]
                    );

                    $processed++;

                    QuotaProgress::advance(
                        $this->quotaId,
                        $processed,
                        $total,
                        $this->clientName($client)
                    );
                }
            });

        // Mark job as complete
        QuotaProgress::complete($this->quotaId, $total, $processed);

        // Dispatch notification to admin users only. A notification failure
        // (for example SMTP down) must never mark the payment generation as
        // failed after every payment was already created.
        try {
            $adminUser = User::where('role', 'admin')->first();

            if ($adminUser) {
                $adminUser->notify(new QuotaGenerated($quota, $total));
            }
        } catch (Throwable $exception) {
            Log::warning('QuotaGenerated notification failed after generation', [
                'quota_id' => $quota->id,
                'error' => $exception->getMessage(),
            ]);
        }
    }

    /**
     * Mark the progress cache as failed when the job fails permanently.
     */
    public function failed(Throwable $exception): void
    {
        QuotaProgress::fail($this->quotaId, $exception->getMessage());
    }

    private function clientName(Client $client): string
    {
        $name = trim(($client->nombre ?? '') . ' ' . ($client->apellido ?? ''));

        return $name !== '' ? $name : "Client #{$client->id}";
    }
}
