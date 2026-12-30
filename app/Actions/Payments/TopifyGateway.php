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

class TopifyGateway implements PaymentGateway
{
    public function initialize(Payment $payment, PaymentProvider $provider): GatewayInitialization
    {
        $secretKey = $this->secretKey($provider);
        $amountKobo = (int) round(((float) $payment->amount) * 100);

        if ($amountKobo < 100) {
            throw new PaymentGatewayException('Minimum Topify payment amount is ₦1.00.');
        }

        $payment->loadMissing('user');
        $email = $payment->user->email;

        if (! $email) {
            throw new PaymentGatewayException('A customer email address is required to initialize Topify payment.');
        }

        try {
            $response = Http::acceptJson()
                ->asJson()
                ->withToken($secretKey)
                ->timeout(20)
                ->post($this->baseUrl($provider).'/api/v1/transaction/initialize', [
                    'amount' => $amountKobo,
                    'reference' => $payment->reference_number,
                    'customer_email' => $email,
                    'customer_name' => $payment->user->name ?: 'Tenant',
                    'callback_url' => route('payment.callback', ['provider' => $provider->slug]),
                    'metadata' => [
                        'payment_id' => $payment->id,
                        'booking_id' => $payment->booking_id,
                    ],
                ]);
        } catch (ConnectionException $e) {
            throw new PaymentGatewayException('Unable to reach Topify right now. Please try again.', previous: $e);
        }

        $body = $response->json();

        if (! $response->successful() || (is_array($body) && ($body['status'] ?? true) === false)) {
            $message = is_array($body) && is_string($body['message'] ?? null)
                ? $body['message']
                : 'HTTP '.$response->status();

            throw new PaymentGatewayException('Topify could not initialize payment: '.$message);
        }

        $data = is_array($body) ? ($body['data'] ?? null) : null;

        if (! is_array($data)) {
            throw new PaymentGatewayException('Topify returned an invalid checkout response.');
        }

        $reference = is_string($data['reference'] ?? null) && $data['reference'] !== ''
            ? $data['reference']
            : $payment->reference_number;

        $accountNumber = is_scalar($data['account_number'] ?? null) ? (string) $data['account_number'] : null;
        $checkoutUrl = is_string($data['checkout_url'] ?? null) && $data['checkout_url'] !== ''
            ? str_replace(['{{API_HOST}}', '{{ API_HOST }}'], $this->baseUrl($provider), $data['checkout_url'])
            : null;
        $accessCode = is_string($data['access_code'] ?? null) ? $data['access_code'] : null;

        return new GatewayInitialization(
            reference: $reference,
            mode: $accountNumber ? 'transfer' : 'redirect',
            accountNumber: $accountNumber,
            accountName: isset($data['account_name']) && is_scalar($data['account_name']) ? (string) $data['account_name'] : null,
            bankName: isset($data['bank_name']) && is_scalar($data['bank_name']) ? (string) $data['bank_name'] : null,
            checkoutUrl: $checkoutUrl,
            accessCode: $accessCode,
            expiresAt: $this->parseDate($data['expires_at'] ?? null) ?? now()->addMinutes(30),
            instructions: 'Transfer the exact amount from any Nigerian bank app. Your booking is secured automatically once the transfer settles.',
            raw: $data,
        );
    }

    public function verify(Payment $payment, PaymentProvider $provider): GatewayVerification
    {
        $reference = $payment->gateway_reference ?: $payment->reference_number;
        $hasTransferDetails = is_array($payment->gateway_response) && filled($payment->gateway_response['account_number'] ?? null);

        $endpoints = $hasTransferDetails
            ? ['/api/v1/payments/'.rawurlencode($reference), '/api/v1/transactions/verify/'.rawurlencode($reference)]
            : ['/api/v1/transactions/verify/'.rawurlencode($reference), '/api/v1/payments/'.rawurlencode($reference)];

        foreach ($endpoints as $endpoint) {
            try {
                $response = Http::acceptJson()
                    ->withToken($this->secretKey($provider))
                    ->timeout(15)
                    ->get($this->baseUrl($provider).$endpoint);
            } catch (ConnectionException $e) {
                throw new PaymentGatewayException('Unable to reach Topify to verify payment.', previous: $e);
            }

            $body = $response->json();

            if (! $response->successful() || ! is_array($body) || ! is_array($body['data'] ?? null)) {
                continue;
            }

            $data = $body['data'];
            $normalizedStatus = strtolower((string) ($data['status'] ?? ''));

            if ($normalizedStatus === '' || $normalizedStatus === 'processing') {
                continue;
            }

            $amountKobo = isset($data['amount']) && is_numeric($data['amount']) ? (int) $data['amount'] : null;
            $status = match ($normalizedStatus) {
                'success', 'successful', 'completed', 'paid' => GatewayVerification::STATUS_COMPLETED,
                'failed', 'cancelled', 'reversed' => GatewayVerification::STATUS_FAILED,
                'expired' => GatewayVerification::STATUS_EXPIRED,
                default => GatewayVerification::STATUS_PENDING,
            };

            if ($status === GatewayVerification::STATUS_COMPLETED && $amountKobo !== null) {
                $expectedKobo = (int) round(((float) $payment->amount) * 100);

                if ($amountKobo !== $expectedKobo) {
                    Log::warning('Topify payment amount mismatch detected.', [
                        'payment_id' => $payment->id,
                        'reference' => $reference,
                        'expected_kobo' => $expectedKobo,
                        'received_kobo' => $amountKobo,
                    ]);

                    $status = GatewayVerification::STATUS_FAILED;
                }
            }

            return new GatewayVerification(
                status: $status,
                amountKobo: $amountKobo,
                reference: isset($data['reference']) && is_string($data['reference']) ? $data['reference'] : $reference,
                paidAt: $this->parseDate($data['paid_at'] ?? null),
                raw: $data,
            );
        }

        return new GatewayVerification(status: GatewayVerification::STATUS_PENDING, reference: $reference);
    }

    public function verifyWebhookSignature(PaymentProvider $provider, Request $request): bool
    {
        $secret = $provider->driverConfig()['webhook_secret'];

        if (! is_string($secret) || $secret === '') {
            return false;
        }

        $signature = (string) $request->headers->get('X-Topify-Signature', '');

        if ($signature === '') {
            return false;
        }

        $expected = hash_hmac('sha512', $request->getContent(), $secret);

        return hash_equals($expected, $signature);
    }

    public function isSuccessfulWebhookEvent(PaymentProvider $provider, Request $request, array $payload): bool
    {
        $event = (string) ($payload['event'] ?? $request->headers->get('X-Topify-Event', ''));

        return in_array($event, ['charge.success', 'card_payment.success'], true);
    }

    public function extractWebhookReference(array $payload): ?string
    {
        $data = is_array($payload['data'] ?? null) ? $payload['data'] : [];

        foreach ([$data['reference'] ?? null, $data['metadata']['reference'] ?? null, $data['meta']['reference'] ?? null] as $candidate) {
            if (is_string($candidate) && $candidate !== '') {
                return $candidate;
            }
        }

        return null;
    }

    protected function baseUrl(PaymentProvider $provider): string
    {
        $base = $provider->driverConfig()['base_url'];

        return rtrim(is_string($base) && $base !== '' ? $base : 'https://apipay.topify.ng', '/');
    }

    protected function secretKey(PaymentProvider $provider): string
    {
        $secret = $provider->driverConfig()['secret_key'];

        if (! is_string($secret) || $secret === '') {
            throw new PaymentGatewayException('Topify secret key is not configured. Add it under Settings → Payment Providers.');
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
