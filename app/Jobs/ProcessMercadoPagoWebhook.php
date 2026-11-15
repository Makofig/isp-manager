<?php

namespace App\Jobs;

use App\Models\Payments;
use App\Services\MercadoPago\MercadoPagoGateway;
use App\Services\Payments\PaymentApplicationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ProcessMercadoPagoWebhook implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, SerializesModels;

    public int $tries = 5;

    /** @var int[] */
    public array $backoff = [5, 15, 60, 180, 600];

    public function __construct(
        public string $mpPaymentId,
    ) {}

    public function handle(MercadoPagoGateway $gateway, PaymentApplicationService $service): void
    {
        // 1 — Fetch the payment from MP API (never trust the webhook body).
        $result = $gateway->getPayment($this->mpPaymentId);

        // 2 — Extract external_reference "pago:{pago_id}".
        $pagoId = $this->parsePagoId($result->externalReference ?? '');

        if ($pagoId === null) {
            Log::warning('Mercado Pago webhook — missing or unparseable external_reference', [
                'mp_payment_id' => $this->mpPaymentId,
                'external_reference' => $result->externalReference,
            ]);

            return;
        }

        // 3 — Look up the payment.
        $pago = Payments::find($pagoId);

        if (! $pago) {
            Log::warning('Mercado Pago webhook — payment not found', [
                'mp_payment_id' => $this->mpPaymentId,
                'pago_id' => $pagoId,
            ]);

            return;
        }

        // 4 — Validate currency.
        $expectedCurrency = config('services.mercadopago.currency', 'ARS');

        if ($result->currency !== $expectedCurrency) {
            Log::warning('Mercado Pago webhook — currency mismatch', [
                'mp_payment_id' => $this->mpPaymentId,
                'pago_id' => $pagoId,
                'expected' => $expectedCurrency,
                'received' => $result->currency,
            ]);

            $this->markRejected('Currency mismatch: expected ' . $expectedCurrency . ', got ' . $result->currency);

            return;
        }

        // 4 — Validate amount within tolerance.
        $tolerance = 0.01;
        $pending = $pago->saldoPendiente();

        if (abs($result->amount - $pending) > $tolerance) {
            Log::warning('Mercado Pago webhook — amount out of tolerance', [
                'mp_payment_id' => $this->mpPaymentId,
                'pago_id' => $pagoId,
                'expected' => $pending,
                'received' => $result->amount,
            ]);

            $this->markRejected('Amount mismatch: expected ' . $pending . ', got ' . $result->amount);

            return;
        }

        // 5 — Route to PaymentApplicationService based on status.
        match ($result->status) {
            'approved' => $service->applyApprovedPayment($pago, $result),
            'rejected' => $service->applyRejectedPayment($pago, $result),
            'refunded', 'charged_back' => $service->applyRefund($pago, $result),
            default => Log::info('Mercado Pago webhook — unhandled status', [
                'mp_payment_id' => $this->mpPaymentId,
                'pago_id' => $pagoId,
                'status' => $result->status,
            ]),
        };

        // 6 — Mark webhook_eventos as processed.
        DB::table('webhook_eventos')
            ->where('resource_id', $this->mpPaymentId)
            ->where('estado', '<>', 'procesado')
            ->update(['estado' => 'procesado']);

        Log::info('Mercado Pago webhook processed successfully', [
            'mp_payment_id' => $this->mpPaymentId,
            'pago_id' => $pagoId,
            'status' => $result->status,
        ]);
    }

    private function parsePagoId(string $externalReference): ?int
    {
        if (! str_starts_with($externalReference, 'pago:')) {
            return null;
        }

        $id = (int) substr($externalReference, 5);

        return $id > 0 ? $id : null;
    }

    private function markRejected(string $reason): void
    {
        DB::table('webhook_eventos')
            ->where('resource_id', $this->mpPaymentId)
            ->where('estado', '<>', 'procesado')
            ->update(['estado' => 'rechazado', 'error' => $reason]);
    }
}
