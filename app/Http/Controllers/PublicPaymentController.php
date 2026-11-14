<?php

namespace App\Http\Controllers;

use App\Models\Payments;
use App\Services\MercadoPago\MercadoPagoException;
use App\Services\MercadoPago\MercadoPagoGateway;
use App\Services\Payments\MpPricingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

/**
 * Customer-facing payment page. Public by design: the opaque token is the
 * only credential, and it only grants access to one payment.
 */
class PublicPaymentController extends Controller
{
    public function show(string $token): View
    {
        return view('payments.public', $this->viewData($this->findPayment($token)));
    }

    public function pay(Request $request, string $token, MercadoPagoGateway $gateway): RedirectResponse
    {
        $payment = $this->findPayment($token);

        if ($payment->estaPagado()) {
            return redirect()->route('pay.thanks', $token);
        }

        try {
            $preference = $gateway->createPreference($payment);
        } catch (MercadoPagoException $e) {
            // Safe to log: the exception message never carries the access token.
            Log::warning('Mercado Pago preference could not be created', [
                'pago_id' => $payment->id,
                'error' => $e->getMessage(),
            ]);

            return back()->with(
                'error',
                'No pudimos iniciar el pago en Mercado Pago. Intentá de nuevo en unos minutos.'
            );
        }

        $payment->forceFill(['mp_preference_id' => $preference->id])->save();

        return redirect()->away($preference->checkoutUrl());
    }

    public function thanks(string $token): View
    {
        return view('payments.thanks', $this->viewData($this->findPayment($token)));
    }

    private function findPayment(string $token): Payments
    {
        return Payments::with(['cuota', 'clients.contract'])
            ->where('token', $token)
            ->firstOrFail();
    }

    private function clientName(Payments $payment): string
    {
        $client = $payment->clients;

        if (! $client) {
            return '';
        }

        return trim(($client->nombre ?? '') . ' ' . ($client->apellido ?? ''));
    }

    private function planName(Payments $payment): ?string
    {
        return $payment->clients?->contract?->nombre;
    }

    /**
     * @return array<string, mixed>
     */
    private function viewData(Payments $payment): array
    {
        $pricing = app(MpPricingService::class);
        $saldo = $payment->saldoPendiente();

        $amount = (float) $payment->abonado === 0.0 && $payment->monto_mp !== null
            ? (float) $payment->monto_mp
            : $pricing->grossFor($saldo);

        return [
            'payment' => $payment,
            'clientName' => $this->clientName($payment),
            'planName' => $this->planName($payment),
            'period' => $payment->cuota
                ? sprintf('%02d/%d', $payment->cuota->numero, $payment->cuota->year)
                : null,
            'amount' => $amount,
            'dueDate' => $payment->fecha_vencimiento,
            'isPaid' => $payment->estaPagado(),
        ];
    }
}
