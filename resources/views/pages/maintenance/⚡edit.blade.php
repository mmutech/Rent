<?php

use App\Models\MaintenanceRequest;
use App\Models\Property;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

new class extends Component
{
    public MaintenanceRequest $maintenance;
    public ?int $unit_id = null;
    public ?int $user_id = null;
    public string $request_type = 'Other';
    public string $description = '';
    public string $priority = 'Medium';
    public string $status = 'Pending';
    public ?string $request_date = null;
    public ?string $completion_date = null;
    public $properties = [];
    public $users = [];

    public function boot(): void
    {
        abort_unless(auth()->user()?->hasPermissionTo('update-maintenance-request'), 403);
    }

    public function mount(MaintenanceRequest $maintenance): void
    {
        if (! auth()->user()->hasPermissionTo('update-maintenance-request')) abort(403);
        $this->maintenance = $maintenance;
        $this->unit_id = $maintenance->unit_id;
        $this->user_id = $maintenance->user_id;
        $this->request_type = $maintenance->request_type;
        $this->description = $maintenance->description;
        $this->priority = $maintenance->priority;
        $this->status = $maintenance->status;
        $this->request_date = $maintenance->request_date?->format('Y-m-d');
        $this->completion_date = $maintenance->completion_date?->format('Y-m-d');
        $this->properties = Property::orderBy('title')->get(['id', 'title']);
        $this->users = User::orderBy('name')->get(['id', 'name']);
    }

    protected function rules(): array
    {
        return [
            'unit_id' => ['required', 'exists:properties,id'],
            'user_id' => ['required', 'exists:users,id'],
            'request_type' => ['required', 'in:Plumbing,Electrical,Other'],
            'description' => ['required', 'string', 'max:2000'],
            'priority' => ['required', 'in:Low,Medium,High'],
            'status' => ['required', 'in:Pending,In Progress,Completed'],
            'request_date' => ['required', 'date'],
            'completion_date' => ['nullable', 'date', 'after_or_equal:request_date'],
        ];
    }

    public function save(): void
    {
        abort_unless(auth()->user()->hasPermissionTo('update-maintenance-request'), 403);

        $validated = $this->validate();
        DB::transaction(fn () => $this->maintenance->update($validated));
        session()->flash('success', 'Maintenance request updated successfully.');
        if (auth()->user()->can('view-maintenance-request')) {
            $this->redirectRoute('maintenance.show', $this->maintenance, navigate: true);
        } else {
            $this->redirectRoute('profile.edit', navigate: true);
        }
    }
};
?>

<div class="flex h-full w-full flex-1 flex-col gap-4">
    <div class="flex items-center justify-between rounded-xl border border-neutral-200 bg-white dark:bg-transparent p-4 dark:border-neutral-700">
        <div><flux:heading size="xl">Edit Maintenance Request</flux:heading><flux:text class="mt-1">{{ $maintenance->request_number }}</flux:text></div>
        @can('view-maintenance-request')
            <flux:button variant="ghost" icon="arrow-left" :href="route('maintenance.show', $maintenance)">Back</flux:button>
        @endcan
    </div>
    <div class="rounded-xl border border-neutral-200 bg-white dark:bg-transparent p-4 dark:border-neutral-700">
        <form wire:submit.prevent="save" class="space-y-4">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <flux:select wire:model.live="unit_id" label="Property" required>@foreach($properties as $property)<flux:select.option value="{{ $property->id }}">{{ $property->title }}</flux:select.option>@endforeach</flux:select>
                <flux:select wire:model.live="user_id" label="Reported By" required>@foreach($users as $u)<flux:select.option value="{{ $u->id }}">{{ $u->name }}</flux:select.option>@endforeach</flux:select>
                <flux:select wire:model.live="request_type" label="Type" required><flux:select.option value="Plumbing">Plumbing</flux:select.option><flux:select.option value="Electrical">Electrical</flux:select.option><flux:select.option value="Other">Other</flux:select.option></flux:select>
                <flux:select wire:model.live="priority" label="Priority" required><flux:select.option value="Low">Low</flux:select.option><flux:select.option value="Medium">Medium</flux:select.option><flux:select.option value="High">High</flux:select.option></flux:select>
                <flux:select wire:model.live="status" label="Status" required><flux:select.option value="Pending">Pending</flux:select.option><flux:select.option value="In Progress">In Progress</flux:select.option><flux:select.option value="Completed">Completed</flux:select.option></flux:select>
                <flux:input wire:model.live="request_date" type="date" label="Request Date" required />
                <flux:input wire:model.live="completion_date" type="date" label="Completion Date" />
            </div>
            <flux:textarea wire:model.live="description" label="Description" rows="4" required />
            <div class="flex gap-2"><flux:button type="submit" variant="primary">Update Request</flux:button>@can('view-maintenance-request')<flux:button :href="route('maintenance.show', $maintenance)" variant="ghost">Cancel</flux:button>@endcan</div>
        </form>
    </div>
</div>