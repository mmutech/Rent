<?php

use App\Models\Payment;
use Livewire\Component;

new class extends Component
{
    public Payment $payment;

    public function boot(): void
    {
        abort_unless(auth()->user()?->hasPermissionTo('view-payment'), 403);
    }

    public function mount(Payment $payment): void
    {
        if (! auth()->user()->hasPermissionTo('view-payment')) {
            abort(403);
        }

        $this->payment = $payment->load(['booking.property', 'user', 'provider']);
    }
};
?>

<div class="flex h-full w-full flex-1 flex-col gap-4">
    <div class="flex flex-col gap-4 rounded-xl border border-neutral-200 bg-white dark:bg-transparent p-4 dark:border-neutral-700 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <flux:heading size="xl">Payment {{ $payment->reference_number }}</flux:heading>
            <flux:text class="mt-1">Payment details and related booking.</flux:text>
        </div>
        <div class="flex flex-wrap gap-2">
            <flux:button variant="ghost" icon="arrow-left" :href="route('payment.index')" wire:navigate>Back</flux:button>
            @if($payment->payment_provider_id && in_array($payment->status, [\App\Models\Payment::STATUS_PENDING, \App\Models\Payment::STATUS_FAILED], true))
                <flux:button variant="primary" icon="credit-card" :href="route('payment.gateway', $payment)" wire:navigate>
                    {{ $payment->status === \App\Models\Payment::STATUS_PENDING ? 'Continue Payment' : 'View Payment Attempt' }}
                </flux:button>
            @endif
            @can('update-payment')
                <flux:button variant="outline" icon="pencil-square" :href="route('payment.edit', $payment)" wire:navigate>Edit</flux:button>
            @endcan
        </div>
    </div>

    <x-flash-message />

    @if(str_contains((string) $payment->notes, 'review for refund'))
        <flux:callout variant="warning" icon="exclamation-triangle" heading="Manual review required">
            <flux:text>This payment settled after the related booking was cancelled or expired. Please review for refund or reallocation.</flux:text>
        </flux:callout>
    @endif

    <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
        <div class="rounded-xl border border-neutral-200 bg-white dark:bg-transparent p-5 dark:border-neutral-700 space-y-4">
            <flux:heading size="lg">Payment Info</flux:heading>
            <div class="grid grid-cols-2 gap-4 text-sm">
                <div><p class="text-neutral-500">Reference</p><p class="font-medium font-mono">{{ $payment->reference_number }}</p></div>
                <div><p class="text-neutral-500">Status</p><p><x-status-badge :status="$payment->status" /></p></div>
                <div><p class="text-neutral-500">Amount</p><p class="font-medium">₦{{ number_format((float) $payment->amount, 2) }}</p></div>
                <div><p class="text-neutral-500">Payment Provider</p><p class="font-medium">{{ $payment->provider?->name ?? $payment->payment_method }}</p></div>
                <div><p class="text-neutral-500">Method</p><p class="font-medium">{{ $payment->payment_method }}</p></div>
                <div><p class="text-neutral-500">Date</p><p class="font-medium">{{ $payment->created_at?->format('M d, Y h:i A') }}</p></div>
                @if($payment->gateway_reference)
                    <div class="col-span-2"><p class="text-neutral-500">Gateway Reference</p><p class="font-mono text-xs break-all">{{ $payment->gateway_reference }}</p></div>
                @endif
                @if($payment->paid_at)
                    <div><p class="text-neutral-500">Paid At</p><p class="font-medium">{{ $payment->paid_at->format('M d, Y h:i A') }}</p></div>
                @endif
                <div><p class="text-neutral-500">Tenant</p><p class="font-medium">{{ $payment->user?->name ?? 'N/A' }}</p></div>
            </div>
            <div><p class="text-sm text-neutral-500">Notes</p><p class="mt-1">{{ $payment->notes ?: 'No notes.' }}</p></div>
        </div>

        <div class="rounded-xl border border-neutral-200 bg-white dark:bg-transparent p-5 dark:border-neutral-700 space-y-4">
            <flux:heading size="lg">Booking</flux:heading>
            <div class="grid grid-cols-2 gap-4 text-sm">
                <div><p class="text-neutral-500">Reference</p><p class="font-medium">{{ $payment->booking?->booking_reference ?? 'N/A' }}</p></div>
                <div><p class="text-neutral-500">Property</p><p class="font-medium">{{ $payment->booking?->property?->title ?? 'N/A' }}</p></div>
                <div><p class="text-neutral-500">Total Price</p><p class="font-medium">₦{{ number_format((float) ($payment->booking?->total_price ?? 0), 2) }}</p></div>
                <div><p class="text-neutral-500">Booking Status</p><p class="font-medium">{{ $payment->booking?->status ?? 'N/A' }}</p></div>
            </div>
            @if($payment->booking)
                @can('view-booking')
                    <flux:button variant="ghost" icon="eye" :href="route('booking.show', $payment->booking)" wire:navigate>View Booking</flux:button>
                @endcan
            @endif
        </div>
    </div>
</div>
