<?php

namespace Tests\Unit;

use App\Services\Payments\MpPricingService;
use InvalidArgumentException;
use Tests\TestCase;

class MpPricingServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // The service reads config(), which is not booted in a pure unit test.
        config([
            'payments.mp_fee_percent' => 3.49,
            'payments.mp_fee_iva_percent' => 21.0,
        ]);
    }

    public function test_rate_includes_iva(): void
    {
        $service = new MpPricingService;

        $this->assertEqualsWithDelta(0.042229, $service->rate(), 0.000001);
    }

    public function test_gross_price_leaves_the_base_price_as_net(): void
    {
        $service = new MpPricingService;
        $base = 24250.0;

        $gross = $service->grossFor($base);
        $commission = $service->commissionFor($gross);

        $this->assertEqualsWithDelta($base, $gross - $commission, 0.02);
    }

    public function test_surcharge_is_the_difference_between_gross_and_base(): void
    {
        $service = new MpPricingService;
        $base = 24250.0;

        $this->assertEqualsWithDelta(
            $service->grossFor($base) - $base,
            $service->surchargeFor($base),
            0.01
        );
    }

    public function test_zero_base_returns_zero(): void
    {
        $service = new MpPricingService;

        $this->assertSame(0.0, $service->grossFor(0));
        $this->assertSame(0.0, $service->commissionFor(0));
    }

    public function test_rejects_an_impossible_rate(): void
    {
        config(['payments.mp_fee_percent' => 120]);

        $this->expectException(InvalidArgumentException::class);

        (new MpPricingService)->rate();
    }
}
