<div>
    {{-- Summary row --}}
    <div class="grid grid-cols-3 gap-4 mb-6">
        <div class="stat-card">
            <div class="flex items-start justify-between">
                <div>
                    <p class="text-[11px] font-medium text-muted uppercase tracking-wider">En proceso</p>
                    <p class="mt-2 text-2xl font-bold text-text-primary">{{ $summary['en_proceso'] }}</p>
                </div>
                <div class="w-10 h-10 rounded-[8px] bg-info/10 flex items-center justify-center">
                    <x-icon name="clock" class="w-5 h-5 text-info" />
                </div>
            </div>
        </div>
        <div class="stat-card">
            <div class="flex items-start justify-between">
                <div>
                    <p class="text-[11px] font-medium text-muted uppercase tracking-wider">Rechazados</p>
                    <p class="mt-2 text-2xl font-bold text-text-primary">{{ $summary['rechazado'] }}</p>
                </div>
                <div class="w-10 h-10 rounded-[8px] bg-danger/10 flex items-center justify-center">
                    <x-icon name="x-circle" class="w-5 h-5 text-danger" />
                </div>
            </div>
        </div>
        <div class="stat-card">
            <div class="flex items-start justify-between">
                <div>
                    <p class="text-[11px] font-medium text-muted uppercase tracking-wider">Reembolsados</p>
                    <p class="mt-2 text-2xl font-bold text-text-primary">{{ $summary['reembolsado'] }}</p>
                </div>
                <div class="w-10 h-10 rounded-[8px] bg-warning/10 flex items-center justify-center">
                    <x-icon name="refresh-ccw" class="w-5 h-5 text-warning" />
                </div>
            </div>
        </div>
    </div>

    {{-- Table --}}
    <div class="relative overflow-x-auto rounded-[8px] border border-dark-border">
        <table class="min-w-full">
            <thead class="bg-dark-elevated">
                <tr>
                    <th scope="col" class="px-4 py-3 text-left text-[11px] font-medium text-muted uppercase tracking-wider">Cuota</th>
                    <th scope="col" class="px-4 py-3 text-left text-[11px] font-medium text-muted uppercase tracking-wider">Cliente</th>
                    <th scope="col" class="px-4 py-3 text-left text-[11px] font-medium text-muted uppercase tracking-wider">Estado</th>
                    <th scope="col" class="px-4 py-3 text-left text-[11px] font-medium text-muted uppercase tracking-wider">Monto</th>
                    <th scope="col" class="px-4 py-3 text-left text-[11px] font-medium text-muted uppercase tracking-wider">Último intento</th>
                    <th scope="col" class="px-4 py-3 text-right text-[11px] font-medium text-muted uppercase tracking-wider">Acciones</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-dark-border">
                @forelse($payments as $payment)
                <tr class="hover:bg-dark-elevated/50 transition-colors duration-150">
                    {{-- Period --}}
                    <td class="px-4 py-3.5">
                        <span class="text-sm text-text-primary">
                            {{ $payment->cuota?->numero ?? '—' }}/{{ $payment->cuota?->year ?? '—' }}
                        </span>
                    </td>
                    {{-- Client --}}
                    <td class="px-4 py-3.5">
                        <span class="text-sm text-text-secondary">
                            {{ $payment->clients?->nombre ?? '—' }}
                        </span>
                    </td>
                    {{-- Status --}}
                    <td class="px-4 py-3.5">
                        @php
                            $statusVariant = match ($payment->estado_cobro) {
                                'en_proceso' => 'info',
                                'rechazado' => 'danger',
                                'reembolsado' => 'warning',
                                default => 'secondary',
                            };
                        @endphp
                        <x-ui-badge :variant="$statusVariant">
                            {{ str_replace('_', ' ', $payment->estado_cobro ?? 'desconocido') }}
                        </x-ui-badge>
                    </td>
                    {{-- Amount --}}
                    <td class="px-4 py-3.5">
                        <span class="text-sm text-text-secondary">
                            ${{ number_format($payment->costo, 2) }}
                        </span>
                    </td>
                    {{-- Last attempt --}}
                    <td class="px-4 py-3.5">
                        @php
                            $lastAttempt = $payment->intentos->last();
                        @endphp
                        @if ($lastAttempt)
                            <span class="text-xs text-muted">
                                {{ $lastAttempt->mp_status ?? '—' }}
                            </span>
                        @else
                            <span class="text-xs text-muted">—</span>
                        @endif
                    </td>
                    {{-- Actions --}}
                    <td class="px-4 py-3.5">
                        <div class="flex items-center justify-end gap-1">
                            @if ($payment->estado_cobro === 'en_proceso')
                                <button
                                    wire:click="syncPayment({{ $payment->id }})"
                                    class="p-2 rounded-[6px] text-muted hover:bg-info/10 hover:text-info"
                                    title="Resincronizar"
                                >
                                    <x-icon name="refresh-cw" class="w-4 h-4" />
                                </button>
                            @endif
                            <button
                                class="p-2 rounded-[6px] text-muted hover:bg-dark-elevated hover:text-text-primary"
                                title="Ver intentos"
                                x-data
                                @click="$dispatch('open-attempts', { paymentId: {{ $payment->id }}, attempts: @json($payment->intentos->toArray()) })"
                            >
                                <x-icon name="eye" class="w-4 h-4" />
                            </button>
                        </div>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="6" class="px-4 py-12">
                        <x-ui-empty-state title="No hay pagos para conciliar" description="No se encontraron pagos en proceso, rechazados o reembolsados en los últimos 30 días." />
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{-- Pagination --}}
    <div class="mt-4">
        <x-pagination :paginator="$payments" />
    </div>
</div>
