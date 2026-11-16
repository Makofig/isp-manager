<?php

namespace App\Jobs;

use App\Models\Payments;
use App\Services\MercadoPago\MercadoPagoException;
use App\Services\MercadoPago\MercadoPagoGateway;
use App\Services\Payments\PaymentApplicationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class SyncSinglePaymentJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, SerializesModels;

    public function __construct(
        public int $paymentId,
    ) {}

    public function handle(MercadoPagoGateway $gateway, PaymentApplicationService $service): void
    {
        $pago = Payments::find($this->paymentId);

        if (! $pago) {
            Log::warning('Sync single payment — payment not found', [
                'payment_id' => $this->paymentId,
            ]);

            return;
        }

        if (! $pago->mp_payment_id) {
            Log::info('Sync single payment — no MP payment ID, skipping', [
                'payment_id' => $this->paymentId,
            ]);

            return;
        }

        try {
            $result = $gateway->getPayment($pago->mp_payment_id);
        } catch (MercadoPagoException $e) {
            Log::error('Sync single payment — gateway error', [
                'payment_id' => $this->paymentId,
                'mp_payment_id' => $pago->mp_payment_id,
                'error' => $e->getMessage(),
            ]);

            return;
        }

        match ($result->status) {
            'approved' => $service->applyApprovedPayment($pago, $result),
            'rejected' => $service->applyRejectedPayment($pago, $result),
            'refunded', 'charged_back' => $service->applyRefund($pago, $result),
            default => Log::info('Sync single payment — status requires no action', [
                'payment_id' => $this->paymentId,
                'status' => $result->status,
            ]),
        };

        Log::info('Sync single payment completed', [
            'payment_id' => $this->paymentId,
            'mp_payment_id' => $pago->mp_payment_id,
            'status' => $result->status,
        ]);
    }
}
