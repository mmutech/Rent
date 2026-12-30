<?php

namespace App\Actions\Payments;

use App\Exceptions\PaymentGatewayException;
use App\Models\Payment;
use App\Models\PaymentProvider;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;

class ProcessPaymentWebhook
{
    public function __construct(private PaymentGatewayManager $manager) {}

    /**
     * @throws PaymentGatewayException
     */
    public function handle(PaymentProvider $provider, Request $request): bool
    {
        $gateway = $this->manager->for($provider);

        if (! $gateway->verifyWebhookSignature($provider, $request)) {
            throw new PaymentGatewayException('Invalid webhook signature.', 401);
        }

        $decoded = json_decode($request->getContent(), true);
        $payload = is_array($decoded) ? $decoded : [];

        if (! $gateway->isSuccessfulWebhookEvent($provider, $request, $payload)) {
            return false;
        }

        $reference = $gateway->extractWebhookReference($payload);

        $payment = $reference !== null
            ? Payment::query()
                ->where('payment_provider_id', $provider->id)
                ->where(function ($query) use ($reference): void {
                    $query->where('reference_number', $reference)
                        ->orWhere('gateway_reference', $reference);
                })
                ->first()
            : null;

        if (! $payment && isset($payload['data']['metadata']['payment_id']) && is_numeric($payload['data']['metadata']['payment_id'])) {
            $payment = Payment::query()
                ->where('payment_provider_id', $provider->id)
                ->whereKey((int) $payload['data']['metadata']['payment_id'])
                ->first();
        }

        if (! $payment) {
            return false;
        }

        $reconciler = app(ReconcilePendingPayments::class);

        return $reconciler->verifyAndSettle($payment, $provider, $this->extractPaidAt($payload));
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function extractPaidAt(array $payload): ?CarbonInterface
    {
        $paidAt = $payload['data']['paid_at'] ?? null;

        if (! is_string($paidAt) || trim($paidAt) === '') {
            return null;
        }

        try {
            return Carbon::parse($paidAt);
        } catch (\Throwable) {
            return null;
        }
    }
}
