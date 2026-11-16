<x-guest-layout>
    <div class="min-h-screen flex items-center justify-center p-4">
        <div class="w-full max-w-2xl stat-card space-y-6">
            <!-- Header -->
            <div>
                <p class="text-[11px] uppercase tracking-wider text-muted">Mis pagos</p>
                <h1 class="text-xl font-semibold text-text-primary mt-1">
                    {{ $client->nombre }} {{ $client->apellido }}
                </h1>
            </div>

            @if (session('error'))
                <div class="border border-danger/30 bg-danger/5 p-3 rounded-[8px] flex items-start gap-2">
                    <x-icon name="alert-triangle" class="w-4 h-4 text-danger flex-shrink-0 mt-0.5" />
                    <p class="text-sm text-danger">{{ session('error') }}</p>
                </div>
            @endif

            @if ($payments->isEmpty())
                <p class="text-sm text-muted text-center py-8">No tenés pagos registrados.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b border-dark-border">
                                <th class="text-left text-muted font-medium py-3 px-2">Período</th>
                                <th class="text-left text-muted font-medium py-3 px-2">Vencimiento</th>
                                <th class="text-left text-muted font-medium py-3 px-2">Estado</th>
                                <th class="text-right text-muted font-medium py-3 px-2">Monto</th>
                                <th class="text-center text-muted font-medium py-3 px-2">Acción</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($payments as $payment)
                                <tr class="border-b border-dark-border/50 hover:bg-dark-hover/30 transition-colors">
                                    <td class="py-3 px-2 text-text-primary">
                                        {{ $payment['period'] ?? '—' }}
                                    </td>
                                    <td class="py-3 px-2 text-text-primary">
                                        {{ $payment['due_date'] ? $payment['due_date']->format('d/m/Y') : '—' }}
                                    </td>
                                    <td class="py-3 px-2">
                                        @if ($payment['is_paid'])
                                            <x-ui-badge variant="success">Pagado</x-ui-badge>
                                        @elseif($payment['estado'])
                                            <x-ui-badge variant="warning">Abonado</x-ui-badge>
                                        @else
                                            <x-ui-badge variant="danger">Pendiente</x-ui-badge>
                                        @endif
                                    </td>
                                    <td class="py-3 px-2 text-right font-medium text-text-primary">
                                        ${{ number_format($payment['amount'], 2, ',', '.') }}
                                    </td>
                                    <td class="py-3 px-2 text-center">
                                        @if (!$payment['is_paid'])
                                            <form method="POST" action="{{ route('client.pay', [$clientToken, $payment['id']]) }}">
                                                @csrf
                                                <x-ui-button type="submit" variant="primary" size="sm">Pagar</x-ui-button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>
</x-guest-layout>
