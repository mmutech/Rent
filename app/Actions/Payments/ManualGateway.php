<?php

namespace App\Actions\Payments;

use App\Models\Payment;
use App\Models\PaymentProvider;
use Illuminate\Http\Request;

class ManualGateway implements PaymentGateway
{
    public function initialize(Payment $payment, PaymentProvider $provider): GatewayInitialization
    {
        $details = $provider->displayConfig();
        $payment->loadMissing('booking');

        return new GatewayInitialization(
            reference: $payment->reference_number,
            mode: 'manual',
            accountNumber: isset($details['account_number']) ? (string) $details['account_number'] : null,
            accountName: isset($details['account_name']) ? (string) $details['account_name'] : null,
            bankName: isset($details['bank_name']) ? (string) $details['bank_name'] : null,
            expiresAt: $payment->booking?->reservation_expires_at,
            instructions: is_string($details['instructions']) && $details['instructions'] !== ''
                ? $details['instructions']
                : 'Transfer the exact amount to the bank account above and use your payment reference as the narration.',
            raw: [],
        );
    }

    public function verify(Payment $payment, PaymentProvider $provider): GatewayVerification
    {
        return new GatewayVerification(
            status: GatewayVerification::STATUS_PENDING,
            reference: $payment->reference_number,
        );
    }

    public function verifyWebhookSignature(PaymentProvider $provider, Request $request): bool
    {
        return false;
    }

    public function isSuccessfulWebhookEvent(PaymentProvider $provider, Request $request, array $payload): bool
    {
        return false;
    }

    public function extractWebhookReference(array $payload): ?string
    {
        return null;
    }
}
