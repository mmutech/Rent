<?php

use App\Models\Property;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Component;

new class extends Component
{
    public string $name = '';
    public string $email = '';
    public ?string $phone = null;
    public ?string $address = null;
    public ?string $nin = null;
    public bool $is_active = true;
    public array $property_ids = [];
    public $properties = [];

    public function boot(): void
    {
        abort_unless(auth()->user()?->hasPermissionTo('create-agent'), 403);
    }

    public function mount(): void
    {
        abort_unless(auth()->user()->hasPermissionTo('create-agent'), 403);

        $this->properties = Property::orderBy('title')->get(['id', 'title', 'status']);
    }

    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'phone' => ['nullable', 'string', 'max:20', 'regex:/^\+?[0-9\s\-()]+$/', Rule::unique('users', 'phone')],
            'address' => ['nullable', 'string', 'max:255'],
            'nin' => ['nullable', 'string', 'digits:11', Rule::unique('users', 'nin')],
            'is_active' => ['boolean'],
            'property_ids' => ['array'],
            'property_ids.*' => ['integer', Rule::exists('properties', 'id')],
        ];
    }

    public function save(): void
    {
        abort_unless(auth()->user()->hasPermissionTo('create-agent'), 403);

        $validated = $this->validate();
        $propertyIds = array_map('intval', $validated['property_ids'] ?? []);
        unset($validated['property_ids']);

        DB::transaction(function () use ($validated, $propertyIds): void {
            $user = User::create([
                ...$validated,
                'password' => Hash::make(Str::random(16)),
                'is_verified' => false,
            ]);
            $user->assignRole('Agent');
            $user->managedProperties()->sync($propertyIds);
        });

        session()->flash('success', 'Agent created successfully.');
        if (auth()->user()->can('view-agent')) {
            $this->redirectRoute('agent.index', navigate: true);
        } else {
            $this->redirectRoute('profile.edit', navigate: true);
        }
    }
}; ?>

<div class="flex h-full w-full flex-1 flex-col gap-4">
    <div class="flex items-center justify-between rounded-xl border border-neutral-200 bg-white dark:bg-transparent p-4 dark:border-neutral-700">
        <div>
            <flux:heading size="xl">New Agent</flux:heading>
            <flux:text class="mt-1">Create an agent account.</flux:text>
        </div>
        @can('view-agent')
            <flux:button variant="ghost" icon="arrow-left" :href="route('agent.index')">Back</flux:button>
        @endcan
    </div>

    <div class="rounded-xl border border-neutral-200 bg-white dark:bg-transparent p-4 dark:border-neutral-700">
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

            <div class="rounded-lg border border-neutral-200 bg-white dark:bg-transparent p-4 dark:border-neutral-700" data-test="agent-properties-selector">
                <flux:heading size="md">Managed Properties ({{ count($property_ids) }})</flux:heading>
                <flux:text class="mt-1 text-sm">
                    An agent can manage multiple properties. Select all properties this agent manages.
                </flux:text>

                @if($properties->isEmpty())
                    <flux:text class="mt-3 text-sm text-neutral-500">No properties available yet.</flux:text>
                @else
                    <div class="mt-3 grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-3">
                        @foreach($properties as $property)
                            <label class="flex cursor-pointer items-start gap-2 rounded-md border border-neutral-100 p-2 hover:bg-neutral-50 dark:border-neutral-800 dark:hover:bg-neutral-800/50" wire:key="agent-property-{{ $property->id }}">
                                <input
                                    type="checkbox"
                                    wire:model="property_ids"
                                    value="{{ $property->id }}"
                                    @checked(in_array((string) $property->id, array_map('strval', $property_ids), true))
                                    class="mt-0.5 rounded border-slate-300 text-blue-600 focus:ring-blue-500"
                                />
                                <span class="min-w-0">
                                    <span class="block text-sm font-medium text-neutral-800 dark:text-neutral-200">{{ $property->title }}</span>
                                    <span class="block text-xs text-neutral-500">{{ $property->status }}</span>
                                </span>
                            </label>
                        @endforeach
                    </div>
                @endif

                @error('property_ids')
                    <flux:text class="mt-2 text-sm text-red-600">{{ $message }}</flux:text>
                @enderror
            </div>

            <div class="flex gap-2">
                <flux:button type="submit" variant="primary">Create Agent</flux:button>
                @can('view-agent')
                    <flux:button :href="route('agent.index')" variant="ghost">Cancel</flux:button>
                @endcan
            </div>
        </form>
    </div>
</div>
