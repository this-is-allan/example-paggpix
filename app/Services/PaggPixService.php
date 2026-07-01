<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;

class PaggPixService
{
    private static ?string $webhookVerifyToken = null;

    public static function verifyWebhookSignature(string $payload, string $signature): bool
    {
        $token = self::getWebhookVerifyToken();

        if ($token === null || $token === '') {
            Log::warning('[PaggPix] webhook_verify_token is not configured');

            return false;
        }

        $calculated = hash_hmac('sha256', $payload, $token);
        $received = preg_replace('/^sha256=/', '', $signature);

        Log::debug('[PaggPix Signature Debug]', [
            'payload_length' => strlen($payload),
            'received_signature' => $received,
            'calculated_signature' => $calculated,
        ]);

        return hash_equals($calculated, $received);
    }

    private static function getWebhookVerifyToken(): ?string
    {
        if (self::$webhookVerifyToken === null) {
            self::$webhookVerifyToken = config('services.paggpix.webhook_verify_token');
        }

        return self::$webhookVerifyToken;
    }

    public static function resetWebhookVerifyToken(): void
    {
        self::$webhookVerifyToken = null;
    }
}
