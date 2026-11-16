<?php

namespace App\Livewire;

use App\Jobs\SyncSinglePaymentJob;
use App\Models\Payments;
use Illuminate\Support\Carbon;
use Livewire\Component;
use Livewire\WithPagination;

class ReconciliationPanel extends Component
{
    use WithPagination;

    protected $paginationTheme = 'tailwind';

    public function syncPayment(int $paymentId): void
    {
        SyncSinglePaymentJob::dispatch($paymentId);

        $this->dispatch('toast', message: 'Sincronización en cola', type: 'info');
    }

    public function render()
    {
        $cutoff = Carbon::now()->subDays(30);

        $query = Payments::whereIn('estado_cobro', ['en_proceso', 'rechazado', 'reembolsado'])
            ->where('updated_at', '>=', $cutoff)
            ->with(['clients', 'cuota', 'intentos'])
            ->orderBy('updated_at', 'desc');

        $payments = $query->paginate(20);

        $summary = [
            'en_proceso' => (clone $query)->where('estado_cobro', 'en_proceso')->count(),
            'rechazado' => (clone $query)->where('estado_cobro', 'rechazado')->count(),
            'reembolsado' => (clone $query)->where('estado_cobro', 'reembolsado')->count(),
        ];

        return view('livewire.reconciliation-panel', [
            'payments' => $payments,
            'summary' => $summary,
        ]);
    }
}
