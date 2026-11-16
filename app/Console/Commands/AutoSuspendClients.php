<?php

namespace App\Console\Commands;

use App\Models\Client;
use App\Notifications\ClientSuspended;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class AutoSuspendClients extends Command
{
    protected $signature = 'clients:auto-suspend';

    protected $description = 'Automatically suspend clients with overdue payments beyond the configured threshold';

    public function handle(): int
    {
        if (! config('payments.auto_suspend_enabled')) {
            $this->info('Auto-suspension disabled.');

            return Command::SUCCESS;
        }

        $maxDays = config('payments.auto_suspend_days');

        $cutoffDate = now()->subDays($maxDays)->toDateString();

        // Find clients with unpaid payments overdue beyond the threshold, not already banned
        $clients = Client::where(function ($query) {
            $query->where('is_banned', 0)
                ->orWhereNull('is_banned');
        })
            ->whereHas('pagos', function ($query) use ($cutoffDate) {
                $query->where('estado', 0)
                    ->whereNotNull('fecha_vencimiento')
                    ->whereDate('fecha_vencimiento', '<=', $cutoffDate);
            })
            ->get();

        if ($clients->isEmpty()) {
            $this->info("No clients to suspend. No overdue payments beyond {$maxDays} days.");

            return Command::SUCCESS;
        }

        $suspended = 0;

        foreach ($clients as $client) {
            $client->is_banned = true;
            $client->save();

            $reason = "Pagos vencidos por más de {$maxDays} días";

            $client->notify(new ClientSuspended(
                clientId: $client->id,
                reason: $reason,
                suspendedAt: now()->toDateTimeString(),
            ));

            $suspended++;

            $this->info("Suspendido: {$client->nombre} {$client->apellido} (ID: {$client->id}) - {$reason}");

            Log::info('Client auto-suspended', [
                'client_id' => $client->id,
                'reason' => $reason,
                'max_days' => $maxDays,
            ]);
        }

        $this->newLine();
        $this->info("Total: {$suspended} cliente(s) suspendido(s).");

        return Command::SUCCESS;
    }
}
