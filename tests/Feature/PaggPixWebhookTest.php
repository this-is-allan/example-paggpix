<?php

use App\Models\Payment;
use App\Models\PixTransaction;
use App\Services\PaggPixService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;

uses(RefreshDatabase::class);

beforeEach(function () {
    Config::set('services.paggpix.webhook_verify_token', 'test-secret-token');
    PaggPixService::resetWebhookVerifyToken();
});

it('returns challenge value on verification get request', function () {
    $this->getJson('/api/webhooks/paggpix?challenge=my-challenge-value')
        ->assertOk()
        ->assertContent('my-challenge-value')
        ->assertHeader('Content-Type', 'text/plain; charset=utf-8');
});

it('returns empty string when no challenge provided', function () {
    $this->getJson('/api/webhooks/paggpix')
        ->assertOk()
        ->assertContent('');
});

it('rejects webhook with invalid signature', function () {
    $this->postJson('/api/webhooks/paggpix', [
        'event' => 'PAYMENT',
        'data' => ['pix_id' => '123', 'status' => 'DONE'],
    ], [
        'X-PaggPix-Signature' => 'invalid-signature',
    ])->assertUnauthorized();
});

it('accepts webhook with valid signature', function () {
    $payload = json_encode(['event' => 'PAYMENT', 'data' => ['pix_id' => '123', 'status' => 'DONE']]);
    $signature = hash_hmac('sha256', $payload, 'test-secret-token');

    $this->postJson('/api/webhooks/paggpix', json_decode($payload, true), [
        'X-PaggPix-Signature' => $signature,
    ])->assertOk();
});

it('marks payment as paid on DONE status', function () {
    $payment = Payment::factory()->pending()->create();
    $pixTransaction = PixTransaction::factory()->create([
        'payment_id' => $payment->id,
        'pix_id' => 'pix-done-123',
    ]);

    $payload = json_encode([
        'event' => 'PAYMENT',
        'data' => ['pix_id' => 'pix-done-123', 'status' => 'DONE'],
    ]);
    $signature = hash_hmac('sha256', $payload, 'test-secret-token');

    $this->postJson('/api/webhooks/paggpix', json_decode($payload, true), [
        'X-PaggPix-Signature' => $signature,
    ])->assertOk();

    $payment->refresh();
    expect($payment->status)->toBe('paid');
});

it('marks payment as expired on EXPIRED status', function () {
    $payment = Payment::factory()->pending()->create();
    $pixTransaction = PixTransaction::factory()->create([
        'payment_id' => $payment->id,
        'pix_id' => 'pix-expired-123',
    ]);

    $payload = json_encode([
        'event' => 'PAYMENT',
        'data' => ['pix_id' => 'pix-expired-123', 'status' => 'EXPIRED'],
    ]);
    $signature = hash_hmac('sha256', $payload, 'test-secret-token');

    $this->postJson('/api/webhooks/paggpix', json_decode($payload, true), [
        'X-PaggPix-Signature' => $signature,
    ])->assertOk();

    $payment->refresh();
    expect($payment->status)->toBe('expired');
});

it('marks payment as failed on CANCELED status', function () {
    $payment = Payment::factory()->pending()->create();
    $pixTransaction = PixTransaction::factory()->create([
        'payment_id' => $payment->id,
        'pix_id' => 'pix-canceled-123',
    ]);

    $payload = json_encode([
        'event' => 'PAYMENT',
        'data' => ['pix_id' => 'pix-canceled-123', 'status' => 'CANCELED'],
    ]);
    $signature = hash_hmac('sha256', $payload, 'test-secret-token');

    $this->postJson('/api/webhooks/paggpix', json_decode($payload, true), [
        'X-PaggPix-Signature' => $signature,
    ])->assertOk();

    $payment->refresh();
    expect($payment->status)->toBe('failed');
});

it('does not update already paid payment on DONE', function () {
    $payment = Payment::factory()->paid()->create();
    $pixTransaction = PixTransaction::factory()->create([
        'payment_id' => $payment->id,
        'pix_id' => 'pix-already-paid-123',
    ]);

    $payload = json_encode([
        'event' => 'PAYMENT',
        'data' => ['pix_id' => 'pix-already-paid-123', 'status' => 'DONE'],
    ]);
    $signature = hash_hmac('sha256', $payload, 'test-secret-token');

    $this->postJson('/api/webhooks/paggpix', json_decode($payload, true), [
        'X-PaggPix-Signature' => $signature,
    ])->assertOk();

    $payment->refresh();
    expect($payment->status)->toBe('paid');
});

it('ignores webhook for unknown pix_id', function () {
    $payload = json_encode([
        'event' => 'PAYMENT',
        'data' => ['pix_id' => 'nonexistent-123', 'status' => 'DONE'],
    ]);
    $signature = hash_hmac('sha256', $payload, 'test-secret-token');

    $this->postJson('/api/webhooks/paggpix', json_decode($payload, true), [
        'X-PaggPix-Signature' => $signature,
    ])->assertOk();
});

it('logs unhandled event types', function () {
    $payload = json_encode([
        'event' => 'UNKNOWN_EVENT',
        'data' => [],
    ]);
    $signature = hash_hmac('sha256', $payload, 'test-secret-token');

    $this->postJson('/api/webhooks/paggpix', json_decode($payload, true), [
        'X-PaggPix-Signature' => $signature,
    ])->assertOk();
});
