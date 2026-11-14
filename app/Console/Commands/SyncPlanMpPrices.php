<?php

namespace App\Console\Commands;

use App\Models\Contracts;
use App\Services\Payments\MpPricingService;
use Illuminate\Console\Command;

class SyncPlanMpPrices extends Command
{
    protected $signature = 'plans:sync-mp-prices';

    protected $description = 'Recalculate the Mercado Pago price for every plan from the current fee';

    public function handle(MpPricingService $pricing): int
    {
        $updated = 0;

        Contracts::query()->orderBy('id')->chunkById(200, function ($plans) use ($pricing, &$updated) {
            foreach ($plans as $plan) {
                $plan->updateQuietly([
                    'costo_mp' => $pricing->grossFor((float) $plan->costo),
                ]);

                $updated++;
            }
        });

        $this->info("Planes actualizados: {$updated}");

        return Command::SUCCESS;
    }
}
