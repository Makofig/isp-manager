<?php

namespace Tests\Unit;

use App\Services\Payments\QuotaProgress;
use Tests\TestCase;

class QuotaProgressTest extends TestCase
{
    public function test_queued_state_reports_total_and_zero_progress(): void
    {
        QuotaProgress::queued(1, 4);

        $state = QuotaProgress::get(1);

        $this->assertSame(QuotaProgress::STATUS_QUEUED, $state['status']);
        $this->assertSame(4, $state['total']);
        $this->assertSame(0, $state['processed']);
        $this->assertSame(0, $state['percentage']);
        $this->assertNull($state['client']);
    }

    public function test_advance_reports_percentage_and_current_client(): void
    {
        QuotaProgress::advance(1, 1, 4, 'Juan Pérez');

        $state = QuotaProgress::get(1);

        $this->assertSame(QuotaProgress::STATUS_PROCESSING, $state['status']);
        $this->assertSame(4, $state['total']);
        $this->assertSame(1, $state['processed']);
        $this->assertSame(25, $state['percentage']);
        $this->assertSame('Juan Pérez', $state['client']);
    }

    public function test_complete_reports_success_at_hundred_percent(): void
    {
        QuotaProgress::complete(1, 4, 4);

        $state = QuotaProgress::get(1);

        $this->assertSame(QuotaProgress::STATUS_SUCCESS, $state['status']);
        $this->assertSame(100, $state['percentage']);
        $this->assertNull($state['client']);
    }

    public function test_fail_sets_message_but_never_overwrites_success(): void
    {
        QuotaProgress::fail(1, 'SQLSTATE error');

        $failed = QuotaProgress::get(1);

        $this->assertSame(QuotaProgress::STATUS_FAILED, $failed['status']);
        $this->assertSame('SQLSTATE error', $failed['message']);

        QuotaProgress::complete(1, 2, 2);
        QuotaProgress::fail(1, 'late notification error');

        $this->assertSame(QuotaProgress::STATUS_SUCCESS, QuotaProgress::get(1)['status']);
    }
}
