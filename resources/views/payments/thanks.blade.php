<x-guest-layout>
    <div class="min-h-screen flex items-center justify-center p-4">
        <div class="w-full max-w-md stat-card space-y-5 text-center">
            <div class="mx-auto w-12 h-12 rounded-full flex items-center justify-center
                {{ $isPaid ? 'bg-success/10 text-success' : 'bg-accent/10 text-accent' }}">
                <x-icon :name="$isPaid ? 'check' : 'bell'" class="w-6 h-6" />
            </div>

            @if ($isPaid)
                <div class="space-y-1">
                    <h1 class="text-lg font-semibold text-text-primary">¡Pago acreditado!</h1>
                    <p class="text-sm text-muted">Registramos el pago de tu cuota. Gracias.</p>
                </div>
            @else
                <div class="space-y-1">
                    <h1 class="text-lg font-semibold text-text-primary">Estamos confirmando tu pago</h1>
                    <p class="text-sm text-muted">
                        Mercado Pago todavía no nos confirmó la operación. Apenas la recibamos,
                        la cuota queda saldada automáticamente.
                    </p>
                </div>
            @endif

            <dl class="space-y-2 text-sm text-left border-t border-dark-border pt-4">
                @if ($period)
                    <div class="flex items-center justify-between">
                        <dt class="text-muted">Período</dt>
                        <dd class="text-text-primary">{{ $period }}</dd>
                    </div>
                @endif
                <div class="flex items-center justify-between">
                    <dt class="text-muted">Monto</dt>
                    <dd class="text-text-primary">${{ number_format($amount, 2, ',', '.') }}</dd>
                </div>
            </dl>

            <a href="{{ route('pay.show', $payment->token) }}" class="btn-ghost text-sm inline-flex">
                Volver al detalle del pago
            </a>

            <p class="text-xs text-muted">
                Si el pago no se refleja en unos minutos, escribinos y lo revisamos.
            </p>
        </div>
    </div>
</x-guest-layout>
