<?php

namespace App\Services;

use App\Jobs\GenerateQuotaPayments;
use App\Models\Client;
use App\Models\Quota;
use App\Services\Payments\QuotaProgress;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

class QuotaGenerationService
{
    /**
     * Generate the monthly quota for the given year and month.
     *
     * Business rules:
     * - Only ONE quota per month (enforced by unique constraint)
     * - Quota must exist BEFORE generating payments
     * - If the quota already exists and has pending payments, the generation
     *   job is dispatched again (idempotent) to resume missing payments.
     * - The payment job is dispatched AFTER the transaction commits, so the
     *   worker can never run before the quota is visible.
     *
     * @param  int  $year  The year (e.g. 2025)
     * @param  int  $month  The month (1-12)
     * @return array{created: bool, resumed: bool, quota: Quota|null, message: string}
     *
     * @throws InvalidArgumentException If month is invalid
     */
    public function handle(int $year, int $month): array
    {
        // Validate month range
        if ($month < 1 || $month > 12) {
            throw new InvalidArgumentException("Mes inválido: {$month}. Debe ser entre 1 y 12.");
        }

        $result = DB::transaction(function () use ($year, $month) {
            // Check if quota already exists for this month and year
            // lockForUpdate prevents race conditions
            $existing = Quota::where('numero', $month)
                ->where('year', $year)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                return ['created' => false, 'quota' => $existing];
            }

            return [
                'created' => true,
                'quota' => Quota::create([
                    'numero' => $month,
                    'year' => $year,
                ]),
            ];
        });

        /** @var Quota $quota */
        $quota = $result['quota'];

        if (! $result['created']) {
            Log::info("Cuota ya existe para mes {$month}/{$year}", [
                'quota_id' => $quota->id,
            ]);

            return $this->resumePendingPayments($quota, $month, $year);
        }

        Log::info("Cuota creada para mes {$month}/{$year}", [
            'quota_id' => $quota->id,
        ]);

        // Count clients for the notification payload
        $clientCount = Client::count();

        $this->dispatchPaymentGeneration($quota, $clientCount);

        return [
            'created' => true,
            'resumed' => false,
            'quota' => $quota,
            'message' => "Cuota #{$quota->id} generada exitosamente para {$month}/{$year}. Pagos en proceso.",
        ];
    }

    /**
     * Dispatch the payment generation for an existing quota when at least one
     * client still has no payment for it. Re-dispatching is safe because the
     * job uses firstOrCreate and the unique (id_cliente, id_cuota) index.
     *
     * @return array{created: bool, resumed: bool, quota: Quota, message: string}
     */
    private function resumePendingPayments(Quota $quota, int $month, int $year): array
    {
        $clientCount = Client::count();

        $missingPayments = Client::whereDoesntHave('pagos', function ($query) use ($quota) {
            $query->where('id_cuota', $quota->id);
        })->count();

        if ($missingPayments === 0) {
            return [
                'created' => false,
                'resumed' => false,
                'quota' => $quota,
                'message' => "La cuota ya existe para el período {$month}/{$year} y ya tiene todos los pagos generados.",
            ];
        }

        Log::info("Reanudando generación de pagos para cuota {$quota->id}", [
            'quota_id' => $quota->id,
            'missing_payments' => $missingPayments,
        ]);

        $this->dispatchPaymentGeneration($quota, $clientCount);

        return [
            'created' => false,
            'resumed' => true,
            'quota' => $quota,
            'message' => "La cuota ya existía para {$month}/{$year}; se reanudó la generación de {$missingPayments} pagos faltantes.",
        ];
    }

    private function dispatchPaymentGeneration(Quota $quota, int $clientCount): void
    {
        // Mark the job as queued before dispatching so the UI can show the
        // total client count immediately, even before a worker picks it up.
        QuotaProgress::queued($quota->id, $clientCount);

        // Dispatch AFTER the transaction committed. Dispatching inside the
        // transaction lets the worker run before the quota row exists.
        GenerateQuotaPayments::dispatch($quota->id, $clientCount);
    }
}
