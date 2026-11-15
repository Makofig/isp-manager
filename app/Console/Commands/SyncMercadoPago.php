<?php

namespace App\Console\Commands;

use App\Models\Payments;
use App\Services\MercadoPago\MercadoPagoException;
use App\Services\MercadoPago\MercadoPagoGateway;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class SyncMercadoPago extends Command
{
    protected $signature = 'mp:sync {--days=1}';

    protected $description = 'Reconcile Mercado Pago payments stuck in "en_proceso" state';

    public function __construct(
        private readonly MercadoPagoGateway $gateway,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $days = (int) $this->option('days');
        $cutoff = now()->subDays($days);

        $pagoCandidates = Payments::where('estado_cobro', 'en_proceso')
            ->whereNotNull('mp_payment_id')
            ->where(function ($query) use ($cutoff) {
                $query->where('created_at', '>=', $cutoff)
                    ->orWhere('updated_at', '>=', $cutoff);
            })
            ->get();

        if ($pagoCandidates->isEmpty()) {
            $this->info('No payments in "en_proceso" state to sync.');

            return Command::SUCCESS;
        }

        $this->info("Found {$pagoCandidates->count()} payment(s) to reconcile.");

        $hasPas = $this->paymentApplicationServiceAvailable();
        $synced = 0;
        $approved = 0;
        $rejected = 0;
        $errors = 0;

        foreach ($pagoCandidates as $pago) {
            try {
                $result = $this->gateway->getPayment($pago->mp_payment_id);

                if ($hasPas) {
                    $pas = app()->get(\App\Services\Payments\PaymentApplicationService::class);

                    if ($result->isApproved()) {
                        $pas->applyApprovedPayment($pago, $result);
                        $approved++;
                    } elseif ($result->status === 'rejected') {
                        $pas->applyRejectedPayment($pago, $result);
                        $rejected++;
                    } elseif ($result->status === 'refunded') {
                        $pas->applyRefund($pago, $result);
                    } else {
                        // Still pending or unknown — just update estado_cobro to reflect MP status
                        $this->updateEstadoCobro($pago, $result->status);
                    }
                } else {
                    // PaymentApplicationService not available — fall back to simple status update + log
                    $this->updateEstadoCobro($pago, $result->status);

                    if ($result->isApproved()) {
                        $approved++;
                        Log::info('Mercado Pago payment approved (sync fallback)', [
                            'pago_id' => $pago->id,
                            'mp_payment_id' => $pago->mp_payment_id,
                        ]);
                    } elseif ($result->status === 'rejected') {
                        $rejected++;
                        Log::info('Mercado Pago payment rejected (sync fallback)', [
                            'pago_id' => $pago->id,
                            'mp_payment_id' => $pago->mp_payment_id,
                        ]);
                    }
                }

                $synced++;
            } catch (MercadoPagoException $e) {
                $errors++;
                Log::error('Mercado Pago sync failed for payment', [
                    'pago_id' => $pago->id,
                    'mp_payment_id' => $pago->mp_payment_id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $this->newLine();
        $this->table(
            ['Metric', 'Count'],
            [
                ['Synced', $synced],
                ['Approved', $approved],
                ['Rejected', $rejected],
                ['Errors', $errors],
            ]
        );

        return Command::SUCCESS;
    }

    /**
     * Update the local estado_cobro to reflect the Mercado Pago status.
     */
    private function updateEstadoCobro(Payments $pago, string $mpStatus): void
    {
        $newEstado = $this->mapStatusToEstadoCobro($mpStatus);

        if ($newEstado === $pago->estado_cobro) {
            return;
        }

        $pago->update(['estado_cobro' => $newEstado]);
    }

    /**
     * Map a Mercado Pago payment status to our internal estado_cobro value.
     */
    private function mapStatusToEstadoCobro(string $mpStatus): string
    {
        return match ($mpStatus) {
            'approved' => 'pagado',
            'rejected' => 'rechazado',
            'refunded' => 'reembolsado',
            'cancelled' => 'cancelado',
            'pending' => 'pendiente',
            'chargeback' => 'rechazado',
            'in_process' => 'en_proceso',
            default => 'en_proceso',
        };
    }

    /**
     * Check if PaymentApplicationService is bound in the container.
     */
    private function paymentApplicationServiceAvailable(): bool
    {
        return app()->bound(\App\Services\Payments\PaymentApplicationService::class);
    }
}
