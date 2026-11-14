<?php

namespace App\Services\MercadoPago;

use Carbon\CarbonImmutable;

/**
 * Immutable snapshot of a Mercado Pago payment.
 *
 * The webhook body only points at a payment id; the real state always comes
 * from the API response represented here.
 */
final readonly class PaymentResult
{
    /**
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public string $id,
        public string $status,
        public ?string $statusDetail = null,
        public ?string $externalReference = null,
        public float $amount = 0.0,
        public string $currency = 'ARS',
        public ?string $paymentMethod = null,
        public ?string $paymentType = null,
        public ?CarbonImmutable $dateApproved = null,
        public ?CarbonImmutable $dateCreated = null,
        public array $raw = [],
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function fromArray(array $payload): self
    {
        return new self(
            id: (string) ($payload['id'] ?? ''),
            status: (string) ($payload['status'] ?? 'unknown'),
            statusDetail: isset($payload['status_detail']) ? (string) $payload['status_detail'] : null,
            externalReference: isset($payload['external_reference']) ? (string) $payload['external_reference'] : null,
            amount: (float) ($payload['transaction_amount'] ?? 0),
            currency: (string) ($payload['currency_id'] ?? 'ARS'),
            paymentMethod: isset($payload['payment_method_id']) ? (string) $payload['payment_method_id'] : null,
            paymentType: isset($payload['payment_type_id']) ? (string) $payload['payment_type_id'] : null,
            dateApproved: self::parseDate($payload['date_approved'] ?? null),
            dateCreated: self::parseDate($payload['date_created'] ?? null),
            raw: $payload,
        );
    }

    public function isApproved(): bool
    {
        return $this->status === 'approved';
    }

    private static function parseDate(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        return CarbonImmutable::parse($value);
    }
}
