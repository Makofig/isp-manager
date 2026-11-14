<?php

namespace Tests\Feature;

use App\Models\Access_Point;
use App\Models\Client;
use App\Models\Contracts;
use App\Models\Payments;
use App\Models\Quota;
use App\Services\Payments\MpPricingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PublicPaymentTest extends TestCase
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
            'app.url' => 'https://isp.test',
        ]);
    }

    public function test_shows_the_payment_details_without_login(): void
    {
        $payment = $this->makePayment();

        $response = $this->get(route('pay.show', $payment->token));

        $response->assertOk();
        $response->assertSee('11/2026');
        $response->assertSee('Plan Hogar');
        $response->assertSee('$' . number_format((float) $payment->monto_mp, 2, ',', '.'));
        $response->assertSee('Pagar con Mercado Pago');
    }

    public function test_an_unknown_token_returns_not_found(): void
    {
        $this->get('/p/token-inexistente')->assertNotFound();
    }

    public function test_checkout_redirects_to_the_preference_url_and_stores_it(): void
    {
        $payment = $this->makePayment();

        Http::fake([
            self::API . '/checkout/preferences' => Http::response([
                'id' => 'PREF-777',
                'init_point' => 'https://www.mercadopago.com.ar/checkout/v1/redirect?pref_id=PREF-777',
            ], 201),
        ]);

        $this->post(route('pay.checkout', $payment->token))
            ->assertRedirect('https://www.mercadopago.com.ar/checkout/v1/redirect?pref_id=PREF-777');

        $this->assertSame('PREF-777', $payment->fresh()->mp_preference_id);
    }

    public function test_an_already_paid_payment_never_calls_mercado_pago(): void
    {
        $payment = $this->makePayment([
            'estado' => 1,
            'estado_cobro' => 'pagado',
            'abonado' => 10000,
        ]);

        $this->post(route('pay.checkout', $payment->token))
            ->assertRedirect(route('pay.thanks', $payment->token));

        Http::assertNothingSent();
    }

    public function test_a_gateway_failure_shows_a_friendly_error(): void
    {
        $payment = $this->makePayment();

        Http::fake([
            self::API . '/checkout/preferences' => Http::response(['message' => 'boom'], 500),
        ]);

        $this->from(route('pay.show', $payment->token))
            ->post(route('pay.checkout', $payment->token))
            ->assertRedirect(route('pay.show', $payment->token))
            ->assertSessionHas('error');

        $this->assertNull($payment->fresh()->mp_preference_id);
    }

    public function test_the_thanks_page_renders_the_pending_state(): void
    {
        $payment = $this->makePayment();

        $this->get(route('pay.thanks', $payment->token))
            ->assertOk()
            ->assertSee('Estamos confirmando tu pago');
    }

    private function makePayment(array $overrides = []): Payments
    {
        $plan = Contracts::create(['nombre' => 'Plan Hogar', 'megabytes' => 100, 'costo' => 10000]);
        $ap = Access_Point::create([
            'ssid' => 'AP Public', 'frecuencia' => '5GHz', 'ip_ap' => '192.168.1.60', 'localidad' => 'Sucursal',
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
            'fecha_vencimiento' => '2026-11-10',
            'token' => 'token-publico-abcdefghijklmnop',
        ], $overrides));
    }
}
