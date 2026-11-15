<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessMercadoPagoWebhook;
use App\Services\MercadoPago\MercadoPagoGateway;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MercadoPagoWebhookController
{
    public function handle(Request $request, MercadoPagoGateway $gateway): JsonResponse
    {
        if (! $gateway->validateWebhookSignature($request)) {
            return response()->json(['error' => 'invalid signature'], 401);
        }

        $dataId = $request->input('data.id');
        $topic = $request->input('type', 'unknown');
        $resourceId = (string) $dataId;

        $exists = DB::table('webhook_eventos')
            ->where([
                'proveedor' => 'mercadopago',
                'topic' => $topic,
                'resource_id' => $resourceId,
            ])
            ->exists();

        if ($exists) {
            return response()->json(['received' => true], 200);
        }

        DB::table('webhook_eventos')->insert([
            'proveedor' => 'mercadopago',
            'topic' => $topic,
            'resource_id' => $resourceId,
            'payload' => json_encode($request->all()),
        ]);

        dispatch(new ProcessMercadoPagoWebhook((string) $dataId));

        return response()->json(['received' => true], 200);
    }
}
