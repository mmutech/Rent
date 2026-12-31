<?php

use App\Models\MaintenanceRequest;
use Livewire\Component;

new class extends Component
{
    public MaintenanceRequest $maintenance;

    public function boot(): void
    {
        abort_unless(auth()->user()?->hasPermissionTo('view-maintenance-request'), 403);
    }

    public function mount(MaintenanceRequest $maintenance): void
    {
        if (! auth()->user()->hasPermissionTo('view-maintenance-request')) abort(403);
        $this->maintenance = $maintenance->load(['property', 'user']);
    }
};
?>

<div class="flex h-full w-full flex-1 flex-col gap-4">
    <div class="flex flex-col gap-4 rounded-xl border border-neutral-200 bg-white dark:bg-transparent p-4 dark:border-neutral-700 sm:flex-row sm:items-center sm:justify-between">
        <div><flux:heading size="xl">{{ $maintenance->request_number }}</flux:heading><flux:text class="mt-1">Maintenance request details.</flux:text></div>
        <div class="flex gap-2">
            <flux:button variant="ghost" icon="arrow-left" :href="route('maintenance.index')">Back</flux:button>
            @can('update-maintenance-request')
                <flux:button variant="primary" icon="pencil-square" :href="route('maintenance.edit', $maintenance)">Edit</flux:button>
            @endcan
        </div>
    </div>
    <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
        <div class="rounded-xl border border-neutral-200 bg-white dark:bg-transparent p-5 dark:border-neutral-700 space-y-4">
            <flux:heading size="lg">Request Info</flux:heading>
            <div class="grid grid-cols-2 gap-4 text-sm">
                <div><p class="text-neutral-500">Property</p><p class="font-medium">{{ $maintenance->property?->title ?? 'N/A' }}</p></div>
                <div><p class="text-neutral-500">Reported By</p><p class="font-medium">{{ $maintenance->user?->name ?? 'N/A' }}</p></div>
                <div><p class="text-neutral-500">Type</p><p class="font-medium">{{ $maintenance->request_type }}</p></div>
                <div><p class="text-neutral-500">Priority</p><p class="font-medium">{{ $maintenance->priority }}</p></div>
                <div><p class="text-neutral-500">Status</p><p><flux:badge :color="match($maintenance->status){'Completed'=>'green','In Progress'=>'blue',default=>'amber'}">{{ $maintenance->status }}</flux:badge></p></div>
                <div><p class="text-neutral-500">Request Date</p><p class="font-medium">{{ $maintenance->request_date?->format('M d, Y') }}</p></div>
                <div><p class="text-neutral-500">Completion Date</p><p class="font-medium">{{ $maintenance->completion_date?->format('M d, Y') ?? 'N/A' }}</p></div>
            </div>
        </div>
        <div class="rounded-xl border border-neutral-200 bg-white dark:bg-transparent p-5 dark:border-neutral-700"><flux:heading size="lg">Description</flux:heading><p class="mt-3 text-sm whitespace-pre-line">{{ $maintenance->description }}</p></div>
    </div>
</div>