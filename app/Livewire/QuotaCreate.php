<?php

namespace App\Livewire;

use App\Services\Payments\QuotaProgress;
use App\Services\QuotaGenerationService;
use Carbon\Carbon;
use Livewire\Component;

class QuotaCreate extends Component
{
    /** Seconds a quota generation job may wait in the queue before warning the user. */
    private const QUEUED_WARNING_SECONDS = 20;

    /** Seconds without progress before warning the worker may have stopped. */
    private const PROCESSING_WARNING_SECONDS = 120;

    protected $paginationTheme = 'tailwind';

    public $months_year;
    public $loading = false;
    public $progress = 0;
    public $quotaId;
    public $status = 'processing';
    public $processed = 0;
    public $total = 0;
    public $currentClient = '';
    public $errorMessage = '';
    public $workerWarning = '';

    protected $listeners = ['execute-save' => 'save'];

    protected $rules = [
        'months_year' => 'required|date_format:F Y',
    ];

    public function mount()
    {
        $this->months_year = now()->format('F Y');
    }

    public function confirmCreate()
    {
        $this->dispatch('show-confirm');
    }

    public function save()
    {
        if ($this->loading) {
            return; // evita doble ejecución
        }

        $this->validate();

        [$monthName, $year] = explode(' ', $this->months_year);
        $month = Carbon::createFromFormat('F', $monthName)->month;

        // Delegate to centralized service
        $result = app(QuotaGenerationService::class)->handle((int) $year, $month);

        if (! $result['created'] && ! $result['resumed']) {
            $this->addError('months_year', $result['message']);

            return;
        }

        $this->resetErrorBag();
        $this->quotaId = $result['quota']->id;

        // Activate loading UI for progress polling
        $this->loading = true;
        $this->status = 'processing';
        $this->progress = 0;
        $this->processed = 0;
        $this->total = 0;
        $this->currentClient = '';
        $this->errorMessage = '';
        $this->workerWarning = '';

        $this->applyProgress(QuotaProgress::get($this->quotaId));
    }

    public function checkProgress()
    {
        if (! $this->quotaId) {
            return;
        }

        $previousStatus = $this->status;

        $this->applyProgress(QuotaProgress::get($this->quotaId));

        if ($this->status === 'success' && $previousStatus !== 'success') {
            $this->dispatch('quota-finished');
        }
    }

    public function retry()
    {
        $this->loading = false;
        $this->status = 'processing';

        $this->save();
    }

    public function closeModal()
    {
        $this->loading = false;
        $this->status = 'processing';
        $this->progress = 0;
        $this->processed = 0;
        $this->total = 0;
        $this->currentClient = '';
        $this->errorMessage = '';
        $this->workerWarning = '';
    }

    public function render()
    {
        return view('livewire.quota-create')
            ->layout('layouts.app');
    }

    private function applyProgress(array $state): void
    {
        $map = [
            QuotaProgress::STATUS_QUEUED => 'processing',
            QuotaProgress::STATUS_PROCESSING => 'processing',
            QuotaProgress::STATUS_SUCCESS => 'success',
            QuotaProgress::STATUS_FAILED => 'failed',
        ];

        $this->status = $map[$state['status'] ?? QuotaProgress::STATUS_QUEUED] ?? 'processing';
        $this->progress = (int) ($state['percentage'] ?? 0);
        $this->processed = (int) ($state['processed'] ?? 0);
        $this->total = (int) ($state['total'] ?? 0);
        $this->currentClient = (string) ($state['client'] ?? '');
        $this->errorMessage = (string) ($state['message'] ?? '');
        $this->workerWarning = $this->detectStalledWorker($state);
    }

    private function detectStalledWorker(array $state): string
    {
        $rawStatus = $state['status'] ?? null;

        if (! in_array($rawStatus, [QuotaProgress::STATUS_QUEUED, QuotaProgress::STATUS_PROCESSING], true)) {
            return '';
        }

        $updatedAt = $state['updated_at'] ?? null;

        if (! $updatedAt) {
            return '';
        }

        $seconds = (int) Carbon::parse($updatedAt)->diffInSeconds(now(), true);

        if ($rawStatus === QuotaProgress::STATUS_QUEUED && $seconds >= self::QUEUED_WARNING_SECONDS) {
            return 'The job is still queued. Is the queue worker running? Start Supervisor or run php artisan queue:work.';
        }

        if ($rawStatus === QuotaProgress::STATUS_PROCESSING && $seconds >= self::PROCESSING_WARNING_SECONDS) {
            return 'No progress reported recently. The queue worker may have stopped. Check it and retry.';
        }

        return '';
    }
}
