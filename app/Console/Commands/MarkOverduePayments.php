<?php

namespace App\Console\Commands;

use App\Models\Payments;
use Illuminate\Console\Command;

class MarkOverduePayments extends Command
{
    protected $signature = 'payments:mark-overdue';

    protected $description = 'Flag unpaid payments whose due date has passed as overdue';

    public function handle(): int
    {
        $updated = Payments::where('estado', 0)
            ->where('estado_cobro', '!=', 'vencido')
            ->whereNotNull('fecha_vencimiento')
            ->whereDate('fecha_vencimiento', '<', now()->toDateString())
            ->update(['estado_cobro' => 'vencido']);

        $this->info("Pagos marcados como vencidos: {$updated}");

        return Command::SUCCESS;
    }
}
