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
    public ?User $selectedAgent = null;

    public function boot(): void
    {
        abort_unless(auth()->user()?->hasPermissionTo('view-agent'), 403);
    }

    public function mount(): void
    {
        if (! auth()->user()->hasPermissionTo('view-agent')) {
            abort(403);
        }
    }

    public function getAgentsProperty()
    {
        return User::query()
            ->role('Agent')
            ->withCount(['agentBookings', 'managedProperties'])
            ->when($this->search, function ($q): void {
                $q->where(fn ($qq) => $qq->where('name', 'like', "%{$this->search}%")
                    ->orWhere('email', 'like', "%{$this->search}%")
                    ->orWhere('phone', 'like', "%{$this->search}%"));
            })
            ->when($this->status !== '', fn ($q) => $q->where('is_active', (bool) $this->status))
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
        abort_unless(auth()->user()->hasPermissionTo('delete-agent'), 403);

        $this->selectedAgent = User::role('Agent')->findOrFail($id);
        Flux::modal('delete-agent')->show();
    }

    public function delete(): void
    {
        abort_unless(auth()->user()->hasPermissionTo('delete-agent'), 403);

        if (! $this->selectedAgent) {
            return;
        }
        if ($this->selectedAgent->agentBookings()->exists()) {
            session()->flash('error', 'This agent has bookings and cannot be deleted.');
            Flux::modal('delete-agent')->close();

            return;
        }
        $this->selectedAgent->delete();
        Flux::modal('delete-agent')->close();
        $this->selectedAgent = null;
        session()->flash('success', 'Agent deleted successfully.');
        $this->resetPage();
    }
};
?>

<x-index-table
    title="Agents"
    description="Manage agents handling bookings and tenant interactions."
    :count="$this->agents->total()"
    :paginator="$this->agents"
    create-route="agent.create"
    create-label="New Agent"
    search-placeholder="Search name, email, phone..."
    :status-options="['1' => 'Active', '0' => 'Inactive']"
    :colspan="7"
    empty-message="No agents found matching your filters."
    :clear-filters="true"
    delete-modal="delete-agent"
    delete-title="Delete Agent"
    :selected-name="$selectedAgent?->name"
    delete-label="Delete Agent"
>
    <x-slot:stats>
        <x-stat-card label="Total Agents" :value="User::role('Agent')->count()" color="blue">
            <flux:icon.user-group class="size-5" />
        </x-stat-card>
        <x-stat-card label="Active" :value="User::role('Agent')->where('is_active', true)->count()" color="green">
            <flux:icon.check-circle class="size-5" />
        </x-stat-card>
        <x-stat-card label="Inactive" :value="User::role('Agent')->where('is_active', false)->count()" color="red">
            <flux:icon.x-circle class="size-5" />
        </x-stat-card>
        <x-stat-card label="Bookings Handled" :value="User::role('Agent')->withCount('agentBookings')->get()->sum('agent_bookings_count')" color="amber">
            <flux:icon.calendar-days class="size-5" />
        </x-stat-card>
    </x-slot:stats>

    <x-slot:head>
        <tr>
            <th scope="col">Name</th>
            <th scope="col">Email</th>
            <th scope="col">Phone</th>
            <th scope="col" class="text-center">Properties</th>
            <th scope="col" class="text-center">Bookings</th>
            <th scope="col" class="text-center">Status</th>
            <th scope="col" class="text-center">Actions</th>
        </tr>
    </x-slot:head>

    <x-slot:body>
        @foreach ($this->agents as $agent)
            <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/50">
                <td>
                    <div class="flex items-center gap-2">
                        <div class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-blue-100 text-blue-600 dark:bg-blue-900/30 dark:text-blue-400">
                            <flux:icon.user-circle class="size-5" />
                        </div>
                        <div class="font-medium text-slate-900 dark:text-white">
                            <a href="{{ route('agent.show', $agent) }}" class="hover:underline" wire:navigate>{{ $agent->name }}</a>
                        </div>
                    </div>
                </td>
                <td>{{ $agent->email }}</td>
                <td class="whitespace-nowrap">{{ $agent->phone ?? '-' }}</td>
                <td class="whitespace-nowrap text-center font-medium">{{ number_format($agent->managed_properties_count) }}</td>
                <td class="whitespace-nowrap text-center font-medium">{{ number_format($agent->agent_bookings_count) }}</td>
                <td class="whitespace-nowrap text-center">
                    <x-status-badge :status="$agent->is_active ? 'Active' : 'Inactive'" />
                </td>
                <x-index-actions show-route="agent.show" edit-route="agent.edit" :model="$agent" />
            </tr>
        @endforeach
    </x-slot:body>
</x-index-table>
