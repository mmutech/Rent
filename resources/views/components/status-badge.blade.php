@props([
    'status',
    'colors' => [],
])

@php
$defaultColors = [
    'Active' => 'green',
    'Available' => 'green',
    'Completed' => 'green',
    'Confirmed' => 'green',
    'Paid' => 'green',
    'In Progress' => 'blue',
    'Reserved' => 'amber',
    'Pending (Reserved)' => 'amber',
    'Pending' => 'amber',
    'Draft' => 'amber',
    'Under Maintenance' => 'amber',
    'Under_Maintenance' => 'amber',
    'Medium' => 'amber',
    'Inactive' => 'zinc',
    'Expired' => 'zinc',
    'Low' => 'zinc',
    'Cancelled' => 'red',
    'Failed' => 'red',
    'Overdue' => 'red',
    'Terminated' => 'red',
    'High' => 'red',
];

$color = $colors[$status] ?? $defaultColors[$status] ?? 'zinc';
@endphp

<flux:badge size="sm" rounded :color="$color">
    {{ str_replace('_', ' ', (string) $status) }}
</flux:badge>
