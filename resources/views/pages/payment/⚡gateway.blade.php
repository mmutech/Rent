<?php

use App\Actions\Payments\ReconcilePendingPayments;
use App\Models\Payment;
use Carbon\Carbon;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Payment Status')] class extends Component
{
    public Payment $payment;

    public ?string $feedbackMessage = null;

    public ?string $feedbackVariant = null;

    public ?string $lastCheckedAt = null;

    public function boot(): void
    {
        abort_unless(auth()->user()?->hasPermissionTo('view-payment'), 403);
    }

    public function mount(Payment $payment): void
    {
        abort_unless(auth()->user()->hasPermissionTo('view-payment'), 403);

        $this->payment = $this->loadPayment($payment->id);

        if ($this->payment->status === Payment::STATUS_PENDING) {
            $this->runReconciliation(false);
        }
    }

    public function pollStatus(): void
    {
        abort_unless(auth()->user()->hasPermissionTo('view-payment'), 403);

        if ($this->payment->status === Payment::STATUS_PENDING) {
            $this->runReconciliation(false);
        }
    }

    public function checkStatus(): void
    {
        abort_unless(auth()->user()->hasPermissionTo('view-payment'), 403);

        $completed = $this->runReconciliation(true);
        $this->payment->refresh()->load(['provider', 'booking.property', 'booking.lease', 'user']);

        if ($this->payment->status === Payment::STATUS_COMPLETED) {
            $this->feedbackVariant = 'success';
            $this->feedbackMessage = 'Payment confirmed! Your booking reservation is now secured and a lease is automatically created if one did not already exist.';

            return;
        }

        if ($this->payment->provider && $this->payment->provider->driver === 'manual') {
            $this->feedbackVariant = 'warning';
            $this->feedbackMessage = 'Manual bank transfers are verified by our finance team. This page will update once your transfer is confirmed.';

            return;
        }

        $this->feedbackVariant = $completed ? 'success' : 'warning';
        $this->feedbackMessage = 'Payment is not confirmed yet. If you have just completed the transfer, please allow a few seconds and check again.';
    }

    public function markAsCompleted(): void
    {
        abort_unless(auth()->user()->hasPermissionTo('update-payment'), 403);

        if ($this->payment->status !== Payment::STATUS_PENDING) {
            return;
        }

        $this->payment->markAsCompleted();
        $this->payment->refresh()->load(['provider', 'booking.property', 'booking.lease', 'user']);
        $this->feedbackVariant = 'success';
        $this->feedbackMessage = 'Payment marked as completed. The booking is now secured and a lease was automatically created if one did not already exist.';
    }

    private function runReconciliation(bool $force): bool
    {
        $this->lastCheckedAt = now()->format('H:i:s');

        $completed = app(ReconcilePendingPayments::class)->reconcile($this->payment, $force);

        $this->payment = $this->loadPayment((int) $this->payment->id);

        return $completed;
    }

    private function loadPayment(int $id): Payment
    {
        return Payment::query()->with(['provider', 'booking.property', 'booking.lease', 'user'])->findOrFail($id);
    }

    public function transferDetails(): array
    {
        $response = is_array($this->payment->gateway_response) ? $this->payment->gateway_response : [];

        $expiresRaw = $response['expires_at'] ?? null;
        $expiresAt = null;

        if (is_string($expiresRaw) && $expiresRaw !== '') {
            try {
                $expiresAt = Carbon::parse($expiresRaw);
            } catch (\Throwable) {
                $expiresAt = null;
            }
        }

        $bookingExpiry = $this->payment->booking?->reservation_expires_at;

        if ($expiresAt && $bookingExpiry && $bookingExpiry->lt($expiresAt) && $this->payment->booking->status === 'Pending') {
            $effectiveExpiry = $bookingExpiry;
        } else {
            $effectiveExpiry = $expiresAt ?? $bookingExpiry;
        }

        return [
            'account_number' => isset($response['account_number']) && is_scalar($response['account_number']) ? (string) $response['account_number'] : null,
            'account_name' => isset($response['account_name']) && is_scalar($response['account_name']) ? (string) $response['account_name'] : null,
            'bank_name' => isset($response['bank_name']) && is_scalar($response['bank_name']) ? (string) $response['bank_name'] : null,
            'checkout_url' => isset($response['checkout_url']) && is_string($response['checkout_url']) ? $response['checkout_url'] : null,
            'access_code' => isset($response['access_code']) && is_string($response['access_code']) ? $response['access_code'] : null,
            'instructions' => isset($response['instructions']) && is_string($response['instructions']) ? $response['instructions'] : null,
            'expires_at' => $effectiveExpiry,
        ];
    }
};
?>

<div class="flex h-full w-full flex-1 flex-col gap-4" @if($payment->status === \App\Models\Payment::STATUS_PENDING) wire:poll.15s="pollStatus" @endif>
    <div class="flex flex-col gap-4 rounded-xl border border-neutral-200 bg-white dark:bg-transparent p-4 dark:border-neutral-700 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <flux:heading size="xl">Complete Your Payment</flux:heading>
            <flux:text class="mt-1 font-mono text-sm">Reference: {{ $payment->reference_number }}</flux:text>
        </div>
        <div class="flex flex-wrap gap-2">
            <flux:button variant="ghost" icon="eye" size="sm" :href="route('payment.show', $payment)" wire:navigate>Payment Receipt</flux:button>
            @if($payment->booking)
                @can('view-booking')
                    <flux:button variant="ghost" icon="arrow-left" size="sm" :href="route('booking.show', $payment->booking)" wire:navigate>Back to Booking</flux:button>
                @endcan
            @endif
        </div>
    </div>

    <x-flash-message />

    @if($feedbackMessage)
        <flux:callout
            :variant="$feedbackVariant === 'success' ? 'success' : 'warning'"
            :icon="$feedbackVariant === 'success' ? 'check-circle' : 'clock'"
        >
            <flux:text>{{ $feedbackMessage }}</flux:text>
        </flux:callout>
    @endif

    @if($payment->status === \App\Models\Payment::STATUS_COMPLETED)
        <flux:callout variant="success" icon="check-circle" heading="Payment confirmed — reservation secured">
            <flux:text>
                Your payment of <strong>₦{{ number_format((float) $payment->amount, 2) }}</strong> was received via <strong>{{ $payment->provider?->name ?? $payment->payment_method }}</strong>
                @if($payment->paid_at) on {{ $payment->paid_at->format('M d, Y H:i') }}@endif.
                @if($payment->booking) Your booking is now <strong>{{ $payment->booking->status }}</strong>.@endif
                A lease is automatically created once payment is confirmed, if one does not already exist.
            </flux:text>
            @if($payment->booking)
                <div class="mt-3 flex flex-wrap gap-2">
                    @can('view-booking')
                        <flux:button size="sm" variant="primary" :href="route('booking.show', $payment->booking)" wire:navigate>View Booking</flux:button>
                    @endcan
                    @if($payment->booking->lease)
                        @can('view-lease')
                            <flux:button size="sm" variant="outline" icon="document-text" :href="route('lease.show', $payment->booking->lease)" wire:navigate>View Lease</flux:button>
                        @endcan
                    @endif
                </div>
            @endif
        </flux:callout>
    @elseif($payment->status === \App\Models\Payment::STATUS_FAILED)
        <flux:callout variant="danger" icon="x-circle" heading="Payment could not be completed">
            <flux:text>
                This payment attempt did not succeed or its payment account expired.
                @if($payment->booking && $payment->booking->isPayable()) You can start a fresh payment for this booking.
                @elseif($payment->booking) Please create a new booking for this property, as the 30-minute reservation window has ended.
                @endif
            </flux:text>
            @if($payment->booking && $payment->booking->isPayable())
                @can('create-payment')
                    <div class="mt-3">
                        <flux:button size="sm" variant="primary" :href="route('payment.checkout', ['booking' => $payment->booking_id, 'provider' => $payment->provider?->slug])" wire:navigate>
                            Try Payment Again
                        </flux:button>
                    </div>
                @endcan
            @endif
        </flux:callout>
    @else
        @php($details = $this->transferDetails())

        <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
            <div class="space-y-6 lg:col-span-2">
                @if($details['account_number'])
                    <div class="rounded-xl border border-blue-200 bg-gradient-to-br from-blue-50 to-white p-6 dark:border-blue-900 dark:from-blue-950/30 dark:to-neutral-900">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <flux:heading size="lg">Transfer to This Bank Account</flux:heading>
                            <flux:badge color="blue">{{ $payment->provider?->name ?? 'Bank Transfer' }}</flux:badge>
                        </div>

                        <p class="mt-1 text-sm text-slate-600 dark:text-slate-400">
                            Send the exact amount from your bank app. Do not add extra fees to the transfer amount.
                        </p>

                        <div class="mt-6 grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div class="rounded-xl bg-white p-4 shadow-xs dark:bg-neutral-800">
                                <p class="text-xs font-medium uppercase tracking-wider text-slate-500">Bank Name</p>
                                <p class="mt-1 text-lg font-semibold text-slate-900 dark:text-white">{{ $details['bank_name'] ?? '—' }}</p>
                            </div>
                            <div class="rounded-xl bg-white p-4 shadow-xs dark:bg-neutral-800">
                                <p class="text-xs font-medium uppercase tracking-wider text-slate-500">Account Name</p>
                                <p class="mt-1 text-lg font-semibold text-slate-900 dark:text-white">{{ $details['account_name'] ?? '—' }}</p>
                            </div>
                            <div class="rounded-xl bg-white p-4 shadow-xs dark:bg-neutral-800 sm:col-span-2">
                                <p class="text-xs font-medium uppercase tracking-wider text-slate-500">Account Number</p>
                                <div class="mt-1 flex flex-wrap items-center justify-between gap-3" x-data="{ copied: false }">
                                    <span class="font-mono text-3xl font-bold tracking-wider text-blue-700 dark:text-blue-400" data-test="payment-account-number">{{ $details['account_number'] }}</span>
                                    <flux:button
                                        size="sm"
                                        variant="ghost"
                                        icon="clipboard"
                                        x-on:click="navigator.clipboard.writeText('{{ $details['account_number'] }}').then(() => { copied = true; setTimeout(() => copied = false, 2000); })"
                                    >
                                        <span x-text="copied ? 'Copied!' : 'Copy Account'">Copy Account</span>
                                    </flux:button>
                                </div>
                            </div>
                            <div class="rounded-xl bg-blue-600 p-4 text-white sm:col-span-2">
                                <p class="text-xs font-medium uppercase tracking-wider text-blue-100">Exact Amount to Transfer</p>
                                <p class="mt-1 text-3xl font-bold" data-test="payment-exact-amount">₦{{ number_format((float) $payment->amount, 2) }}</p>
                            </div>
                        </div>

                        @if($details['instructions'])
                            <p class="mt-4 text-sm text-slate-600 dark:text-slate-400">{{ $details['instructions'] }}</p>
                        @endif
                    </div>
                @elseif($details['checkout_url'])
                    <div class="rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900/40 space-y-4">
                        <flux:heading size="lg">Continue to {{ $payment->provider?->name ?? 'Secure Checkout' }}</flux:heading>
                        <flux:text>Click below to complete your payment on the secure checkout page. You will be redirected back here once done.</flux:text>
                        <flux:button variant="primary" icon="arrow-top-right-on-square" :href="$details['checkout_url']">
                            Open Secure Checkout
                        </flux:button>
                    </div>
                @else
                    <div class="rounded-xl border border-neutral-200 bg-white p-6 dark:border-neutral-700 dark:bg-neutral-900/40 space-y-3">
                        <flux:heading size="lg">Payment Instructions</flux:heading>
                        <flux:text>Pay using your reference <strong>{{ $payment->reference_number }}</strong> and contact support once complete.</flux:text>
                    </div>
                @endif

                @if($details['checkout_url'] || $details['access_code'])
                    <div class="flex flex-wrap items-center gap-3 rounded-xl border border-neutral-200 bg-white p-4 dark:border-neutral-700 dark:bg-neutral-900/40">
                        <flux:text class="w-full text-xs font-medium sm:w-auto sm:flex-1">Prefer paying online with a card, bank transfer, or QR code?</flux:text>
                        @if($payment->provider?->driver === 'topify' && $details['access_code'])
                            <script src="https://apipay.topify.ng/inline.js"></script>
                            <flux:button
                                size="sm"
                                variant="outline"
                                icon="bolt"
                                type="button"
                                x-on:click="
                                    if (window.TopifyPop) {
                                        TopifyPop.resumeTransaction({
                                            accessCode: @js($details['access_code']),
                                            onSuccess: () => $wire.checkStatus(),
                                            onClose: () => {}
                                        });
                                    } else {
                                        $wire.checkStatus();
                                    }
                                "
                            >
                                Pay with Topify Popup
                            </flux:button>
                        @endif
                        @if($details['checkout_url'])
                            <flux:button size="sm" variant="ghost" icon="arrow-top-right-on-square" :href="$details['checkout_url']">
                                Open Hosted Checkout
                            </flux:button>
                        @endif
                    </div>
                @endif

                @if($details['expires_at'])
                    <flux:callout variant="warning" icon="clock" heading="Payment window">
                        <flux:text>
                            Please complete this payment before <strong>{{ $details['expires_at']->format('M d, Y H:i') }}</strong>.
                            After the 30-minute reservation window without a completed payment, the booking expires and the property becomes Available.
                        </flux:text>
                    </flux:callout>
                @endif
            </div>

            <div class="space-y-4">
                <div class="rounded-xl border border-neutral-200 bg-white p-5 dark:border-neutral-700 dark:bg-neutral-900/40 space-y-4">
                    <div class="flex items-center justify-between">
                        <flux:heading size="lg">Status</flux:heading>
                        <x-status-badge :status="$payment->status" />
                    </div>

                    <div class="flex items-center gap-3 text-sm text-slate-600 dark:text-slate-400">
                        <flux:icon.arrow-path class="size-4 animate-spin text-blue-500" />
                        <span>Awaiting payment confirmation...</span>
                    </div>

                    <div class="space-y-2 text-sm">
                        <div class="flex justify-between">
                            <span class="text-neutral-500">Amount</span>
                            <span class="font-semibold">₦{{ number_format((float) $payment->amount, 2) }}</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-neutral-500">Provider</span>
                            <span>{{ $payment->provider?->name ?? $payment->payment_method }}</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-neutral-500">Reference</span>
                            <span class="font-mono text-xs">{{ $payment->reference_number }}</span>
                        </div>
                    </div>

                    <flux:button variant="primary" class="w-full" icon="arrow-path" wire:click="checkStatus" wire:loading.attr="disabled">
                        <span wire:loading.remove wire:target="checkStatus">Check Payment Status</span>
                        <span wire:loading wire:target="checkStatus">Checking...</span>
                    </flux:button>

                    <p class="text-xs text-neutral-500">
                        Status refreshes automatically every 15 seconds.
                        @if($lastCheckedAt) Last checked: {{ $lastCheckedAt }}. @endif
                        @if($payment->provider?->driver !== 'manual')
                            Payments are also verified automatically via webhooks.
                        @else
                            Offline transfers are confirmed once our finance team verifies receipt.
                        @endif
                    </p>

                    @can('update-payment')
                        <div class="border-t border-neutral-200 pt-4 dark:border-neutral-700 space-y-2">
                            <flux:text class="text-xs font-medium uppercase tracking-wider text-neutral-500">Staff Actions</flux:text>
                            <flux:button variant="outline" size="sm" icon="check" class="w-full" wire:click="markAsCompleted" wire:confirm="Confirm that you have verified receipt of this payment?">
                                {{ $payment->provider?->driver === 'manual' ? 'Mark as Completed (Manual)' : 'Mark as Completed (Staff Override)' }}
                            </flux:button>
                            <p class="text-xs text-neutral-500">
                                Note: confirming payment automatically creates a lease for the booking if one does not already exist.
                            </p>
                        </div>
                    @endcan
                </div>
            </div>
        </div>
    @endif
</div>
