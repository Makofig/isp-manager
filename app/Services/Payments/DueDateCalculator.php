<?php

namespace App\Services\Payments;

use App\Models\Quota;
use Carbon\CarbonImmutable;

/**
 * Calculates the due date of a monthly quota.
 */
class DueDateCalculator
{
    /**
     * Due date for the given year and month, clamped to the last day of the month.
     */
    public function forMonth(int $year, int $month): CarbonImmutable
    {
        $first = CarbonImmutable::create($year, $month, 1)->startOfDay();
        $day = min(max((int) config('payments.due_day', 10), 1), $first->daysInMonth);

        return $first->setDay($day);
    }

    public function forQuota(Quota $quota): CarbonImmutable
    {
        return $this->forMonth((int) $quota->year, (int) $quota->numero);
    }
}
