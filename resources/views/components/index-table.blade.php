@props([
    'title',
    'description' => null,
    'count' => null,
    'createRoute' => null,
    'createLabel' => null,
    'searchPlaceholder' => 'Search...',
    'statusOptions' => [],
    'paginator' => null,
    'colspan' => 6,
    'emptyMessage' => 'No records found.',
    'clearFilters' => false,
    'deleteModal' => null,
    'deleteTitle' => 'Delete Record',
    'deleteMessage' => null,
    'selectedName' => null,
    'deleteLabel' => 'Delete',
])

<div class="flex w-full min-w-0 flex-col gap-4">
    {{-- Header --}}
    <div class="flex flex-col gap-3 rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900 sm:flex-row sm:items-center sm:justify-between">
        <div class="min-w-0">
            <flux:heading size="xl" class="flex flex-wrap items-center gap-2">
                {{ $title }}
                @unless (is_null($count))
                    <span class="text-sm font-normal text-slate-500 dark:text-slate-400">({{ $count }})</span>
                @endunless
            </flux:heading>
            @if ($description)
                <flux:text class="mt-1">{{ $description }}</flux:text>
            @endif
        </div>

        @php
            $createResource = $createRoute ? \Illuminate\Support\Str::before($createRoute, '.') : null;
            $createPermission = $createResource
                ? 'create-'.($createResource === 'maintenance' ? 'maintenance-request' : $createResource)
                : null;
        @endphp

        @if ($createRoute && $createPermission && auth()->user()->can($createPermission))
            <flux:button
                variant="primary"
                icon="plus"
                :href="route($createRoute)"
                size="sm"
                class="w-full shrink-0 sm:w-auto"
            >
                {{ $createLabel ?? 'New Record' }}
            </flux:button>
        @endif
    </div>

    <x-flash-message />

    @isset($stats)
        <div class="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
            {{ $stats }}
        </div>
    @endisset

    {{-- Single shared table card for all index pages --}}
    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
        {{-- Filters --}}
        <div class="flex flex-col gap-3 p-4 sm:flex-row sm:items-end">
            <div class="min-w-0 flex-1">
                <flux:input
                    wire:model.live.debounce.300ms="search"
                    icon="magnifying-glass"
                    :placeholder="$searchPlaceholder"
                    aria-label="Search"
                    class="w-full"
                />
            </div>

            @if (count($statusOptions) > 0)
                <div class="w-full sm:w-48">
                    <flux:select wire:model.live="status" aria-label="Status">
                        <option value="">All Status</option>
                        @foreach ($statusOptions as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </flux:select>
                </div>
            @endif

            @if ($clearFilters)
                <div class="w-full sm:w-auto">
                    <flux:button
                        variant="danger"
                        icon="x-mark"
                        wire:click="clearFilters"
                        size="sm"
                        class="w-full sm:w-auto"
                    >
                        Clear Filters
                    </flux:button>
                </div>
            @endif
        </div>

        <div class="overflow-x-auto border-t border-slate-200 dark:border-slate-800">
            <table class="w-full min-w-[680px] divide-y divide-slate-200 dark:divide-slate-800 [&_td]:px-4 [&_td]:py-3 [&_td]:text-sm [&_td]:text-slate-700 [&_td]:dark:text-slate-300 [&_th]:px-4 [&_th]:py-3 [&_th]:text-left [&_th]:text-xs [&_th]:font-medium [&_th]:uppercase [&_th]:tracking-wider [&_th]:text-slate-500 [&_th]:dark:text-slate-400">
                <thead class="bg-slate-50 dark:bg-slate-800/60">
                    {{ $head }}
                </thead>
                <tbody class="divide-y divide-slate-200 bg-white dark:divide-slate-800 dark:bg-slate-900/40">
                    {{ $body }}

                    @if ($paginator?->isEmpty())
                        <tr>
                            <td colspan="{{ $colspan }}" class="py-12 text-center">
                                <div class="flex flex-col items-center gap-2">
                                    <flux:icon.inbox class="size-10 text-slate-400" />
                                    <p class="text-sm text-slate-500 dark:text-slate-400">{{ $emptyMessage }}</p>
                                    @if ($clearFilters)
                                        <flux:button variant="ghost" wire:click="clearFilters" size="sm">
                                            Clear filters
                                        </flux:button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endif
                </tbody>
            </table>
        </div>

        @if ($paginator)
            <div class="border-t border-slate-200 px-4 py-3 dark:border-slate-800">
                {{ $paginator->links() }}
            </div>
        @endif
    </div>

    @if ($deleteModal)
        <flux:modal :name="$deleteModal" class="md:w-96">
            <div class="space-y-6">
                <div class="flex items-start gap-4">
                    <div class="shrink-0 rounded-full bg-red-100 p-2 dark:bg-red-900/30">
                        <flux:icon.exclamation-triangle class="size-6 text-red-600 dark:text-red-400" />
                    </div>
                    <div class="min-w-0">
                        <flux:heading size="lg">{{ $deleteTitle }}</flux:heading>
                        <flux:text class="mt-2">
                            {{ $deleteMessage ?? 'Are you sure you want to delete' }}
                            @if ($selectedName)
                                <strong class="text-slate-900 dark:text-white">{{ $selectedName }}</strong>
                            @endif
                            ?
                        </flux:text>
                        <div class="mt-2 rounded-lg bg-red-50 p-3 dark:bg-red-900/20">
                            <flux:text class="text-sm text-red-600 dark:text-red-400">
                                This action cannot be undone.
                            </flux:text>
                        </div>
                    </div>
                </div>

                <div class="flex justify-end gap-2">
                    <flux:modal.close>
                        <flux:button variant="ghost">
                            Cancel
                        </flux:button>
                    </flux:modal.close>
                    <flux:button
                        variant="danger"
                        icon="trash"
                        wire:click="delete"
                        wire:loading.attr="disabled"
                    >
                        <span wire:loading.remove>{{ $deleteLabel }}</span>
                        <span wire:loading>Deleting...</span>
                    </flux:button>
                </div>
            </div>
        </flux:modal>
    @endif
</div>
