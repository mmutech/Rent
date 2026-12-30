<?php

namespace App\Actions\Payments;

use App\Exceptions\PaymentGatewayException;
use App\Models\Payment;
use App\Models\PaymentProvider;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class ReconcilePendingPayments
{
    public const THROTTLE_SECONDS = 10;

    public function __construct(private PaymentGatewayManager $manager) {}

    /**
     * Verify a pending payment against its gateway, throttled to avoid hammering external APIs.
     *
     * @return bool True when the payment is completed after the call.
     */
    public function reconcile(Payment $payment, bool $force = false): bool
    {
        if ($payment->status !== Payment::STATUS_PENDING) {
            return $payment->status === Payment::STATUS_COMPLETED;
        }

        $payment->loadMissing('provider');
        $provider = $payment->provider;

        if (! $provider || $provider->driver === PaymentProvider::DRIVER_MANUAL) {
            return false;
        }

        if (! $force && ! Cache::add('payment-gateway-verify:'.$payment->id, true, self::THROTTLE_SECONDS)) {
            return false;
        }

        try {
            return $this->verifyAndSettle($payment, $provider);
        } catch (PaymentGatewayException $e) {
            Log::info('Gateway verification deferred: '.$e->getMessage(), ['payment_id' => $payment->id]);

            return false;
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }

    /**
     * Unthrottled verification used by webhooks, callbacks, and scheduled sweeps.
     */
    public function verifyAndSettle(Payment $payment, ?PaymentProvider $provider = null, ?CarbonInterface $paidAtHint = null): bool
    {
        $provider ??= $payment->provider;

        if (! $provider || $provider->driver === PaymentProvider::DRIVER_MANUAL) {
            return $payment->status === Payment::STATUS_COMPLETED;
        }

        if ($payment->status === Payment::STATUS_COMPLETED) {
            return true;
        }

        $gateway = $this->manager->for($provider);
        $result = $gateway->verify($payment, $provider);

        if ($result->isCompleted()) {
            $payment->markAsCompleted($result->reference, $result->raw, $result->paidAt ?? $paidAtHint);

            return $payment->fresh()?->status === Payment::STATUS_COMPLETED;
        }

        if (in_array($result->status, [GatewayVerification::STATUS_FAILED, GatewayVerification::STATUS_EXPIRED], true)) {
            $payment->forceFill([
                'status' => Payment::STATUS_FAILED,
                'gateway_response' => $result->raw !== [] ? $result->raw : $payment->gateway_response,
            ])->save();
        }

        return false;
    }

    /**
     * Reconcile recent pending online payments (for the scheduled job).
     */
    public function sweepPending(int $limit = 50): int
    {
        $onlineIds = PaymentProvider::query()
            ->where('driver', '!=', PaymentProvider::DRIVER_MANUAL)
            ->pluck('id');

        if ($onlineIds->isEmpty()) {
            return 0;
        }

        $payments = Payment::query()
            ->where('status', Payment::STATUS_PENDING)
            ->whereIn('payment_provider_id', $onlineIds)
            ->where('created_at', '>=', now()->subHours(2))
            ->latest('id')
            ->limit($limit)
            ->get();

        $completed = 0;

        foreach ($payments as $payment) {
            if ($this->reconcile($payment)) {
                $completed++;
            }
        }

        return $completed;
    }
}
