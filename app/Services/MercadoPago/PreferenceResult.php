<?php

namespace App\Services\MercadoPago;

/**
 * Immutable result of creating a Checkout Pro preference.
 */
final readonly class PreferenceResult
{
    /**
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public string $id,
        public string $initPoint,
        public ?string $sandboxInitPoint = null,
        public array $raw = [],
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function fromArray(array $payload): self
    {
        return new self(
            id: (string) ($payload['id'] ?? ''),
            initPoint: (string) ($payload['init_point'] ?? $payload['sandbox_init_point'] ?? ''),
            sandboxInitPoint: isset($payload['sandbox_init_point']) ? (string) $payload['sandbox_init_point'] : null,
            raw: $payload,
        );
    }

    /**
     * Best URL to send the customer to, honouring sandbox mode.
     */
    public function checkoutUrl(): string
    {
        $sandbox = (bool) config('services.mercadopago.sandbox', true);

        if ($sandbox && $this->sandboxInitPoint) {
            return $this->sandboxInitPoint;
        }

        return $this->initPoint;
    }

    public function hasUrl(): bool
    {
        return $this->initPoint !== '' || (bool) $this->sandboxInitPoint;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'init_point' => $this->initPoint,
            'sandbox_init_point' => $this->sandboxInitPoint,
        ];
    }
}
