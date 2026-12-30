@props([
    'field',
    'label',
    'sortField' => 'created_at',
    'sortDirection' => 'desc',
    'align' => 'left',
])

@php
$alignment = match ($align) {
    'center' => 'text-center',
    'right' => 'text-right',
    default => 'text-left',
};
$isSorted = $sortField === $field;
$ariaSort = ! $isSorted ? 'none' : ($sortDirection === 'asc' ? 'ascending' : 'descending');
@endphp

<th class="{{ $alignment }}" scope="col" aria-sort="{{ $ariaSort }}">
    <button
        type="button"
        wire:click="sortBy('{{ $field }}')"
        class="inline-flex items-center gap-1 hover:text-slate-900 dark:hover:text-white"
    >
        {{ $label }}
        @if ($isSorted)
            <span aria-hidden="true">{{ $sortDirection === 'asc' ? '↑' : '↓' }}</span>
            <span class="sr-only">Sorted {{ $ariaSort }}</span>
        @endif
    </button>
</th>
