<?php

use App\Models\User;
use Livewire\Component;

new class extends Component
{
    public User $agent;

    public function boot(): void
    {
        abort_unless(auth()->user()?->hasPermissionTo('view-agent'), 403);
    }

    public function mount(User $agent): void
    {
        abort_unless(auth()->user()->hasPermissionTo('view-agent'), 403);
        abort_unless($agent->hasRole('Agent'), 403);

        $this->agent = $agent->loadCount('agentBookings');
    }
}; ?>

<div class="flex h-full w-full flex-1 flex-col gap-4">
    <div class="flex flex-col gap-4 rounded-xl border border-neutral-200 p-4 dark:border-neutral-700 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <flux:heading size="xl">{{ $agent->name }}</flux:heading>
            <flux:text class="mt-1">Agent profile and activity.</flux:text>
        </div>
        <div class="flex gap-2">
            <flux:button variant="ghost" icon="arrow-left" :href="route('agent.index')">Back</flux:button>
            @can('update-agent')
                <flux:button variant="primary" icon="pencil-square" :href="route('agent.edit', $agent)">Edit</flux:button>
            @endcan
        </div>
    </div>

    <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
        <div class="rounded-xl border border-neutral-200 p-5 dark:border-neutral-700 space-y-4">
            <flux:heading size="lg">Details</flux:heading>
            <div class="grid grid-cols-2 gap-4 text-sm">
                <div><p class="text-neutral-500">Email</p><p class="font-medium">{{ $agent->email }}</p></div>
                <div><p class="text-neutral-500">Phone</p><p class="font-medium">{{ $agent->phone ?? 'N/A' }}</p></div>
                <div><p class="text-neutral-500">NIN</p><p class="font-medium">{{ $agent->nin ?? 'N/A' }}</p></div>
                <div><p class="text-neutral-500">Status</p><p><flux:badge :color="$agent->is_active ? 'green' : 'zinc'">{{ $agent->is_active ? 'Active' : 'Inactive' }}</flux:badge></p></div>
                <div class="col-span-2"><p class="text-neutral-500">Address</p><p class="font-medium">{{ $agent->address ?? 'N/A' }}</p></div>
            </div>
        </div>
        <div class="rounded-xl border border-neutral-200 p-5 dark:border-neutral-700">
            <flux:heading size="lg">Activity</flux:heading>
            <div class="mt-4 rounded-lg bg-neutral-50 p-4 dark:bg-neutral-900/40">
                <p class="text-sm text-neutral-500">Bookings handled</p>
                <p class="mt-1 text-3xl font-semibold">{{ $agent->agent_bookings_count }}</p>
            </div>
        </div>
    </div>
</div>
