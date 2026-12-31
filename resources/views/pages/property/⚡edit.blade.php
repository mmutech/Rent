<?php

use App\Models\PropertyCategory;
use App\Models\Compound;
use App\Models\Property;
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
    use WithFileUploads;

    public Property $property;
    
    // Property fields
    public string $title = '';
    public ?string $description = null;
    public ?float $amount = null;
    public ?int $bedrooms = null;
    public ?int $bathrooms = null;
    public ?int $kitchens = null;
    public ?int $living_rooms = null;
    public ?int $parking_spaces = null;
    public string $status = 'Available';

    public ?int $compound_id = null;
    public ?int $category_id = null;

    // Image fields
    public $images = [];
    public $tempPrimaryImageIndex = 0;
    public $existingImages = [];
    public $imagesToDelete = [];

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
            'compound_id' => ['nullable', 'exists:compounds,id'],
            'category_id' => ['nullable', 'exists:property_categories,id'],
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
            'images.*' => ['nullable', 'image', 'max:2048'],
            'images' => ['nullable', 'array', 'max:10'],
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
            'compound_id.exists' => 'Selected compound does not exist.',
            'category_id.exists' => 'Selected property category does not exist.',
            'images.*.image' => 'Each file must be an image.',
            'images.*.max' => 'Each image must not exceed 2MB.',
            'images.max' => 'You can upload a maximum of 10 images.',
        ];
    }

    public function boot(): void
    {
        abort_unless(auth()->user()?->hasPermissionTo('update-property'), 403);
    }

    public function mount(Property $property)
    {
        $user = Auth::user();

        if (!auth()->user()->hasPermissionTo('update-property')) {
            abort(403);
        }
        
        // Load the property with its images
        $this->property = Property::with(['images', 'agents'])->findOrFail($property->id);
        

        // Fill the form with existing data
        $this->title = $this->property->title;
        $this->description = $this->property->description;
        $this->amount = $this->property->amount;
        $this->bedrooms = $this->property->bedrooms;
        $this->bathrooms = $this->property->bathrooms;
        $this->kitchens = $this->property->kitchens;
        $this->living_rooms = $this->property->living_rooms;
        $this->parking_spaces = $this->property->parking_spaces;
        $this->status = $this->property->status;
        $this->compound_id = $this->property->compound_id;
        $this->category_id = $this->property->category_id;
        $this->agent_ids = $this->property->agents->pluck('id')->map(fn ($id): string => (string) $id)->all();
        $assignedAgentIds = array_map('intval', $this->agent_ids);
        $this->agents = User::role('Agent')
            ->where(fn ($query) => $query->where('is_active', true)->orWhereIn('id', $assignedAgentIds))
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'is_active']);

        // Load existing images with proper URL handling
        $this->existingImages = $this->property->images->map(function($image) {
            return [
                'id' => $image->id,
                'image_path' => $image->image_path,
                'is_primary' => $image->is_primary,
                'image_url' => $this->getImageUrl($image->image_path),
            ];
        })->toArray();

        // Load dropdown data based on role
        if ($user->hasRole('Admin')) {
            $this->compounds = Compound::where('is_active', true)->get();
            $this->categories = PropertyCategory::all();
        } else {
            $this->compounds = Compound::where('is_active', true)
                ->get();
            $this->categories = PropertyCategory::all();
        }
    }

    /**
     * Helper function to get proper image URL
     */
    private function getImageUrl($path)
    {
        // Check if it's an external URL
        if (filter_var($path, FILTER_VALIDATE_URL)) {
            return $path;
        }
        
        // Check if it's a storage path
        if (Storage::disk('public')->exists($path)) {
            return Storage::url($path);
        }
        
        // If the path already contains 'storage', return as is
        if (str_starts_with($path, 'storage/')) {
            return asset($path);
        }
        
        // Default fallback - try to serve from storage
        return Storage::url($path);
    }

    public function updateProperty(): void
    {
        abort_unless(auth()->user()->hasPermissionTo('update-property'), 403);

        $validated = $this->validate();
        $validated['updated_by'] = Auth::id();
        $agentIds = array_map('intval', $validated['agent_ids'] ?? []);
        unset($validated['agent_ids']);

        // dd($validated);
        DB::transaction(function () use ($validated, $agentIds) {
            // Update the unit
            $this->property->update($validated);
            $this->property->agents()->sync($agentIds);

            // Handle existing images to delete
            if (!empty($this->imagesToDelete)) {
                foreach ($this->imagesToDelete as $imageId) {
                    $image = PropertyImage::where('property_id', $this->property->id)->find($imageId);
                    if ($image) {
                        // Only delete local files, not external URLs
                        if (!filter_var($image->image_path, FILTER_VALIDATE_URL)) {
                            Storage::disk('public')->delete($image->image_path);
                        }
                        $image->delete();
                    }
                }
            }

            // Handle new image uploads
            if (!empty($this->images)) {
                $hasPrimary = PropertyImage::where('property_id', $this->property->id)
                    ->where('is_primary', true)
                    ->exists();
                $newPrimaryIndex = $hasPrimary ? null : $this->tempPrimaryImageIndex;

                foreach ($this->images as $index => $image) {
                    $path = $image->store('properties/' . $this->property->id, 'public');

                    $isPrimary = $index === $newPrimaryIndex;
                    
                    PropertyImage::create([
                        'property_id' => $this->property->id,
                        'image_path' => $path,
                        'is_primary' => $isPrimary,
                    ]);
                }
            }
        });

        session()->flash('success', 'Property updated successfully.');
        if (auth()->user()->can('view-property')) {
            $this->redirectRoute('property.show', $this->property, navigate: true);
        } else {
            $this->redirectRoute('profile.edit', navigate: true);
        }
    }

    public function removeImage($index)
    {
        abort_unless(auth()->user()->hasPermissionTo('update-property'), 403);

        unset($this->images[$index]);
        $this->images = array_values($this->images);
        
        if ($this->tempPrimaryImageIndex >= count($this->images)) {
            $this->tempPrimaryImageIndex = 0;
        }
    }

    public function setPrimaryImage($index)
    {
        abort_unless(auth()->user()->hasPermissionTo('update-property'), 403);

        $this->tempPrimaryImageIndex = $index;
    }

    public function removeExistingImage($imageId)
    {
        abort_unless(auth()->user()->hasPermissionTo('update-property'), 403);

        $image = PropertyImage::where('property_id', $this->property->id)->find($imageId);
        if ($image) {
            if ($image->is_primary) {
                $newPrimary = PropertyImage::where('property_id', $this->property->id)
                    ->where('id', '!=', $imageId)
                    ->first();
                
                if ($newPrimary) {
                    $newPrimary->update(['is_primary' => true]);
                }
            }
            
            $this->imagesToDelete[] = $imageId;
            
            $this->existingImages = array_filter($this->existingImages, function($img) use ($imageId) {
                return $img['id'] !== $imageId;
            });
            
            $this->existingImages = array_values($this->existingImages);
        }
    }

    public function setExistingImageAsPrimary($imageId)
    {
        abort_unless(auth()->user()->hasPermissionTo('update-property'), 403);

        $targetImage = PropertyImage::where('property_id', $this->property->id)->find($imageId);
        if (! $targetImage) {
            return;
        }

        PropertyImage::where('property_id', $this->property->id)
            ->where('is_primary', true)
            ->update(['is_primary' => false]);

        $targetImage->update(['is_primary' => true]);
        
        foreach ($this->existingImages as &$image) {
            $image['is_primary'] = ($image['id'] == $imageId);
        }
    }
};

?>

<div class="flex h-full w-full flex-1 flex-col gap-4">
    <!-- Header -->
    <div class="flex flex-col gap-4 rounded-xl border border-neutral-200 bg-white dark:bg-transparent p-4 dark:border-neutral-700 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <flux:heading size="xl">Edit Property</flux:heading>
            <flux:text class="mt-1">
                Edit Property Details: {{ $title }}
            </flux:text>
        </div>

        @can('view-property')
            <div class="flex items-center gap-2">
                <flux:button :href="route('property.index')" variant="ghost" icon="arrow-left" size="sm">
                    Back to Properties
                </flux:button>
            </div>
        @endcan
    </div>

    <!-- Form -->
    <div class="flex flex-col gap-4 rounded-xl border border-neutral-200 bg-white dark:bg-transparent p-4 dark:border-neutral-700">
        <flux:heading size="lg">Property Details</flux:heading>

        <form wire:submit.prevent="updateProperty" class="flex flex-col gap-4">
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
                <flux:input wire:model.live="amount" label="Amount" placeholder="Enter property amount" type="number" step="0.01" />
                
                <flux:input wire:model.live="bedrooms" label="Bedrooms" placeholder="Enter number of bedrooms" type="number" />
                <flux:input wire:model.live="bathrooms" label="Bathrooms" placeholder="Enter number of bathrooms" type="number" />
                <flux:input wire:model.live="kitchens" label="Kitchens" placeholder="Enter number of kitchens" type="number" />
                <flux:input wire:model.live="living_rooms" label="Living Rooms" placeholder="Enter number of living rooms" type="number" />
                <flux:input wire:model.live="parking_spaces" label="Parking Spaces" placeholder="Enter number of parking spaces" type="number" />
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
                                    <span class="block text-xs text-neutral-500">
                                        {{ $agent->email }}
                                        @if (! $agent->is_active)
                                            · Inactive
                                        @endif
                                    </span>
                                </span>
                            </label>
                        @endforeach
                    </div>
                @endif

                @error('agent_ids')
                    <flux:text class="mt-2 text-sm text-red-600">{{ $message }}</flux:text>
                @enderror
            </div>

            <!-- Existing Images Section -->
            @if(!empty($existingImages))
                <div class="rounded-lg border border-neutral-200 bg-white dark:bg-transparent p-4 dark:border-neutral-700">
                    <div class="mb-4">
                        <flux:heading size="md">Existing Images</flux:heading>
                        <flux:text class="mt-1 text-sm">
                            Click "Set Primary" to change the main image. Click "✕" to remove an image.
                        </flux:text>
                    </div>

                    <div class="grid grid-cols-2 gap-4 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5">
                        @foreach($existingImages as $image)
                            <div class="relative rounded-lg border border-neutral-200 bg-white dark:bg-transparent p-2 dark:border-neutral-700">
                                <img src="{{ $image['image_url'] ?? Storage::url($image['image_path']) }}" 
                                    alt="Existing image for {{ $property->title }}"
                                    class="h-32 w-full rounded-lg object-cover" 
                                    onerror="this.onerror=null; this.src='{{ asset('images/placeholder.jpg') }}';" />
                                
                                <div class="mt-2 flex items-center justify-between">
                                    <button type="button" 
                                            wire:click="setExistingImageAsPrimary({{ $image['id'] }})"
                                            class="text-xs {{ $image['is_primary'] ? 'text-blue-600 font-bold' : 'text-neutral-500' }}">
                                        {{ $image['is_primary'] ? '★ Primary' : 'Set Primary' }}
                                    </button>
                                    <button type="button" 
                                            wire:click="removeExistingImage({{ $image['id'] }})"
                                            wire:confirm="Are you sure you want to remove this image?"
                                            aria-label="Remove existing image"
                                            class="text-sm text-red-600 hover:text-red-800">
                                        ✕
                                    </button>
                                </div>
                                @if($image['is_primary'])
                                    <div class="absolute left-2 top-2 rounded bg-blue-600 px-2 py-1 text-xs text-white">
                                        Primary
                                    </div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            <!-- New Images Section -->
            <div class="rounded-lg border border-neutral-200 bg-white dark:bg-transparent p-4 dark:border-neutral-700">
                <div class="mb-4">
                    <flux:heading size="md">Add New Images</flux:heading>
                    <flux:text class="mt-1 text-sm">
                        Upload up to 10 images. Max 2MB each.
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
                                     alt="New image {{ $index + 1 }}" 
                                     class="h-32 w-full rounded-lg object-cover" />
                                
                                <div class="mt-2 flex items-center justify-between">
                                    <button type="button" 
                                            wire:click="setPrimaryImage({{ $index }})"
                                            class="text-xs {{ $index === $tempPrimaryImageIndex ? 'text-blue-600 font-bold' : 'text-neutral-500' }}">
                                        {{ $index === $tempPrimaryImageIndex ? '★ Primary' : 'Set Primary' }}
                                    </button>
                                    <button type="button" 
                                            wire:click="removeImage({{ $index }})"
                                            aria-label="Remove new image"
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
                <flux:button type="submit" variant="primary">Update Property</flux:button>
                @can('view-property')
                    <flux:button :href="route('property.index')" variant="ghost">Cancel</flux:button>
                @endcan
            </div>
        </form>
    </div>
</div>