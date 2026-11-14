<?php

namespace App\Services\Payments;

use App\Models\Payments;
use Illuminate\Support\Str;

/**
 * Public, non-guessable link for a single payment.
 *
 * The token hides sequential ids so a customer can only ever see their own
 * debt, without an account or a login.
 */
class PaymentLinkService
{
    public const TOKEN_LENGTH = 48;

    public function newToken(): string
    {
        return Str::random(self::TOKEN_LENGTH);
    }

    /**
     * Return the payment token, generating and persisting one when missing.
     */
    public function tokenFor(Payments $pago): string
    {
        if (! is_string($pago->token) || $pago->token === '') {
            $pago->forceFill(['token' => $this->newToken()])->save();
        }

        return (string) $pago->token;
    }

    public function publicUrl(Payments $pago): string
    {
        return route('pay.show', $this->tokenFor($pago));
    }

    public function thanksUrl(Payments $pago): string
    {
        return route('pay.thanks', $this->tokenFor($pago));
    }
}
