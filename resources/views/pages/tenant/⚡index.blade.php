<?php

use App\Models\User;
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

    public ?User $selectedTenant = null;

    protected $queryString = [
        'search' => ['except' => ''],
        'status' => ['except' => ''],
        'sortField' => ['except' => 'created_at'],
        'sortDirection' => ['except' => 'desc'],
    ];

    public function boot(): void
    {
        abort_unless(auth()->user()?->hasPermissionTo('view-tenant'), 403);
    }

    public function mount(): void
    {
        if (! auth()->user()->hasPermissionTo('view-tenant')) {
            abort(403);
        }
    }

    public function getTenantsProperty()
    {
        return User::query()
            ->withCount('bookings')
            ->role('Tenant')
            ->when($this->search, function ($query): void {
                $query->where(function ($q): void {
                    $q->where('name', 'like', "%{$this->search}%")
                        ->orWhere('email', 'like', "%{$this->search}%")
                        ->orWhere('phone', 'like', "%{$this->search}%")
                        ->orWhere('nin', 'like', "%{$this->search}%");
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
        if (! in_array($field, ['id', 'name', 'email', 'phone', 'is_active', 'created_at'], true)) {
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
        abort_unless(auth()->user()->hasPermissionTo('delete-tenant'), 403);

        $this->selectedTenant = User::findOrFail($id);
        Flux::modal('delete-tenant')->show();
    }

    public function delete(): void
    {
        abort_unless(auth()->user()->hasPermissionTo('delete-tenant'), 403);

        if (! $this->selectedTenant) {
            return;
        }

        if ($this->selectedTenant->bookings()->exists()) {
            session()->flash('error', 'This tenant contains bookings and cannot be deleted.');
            Flux::modal('delete-tenant')->close();

            return;
        }

        $this->selectedTenant->delete();
        Flux::modal('delete-tenant')->close();

        session()->flash('success', 'Tenant deleted successfully.');

        $this->reset('selectedTenant');
        $this->resetPage();
    }
};
?>

<x-index-table
    title="Tenants"
    description="Manage all tenants and their booking activity."
    :count="$this->tenants->total()"
    :paginator="$this->tenants"
    create-route="tenant.create"
    create-label="New Tenant"
    search-placeholder="Search by name, email, phone, or nin..."
    :status-options="['1' => 'Active', '0' => 'Inactive']"
    :colspan="7"
    empty-message="No tenants found matching your filters."
    :clear-filters="true"
    delete-modal="delete-tenant"
    delete-title="Delete Tenant"
    :selected-name="$selectedTenant?->name"
    delete-label="Delete Tenant"
>
    <x-slot:stats>
        <x-stat-card label="Total Tenants" :value="User::role('Tenant')->count()" color="blue">
            <flux:icon.user-group class="size-5" />
        </x-stat-card>
        <x-stat-card label="Active" :value="User::role('Tenant')->where('is_active', true)->count()" color="green">
            <flux:icon.check-circle class="size-5" />
        </x-stat-card>
        <x-stat-card label="Inactive" :value="User::role('Tenant')->where('is_active', false)->count()" color="red">
            <flux:icon.x-circle class="size-5" />
        </x-stat-card>
        <x-stat-card label="With Bookings" :value="User::role('Tenant')->has('bookings')->count()" color="amber">
            <flux:icon.calendar-days class="size-5" />
        </x-stat-card>
    </x-slot:stats>

    <x-slot:head>
        <tr>
            <x-index-sort-header field="id" label="#" :sort-field="$sortField" :sort-direction="$sortDirection" align="center" />
            <x-index-sort-header field="name" label="Name" :sort-field="$sortField" :sort-direction="$sortDirection" />
            <x-index-sort-header field="email" label="Email" :sort-field="$sortField" :sort-direction="$sortDirection" />
            <x-index-sort-header field="phone" label="Phone Number" :sort-field="$sortField" :sort-direction="$sortDirection" />
            <th scope="col" class="text-center">Bookings</th>
            <x-index-sort-header field="is_active" label="Status" :sort-field="$sortField" :sort-direction="$sortDirection" align="center" />
            <th scope="col" class="text-center">Actions</th>
        </tr>
    </x-slot:head>

    <x-slot:body>
        @foreach ($this->tenants as $tenant)
            <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/50">
                <td class="whitespace-nowrap text-slate-500 dark:text-slate-400">{{ $loop->iteration }}</td>
                <td>
                    <div class="flex items-center gap-2">
                        <div class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-blue-100 text-blue-600 dark:bg-blue-900/30 dark:text-blue-400">
                            <flux:icon.user-circle class="size-5" />
                        </div>
                        <div class="font-medium text-slate-900 dark:text-white">
                            <a href="{{ route('tenant.show', $tenant) }}" class="hover:underline" wire:navigate>{{ $tenant->name }}</a>
                        </div>
                    </div>
                </td>
                <td>{{ Str::limit($tenant->email, 30) }}</td>
                <td class="whitespace-nowrap">{{ $tenant->phone ?? '-' }}</td>
                <td class="whitespace-nowrap text-center font-medium">{{ number_format($tenant->bookings_count) }}</td>
                <td class="whitespace-nowrap text-center">
                    <x-status-badge :status="$tenant->is_active ? 'Active' : 'Inactive'" />
                </td>
                <x-index-actions show-route="tenant.show" edit-route="tenant.edit" :model="$tenant" />
            </tr>
        @endforeach
    </x-slot:body>
</x-index-table>
