<?php

use App\Models\MaintenanceRequest;
use Flux\Flux;
use Livewire\Component;
use Livewire\WithPagination;

new class extends Component
{
    use WithPagination;

    public string $search = '';
    public string $status = '';
    public ?MaintenanceRequest $selectedRequest = null;

    public function boot(): void
    {
        abort_unless(auth()->user()?->hasPermissionTo('view-maintenance-request'), 403);
    }

    public function mount(): void
    {
        if (! auth()->user()->hasPermissionTo('view-maintenance-request')) {
            abort(403);
        }
    }

    public function getRequestsProperty()
    {
        return MaintenanceRequest::query()
            ->with(['property', 'user'])
            ->when($this->search, function ($query): void {
                $query->where(function ($q): void {
                    $q->where('request_number', 'like', "%{$this->search}%")
                        ->orWhere('description', 'like', "%{$this->search}%")
                        ->orWhereHas('property', fn ($p) => $p->where('title', 'like', "%{$this->search}%"));
                });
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
        abort_unless(auth()->user()->hasPermissionTo('delete-maintenance-request'), 403);

        $this->selectedRequest = MaintenanceRequest::findOrFail($id);
        Flux::modal('delete-maintenance')->show();
    }

    public function delete(): void
    {
        abort_unless(auth()->user()->hasPermissionTo('delete-maintenance-request'), 403);

        if (! $this->selectedRequest) {
            return;
        }
        $this->selectedRequest->delete();
        Flux::modal('delete-maintenance')->close();
        $this->selectedRequest = null;
        session()->flash('success', 'Maintenance request deleted successfully.');
        $this->resetPage();
    }
};
?>

<x-index-table
    title="Maintenance Requests"
    description="Track and manage property maintenance issues."
    :count="$this->requests->total()"
    :paginator="$this->requests"
    create-route="maintenance.create"
    create-label="New Request"
    search-placeholder="Search request no, property, description..."
    :status-options="['Pending' => 'Pending', 'In Progress' => 'In Progress', 'Completed' => 'Completed']"
    :colspan="8"
    empty-message="No maintenance requests found matching your filters."
    :clear-filters="true"
    delete-modal="delete-maintenance"
    delete-title="Delete Request"
    :selected-name="$selectedRequest?->request_number"
    delete-label="Delete Request"
>
    <x-slot:stats>
        <x-stat-card label="Total Requests" :value="MaintenanceRequest::count()" color="blue">
            <flux:icon.wrench-screwdriver class="size-5" />
        </x-stat-card>
        <x-stat-card label="Pending" :value="MaintenanceRequest::where('status', 'Pending')->count()" color="amber">
            <flux:icon.clock class="size-5" />
        </x-stat-card>
        <x-stat-card label="In Progress" :value="MaintenanceRequest::where('status', 'In Progress')->count()" color="purple">
            <flux:icon.arrow-path class="size-5" />
        </x-stat-card>
        <x-stat-card label="Completed" :value="MaintenanceRequest::where('status', 'Completed')->count()" color="green">
            <flux:icon.check-circle class="size-5" />
        </x-stat-card>
    </x-slot:stats>

    <x-slot:head>
        <tr>
            <th scope="col">Request #</th>
            <th scope="col">Property</th>
            <th scope="col">Type</th>
            <th scope="col" class="text-center">Priority</th>
            <th scope="col" class="text-center">Status</th>
            <th scope="col">Reported By</th>
            <th scope="col">Date</th>
            <th scope="col" class="text-center">Actions</th>
        </tr>
    </x-slot:head>

    <x-slot:body>
        @foreach ($this->requests as $request)
            <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/50">
                <td class="font-medium whitespace-nowrap text-slate-900 dark:text-white">
                    <a href="{{ route('maintenance.show', $request) }}" class="hover:underline" wire:navigate>{{ $request->request_number }}</a>
                </td>
                <td>{{ $request->property?->title ?? 'N/A' }}</td>
                <td>{{ $request->request_type }}</td>
                <td class="whitespace-nowrap text-center"><x-status-badge :status="$request->priority" /></td>
                <td class="whitespace-nowrap text-center"><x-status-badge :status="$request->status" /></td>
                <td>{{ $request->user?->name ?? 'N/A' }}</td>
                <td class="whitespace-nowrap">{{ $request->request_date?->format('M d, Y') }}</td>
                <x-index-actions show-route="maintenance.show" edit-route="maintenance.edit" :model="$request" />
            </tr>
        @endforeach
    </x-slot:body>
</x-index-table>
