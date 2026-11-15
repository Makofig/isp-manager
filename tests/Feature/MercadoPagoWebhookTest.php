<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class MercadoPagoWebhookTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();

        config([
            'services.mercadopago.access_token' => 'TEST-TOKEN',
            'services.mercadopago.webhook_secret' => 'test-secret-key-12345',
            'services.mercadopago.api_base' => 'https://api.mercadopago.test',
            'services.mercadopago.currency' => 'ARS',
        ]);
    }

    public function test_rejects_request_without_signature_header(): void
    {
        Queue::fake();

        $response = $this->postJson('/api/webhooks/mercadopago', [
            'data' => ['id' => '12345'],
            'type' => 'payment',
        ]);

        $response->assertStatus(401);
    }

    public function test_rejects_request_without_data_id(): void
    {
        Queue::fake();

        $response = $this->withHeaders([
            'x-signature' => 'ts=1704908010,v1=abcdef123456',
            'x-request-id' => 'test-request-id',
        ])->postJson('/api/webhooks/mercadopago', [
            'type' => 'payment',
        ]);

        $response->assertStatus(401);
    }

    public function test_rejects_request_with_invalid_signature(): void
    {
        Queue::fake();

        $response = $this->withHeaders([
            'x-signature' => 'ts=1704908010,v1=invalid-signature-hash',
            'x-request-id' => 'test-request-id',
        ])->postJson('/api/webhooks/mercadopago', [
            'data' => ['id' => '12345'],
            'type' => 'payment',
        ]);

        $response->assertStatus(401);
    }

    public function test_accepts_valid_signature_and_records_event(): void
    {
        Queue::fake();

        $signature = $this->buildSignature('12345', 'test-request-id', '1704908010');

        $response = $this->withHeaders([
            'x-signature' => "ts=1704908010,v1={$signature}",
            'x-request-id' => 'test-request-id',
        ])->postJson('/api/webhooks/mercadopago', [
            'data' => ['id' => '12345'],
            'type' => 'payment',
        ]);

        $response->assertStatus(200);
        $response->assertJson(['received' => true]);

        // Webhook event was recorded
        $this->assertDatabaseHas('webhook_eventos', [
            'proveedor' => 'mercadopago',
            'topic' => 'payment',
            'resource_id' => '12345',
        ]);
    }

    public function test_deduplicates_webhook_events(): void
    {
        Queue::fake();

        $signature = $this->buildSignature('12345', 'test-request-id', '1704908010');

        // First request
        $this->withHeaders([
            'x-signature' => "ts=1704908010,v1={$signature}",
            'x-request-id' => 'test-request-id',
        ])->postJson('/api/webhooks/mercadopago', [
            'data' => ['id' => '12345'],
            'type' => 'payment',
        ])->assertStatus(200);

        // Second identical request
        $this->withHeaders([
            'x-signature' => "ts=1704908010,v1={$signature}",
            'x-request-id' => 'test-request-id',
        ])->postJson('/api/webhooks/mercadopago', [
            'data' => ['id' => '12345'],
            'type' => 'payment',
        ])->assertStatus(200);

        // Only one event recorded
        $this->assertDatabaseCount('webhook_eventos', 1);
    }

    private function buildSignature(string $dataId, string $requestId, string $timestamp): string
    {
        $manifest = "id:{$dataId};request-id:{$requestId};ts:{$timestamp};";
        $secret = config('services.mercadopago.webhook_secret');

        return hash_hmac('sha256', $manifest, $secret);
    }
}
