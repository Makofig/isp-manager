<?php

namespace App\Console\Commands;

use App\Models\Client;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class AutoReactivateClients extends Command
{
    protected $signature = 'clients:auto-reactivate';

    protected $description = 'Automatically reactivate banned clients whose overdue payments are resolved';

    public function handle(): int
    {
        $bannedClients = Client::where('is_banned', 1)->get();

        if ($bannedClients->isEmpty()) {
            $this->info('No banned clients to check for reactivation.');

            return Command::SUCCESS;
        }

        $reactivated = 0;

        foreach ($bannedClients as $client) {
            // Check if the client still has overdue unpaid payments
            // An overdue payment is one that is unpaid (estado = 0), has a due date,
            // and that due date is in the past
            $hasOverdueUnpaid = $client->pagos()
                ->where('estado', 0)
                ->whereNotNull('fecha_vencimiento')
                ->whereDate('fecha_vencimiento', '<=', now()->toDateString())
                ->exists();

            if (! $hasOverdueUnpaid) {
                $client->is_banned = false;
                $client->save();

                $reactivated++;

                $this->info("Reactivado: {$client->nombre} {$client->apellido} (ID: {$client->id})");

                Log::info('Client auto-reactivated', [
                    'client_id' => $client->id,
                    'reason' => 'No overdue unpaid payments remaining',
                ]);
            }
        }

        $this->newLine();
        $this->info("Total: {$reactivated} cliente(s) reactivado(s).");

        return Command::SUCCESS;
    }
}
