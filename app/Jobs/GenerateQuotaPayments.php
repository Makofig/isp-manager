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
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;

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
            return;
        }

        $dueDate = app(DueDateCalculator::class)->forQuota($quota)->toDateString();
        $pricing = app(MpPricingService::class);
        $links = app(PaymentLinkService::class);
        $processed = 0;

        // Chunked processing for large client lists
        Client::with('contract')
            ->chunk(100, function ($clients) use (&$processed, $quota, $dueDate, $pricing, $links) {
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
                }

                // Update progress cache for polling UI
                $progress = $this->clientCount > 0
                    ? intval(($processed / $this->clientCount) * 100)
                    : 100;

                Cache::put(
                    "quota_progress_{$this->quotaId}",
                    $progress,
                    now()->addMinutes(30)
                );
            });

        // Mark job as complete
        Cache::put("quota_progress_{$this->quotaId}", 100);

        // Dispatch notification to admin users only
        $adminUser = User::where('role', 'admin')->first();
        if ($adminUser) {
            $adminUser->notify(new QuotaGenerated($quota, $this->clientCount));
        }
    }
}
