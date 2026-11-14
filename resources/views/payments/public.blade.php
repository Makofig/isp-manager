<x-guest-layout>
    <div class="min-h-screen flex items-center justify-center p-4">
        <div class="w-full max-w-md stat-card space-y-6">
            <div>
                <p class="text-[11px] uppercase tracking-wider text-muted">Pago de cuota</p>
                <h1 class="text-xl font-semibold text-text-primary mt-1">
                    {{ $planName ?? 'Servicio de internet' }}
                </h1>
                @if ($clientName !== '')
                    <p class="text-sm text-muted mt-1">{{ $clientName }}</p>
                @endif
            </div>

            @if (session('error'))
                <div class="border border-danger/30 bg-danger/5 p-3 rounded-[8px] flex items-start gap-2">
                    <x-icon name="alert-triangle" class="w-4 h-4 text-danger flex-shrink-0 mt-0.5" />
                    <p class="text-sm text-danger">{{ session('error') }}</p>
                </div>
            @endif

            <dl class="space-y-3 text-sm">
                @if ($period)
                    <div class="flex items-center justify-between">
                        <dt class="text-muted">Período</dt>
                        <dd class="text-text-primary font-medium">{{ $period }}</dd>
                    </div>
                @endif

                @if ($dueDate)
                    <div class="flex items-center justify-between">
                        <dt class="text-muted">Vencimiento</dt>
                        <dd class="text-text-primary font-medium">{{ $dueDate->format('d/m/Y') }}</dd>
                    </div>
                @endif

                <div class="flex items-end justify-between border-t border-dark-border pt-3">
                    <dt class="text-muted">Total a pagar</dt>
                    <dd class="text-2xl font-semibold text-text-primary">
                        ${{ number_format($amount, 2, ',', '.') }}
                    </dd>
                </div>
            </dl>

            <p class="text-xs text-muted">
                El total incluye la comisión de Mercado Pago. Si abonás en efectivo pagás el precio de lista.
            </p>

            @if ($isPaid)
                <div class="flex items-center gap-2">
                    <x-ui-badge variant="success">Pago acreditado</x-ui-badge>
                    <span class="text-sm text-muted">No tenés nada pendiente de este período.</span>
                </div>
            @else
                <form method="POST" action="{{ route('pay.checkout', $payment->token) }}">
                    @csrf
                    <x-ui-button type="submit" class="w-full">Pagar con Mercado Pago</x-ui-button>
                </form>
                <p class="text-xs text-muted text-center">
                    Te vamos a redirigir a Mercado Pago para completar el pago.
                </p>
            @endif
        </div>
    </div>
</x-guest-layout>
