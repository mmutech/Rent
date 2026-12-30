<?php

use App\Models\Compound;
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

    public ?Compound $selectedCompound = null;

    protected $queryString = [
        'search' => ['except' => ''],
        'status' => ['except' => ''],
        'sortField' => ['except' => 'created_at'],
        'sortDirection' => ['except' => 'desc'],
    ];

    public function boot(): void
    {
        abort_unless(auth()->user()?->hasPermissionTo('view-compound'), 403);
    }

    public function mount(): void
    {
        if (! auth()->user()->hasPermissionTo('view-compound')) {
            abort(403);
        }
    }

    public function getCompoundsProperty()
    {
        return Compound::query()
            ->when($this->search, function ($query): void {
                $query->where(function ($q): void {
                    $q->where('name', 'like', "%{$this->search}%")
                        ->orWhere('address', 'like', "%{$this->search}%")
                        ->orWhere('city', 'like', "%{$this->search}%")
                        ->orWhere('state', 'like', "%{$this->search}%");
                });
            })
            ->when($this->status !== '', fn ($query) => $query->where('is_active', (bool) $this->status))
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
        if (! in_array($field, ['id', 'name', 'address', 'city', 'total_properties', 'is_active', 'created_at'], true)) {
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
        abort_unless(auth()->user()->hasPermissionTo('delete-compound'), 403);

        $this->selectedCompound = Compound::findOrFail($id);
        Flux::modal('delete-compound')->show();
    }

    public function delete(): void
    {
        abort_unless(auth()->user()->hasPermissionTo('delete-compound'), 403);

        if (! $this->selectedCompound) {
            return;
        }

        if ($this->selectedCompound->properties()->exists()) {
            session()->flash('error', 'This compound contains properties and cannot be deleted.');
            Flux::modal('delete-compound')->close();

            return;
        }

        $this->selectedCompound->delete();
        Flux::modal('delete-compound')->close();

        session()->flash('success', 'Compound deleted successfully.');

        $this->reset('selectedCompound');
        $this->resetPage();
    }
};
?>

<x-index-table
    title="Compounds"
    description="Manage all compounds where properties are located."
    :count="$this->compounds->total()"
    :paginator="$this->compounds"
    create-route="compound.create"
    create-label="New Compound"
    search-placeholder="Search by name, address, city, or state..."
    :status-options="['1' => 'Active', '0' => 'Inactive']"
    :colspan="7"
    empty-message="No compounds found matching your filters."
    :clear-filters="true"
    delete-modal="delete-compound"
    delete-title="Delete Compound"
    :selected-name="$selectedCompound?->name"
    delete-label="Delete Compound"
>
    <x-slot:stats>
        <x-stat-card label="Total Compounds" :value="Compound::count()" color="blue">
            <flux:icon.building-office-2 class="size-5" />
        </x-stat-card>
        <x-stat-card label="Active" :value="Compound::where('is_active', true)->count()" color="green">
            <flux:icon.check-circle class="size-5" />
        </x-stat-card>
        <x-stat-card label="Inactive" :value="Compound::where('is_active', false)->count()" color="red">
            <flux:icon.x-circle class="size-5" />
        </x-stat-card>
        <x-stat-card label="Total Units" :value="number_format(Compound::sum('total_properties'))" color="purple">
            <flux:icon.home-modern class="size-5" />
        </x-stat-card>
    </x-slot:stats>

    <x-slot:head>
        <tr>
            <x-index-sort-header field="id" label="#" :sort-field="$sortField" :sort-direction="$sortDirection" align="center" />
            <x-index-sort-header field="name" label="Name" :sort-field="$sortField" :sort-direction="$sortDirection" />
            <x-index-sort-header field="address" label="Address" :sort-field="$sortField" :sort-direction="$sortDirection" />
            <x-index-sort-header field="city" label="City" :sort-field="$sortField" :sort-direction="$sortDirection" />
            <x-index-sort-header field="total_properties" label="Property" :sort-field="$sortField" :sort-direction="$sortDirection" align="center" />
            <x-index-sort-header field="is_active" label="Status" :sort-field="$sortField" :sort-direction="$sortDirection" align="center" />
            <th scope="col" class="text-center">Actions</th>
        </tr>
    </x-slot:head>

    <x-slot:body>
        @foreach ($this->compounds as $compound)
            <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/50">
                <td class="whitespace-nowrap text-slate-500 dark:text-slate-400">{{ $loop->iteration }}</td>
                <td>
                    <div class="flex items-center gap-2">
                        <div class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-blue-100 text-blue-600 dark:bg-blue-900/30 dark:text-blue-400">
                            <flux:icon.building-office-2 class="size-5" />
                        </div>
                        <div class="min-w-0">
                            <div class="font-medium text-slate-900 dark:text-white">
                                <a href="{{ route('compound.show', $compound) }}" class="hover:underline" wire:navigate>{{ $compound->name }}</a>
                            </div>
                            @if ($compound->landmark)
                                <div class="text-xs text-slate-500 dark:text-slate-400">{{ $compound->landmark }}</div>
                            @endif
                        </div>
                    </div>
                </td>
                <td>{{ Str::limit($compound->address, 30) }}</td>
                <td>{{ $compound->city ?? '-' }}</td>
                <td class="whitespace-nowrap text-center">
                    <span class="font-medium">{{ number_format($compound->total_properties) }}</span>
                    @if ($compound->total_properties > 0)
                        <span class="text-xs text-slate-400">units</span>
                    @endif
                </td>
                <td class="whitespace-nowrap text-center">
                    <x-status-badge :status="$compound->is_active ? 'Active' : 'Inactive'" />
                </td>
                <x-index-actions show-route="compound.show" edit-route="compound.edit" :model="$compound" />
            </tr>
        @endforeach
    </x-slot:body>
</x-index-table>
