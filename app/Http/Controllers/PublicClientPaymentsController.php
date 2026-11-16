<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Payments;
use App\Services\MercadoPago\MercadoPagoException;
use App\Services\MercadoPago\MercadoPagoGateway;
use App\Services\Payments\MpPricingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

/**
 * Customer-facing "my payments" page. Public by design: the opaque client
 * token is the only credential, and it only grants access to that client's
 * own payments.
 */
class PublicClientPaymentsController extends Controller
{
    public function show(string $clientToken): View
    {
        $client = Client::where('mp_client_token', $clientToken)->firstOrFail();

        $payments = $this->enrichPayments(
            Payments::where('id_cliente', $client->id)
                ->with('cuota')
                ->orderByDesc('fecha_vencimiento')
                ->get(),
        );

        return view('payments.client-payments', [
            'client' => $client,
            'payments' => $payments,
        ]);
    }

    public function pay(Request $request, string $clientToken, int $paymentId, MercadoPagoGateway $gateway): RedirectResponse
    {
        $client = Client::where('mp_client_token', $clientToken)->firstOrFail();

        $payment = Payments::where('id', $paymentId)
            ->where('id_cliente', $client->id)
            ->firstOrFail();

        if ($payment->estaPagado()) {
            return redirect()->route('client.payments', $clientToken);
        }

        try {
            $preference = $gateway->createPreference($payment);
        } catch (MercadoPagoException $e) {
            Log::warning('Mercado Pago preference could not be created', [
                'pago_id' => $payment->id,
                'error' => $e->getMessage(),
            ]);

            return redirect()->route('client.payments', $clientToken)
                ->with('error', 'No pudimos iniciar el pago en Mercado Pago. Intentá de nuevo en unos minutos.');
        }

        $payment->forceFill(['mp_preference_id' => $preference->id])->save();

        return redirect()->away($preference->checkoutUrl());
    }

    /**
     * Enrich payment models with computed amount and period strings.
     */
    private function enrichPayments(Collection $payments): Collection
    {
        $pricing = app(MpPricingService::class);

        return $payments->map(function ($payment) use ($pricing) {
            $saldo = $payment->saldoPendiente();

            return [
                'id' => $payment->id,
                'period' => $payment->cuota
                    ? sprintf('%02d/%d', $payment->cuota->numero, $payment->cuota->year)
                    : null,
                'due_date' => $payment->fecha_vencimiento,
                'amount' => (float) $payment->abonado === 0.0 && $payment->monto_mp !== null
                    ? (float) $payment->monto_mp
                    : $pricing->grossFor($saldo),
                'is_paid' => $payment->estaPagado(),
                'estado' => $payment->estado,
            ];
        });
    }
}
