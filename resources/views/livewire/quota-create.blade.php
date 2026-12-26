<div>
    <x-page-header
        title="Generate Quota"
        description="Create monthly fees for all clients"
    />

    <div class="max-w-2xl">
        <form wire:submit.prevent="save" class="stat-card space-y-6">
            <!-- Error Summary -->
            @if ($errors->any())
            <div class="border border-danger/30 bg-danger/5 p-4 rounded-[8px]">
                <div class="flex items-start gap-3">
                    <x-icon name="alert-triangle" class="w-5 h-5 text-danger flex-shrink-0 mt-0.5" />
                    <div>
                        <p class="text-sm font-medium text-danger">Please fix the following errors:</p>
                        <ul class="mt-1 text-sm text-danger/80 list-disc list-inside">
                            @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                </div>
            </div>
            @endif

            <!-- Information Section -->
            <div class="space-y-4">
                <div>
                    <h3 class="text-sm font-medium text-text-primary">Quota Period</h3>
                    <p class="text-xs text-muted mt-0.5">The quota will be generated for the current month</p>
                </div>

                <x-ui-input name="months_year" label="Period" :value="$months_year" disabled />
            </div>

            <!-- Actions -->
            <div class="flex items-center justify-end gap-3 pt-4 border-t border-dark-border">
                <a href="{{ route('quota') }}" class="btn-ghost text-sm">Cancel</a>
                <button type="button" wire:click="confirmCreate" wire:loading.attr="disabled" class="btn-primary text-sm">
                    Generate Quota
                </button>
            </div>
        </form>

        <!-- Loading Overlay -->
        @if($loading)
        <div wire:poll.300ms="checkProgress" class="fixed inset-0 z-50 flex items-center justify-center bg-dark-bg/80 backdrop-blur-sm p-4" role="dialog" aria-modal="true">
            <div class="stat-card w-full max-w-md">
                @if($status === 'processing')
                    <div class="flex items-start gap-3">
                        <div class="flex h-10 w-10 flex-shrink-0 items-center justify-center rounded-full bg-accent/15">
                            <div class="h-5 w-5 rounded-full border-2 border-accent/30 border-t-accent animate-spin"></div>
                        </div>
                        <div class="min-w-0 flex-1">
                            <h3 class="text-base font-medium text-text-primary">Generating quotas</h3>
                            <p class="mt-0.5 text-xs text-muted">Creating monthly fees for all clients...</p>
                        </div>
                        <span class="ml-2 text-sm font-semibold text-text-primary">{{ $progress }}%</span>
                    </div>

                    <div class="mt-5 w-full overflow-hidden rounded-full bg-dark-elevated h-3">
                        <div class="h-3 rounded-full bg-accent transition-all duration-300" style="width: {{ $progress }}%"></div>
                    </div>

                    <div class="mt-2 flex items-center justify-between text-xs text-muted">
                        <span>{{ $processed }} of {{ $total }} clients</span>
                        @if($workerWarning)
                            <span class="text-warning">Worker not responding?</span>
                        @else
                            <span>Please keep this window open</span>
                        @endif
                    </div>

                    <div class="mt-4 rounded-[8px] border border-dark-border bg-dark-elevated/60 px-3 py-2">
                        <p class="text-[11px] uppercase tracking-wide text-muted">Current client</p>
                        <p class="mt-0.5 truncate text-sm text-text-primary" title="{{ $currentClient }}">
                            {{ $currentClient !== '' ? $currentClient : 'Waiting for worker...' }}
                        </p>
                    </div>

                    @if($workerWarning)
                    <div class="mt-4 rounded-[8px] border border-warning/30 bg-warning/5 p-3">
                        <div class="flex items-start gap-2">
                            <x-icon name="alert-triangle" class="w-4 h-4 text-warning flex-shrink-0 mt-0.5" />
                            <p class="text-xs text-warning">{{ $workerWarning }}</p>
                        </div>
                    </div>
                    <div class="mt-4 flex items-center justify-end gap-2">
                        <button type="button" wire:click="closeModal" class="btn-ghost text-sm">Close</button>
                        <button type="button" wire:click="retry" class="btn-primary text-sm">Retry</button>
                    </div>
                    @endif
                @endif

                @if($status === 'success')
                    <div class="text-center">
                        <div class="mx-auto mb-3 flex h-12 w-12 items-center justify-center rounded-full bg-success/15 text-success">
                            <x-icon name="check" class="w-6 h-6" />
                        </div>
                        <h3 class="text-base font-medium text-text-primary">Quota generated successfully</h3>
                        <p class="mt-1 text-sm text-muted">{{ $processed }} of {{ $total }} clients processed</p>
                        <button type="button" wire:click="closeModal" class="btn-primary text-sm mt-4">Close</button>
                    </div>
                @endif

                @if($status === 'failed')
                    <div class="text-center">
                        <div class="mx-auto mb-3 flex h-12 w-12 items-center justify-center rounded-full bg-danger/15 text-danger">
                            <x-icon name="alert-triangle" class="w-6 h-6" />
                        </div>
                        <h3 class="text-base font-medium text-text-primary">Quota generation failed</h3>
                        <p class="mt-1 break-words text-sm text-danger">{{ $errorMessage !== '' ? $errorMessage : 'An unexpected error occurred while generating payments.' }}</p>
                        <p class="mt-1 text-xs text-muted">{{ $processed }} of {{ $total }} clients processed</p>
                        <div class="mt-4 flex items-center justify-center gap-2">
                            <button type="button" wire:click="closeModal" class="btn-ghost text-sm">Close</button>
                            <button type="button" wire:click="retry" class="btn-primary text-sm">Retry</button>
                        </div>
                    </div>
                @endif
            </div>
        </div>
        @endif
    </div>

    <script>
        Livewire.on('show-confirm', () => {
            window.confirmAction(
                '¿Generar cuotas?',
                'Esta acción creará las cuotas para el mes actual.',
                () => Livewire.dispatch('execute-save')
            );
        })

        Livewire.on('quota-finished', () => {
            setTimeout(() => {
                @this.closeModal()
            }, 1200)
        })
    </script>
</div>
