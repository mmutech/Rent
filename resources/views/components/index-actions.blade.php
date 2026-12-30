@props([
    'showRoute',
    'editRoute',
    'model',
    'deleteAction' => 'confirmDelete',
])

@php
    $resource = \Illuminate\Support\Str::before($showRoute, '.');
    $permissionResource = match ($resource) {
        'maintenance' => 'maintenance-request',
        default => $resource,
    };
@endphp

<td class="whitespace-nowrap text-center">
    <flux:dropdown position="bottom" align="end">
        <flux:button size="sm" icon="ellipsis-vertical" variant="ghost" label="Actions" />

        <flux:menu>
            @can('view-'.$permissionResource)
                <flux:menu.item icon="eye" :href="route($showRoute, $model)">
                    View Details
                </flux:menu.item>
            @endcan
            @can('update-'.$permissionResource)
                <flux:menu.item icon="pencil-square" :href="route($editRoute, $model)">
                    Edit
                </flux:menu.item>
            @endcan
            {{ $extra ?? '' }}
            @can('delete-'.$permissionResource)
                <flux:menu.separator />
                <flux:menu.item
                    variant="danger"
                    icon="trash"
                    wire:click="{{ $deleteAction }}({{ $model->id }})"
                >
                    Delete
                </flux:menu.item>
            @endcan
        </flux:menu>
    </flux:dropdown>
</td>
