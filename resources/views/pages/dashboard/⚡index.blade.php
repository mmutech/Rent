<?php

use App\Models\Booking;
use App\Models\Compound;
use App\Models\Invoice;
use App\Models\MaintenanceRequest;
use App\Models\Payment;
use App\Models\Property;
use App\Models\User;
use Livewire\Component;

new class extends Component
{
    public function boot(): void
    {
        abort_unless(auth()->user()?->hasPermissionTo('view-dashboard'), 403);
    }

    public function mount(): void
    {
        abort_unless(auth()->user()->hasPermissionTo('view-dashboard'), 403);
    }
};
?>

<div class="flex w-full min-w-0 flex-col gap-4">
    <div class="rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
        <flux:heading size="xl">Dashboard</flux:heading>
        <flux:text class="mt-1">Overview of your rent management operations.</flux:text>
    </div>

    <div class="grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4">
        @can('view-property')
            <x-stat-card label="Properties" :value="Property::count()" color="blue">
                <flux:icon.home-modern class="size-5" />
            </x-stat-card>
        @endcan
        @can('view-booking')
            <x-stat-card label="Bookings" :value="Booking::count()" color="purple">
                <flux:icon.calendar-days class="size-5" />
            </x-stat-card>
        @endcan
        @can('view-tenant')
            <x-stat-card label="Tenants" :value="User::whereHas('roles', fn ($query) => $query->where('name', 'Tenant'))->count()" color="green">
                <flux:icon.user-group class="size-5" />
            </x-stat-card>
        @endcan
        @can('view-payment')
            <x-stat-card label="Revenue (Completed)" :value="'₦'.number_format((float) Payment::where('status', 'Completed')->sum('amount'), 2)" color="amber">
                <flux:icon.banknotes class="size-5" />
            </x-stat-card>
        @endcan
    </div>

    <div class="grid grid-cols-1 gap-4 xl:grid-cols-3">
        @can('view-booking')
        <div class="min-w-0 rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900 xl:col-span-2">
            <div class="mb-4 flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <flux:heading size="lg">Recent Bookings</flux:heading>
                    <flux:text class="mt-1">Latest booking activity.</flux:text>
                </div>
                <flux:button variant="ghost" size="sm" :href="route('booking.index')" icon="arrow-right" class="w-full sm:w-auto">
                    View all
                </flux:button>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full min-w-[600px] divide-y divide-slate-200 dark:divide-slate-800 [&_td]:px-3 [&_td]:py-3 [&_td]:text-sm [&_td]:text-slate-700 [&_td]:dark:text-slate-300 [&_th]:px-3 [&_th]:py-3 [&_th]:text-left [&_th]:text-xs [&_th]:font-medium [&_th]:uppercase [&_th]:tracking-wider [&_th]:text-slate-500 [&_th]:dark:text-slate-400">
                    <thead class="bg-slate-50 dark:bg-slate-800/60">
                        <tr>
                            <th scope="col">Reference</th>
                            <th scope="col">Tenant</th>
                            <th scope="col">Property</th>
                            <th scope="col">Status</th>
                            <th scope="col" class="text-right">Total</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200 dark:divide-slate-800">
                        @forelse (Booking::with(['user', 'property'])->latest()->limit(5)->get() as $booking)
                            <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/50">
                                <td class="font-medium">
                                    <a href="{{ route('booking.show', $booking) }}" class="hover:underline" wire:navigate>{{ $booking->booking_reference }}</a>
                                </td>
                                <td>{{ $booking->user?->name ?? 'N/A' }}</td>
                                <td>{{ $booking->property?->title ?? 'N/A' }}</td>
                                <td><x-status-badge :status="$booking->status" /></td>
                                <td class="whitespace-nowrap text-right">₦{{ number_format((float) $booking->total_price, 2) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="py-10 text-center text-slate-500 dark:text-slate-400">No bookings yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        @endcan

        <div class="min-w-0 rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
            <flux:heading size="lg">Operations</flux:heading>
            <flux:text class="mt-1">Quick system status.</flux:text>
            <div class="mt-4 space-y-3">
                @can('view-compound')
                    <div class="flex items-center justify-between rounded-lg bg-slate-50 p-3 dark:bg-slate-800/60"><span class="text-sm">Compounds</span><span class="font-semibold">{{ Compound::count() }}</span></div>
                @endcan
                @can('view-maintenance-request')
                    <div class="flex items-center justify-between rounded-lg bg-slate-50 p-3 dark:bg-slate-800/60"><span class="text-sm">Open maintenance</span><span class="font-semibold">{{ MaintenanceRequest::where('status', '!=', 'Completed')->count() }}</span></div>
                @endcan
                @can('view-invoice')
                    <div class="flex items-center justify-between rounded-lg bg-slate-50 p-3 dark:bg-slate-800/60"><span class="text-sm">Pending invoices</span><span class="font-semibold">{{ Invoice::where('status', 'Pending')->count() }}</span></div>
                @endcan
                @can('view-property')
                    <div class="flex items-center justify-between rounded-lg bg-slate-50 p-3 dark:bg-slate-800/60"><span class="text-sm">Occupied properties</span><span class="font-semibold">{{ Property::where('status', 'Occupied')->count() }}</span></div>
                @endcan
            </div>
            <div class="mt-4 grid grid-cols-2 gap-2">
                @can('create-booking')
                    <flux:button size="sm" variant="primary" :href="route('booking.create')" icon="plus">Booking</flux:button>
                @endcan
                @can('create-payment')
                    <flux:button size="sm" :href="route('payment.create')" icon="plus">Payment</flux:button>
                @endcan
            </div>
        </div>
    </div>
</div>
