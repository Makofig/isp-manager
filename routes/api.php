<?php

use App\Http\Controllers\MercadoPagoWebhookController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::post('/webhooks/mercadopago', [MercadoPagoWebhookController::class, 'handle'])
    ->middleware('throttle:120,1');

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');
