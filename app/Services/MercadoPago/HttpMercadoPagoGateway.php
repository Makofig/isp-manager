<?php

namespace App\Services\MercadoPago;

use App\Models\Client;
use App\Models\Payments;
use App\Services\Payments\MpPricingService;
use App\Services\Payments\PaymentLinkService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/**
 * Mercado Pago over plain HTTP.
 *
 * Only three calls are ever needed (create preference, get payment, and later
 * preapproval), so the official SDK is deliberately not a dependency.
 */
class HttpMercadoPagoGateway implements MercadoPagoGateway
{
    public function __construct(
        private readonly MpPricingService $pricing,
        private readonly PaymentLinkService $links,
    ) {}

    public function createPreference(Payments $pago): PreferenceResult
    {
        $response = $this->request(
            'preference creation',
            fn () => Http::withToken($this->accessToken())
                ->acceptJson()
                ->timeout(15)
                ->post($this->baseUrl() . '/checkout/preferences', $this->preferencePayload($pago))
        );

        if ($response->failed()) {
            throw MercadoPagoException::fromResponse(
                'preference creation',
                $response->status(),
                $response->body()
            );
        }

        $result = PreferenceResult::fromArray($response->json() ?? []);

        if (! $result->hasUrl()) {
            throw new MercadoPagoException(
                'Mercado Pago preference response did not include a checkout URL.'
            );
        }

        return $result;
    }

    public function getPayment(string $paymentId): PaymentResult
    {
        $response = $this->request(
            'payment lookup',
            fn () => Http::withToken($this->accessToken())
                ->acceptJson()
                ->timeout(15)
                ->get($this->baseUrl() . '/v1/payments/' . rawurlencode($paymentId))
        );

        if ($response->failed()) {
            throw MercadoPagoException::fromResponse('payment lookup', $response->status(), $response->body());
        }

        return PaymentResult::fromArray($response->json() ?? []);
    }

    public function validateWebhookSignature(Request $request): bool
    {
        $signatureHeader = $request->header('x-signature');
        $requestId = $request->header('x-request-id');

        if ($signatureHeader === null || $requestId === null) {
            return false;
        }

        $parts = $this->parseSignatureHeader($signatureHeader);

        if (! isset($parts['ts']) || ! isset($parts['v1'])) {
            return false;
        }

        $dataId = $request->input('data.id');

        if ($dataId === null) {
            return false;
        }

        $manifest = "id:{$dataId};request-id:{$requestId};ts:{$parts['ts']};";

        $expected = hash_hmac(
            'sha256',
            $manifest,
            config('services.mercadopago.webhook_secret'),
        );

        return hash_equals($expected, $parts['v1']);
    }

    public function createPreapproval(Client $client, float $amount, string $description): string
    {
        $response = $this->request(
            'preapproval creation',
            fn () => Http::withToken($this->accessToken())
                ->acceptJson()
                ->timeout(15)
                ->post($this->baseUrl() . '/v1/subscription', $this->preapprovalPayload($client, $amount, $description))
        );

        if ($response->failed()) {
            throw MercadoPagoException::fromResponse(
                'preapproval creation',
                $response->status(),
                $response->body()
            );
        }

        $data = $response->json() ?? [];

        return $data['id'] ?? '';
    }

    /**
     * Amount the customer must pay so the ISP nets the pending balance.
     */
    public function amountFor(Payments $pago): float
    {
        $saldo = $pago->saldoPendiente();

        // A stored gross price is only reusable while the debt is untouched.
        if ((float) $pago->abonado === 0.0 && $pago->monto_mp !== null) {
            return (float) $pago->monto_mp;
        }

        return $this->pricing->grossFor($saldo);
    }

    /**
     * @return array<string, mixed>
     */
    private function preferencePayload(Payments $pago): array
    {
        $payload = [
            'items' => [[
                'id' => (string) $pago->id,
                'title' => $this->itemTitle($pago),
                'quantity' => 1,
                'currency_id' => $this->currency(),
                'unit_price' => $this->amountFor($pago),
            ]],
            'external_reference' => "pago:{$pago->id}",
            'back_urls' => [
                'success' => $this->links->thanksUrl($pago),
                'failure' => $this->links->publicUrl($pago),
                'pending' => $this->links->publicUrl($pago),
            ],
            'metadata' => [
                'pago_id' => $pago->id,
                'cliente_id' => $pago->id_cliente,
            ],
        ];

        if ($this->notificationUrl()) {
            $payload['notification_url'] = $this->notificationUrl();
        }

        // Mercado Pago only auto-returns to an HTTPS back_url.
        if (str_starts_with((string) config('app.url'), 'https://')) {
            $payload['auto_return'] = 'approved';
        }

        return $payload;
    }

    private function itemTitle(Payments $pago): string
    {
        $cuota = $pago->cuota;

        if ($cuota) {
            return "Cuota {$cuota->numero}/{$cuota->year}";
        }

        return "Pago #{$pago->id}";
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function request(string $operation, callable $callback): mixed
    {
        try {
            return $callback();
        } catch (ConnectionException $e) {
            throw MercadoPagoException::unreachable($operation, $e);
        }
    }

    private function accessToken(): string
    {
        $token = (string) config('services.mercadopago.access_token');

        if ($token === '') {
            throw new MercadoPagoException(
                'Mercado Pago access token is not configured (MP_ACCESS_TOKEN).'
            );
        }

        return $token;
    }

    private function baseUrl(): string
    {
        return rtrim((string) config('services.mercadopago.api_base', 'https://api.mercadopago.com'), '/');
    }

    private function currency(): string
    {
        return (string) config('services.mercadopago.currency', 'ARS');
    }

    private function notificationUrl(): ?string
    {
        $url = (string) config('services.mercadopago.webhook_url', '');

        return $url === '' ? null : $url;
    }

    /**
     * Parse the x-signature header into key-value pairs.
     *
     * @return array<string, string>
     */
    private function parseSignatureHeader(string $header): array
    {
        $result = [];

        foreach (explode(',', $header) as $pair) {
            $pair = trim($pair);

            if (str_contains($pair, '=')) {
                [$key, $value] = explode('=', $pair, 2);
                $result[trim($key)] = trim($value);
            }
        }

        return $result;
    }

    /**
     * @return array<string, mixed>
     */
    private function preapprovalPayload(Client $client, float $amount, string $description): array
    {
        return [
            'external_reference' => "cliente:{$client->id}",
            'reason' => $description,
            'back_url' => route('dashboard'),
            'transaction_amount' => $amount,
            'repetition_frequency' => 1,
            'repetition_frequency_type' => 'months',
            'billing_method' => 'credit_card',
        ];
    }
}
