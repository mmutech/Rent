<?php

namespace App\Actions\Payments;

use App\Exceptions\PaymentGatewayException;
use App\Models\Payment;
use App\Models\PaymentProvider;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class PaystackGateway implements PaymentGateway
{
    public function initialize(Payment $payment, PaymentProvider $provider): GatewayInitialization
    {
        $amountKobo = (int) round(((float) $payment->amount) * 100);

        if ($amountKobo < 100) {
            throw new PaymentGatewayException('Minimum Paystack payment amount is ₦1.00.');
        }

        $payment->loadMissing('user');
        $email = $payment->user->email;

        if (! $email) {
            throw new PaymentGatewayException('A customer email address is required to initialize Paystack payment.');
        }

        try {
            $response = Http::acceptJson()
                ->asJson()
                ->withToken($this->secretKey($provider))
                ->timeout(20)
                ->post($this->baseUrl($provider).'/transaction/initialize', [
                    'email' => $email,
                    'amount' => $amountKobo,
                    'reference' => $payment->reference_number,
                    'callback_url' => route('payment.callback', ['provider' => $provider->slug]),
                    'metadata' => [
                        'payment_id' => $payment->id,
                        'booking_id' => $payment->booking_id,
                    ],
                ]);
        } catch (ConnectionException $e) {
            throw new PaymentGatewayException('Unable to reach Paystack right now. Please try again.', previous: $e);
        }

        $body = $response->json();

        if (! $response->successful() || (is_array($body) && ($body['status'] ?? true) === false)) {
            $message = is_array($body) && is_string($body['message'] ?? null) ? $body['message'] : 'HTTP '.$response->status();

            throw new PaymentGatewayException('Paystack could not initialize payment: '.$message);
        }

        $data = is_array($body) ? ($body['data'] ?? null) : null;
        $authorizationUrl = is_array($data) && is_string($data['authorization_url'] ?? null) ? $data['authorization_url'] : null;

        if (! $authorizationUrl) {
            throw new PaymentGatewayException('Paystack did not return a checkout URL.');
        }

        return new GatewayInitialization(
            reference: is_string($data['reference'] ?? null) ? $data['reference'] : $payment->reference_number,
            mode: 'redirect',
            checkoutUrl: $authorizationUrl,
            accessCode: isset($data['access_code']) && is_string($data['access_code']) ? $data['access_code'] : null,
            expiresAt: now()->addMinutes(30),
            instructions: 'Complete your payment securely on Paystack using card, bank transfer, or USSD.',
            raw: $data,
        );
    }

    public function verify(Payment $payment, PaymentProvider $provider): GatewayVerification
    {
        $reference = $payment->gateway_reference ?: $payment->reference_number;

        try {
            $response = Http::acceptJson()
                ->withToken($this->secretKey($provider))
                ->timeout(15)
                ->get($this->baseUrl($provider).'/transaction/verify/'.rawurlencode($reference));
        } catch (ConnectionException $e) {
            throw new PaymentGatewayException('Unable to reach Paystack to verify payment.', previous: $e);
        }

        $body = $response->json();
        $data = is_array($body) ? ($body['data'] ?? null) : null;

        if (! $response->successful() || ! is_array($data)) {
            throw new PaymentGatewayException('Paystack could not verify this transaction right now.');
        }

        $status = match (strtolower((string) ($data['status'] ?? ''))) {
            'success' => GatewayVerification::STATUS_COMPLETED,
            'failed', 'abandoned', 'reversed' => GatewayVerification::STATUS_FAILED,
            default => GatewayVerification::STATUS_PENDING,
        };

        $amountKobo = isset($data['amount']) && is_numeric($data['amount']) ? (int) $data['amount'] : null;

        if ($status === GatewayVerification::STATUS_COMPLETED && $amountKobo !== null) {
            $expectedKobo = (int) round(((float) $payment->amount) * 100);

            if ($amountKobo !== $expectedKobo) {
                Log::warning('Paystack payment amount mismatch detected.', [
                    'payment_id' => $payment->id,
                    'expected_kobo' => $expectedKobo,
                    'received_kobo' => $amountKobo,
                ]);

                $status = GatewayVerification::STATUS_FAILED;
            }
        }

        return new GatewayVerification(
            status: $status,
            amountKobo: $amountKobo,
            reference: is_string($data['reference'] ?? null) ? $data['reference'] : $reference,
            paidAt: $this->parseDate($data['paid_at'] ?? $data['paidAt'] ?? null),
            raw: $data,
        );
    }

    public function verifyWebhookSignature(PaymentProvider $provider, Request $request): bool
    {
        $secret = $provider->driverConfig()['webhook_secret'] ?? $provider->driverConfig()['secret_key'];

        if (! is_string($secret) || $secret === '') {
            return false;
        }

        $signature = (string) $request->headers->get('x-paystack-signature', '');

        if ($signature === '') {
            return false;
        }

        return hash_equals(hash_hmac('sha512', $request->getContent(), $secret), $signature);
    }

    public function isSuccessfulWebhookEvent(PaymentProvider $provider, Request $request, array $payload): bool
    {
        return ($payload['event'] ?? '') === 'charge.success';
    }

    public function extractWebhookReference(array $payload): ?string
    {
        $data = is_array($payload['data'] ?? null) ? $payload['data'] : [];
        $reference = $data['reference'] ?? null;

        return is_string($reference) && $reference !== '' ? $reference : null;
    }

    protected function baseUrl(PaymentProvider $provider): string
    {
        $base = $provider->driverConfig()['base_url'];

        return rtrim(is_string($base) && $base !== '' ? $base : 'https://api.paystack.co', '/');
    }

    protected function secretKey(PaymentProvider $provider): string
    {
        $secret = $provider->driverConfig()['secret_key'];

        if (! is_string($secret) || $secret === '') {
            throw new PaymentGatewayException('Paystack secret key is not configured. Add it under Settings → Payment Providers.');
        }

        return $secret;
    }

    protected function parseDate(mixed $value): ?CarbonInterface
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (\Throwable) {
            return null;
        }
    }
}
