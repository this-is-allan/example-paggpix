<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Models\PixTransaction;
use App\Services\PaggPixService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class PaggPixWebhookController extends Controller
{
    public function verification(Request $request): \Symfony\Component\HttpFoundation\Response
    {
        $challenge = $request->query('challenge', '');

        Log::info('[PaggPixWebhook] Verification challenge received', [
            'challenge' => $challenge,
        ]);

        return response($challenge, 200)->header('Content-Type', 'text/plain');
    }

    public function handle(Request $request): JsonResponse
    {
        if (! $this->verifySignature($request)) {
            Log::warning('[PaggPixWebhook] Invalid signature', [
                'ip' => $request->ip(),
            ]);

            return response()->json(['error' => 'Invalid Signature'], 401);
        }

        $payload = $request->all();
        $eventType = $payload['event'] ?? null;

        Log::info('[PaggPixWebhook] Notification received', [
            'event' => $eventType,
        ]);

        try {
            if ($eventType === 'PAYMENT') {
                $this->handlePaymentEvent($payload['data'] ?? []);
            } else {
                Log::info('[PaggPixWebhook] Unhandled event type', ['event' => $eventType]);
            }
        } catch (\Throwable $e) {
            Log::error('[PaggPixWebhook] Error processing webhook', [
                'message' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json(['error' => 'Internal Server Error'], 500);
        }

        return response()->json(['status' => 'received'], 200);
    }

    private function verifySignature(Request $request): bool
    {
        $signature = $request->header('X-PaggPix-Signature', '');
        $rawBody = $request->getContent();

        return PaggPixService::verifyWebhookSignature(
            payload: $rawBody,
            signature: $signature
        );
    }

    private function handlePaymentEvent(array $data): void
    {
        $pixId = $data['pix_id'] ?? null;
        $status = $data['status'] ?? null;

        if ($pixId === null) {
            Log::warning('[PaggPixWebhook] pix_id is missing in data');

            return;
        }

        Log::info('[PaggPixWebhook] Processing payment event', [
            'pix_id' => $pixId,
            'status' => $status,
        ]);

        $pixTransaction = PixTransaction::where('pix_id', $pixId)->first();

        if ($pixTransaction === null) {
            Log::warning('[PaggPixWebhook] PixTransaction not found', ['pix_id' => $pixId]);

            return;
        }

        $payment = $pixTransaction->payment;

        match ($status) {
            'DONE' => $this->markPaymentDone($payment),
            'EXPIRED' => $this->markPaymentExpired($payment),
            'CANCELED', 'CANCELLED' => $this->markPaymentFailed($payment),
            'ACTIVE' => Log::info("[PaggPixWebhook] Payment {$payment->id} is ACTIVE"),
            default => Log::info("[PaggPixWebhook] Unknown status {$status} for payment {$payment->id}"),
        };
    }

    private function markPaymentDone(Payment $payment): void
    {
        if ($payment->status === 'pending' || $payment->status === 'failed') {
            $payment->update(['status' => 'paid']);
            Log::info("[PaggPixWebhook] Payment {$payment->id} marked as PAID");
        } else {
            Log::info("[PaggPixWebhook] Payment {$payment->id} is already {$payment->status}. Ignoring DONE.");
        }
    }

    private function markPaymentExpired(Payment $payment): void
    {
        if ($payment->status === 'pending') {
            $payment->update(['status' => 'expired']);
            Log::info("[PaggPixWebhook] Payment {$payment->id} marked as EXPIRED");
        }
    }

    private function markPaymentFailed(Payment $payment): void
    {
        if ($payment->status === 'pending') {
            $payment->update(['status' => 'failed']);
            Log::info("[PaggPixWebhook] Payment {$payment->id} marked as FAILED");
        }
    }
}
