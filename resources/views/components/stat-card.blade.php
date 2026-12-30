@props([
    'label',
    'value',
    'color' => 'blue',
])

@php
$iconColors = [
    'blue' => 'bg-blue-100 text-blue-600 dark:bg-blue-900/30 dark:text-blue-400',
    'green' => 'bg-green-100 text-green-600 dark:bg-green-900/30 dark:text-green-400',
    'purple' => 'bg-purple-100 text-purple-600 dark:bg-purple-900/30 dark:text-purple-400',
    'red' => 'bg-red-100 text-red-600 dark:bg-red-900/30 dark:text-red-400',
    'amber' => 'bg-amber-100 text-amber-600 dark:bg-amber-900/30 dark:text-amber-400',
    'zinc' => 'bg-zinc-100 text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300',
];
@endphp

<div class="flex items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white p-3 dark:border-slate-800 dark:bg-slate-900 sm:p-4">
    <div class="min-w-0">
        <p class="truncate text-xs font-medium text-slate-500 dark:text-slate-400 sm:text-sm">{{ $label }}</p>
        <p class="mt-1 truncate text-xl font-semibold text-slate-900 dark:text-white sm:text-2xl">{{ $value }}</p>
    </div>
    <div class="{{ $iconColors[$color] ?? $iconColors['blue'] }} flex size-9 shrink-0 items-center justify-center rounded-full sm:size-11">
        {{ $slot }}
    </div>
</div>
