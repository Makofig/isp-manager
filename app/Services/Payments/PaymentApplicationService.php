<?php

namespace App\Services\Payments;

use App\Models\PaymentAttempt;
use App\Models\Payments;
use App\Services\MercadoPago\PaymentResult;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PaymentApplicationService
{
    public function applyApprovedPayment(Payments $pago, PaymentResult $result): void
    {
        DB::transaction(function () use ($pago, $result) {
            $locked = Payments::whereKey($pago->id)->lockForUpdate()->first();

            if (! $locked) {
                Log::error('Payment not found for approval', ['pago_id' => $pago->id]);

                return;
            }

            // Idempotency guard: already paid — do nothing.
            if ($locked->estado_cobro === 'pagado') {
                Log::info('Payment already marked as paid, skipping', [
                    'pago_id' => $locked->id,
                    'mp_payment_id' => $result->id,
                ]);

                return;
            }

            // Update the payment record.
            $locked->update([
                'abonado' => $result->amount,
                'mp_payment_id' => $result->id,
                'estado_cobro' => 'pagado',
                'canal_cobro' => 'mercadopago',
                'estado' => 1,
                'fecha_pago' => $result->dateApproved,
                'pagado_en' => now(),
            ]);

            // Register the attempt.
            PaymentAttempt::create([
                'id_pago' => $locked->id,
                'mp_payment_id' => $result->id,
                'mp_status' => $result->status,
                'mp_status_detail' => $result->statusDetail,
                'mp_payment_method' => $result->paymentMethod,
                'mp_payment_type' => $result->paymentType,
                'monto' => $result->amount,
                'moneda' => $result->currency,
                'mp_created_at' => $result->dateCreated,
                'payload' => $result->raw,
            ]);

            Log::info('Payment approved and credited', [
                'pago_id' => $locked->id,
                'mp_payment_id' => $result->id,
                'amount' => $result->amount,
            ]);
        });
    }

    public function applyRejectedPayment(Payments $pago, PaymentResult $result): void
    {
        // Register the attempt.
        PaymentAttempt::create([
            'id_pago' => $pago->id,
            'mp_payment_id' => $result->id,
            'mp_status' => $result->status,
            'mp_status_detail' => $result->statusDetail,
            'mp_payment_method' => $result->paymentMethod,
            'mp_payment_type' => $result->paymentType,
            'monto' => $result->amount,
            'moneda' => $result->currency,
            'mp_created_at' => $result->dateCreated,
            'payload' => $result->raw,
        ]);

        // Mark the payment as rejected.
        $pago->update(['estado_cobro' => 'rechazado']);

        Log::warning('Payment rejected by Mercado Pago', [
            'pago_id' => $pago->id,
            'mp_payment_id' => $result->id,
            'status_detail' => $result->statusDetail,
        ]);
    }

    public function applyRefund(Payments $pago, PaymentResult $result): void
    {
        // Register the attempt.
        PaymentAttempt::create([
            'id_pago' => $pago->id,
            'mp_payment_id' => $result->id,
            'mp_status' => $result->status,
            'mp_status_detail' => $result->statusDetail,
            'mp_payment_method' => $result->paymentMethod,
            'mp_payment_type' => $result->paymentType,
            'monto' => $result->amount,
            'moneda' => $result->currency,
            'mp_created_at' => $result->dateCreated,
            'payload' => $result->raw,
        ]);

        // Mark as refunded and reset payment state.
        $pago->update([
            'estado_cobro' => 'reembolsado',
            'estado' => 0,
            'abonado' => 0,
        ]);

        Log::warning('Payment refunded via Mercado Pago', [
            'pago_id' => $pago->id,
            'mp_payment_id' => $result->id,
        ]);
    }
}
