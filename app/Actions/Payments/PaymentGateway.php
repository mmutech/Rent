<?php

namespace App\Actions\Payments;

use App\Exceptions\PaymentGatewayException;
use App\Models\Payment;
use App\Models\PaymentProvider;
use Illuminate\Http\Request;

interface PaymentGateway
{
    /**
     * Initialize a payment with the gateway (creates transfer account or checkout session).
     *
     * @throws PaymentGatewayException
     */
    public function initialize(Payment $payment, PaymentProvider $provider): GatewayInitialization;

    /**
     * Verify a payment server-side using the secret key.
     *
     * @throws PaymentGatewayException
     */
    public function verify(Payment $payment, PaymentProvider $provider): GatewayVerification;

    public function verifyWebhookSignature(PaymentProvider $provider, Request $request): bool;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function isSuccessfulWebhookEvent(PaymentProvider $provider, Request $request, array $payload): bool;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function extractWebhookReference(array $payload): ?string;
}
