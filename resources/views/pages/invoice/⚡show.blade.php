<?php

use App\Models\Invoice;
use Livewire\Component;

new class extends Component
{
    public Invoice $invoice;

    public function boot(): void
    {
        abort_unless(auth()->user()?->hasPermissionTo('view-invoice'), 403);
    }

    public function mount(Invoice $invoice): void
    {
        abort_unless(auth()->user()->hasPermissionTo('view-invoice'), 403);

        $this->invoice = $invoice->load('booking.user', 'booking.property');
    }
};
?>

<div class="flex h-full w-full flex-1 flex-col gap-4">
    <div class="flex flex-col gap-4 rounded-xl border border-neutral-200 p-4 dark:border-neutral-700 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <flux:heading size="xl">Invoice {{ $invoice->invoice_number }}</flux:heading>
            <flux:text class="mt-1">Invoice details.</flux:text>
        </div>
        <div class="flex gap-2">
            <flux:button variant="ghost" icon="arrow-left" :href="route('invoice.index')">Back</flux:button>
            @can('update-invoice')
                <flux:button variant="primary" icon="pencil-square" :href="route('invoice.edit', $invoice)">Edit</flux:button>
            @endcan
        </div>
    </div>

    <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
        <div class="rounded-xl border border-neutral-200 p-5 dark:border-neutral-700 space-y-4">
            <flux:heading size="lg">Details</flux:heading>
            <div class="grid grid-cols-2 gap-4 text-sm">
                <div>
                    <p class="text-neutral-500">Amount</p>
                    <p class="font-medium">₦{{ number_format((float) $invoice->amount, 2) }}</p>
                </div>
                <div>
                    <p class="text-neutral-500">Status</p>
                    <p><flux:badge :color="match($invoice->status) {'Paid' => 'green', 'Overdue' => 'red', default => 'amber'}">{{ $invoice->status }}</flux:badge></p>
                </div>
                <div>
                    <p class="text-neutral-500">Invoice Date</p>
                    <p class="font-medium">{{ \Illuminate\Support\Carbon::parse($invoice->invoice_date)->format('M d, Y') }}</p>
                </div>
                <div>
                    <p class="text-neutral-500">Due Date</p>
                    <p class="font-medium">{{ \Illuminate\Support\Carbon::parse($invoice->due_date)->format('M d, Y') }}</p>
                </div>
            </div>
            <div>
                <p class="text-sm text-neutral-500">Notes</p>
                <p class="mt-1">{{ $invoice->notes ?: 'No notes.' }}</p>
            </div>
        </div>

        <div class="rounded-xl border border-neutral-200 p-5 dark:border-neutral-700 space-y-4">
            <flux:heading size="lg">Booking</flux:heading>
            <div class="grid grid-cols-2 gap-4 text-sm">
                <div>
                    <p class="text-neutral-500">Reference</p>
                    <p class="font-medium">{{ $invoice->booking?->booking_reference ?? 'N/A' }}</p>
                </div>
                <div>
                    <p class="text-neutral-500">Tenant</p>
                    <p class="font-medium">{{ $invoice->booking?->user?->name ?? 'N/A' }}</p>
                </div>
                <div class="col-span-2">
                    <p class="text-neutral-500">Property</p>
                    <p class="font-medium">{{ $invoice->booking?->property?->title ?? 'N/A' }}</p>
                </div>
            </div>
            @if($invoice->booking)
                @can('view-booking')
                    <flux:button variant="ghost" icon="eye" :href="route('booking.show', $invoice->booking)">View Booking</flux:button>
                @endcan
            @endif
        </div>
    </div>
</div>
