<?php

use App\Models\Property;
use Flux\Flux;
use Livewire\Component;
use Livewire\WithPagination;

new class extends Component
{
    use WithPagination;

    public string $search = '';
    public string $status = '';
    public string $sortField = 'created_at';
    public string $sortDirection = 'desc';

    public ?Property $selectedProperty = null;

    protected $queryString = [
        'search' => ['except' => ''],
        'status' => ['except' => ''],
        'sortField' => ['except' => 'created_at'],
        'sortDirection' => ['except' => 'desc'],
    ];

    public function boot(): void
    {
        abort_unless(auth()->user()?->hasPermissionTo('view-property'), 403);
    }

    public function mount(): void
    {
        if (! auth()->user()->hasPermissionTo('view-property')) {
            abort(403);
        }
    }

    public function getPropertiesProperty()
    {
        return Property::with(['compound', 'category'])
            ->when($this->search, function ($query): void {
                $query->where(function ($q): void {
                    $q->where('title', 'like', "%{$this->search}%")
                        ->orWhere('amount', 'like', "%{$this->search}%");
                });
            })
            ->when($this->status !== '', fn ($query) => $query->where('status', $this->status))
            ->orderBy($this->sortField, $this->sortDirection)
            ->paginate(10);
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingStatus(): void
    {
        $this->resetPage();
    }

    public function sortBy(string $field): void
    {
        if (! in_array($field, ['id', 'compound_id', 'title', 'amount', 'status', 'created_at'], true)) {
            return;
        }

        if ($this->sortField === $field) {
            $this->sortDirection = $this->sortDirection === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sortField = $field;
            $this->sortDirection = 'asc';
        }
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'status', 'sortField', 'sortDirection');
        $this->resetPage();
    }

    public function confirmDelete(int $id): void
    {
        abort_unless(auth()->user()->hasPermissionTo('delete-property'), 403);

        $this->selectedProperty = Property::findOrFail($id);
        Flux::modal('delete-property')->show();
    }

    public function delete(): void
    {
        abort_unless(auth()->user()->hasPermissionTo('delete-property'), 403);

        if (! $this->selectedProperty) {
            return;
        }

        if ($this->selectedProperty->booking()->exists()) {
            session()->flash('error', 'This property contains bookings and cannot be deleted.');
            Flux::modal('delete-property')->close();

            return;
        }

        $this->selectedProperty->delete();
        Flux::modal('delete-property')->close();

        session()->flash('success', 'Property deleted successfully.');

        $this->reset('selectedProperty');
        $this->resetPage();
    }
};
?>

<x-index-table
    title="Properties"
    description="Manage all property units and their availability."
    :count="$this->properties->total()"
    :paginator="$this->properties"
    create-route="property.create"
    create-label="New Property"
    search-placeholder="Search by title, amount..."
    :status-options="[
        'Available' => 'Available',
        'Reserved' => 'Reserved',
        'Occupied' => 'Occupied',
        'Under_Maintenance' => 'Under Maintenance',
    ]"
    :colspan="6"
    empty-message="No properties found matching your filters."
    :clear-filters="true"
    delete-modal="delete-property"
    delete-title="Delete Property"
    :selected-name="$selectedProperty?->title"
    delete-label="Delete Property"
>
    <x-slot:stats>
        <x-stat-card label="Total Units" :value="Property::count()" color="blue">
            <flux:icon.home-modern class="size-5" />
        </x-stat-card>
        <x-stat-card label="Available" :value="Property::where('status', 'Available')->count()" color="green">
            <flux:icon.check-circle class="size-5" />
        </x-stat-card>
        <x-stat-card label="Reserved" :value="Property::where('status', 'Reserved')->count()" color="amber">
            <flux:icon.clock class="size-5" />
        </x-stat-card>
        <x-stat-card label="Total Occupied" :value="Property::where('status', 'Occupied')->count()" color="purple">
            <flux:icon.user-group class="size-5" />
        </x-stat-card>
    </x-slot:stats>

    <x-slot:head>
        <tr>
            <x-index-sort-header field="id" label="#" :sort-field="$sortField" :sort-direction="$sortDirection" align="center" />
            <x-index-sort-header field="compound_id" label="Compound" :sort-field="$sortField" :sort-direction="$sortDirection" />
            <x-index-sort-header field="title" label="Title" :sort-field="$sortField" :sort-direction="$sortDirection" />
            <x-index-sort-header field="amount" label="Amount" :sort-field="$sortField" :sort-direction="$sortDirection" />
            <x-index-sort-header field="status" label="Status" :sort-field="$sortField" :sort-direction="$sortDirection" align="center" />
            <th scope="col" class="text-center">Actions</th>
        </tr>
    </x-slot:head>

    <x-slot:body>
        @foreach ($this->properties as $property)
            <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/50">
                <td class="whitespace-nowrap text-slate-500 dark:text-slate-400">{{ $loop->iteration }}</td>
                <td>
                    <div class="flex items-center gap-2">
                        <div class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-blue-100 text-blue-600 dark:bg-blue-900/30 dark:text-blue-400">
                            <flux:icon.home-modern class="size-5" />
                        </div>
                        <div class="min-w-0">
                            <div class="font-medium text-slate-900 dark:text-white">{{ $property->compound?->name ?? 'N/A' }}</div>
                            @if ($property->category?->name)
                                <div class="text-xs text-slate-500 dark:text-slate-400">{{ $property->category->name }}</div>
                            @endif
                        </div>
                    </div>
                </td>
                <td>
                    <a href="{{ route('property.show', $property) }}" class="font-medium hover:underline" wire:navigate>{{ Str::limit($property->title, 30) }}</a>
                </td>
                <td class="whitespace-nowrap font-medium">₦{{ number_format((float) $property->amount, 2) }}</td>
                <td class="whitespace-nowrap text-center"><x-status-badge :status="$property->status" /></td>
                <x-index-actions show-route="property.show" edit-route="property.edit" :model="$property" />
            </tr>
        @endforeach
    </x-slot:body>
</x-index-table>
