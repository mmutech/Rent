<?php

use App\Models\Lease;
use Livewire\Component;

new class extends Component
{
    public Lease $lease;

    public function boot(): void
    {
        abort_unless(auth()->user()?->hasPermissionTo('view-lease'), 403);
    }

    public function mount(Lease $lease): void
    {
        abort_unless(auth()->user()->hasPermissionTo('view-lease'), 403);

        $this->lease = $lease->load('booking.user', 'booking.property');
    }
};
?>

<div class="flex h-full w-full flex-1 flex-col gap-4">
    <div class="flex flex-col gap-4 rounded-xl border border-neutral-200 bg-white dark:bg-transparent p-4 dark:border-neutral-700 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <flux:heading size="xl">Lease {{ $lease->reference_number }}</flux:heading>
            <flux:text class="mt-1">Lease agreement details.</flux:text>
        </div>
        <div class="flex gap-2">
            <flux:button variant="ghost" icon="arrow-left" :href="route('lease.index')">Back</flux:button>
            @can('print-lease')
                <flux:button variant="outline" icon="printer" :href="route('lease.print', $lease)">Print</flux:button>
            @endcan
            @can('update-lease')
                <flux:button variant="primary" icon="pencil-square" :href="route('lease.edit', $lease)">Edit</flux:button>
            @endcan
        </div>
    </div>

    <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
        <div class="rounded-xl border border-neutral-200 bg-white dark:bg-transparent p-5 dark:border-neutral-700 space-y-4">
            <flux:heading size="lg">Lease Info</flux:heading>
            <div class="grid grid-cols-2 gap-4 text-sm">
                <div>
                    <p class="text-neutral-500">Type</p>
                    <p class="font-medium">{{ $lease->lease_type }}</p>
                </div>
                <div>
                    <p class="text-neutral-500">Status</p>
                    <p><flux:badge :color="match($lease->status) {'Completed' => 'green', 'Terminated', 'Expired' => 'red', default => 'amber'}">{{ $lease->status }}</flux:badge></p>
                </div>
                <div>
                    <p class="text-neutral-500">Payment Frequency</p>
                    <p class="font-medium">{{ $lease->payment_frequency }}</p>
                </div>
                <div>
                    <p class="text-neutral-500">Signatures</p>
                    <p class="font-medium">T: {{ $lease->signed_by_tenant ? 'Yes' : 'No' }} / A: {{ $lease->signed_by_agent ? 'Yes' : 'No' }} / L: {{ $lease->signed_by_landlord ? 'Yes' : 'No' }}</p>
                </div>
            </div>
            <div>
                <p class="text-sm text-neutral-500">Terms</p>
                <p class="mt-1 whitespace-pre-line">{{ $lease->terms_and_conditions ?: 'No terms provided.' }}</p>
            </div>
            <div>
                <p class="text-sm text-neutral-500">Notes</p>
                <p class="mt-1 whitespace-pre-line">{{ $lease->notes ?: 'No notes.' }}</p>
            </div>
        </div>

        <div class="rounded-xl border border-neutral-200 bg-white dark:bg-transparent p-5 dark:border-neutral-700 space-y-4">
            <flux:heading size="lg">Booking</flux:heading>
            <div class="grid grid-cols-2 gap-4 text-sm">
                <div>
                    <p class="text-neutral-500">Reference</p>
                    <p class="font-medium">{{ $lease->booking?->booking_reference ?? 'N/A' }}</p>
                </div>
                <div>
                    <p class="text-neutral-500">Tenant</p>
                    <p class="font-medium">{{ $lease->booking?->user?->name ?? 'N/A' }}</p>
                </div>
                <div class="col-span-2">
                    <p class="text-neutral-500">Property</p>
                    <p class="font-medium">{{ $lease->booking?->property?->title ?? 'N/A' }}</p>
                </div>
            </div>
            @if($lease->booking)
                @can('view-booking')
                    <flux:button variant="ghost" icon="eye" :href="route('booking.show', $lease->booking)">View Booking</flux:button>
                @endcan
            @endif
        </div>
    </div>
</div>
