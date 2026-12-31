<?php

use App\Models\Property;
use App\Models\Compound;
use App\Models\PropertyCategory;
use App\Models\PropertyImage;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Component;
use Livewire\WithFileUploads;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;

new class extends Component
{
    use WithFileUploads, AuthorizesRequests;

    public string $title = '';
    public ?string $description = null;
    public ?float $amount = null;
    public ?int $bedrooms = null;
    public ?int $bathrooms = null;
    public ?int $kitchens = null;
    public ?int $living_rooms = null;
    public ?int $parking_spaces = null;
    public string $status = 'Available'; // Default status

    public ?int $compound_id = null;
    public ?int $category_id = null;

    // Image fields
    public $images = [];
    public $tempPrimaryImageIndex = 0;
    public $maxImages = 10;
    public $maxFileSize = 2048; // 2MB

    // For dropdowns
    public $compounds = [];
    public $categories = [];
    public $agents = [];
    public array $agent_ids = [];

    protected function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string'],
            'amount' => ['required', 'numeric', 'min:0'],
            'bedrooms' => ['required', 'integer', 'min:0'],
            'bathrooms' => ['required', 'integer', 'min:0'],
            'kitchens' => ['required', 'integer', 'min:0'],
            'living_rooms' => ['required', 'integer', 'min:0'],
            'parking_spaces' => ['required', 'integer', 'min:0'],
            'status' => ['required', 'string', 'in:Available,Occupied,Reserved,Under_Maintenance'],
            'compound_id' => ['required', 'exists:compounds,id'],
            'category_id' => ['required', 'exists:property_categories,id'],
            'agent_ids' => [
                'array',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (! is_array($value) || $value === []) {
                        return;
                    }

                    $ids = array_values(array_unique(array_map('intval', $value)));

                    if (User::role('Agent')->whereIn('id', $ids)->count() !== count($ids)) {
                        $fail('Only users with the Agent role can be assigned to a property.');
                    }
                },
            ],
            'agent_ids.*' => ['integer', 'exists:users,id'],
            'images' => ['required', 'array', 'min:1', 'max:10'], // ✅ At least 1 image required
            'images.*' => ['image', 'max:' . $this->maxFileSize], // Max 10 images
        ];
    }

    protected function messages(): array
    {
        return [
            'title.required' => 'Unit title is required.',
            'description.required' => 'Please provide a description.',
            'amount.required' => 'Unit amount is required.',
            'amount.numeric' => 'Amount must be a valid number.',
            'bedrooms.required' => 'Number of bedrooms is required.',
            'bathrooms.required' => 'Number of bathrooms is required.',
            'kitchens.required' => 'Number of kitchens is required.',
            'living_rooms.required' => 'Number of living rooms is required.',
            'parking_spaces.required' => 'Number of parking spaces is required.',
            'status.required' => 'Status is required.',
            'status.in' => 'Invalid status selected.',
            'compound_id' => 'Compound is required',
            'compound_id.exists' => 'Selected compound does not exist.',
            'category_id' => 'Category is required',
            'category_id.exists' => 'Selected property category does not exist.',
            'images.required' => 'Please upload at least one image.',
            'images.min' => 'Please upload at least one image.',
            'images.max' => 'You can upload a maximum of 10 images.',
            'images.*.image' => 'Each file must be an image.',
            'images.*.max' => 'Each image must not exceed 2MB.',
        ];
    }

    public function createProperty(): void
    {
        abort_unless(auth()->user()->hasPermissionTo('create-property'), 403);

        $validated = $this->validate();

        $validated['created_by'] = Auth::id();
        $agentIds = array_map('intval', $validated['agent_ids'] ?? []);
        unset($validated['agent_ids']);

        DB::transaction(function () use ($validated, $agentIds) {
            $property = Property::create($validated);
            $property->agents()->sync($agentIds);

            // Handle image uploads
            if (!empty($this->images)) {
                foreach ($this->images as $index => $image) {
                    $path = $image->store('properties/' . $property->id, 'public');
                    
                    PropertyImage::create([
                        'property_id' => $property->id, // Assuming this links to property
                        'image_path' => $path,
                        'is_primary' => ($index === $this->tempPrimaryImageIndex),
                    ]);
                }
            }
        });

        session()->flash('success', 'Property created successfully.');

        if (auth()->user()->can('view-property')) {
            $this->redirectRoute('property.index', navigate: true);
        } else {
            $this->redirectRoute('profile.edit', navigate: true);
        }
    }

    // Remove a temporary image before upload
    public function removeImage($index)
    {
        abort_unless(auth()->user()->hasPermissionTo('create-property'), 403);

        unset($this->images[$index]);
        $this->images = array_values($this->images);
        
        // Reset primary index if needed
        if ($this->tempPrimaryImageIndex >= count($this->images)) {
            $this->tempPrimaryImageIndex = 0;
        }
    }

    // Set primary image
    public function setPrimaryImage($index)
    {
        abort_unless(auth()->user()->hasPermissionTo('create-property'), 403);

        $this->tempPrimaryImageIndex = $index;
    }

    public function boot(): void
    {
        abort_unless(auth()->user()?->hasPermissionTo('create-property'), 403);
    }

    public function mount()
    {
        $user = Auth::user();
        
        if (!auth()->user()->hasPermissionTo('create-property')) {
            abort(403);
        }

        // Check if user has Admin role using Spatie
        if ($user->hasRole('Admin')) {
            // Admin sees all active compounds
            $this->compounds = Compound::where('is_active', true)->get();
            $this->categories = PropertyCategory::all();
        } else {
            // Non-admin users see only their own records
            $this->compounds = Compound::where('is_active', true)
                ->get();
            
            $this->categories = PropertyCategory::all();
        }

        $this->agents = User::role('Agent')->where('is_active', true)->orderBy('name')->get(['id', 'name', 'email']);
    }
};
?>

<div class="flex h-full w-full flex-1 flex-col gap-4">
    <!-- Header -->
    <div class="flex flex-col gap-4 rounded-xl border border-neutral-200 bg-white dark:bg-transparent p-4 dark:border-neutral-700 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <flux:heading size="xl">New Property</flux:heading>
            <flux:text class="mt-1">
                Create a new property.
            </flux:text>
        </div>

        @can('view-property')
            <div class="flex items-center gap-2">
                <flux:button :href="route('property.index')" variant="ghost" icon="arrow-left">
                    Back to Property
                </flux:button>
            </div>
        @endcan
    </div>

    <!-- Flash Messages -->
    <x-flash-message />

    <!-- Form -->
    <div class="flex flex-col gap-4 rounded-xl border border-neutral-200 bg-white dark:bg-transparent p-4 dark:border-neutral-700">
        <flux:heading size="lg">Property Details</flux:heading>

        <form wire:submit.prevent="createProperty" class="flex flex-col gap-4">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 rounded-lg border border-neutral-200 bg-white dark:bg-transparent p-4 dark:border-neutral-700">
                
                <flux:select wire:model.live="compound_id" label="Compound">
                    <option value="">None</option>
                    @foreach($this->compounds as $compound)
                        <option value="{{ $compound->id }}">{{ $compound->name }}</option>
                    @endforeach
                </flux:select>

                <flux:select wire:model.live="category_id" label="Property Category">
                    <option value="">None</option>
                   @foreach($this->categories as $category)
                        <option value="{{ $category->id }}">{{ $category->name }}</option>
                    @endforeach
                </flux:select>
            </div>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3 rounded-lg border border-neutral-200 bg-white dark:bg-transparent p-4 dark:border-neutral-700">
                
                <flux:input wire:model.live="title" label="Title" placeholder="Enter property title" />
                <flux:input wire:model.live="bedrooms" label="Bedrooms" placeholder="Enter number of bedrooms" type="number" />
                <flux:input wire:model.live="bathrooms" label="Bathrooms" placeholder="Enter number of bathrooms" type="number" />
                <flux:input wire:model.live="kitchens" label="Kitchens" placeholder="Enter number of kitchens" type="number" />
                <flux:input wire:model.live="living_rooms" label="Living Rooms" placeholder="Enter number of living rooms" type="number" />
                <flux:input wire:model.live="parking_spaces" label="Parking Spaces" placeholder="Enter number of parking spaces" type="number" />
                <flux:input wire:model.live="amount" label="Amount" placeholder="Enter property amount" type="number" step="0.01" />
            </div>

            <div class="grid grid-cols-1 rounded-lg border border-neutral-200 bg-white dark:bg-transparent p-4 dark:border-neutral-700">
                <flux:textarea wire:model.live="description" label="Description" placeholder="Enter property description" />
            </div>

            <!-- Managing Agents Section -->
            <div class="rounded-lg border border-neutral-200 bg-white dark:bg-transparent p-4 dark:border-neutral-700" data-test="property-agents-selector">
                <div class="mb-3">
                    <flux:heading size="md">Managing Agents ({{ count($agent_ids) }})</flux:heading>
                    <flux:text class="mt-1 text-sm">
                        Assign one or more agents to manage this property. An agent can manage multiple properties.
                    </flux:text>
                </div>

                @if($agents->isEmpty())
                    <flux:text class="text-sm text-neutral-500">No active agents available yet.</flux:text>
                @else
                    <div class="grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-3">
                        @foreach($agents as $agent)
                            <label class="flex cursor-pointer items-start gap-2 rounded-md border border-neutral-100 p-2 hover:bg-neutral-50 dark:border-neutral-800 dark:hover:bg-neutral-800/50" wire:key="property-agent-{{ $agent->id }}">
                                <input
                                    type="checkbox"
                                    wire:model="agent_ids"
                                    value="{{ $agent->id }}"
                                    @checked(in_array((string) $agent->id, array_map('strval', $agent_ids), true))
                                    class="mt-0.5 rounded border-slate-300 text-blue-600 focus:ring-blue-500"
                                />
                                <span class="min-w-0">
                                    <span class="block text-sm font-medium text-neutral-800 dark:text-neutral-200">{{ $agent->name }}</span>
                                    <span class="block text-xs text-neutral-500">{{ $agent->email }}</span>
                                </span>
                            </label>
                        @endforeach
                    </div>
                @endif

                @error('agent_ids')
                    <flux:text class="mt-2 text-sm text-red-600">{{ $message }}</flux:text>
                @enderror
            </div>

            <!-- Images Section -->
            <div class="rounded-lg border border-neutral-200 bg-white dark:bg-transparent p-4 dark:border-neutral-700">
                <div class="mb-4">
                    <flux:heading size="md">Property Images</flux:heading>
                    <flux:text class="mt-1 text-sm">
                        Upload up to 10 images. First image will be primary by default (max 2MB each).
                    </flux:text>
                </div>

                <!-- File Input -->
                <div class="w-full rounded-lg border border-neutral-300 bg-white px-3 py-2 dark:border-neutral-600 dark:bg-zinc-800">
                    <flux:input wire:model.live="images" type="file" multiple accept="image/*" />
                </div>

                <!-- Image Previews -->
                @if(!empty($images))
                    <div class="grid grid-cols-2 gap-4 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5">
                        @foreach($images as $index => $image)
                            <div class="relative rounded-lg border border-neutral-200 bg-white dark:bg-transparent p-2 dark:border-neutral-700">
                                <img src="{{ $image->temporaryUrl() }}" 
                                     alt="Unit image {{ $index + 1 }}" 
                                     class="h-32 w-full rounded-lg object-cover" />
                                
                                <div class="mt-2 flex items-center justify-between">
                                    <button type="button" 
                                            wire:click="setPrimaryImage({{ $index }})"
                                            class="text-xs {{ $index === $tempPrimaryImageIndex ? 'text-blue-600 font-bold' : 'text-neutral-500' }}">
                                        {{ $index === $tempPrimaryImageIndex ? '★ Primary' : 'Set Primary' }}
                                    </button>
                                    <button type="button" 
                                            wire:click="removeImage({{ $index }})"
                                            class="text-sm text-red-600 hover:text-red-800">
                                        ✕
                                    </button>
                                </div>
                                @if($index === $tempPrimaryImageIndex)
                                    <div class="absolute left-2 top-2 rounded bg-blue-600 px-2 py-1 text-xs text-white">
                                        Primary
                                    </div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>

            <div class="flex items-center gap-2">
                <flux:button type="submit" variant="primary">Create Property</flux:button>
                @can('view-property')
                    <flux:button :href="route('property.index')" variant="ghost">Cancel</flux:button>
                @endcan
            </div>
        </form>
    </div>
</div>