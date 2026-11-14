<?php

namespace Tests\Unit;

use App\Models\Access_Point;
use App\Models\Client;
use App\Models\Contracts;
use App\Models\Payments;
use App\Models\Quota;
use App\Services\MercadoPago\HttpMercadoPagoGateway;
use App\Services\MercadoPago\MercadoPagoException;
use App\Services\Payments\MpPricingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MercadoPagoGatewayTest extends TestCase
{
    use RefreshDatabase;

    private const API = 'https://api.mercadopago.test';

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();

        config([
            'services.mercadopago.access_token' => 'TEST-TOKEN',
            'services.mercadopago.api_base' => self::API,
            'services.mercadopago.currency' => 'ARS',
            'services.mercadopago.sandbox' => false,
            'services.mercadopago.webhook_url' => 'https://isp.test/webhooks/mercadopago',
            'app.url' => 'https://isp.test',
        ]);
    }

    public function test_creates_a_preference_with_the_gross_amount(): void
    {
        $payment = $this->makePayment();

        Http::fake([
            self::API . '/checkout/preferences' => Http::response([
                'id' => 'PREF-123',
                'init_point' => 'https://www.mercadopago.com.ar/checkout/v1/redirect?pref_id=PREF-123',
                'sandbox_init_point' => 'https://sandbox.mercadopago.com.ar/checkout/v1/redirect?pref_id=PREF-123',
            ], 201),
        ]);

        $result = app(HttpMercadoPagoGateway::class)->createPreference($payment);

        $this->assertSame('PREF-123', $result->id);
        $this->assertStringContainsString('pref_id=PREF-123', $result->checkoutUrl());

        Http::assertSent(function (Request $request) use ($payment) {
            return $request->url() === self::API . '/checkout/preferences'
                && $request->hasHeader('Authorization', 'Bearer TEST-TOKEN')
                && $request['external_reference'] === "pago:{$payment->id}"
                && $request['metadata'] === ['pago_id' => $payment->id, 'cliente_id' => $payment->id_cliente]
                && $request['items'][0]['currency_id'] === 'ARS'
                && $request['items'][0]['quantity'] === 1
                && $request['items'][0]['unit_price'] === (float) $payment->monto_mp
                && $request['notification_url'] === 'https://isp.test/webhooks/mercadopago'
                && $request['auto_return'] === 'approved'
                && $request['back_urls']['success'] === route('pay.thanks', $payment->token);
        });
    }

    public function test_gross_amount_is_recalculated_for_a_partially_paid_debt(): void
    {
        $payment = $this->makePayment(['abonado' => 4000]);

        Http::fake([
            self::API . '/checkout/preferences' => Http::response([
                'id' => 'PREF-PARTIAL',
                'init_point' => 'https://www.mercadopago.com.ar/checkout/v1/redirect?pref_id=PREF-PARTIAL',
            ], 201),
        ]);

        app(HttpMercadoPagoGateway::class)->createPreference($payment);

        $expected = app(MpPricingService::class)->grossFor((float) $payment->costo - 4000);

        Http::assertSent(fn (Request $request) => $request['items'][0]['unit_price'] === $expected);
    }

    public function test_omits_auto_return_when_the_app_url_is_not_https(): void
    {
        config(['app.url' => 'http://localhost:5005']);

        $payment = $this->makePayment();

        Http::fake([
            self::API . '/checkout/preferences' => Http::response([
                'id' => 'PREF-HTTP',
                'init_point' => 'https://www.mercadopago.com.ar/checkout/v1/redirect?pref_id=PREF-HTTP',
            ], 201),
        ]);

        app(HttpMercadoPagoGateway::class)->createPreference($payment);

        Http::assertSent(fn (Request $request) => ! isset($request['auto_return']));
    }

    public function test_sandbox_mode_returns_the_sandbox_url(): void
    {
        config(['services.mercadopago.sandbox' => true]);

        $payment = $this->makePayment();

        Http::fake([
            self::API . '/checkout/preferences' => Http::response([
                'id' => 'PREF-SANDBOX',
                'init_point' => 'https://www.mercadopago.com.ar/checkout/v1/redirect?pref_id=PREF-SANDBOX',
                'sandbox_init_point' => 'https://sandbox.mercadopago.com.ar/checkout/v1/redirect?pref_id=PREF-SANDBOX',
            ], 201),
        ]);

        $result = app(HttpMercadoPagoGateway::class)->createPreference($payment);

        $this->assertStringContainsString('sandbox.mercadopago.com.ar', $result->checkoutUrl());
    }

    public function test_fails_without_a_configured_access_token(): void
    {
        config(['services.mercadopago.access_token' => null]);

        $this->expectException(MercadoPagoException::class);
        $this->expectExceptionMessage('access token is not configured');

        app(HttpMercadoPagoGateway::class)->createPreference($this->makePayment());
    }

    public function test_reports_an_api_error_without_leaking_the_token(): void
    {
        Http::fake([
            self::API . '/checkout/preferences' => Http::response(['message' => 'invalid_token'], 401),
        ]);

        try {
            app(HttpMercadoPagoGateway::class)->createPreference($this->makePayment());
            $this->fail('Expected MercadoPagoException was not thrown.');
        } catch (MercadoPagoException $e) {
            $this->assertStringContainsString('HTTP 401', $e->getMessage());
            $this->assertStringNotContainsString('TEST-TOKEN', $e->getMessage());
        }
    }

    public function test_maps_a_payment_lookup(): void
    {
        Http::fake([
            self::API . '/v1/payments/998877' => Http::response([
                'id' => 998877,
                'status' => 'approved',
                'status_detail' => 'accredited',
                'external_reference' => 'pago:42',
                'transaction_amount' => 12500.5,
                'currency_id' => 'ARS',
                'payment_method_id' => 'visa',
                'payment_type_id' => 'credit_card',
                'date_approved' => '2026-11-14T10:00:00.000-03:00',
                'date_created' => '2026-11-14T09:59:00.000-03:00',
            ], 200),
        ]);

        $result = app(HttpMercadoPagoGateway::class)->getPayment('998877');

        $this->assertSame('998877', $result->id);
        $this->assertTrue($result->isApproved());
        $this->assertSame('pago:42', $result->externalReference);
        $this->assertSame(12500.5, $result->amount);
        $this->assertSame('ARS', $result->currency);
        $this->assertSame('2026-11-14', $result->dateApproved?->toDateString());
    }

    private function makePayment(array $overrides = []): Payments
    {
        $plan = Contracts::create(['nombre' => 'Plan Test', 'megabytes' => 100, 'costo' => 10000]);
        $ap = Access_Point::create([
            'ssid' => 'AP Test', 'frecuencia' => '5GHz', 'ip_ap' => '192.168.1.50', 'localidad' => 'Sucursal',
        ]);
        $client = Client::create([
            'id_plan' => $plan->id,
            'id_point' => $ap->id,
            'nombre' => 'Ana',
            'apellido' => 'Test',
            'email' => 'ana@example.com',
            'telefono' => '1155550000',
        ]);
        $quota = Quota::create(['numero' => 11, 'year' => 2026]);

        return Payments::create(array_merge([
            'id_cliente' => $client->id,
            'id_cuota' => $quota->id,
            'costo' => 10000,
            'abonado' => 0,
            'monto_mp' => app(MpPricingService::class)->grossFor(10000),
            'estado' => 0,
            'estado_cobro' => 'pendiente',
            'token' => 'token-de-prueba-1234567890',
        ], $overrides));
    }
}
