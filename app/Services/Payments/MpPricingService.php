<?php

namespace App\Services\Payments;

use InvalidArgumentException;

/**
 * Prices for the Mercado Pago channel.
 *
 * Mercado Pago charges its commission over the gross amount the customer pays,
 * so the gross price is derived from the base price by division:
 *
 *   rate  = fee% * (1 + iva%)
 *   gross = base / (1 - rate)
 *
 * Adding the fee on top of the base would always lose money per transaction.
 */
class MpPricingService
{
    /**
     * Effective commission rate as a fraction (e.g. 0.042229 for 3.49% + 21% IVA).
     */
    public function rate(): float
    {
        $fee = (float) config('payments.mp_fee_percent', 3.49) / 100;
        $iva = (float) config('payments.mp_fee_iva_percent', 21.0) / 100;

        $rate = $fee * (1 + $iva);

        if ($rate < 0 || $rate >= 1) {
            throw new InvalidArgumentException("Invalid Mercado Pago fee rate: {$rate}.");
        }

        return $rate;
    }

    /**
     * Gross amount the customer must pay so the net amount equals the base price.
     */
    public function grossFor(float $base): float
    {
        if ($base <= 0) {
            return 0.0;
        }

        return round($base / (1 - $this->rate()), 2);
    }

    /**
     * Surcharge charged on top of the base price.
     */
    public function surchargeFor(float $base): float
    {
        return round($this->grossFor($base) - $base, 2);
    }

    /**
     * Commission Mercado Pago keeps from a gross amount.
     */
    public function commissionFor(float $gross): float
    {
        if ($gross <= 0) {
            return 0.0;
        }

        return round($gross * $this->rate(), 2);
    }
}
