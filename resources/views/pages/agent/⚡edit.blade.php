<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Component;

new class extends Component
{
    public User $agent;
    public string $name = '';
    public string $email = '';
    public ?string $phone = null;
    public ?string $address = null;
    public ?string $nin = null;
    public bool $is_active = true;

    public function boot(): void
    {
        abort_unless(auth()->user()?->hasPermissionTo('update-agent'), 403);
    }

    public function mount(User $agent): void
    {
        abort_unless(auth()->user()->hasPermissionTo('update-agent'), 403);
        abort_unless($agent->hasRole('Agent'), 403);

        $this->agent = $agent;
        $this->fill($agent->only(['name', 'email', 'phone', 'address', 'nin', 'is_active']));
    }

    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($this->agent->id)],
            'phone' => ['nullable', 'string', 'max:20', 'regex:/^\+?[0-9\s\-()]+$/', Rule::unique('users', 'phone')->ignore($this->agent->id)],
            'address' => ['nullable', 'string', 'max:255'],
            'nin' => ['nullable', 'string', 'digits:11', Rule::unique('users', 'nin')->ignore($this->agent->id)],
            'is_active' => ['boolean'],
        ];
    }

    public function save(): void
    {
        abort_unless(auth()->user()->hasPermissionTo('update-agent'), 403);

        $validated = $this->validate();

        DB::transaction(fn () => $this->agent->update($validated));

        session()->flash('success', 'Agent updated successfully.');
        if (auth()->user()->can('view-agent')) {
            $this->redirectRoute('agent.show', $this->agent, navigate: true);
        } else {
            $this->redirectRoute('profile.edit', navigate: true);
        }
    }
}; ?>

<div class="flex h-full w-full flex-1 flex-col gap-4">
    <div class="flex items-center justify-between rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
        <div>
            <flux:heading size="xl">Edit Agent</flux:heading>
            <flux:text class="mt-1">{{ $agent->name }}</flux:text>
        </div>
        @can('view-agent')
            <flux:button variant="ghost" icon="arrow-left" :href="route('agent.show', $agent)">Back</flux:button>
        @endcan
    </div>

    <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
        <form wire:submit.prevent="save" class="space-y-4">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <flux:input wire:model.live="name" label="Full Name" required />
                <flux:input wire:model.live="email" label="Email" type="email" required />
                <flux:input wire:model.live="phone" label="Phone" />
                <flux:input wire:model.live="nin" label="NIN" />
                <div class="sm:col-span-2">
                    <flux:input wire:model.live="address" label="Address" />
                </div>
                <flux:switch wire:model.live="is_active" label="Active" />
            </div>
            <div class="flex gap-2">
                <flux:button type="submit" variant="primary">Update Agent</flux:button>
                @can('view-agent')
                    <flux:button :href="route('agent.show', $agent)" variant="ghost">Cancel</flux:button>
                @endcan
            </div>
        </form>
    </div>
</div>
