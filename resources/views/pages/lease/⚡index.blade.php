<?php

use App\Models\Lease;
use Flux\Flux;
use Livewire\Component;
use Livewire\WithPagination;

new class extends Component
{
    use WithPagination;

    public string $search = '';
    public string $status = '';
    public ?Lease $selectedLease = null;

    public function boot(): void
    {
        abort_unless(auth()->user()?->hasPermissionTo('view-lease'), 403);
    }

    public function mount(): void
    {
        if (! auth()->user()->hasPermissionTo('view-lease')) {
            abort(403);
        }
    }

    public function getLeasesProperty()
    {
        return Lease::query()
            ->with(['booking.user', 'booking.property'])
            ->when($this->search, function ($q): void {
                $q->where(fn ($qq) => $qq->where('reference_number', 'like', "%{$this->search}%")
                    ->orWhereHas('booking.user', fn ($u) => $u->where('name', 'like', "%{$this->search}%")));
            })
            ->when($this->status !== '', fn ($q) => $q->where('status', $this->status))
            ->latest()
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

    public function clearFilters(): void
    {
        $this->reset('search', 'status');
        $this->resetPage();
    }

    public function confirmDelete(int $id): void
    {
        abort_unless(auth()->user()->hasPermissionTo('delete-lease'), 403);

        $this->selectedLease = Lease::findOrFail($id);
        Flux::modal('delete-lease')->show();
    }

    public function delete(): void
    {
        abort_unless(auth()->user()->hasPermissionTo('delete-lease'), 403);

        if (! $this->selectedLease) {
            return;
        }
        $this->selectedLease->delete();
        Flux::modal('delete-lease')->close();
        $this->selectedLease = null;
        session()->flash('success', 'Lease deleted successfully.');
        $this->resetPage();
    }
};
?>

<x-index-table
    title="Leases"
    description="Manage lease agreements for bookings."
    :count="$this->leases->total()"
    :paginator="$this->leases"
    create-route="lease.create"
    create-label="New Lease"
    search-placeholder="Search lease ref or tenant..."
    :status-options="['Draft' => 'Draft', 'Completed' => 'Completed', 'Terminated' => 'Terminated', 'Expired' => 'Expired']"
    :colspan="6"
    empty-message="No leases found matching your filters."
    :clear-filters="true"
    delete-modal="delete-lease"
    delete-title="Delete Lease"
    :selected-name="$selectedLease?->reference_number"
    delete-label="Delete Lease"
>
    <x-slot:stats>
        <x-stat-card label="Total Leases" :value="Lease::count()" color="blue">
            <flux:icon.document-duplicate class="size-5" />
        </x-stat-card>
        <x-stat-card label="Draft" :value="Lease::where('status', 'Draft')->count()" color="amber">
            <flux:icon.pencil-square class="size-5" />
        </x-stat-card>
        <x-stat-card label="Completed" :value="Lease::where('status', 'Completed')->count()" color="green">
            <flux:icon.check-circle class="size-5" />
        </x-stat-card>
        <x-stat-card label="Closed" :value="Lease::whereIn('status', ['Terminated', 'Expired'])->count()" color="red">
            <flux:icon.x-circle class="size-5" />
        </x-stat-card>
    </x-slot:stats>

    <x-slot:head>
        <tr>
            <th scope="col">Reference</th>
            <th scope="col">Tenant</th>
            <th scope="col">Property</th>
            <th scope="col">Type</th>
            <th scope="col" class="text-center">Status</th>
            <th scope="col" class="text-center">Actions</th>
        </tr>
    </x-slot:head>

    <x-slot:body>
        @foreach ($this->leases as $lease)
            <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/50">
                <td class="font-medium whitespace-nowrap text-slate-900 dark:text-white">
                    <a href="{{ route('lease.show', $lease) }}" class="hover:underline" wire:navigate>{{ $lease->reference_number }}</a>
                </td>
                <td>{{ $lease->booking?->user?->name ?? 'N/A' }}</td>
                <td>{{ $lease->booking?->property?->title ?? 'N/A' }}</td>
                <td>{{ $lease->lease_type }}</td>
                <td class="whitespace-nowrap text-center"><x-status-badge :status="$lease->status" /></td>
                <x-index-actions show-route="lease.show" edit-route="lease.edit" :model="$lease">
                    <x-slot:extra>
                        @can('print-lease')
                            <flux:menu.item icon="printer" :href="route('lease.print', $lease)">Print</flux:menu.item>
                        @endcan
                    </x-slot:extra>
                </x-index-actions>
            </tr>
        @endforeach
    </x-slot:body>
</x-index-table>
