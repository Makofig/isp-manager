<?php

namespace App\Services\MercadoPago;

use App\Models\Client;
use App\Models\Payments;
use Illuminate\Http\Request;

/**
 * Payment gateway boundary.
 *
 * The domain only depends on this interface, so swapping Checkout Pro for
 * Bricks or Preapproval later never touches payment logic.
 */
interface MercadoPagoGateway
{
    /**
     * Create a Checkout Pro preference for the given pending payment.
     *
     * @throws MercadoPagoException
     */
    public function createPreference(Payments $pago): PreferenceResult;

    /**
     * Fetch a payment (the only trustworthy source of its real status).
     *
     * @throws MercadoPagoException
     */
    public function getPayment(string $paymentId): PaymentResult;

    /**
     * Validate the HMAC-SHA256 signature of an incoming webhook request.
     *
     * Returns false when headers are missing or the signature does not match.
     */
    public function validateWebhookSignature(Request $request): bool;

    /**
     * Create a preapproval subscription for automatic debit.
     *
     * @throws MercadoPagoException
     */
    public function createPreapproval(Client $client, float $amount, string $description): string;
}
