<?php

namespace Tests\Unit;

use App\Services\Payments\DueDateCalculator;
use Tests\TestCase;

class DueDateCalculatorTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['payments.due_day' => 10]);
    }

    public function test_uses_the_configured_due_day(): void
    {
        $date = (new DueDateCalculator)->forMonth(2026, 12);

        $this->assertSame('2026-12-10', $date->toDateString());
    }

    public function test_clamps_to_the_last_day_of_a_short_month(): void
    {
        config(['payments.due_day' => 31]);

        $this->assertSame('2026-02-28', (new DueDateCalculator)->forMonth(2026, 2)->toDateString());
        $this->assertSame('2028-02-29', (new DueDateCalculator)->forMonth(2028, 2)->toDateString());
        $this->assertSame('2026-04-30', (new DueDateCalculator)->forMonth(2026, 4)->toDateString());
    }

    public function test_rejects_a_day_below_one(): void
    {
        config(['payments.due_day' => 0]);

        $this->assertSame('2026-03-01', (new DueDateCalculator)->forMonth(2026, 3)->toDateString());
    }
}
