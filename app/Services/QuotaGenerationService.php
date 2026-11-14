<?php

namespace App\Services;

use App\Jobs\GenerateQuotaPayments;
use App\Models\Client;
use App\Models\Quota;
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
     * - If quota already exists, no action is taken
     * - The payment job is dispatched AFTER the transaction commits, so the
     *   worker can never run before the quota is visible.
     *
     * @param  int  $year  The year (e.g. 2025)
     * @param  int  $month  The month (1-12)
     * @return array{created: bool, quota: Quota|null, message: string}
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

            return [
                'created' => false,
                'quota' => $quota,
                'message' => "La cuota ya existe para el período {$month}/{$year}.",
            ];
        }

        Log::info("Cuota creada para mes {$month}/{$year}", [
            'quota_id' => $quota->id,
        ]);

        // Count clients for the notification payload
        $clientCount = Client::count();

        // Dispatch AFTER the transaction committed. Dispatching inside the
        // transaction lets the worker run before the quota row exists.
        GenerateQuotaPayments::dispatch($quota->id, $clientCount);

        return [
            'created' => true,
            'quota' => $quota,
            'message' => "Cuota #{$quota->id} generada exitosamente para {$month}/{$year}. Pagos en proceso.",
        ];
    }
}
