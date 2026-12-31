<?php

use App\Actions\Bookings\ManageBookingReservation;
use App\Models\User;
use App\Models\Property;
use App\Models\Booking;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;

new class extends Component
{
    use AuthorizesRequests;

    // Booking fields
    public $bookingId;
    public $user_id;
    public $property_id;
    public $agent_id;
    public $start_date;
    public $end_date;
    public $total_price;
    public $notes;

    // Additional properties
    public $tenants = [];
    public $properties = [];
    public $agents = [];
    public $isProcessing = false;
    public $selectedProperty = null;
    public $monthlyRent = 0;
    public $totalMonths = 0;
    public $calculatedTotal = 0;
    public $originalStatus;
    public $originalPropertyId;

    // Booking data for display
    public $booking;
    public $tenant;
    public $property;

    protected function rules(): array
    {
        return [
            'user_id' => ['required', 'exists:users,id'],
            'property_id' => ['required', 'exists:properties,id'],
            'agent_id' => ['nullable', 'exists:users,id'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after:start_date'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    protected function messages(): array
    {
        return [
            'user_id.required' => 'Please select a tenant.',
            'user_id.exists' => 'The selected tenant does not exist.',
            'property_id.required' => 'Please select a property.',
            'property_id.exists' => 'The selected property does not exist.',
            'start_date.required' => 'Start date is required.',
            'end_date.required' => 'End date is required.',
            'end_date.after' => 'End date must be after the start date.',
            'notes.max' => 'Notes cannot exceed 500 characters.',
        ];
    }

    public function boot(): void
    {
        abort_unless(auth()->user()?->hasPermissionTo('update-booking'), 403);
    }

    public function mount(Booking $booking)
    {
        // Check permission
        if (!auth()->user()->hasPermissionTo('update-booking')) {
            abort(403);
        }

        $user = Auth::user();

        // Load the booking with relationships
        $this->booking = Booking::with(['user', 'property', 'property.compound', 'agent'])
            ->findOrFail($booking->id);
        
        $this->bookingId = $this->booking->id;
        $this->originalPropertyId = $this->booking->property_id;


        // Load tenants (users with Tenant role)
        $this->tenants = User::role('Tenant')
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'phone']);

        // Load available properties plus the property currently on this booking
        $this->properties = Property::with('compound')
            ->where(fn ($query) => $query->where('status', Property::STATUS_AVAILABLE)->orWhere('id', $booking->property_id))
            ->orderBy('title')
            ->get();

        // Load agents
        $this->agents = User::role('Agent')
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'email']);

        // Fill form fields
        $this->user_id = $this->booking->user_id;
        $this->property_id = $this->booking->property_id;
        $this->agent_id = $this->booking->agent_id;
        $this->start_date = $this->booking->start_date instanceof \Carbon\Carbon 
            ? $this->booking->start_date->format('Y-m-d') 
            : $this->booking->start_date;
        $this->end_date = $this->booking->end_date instanceof \Carbon\Carbon 
            ? $this->booking->end_date->format('Y-m-d') 
            : $this->booking->end_date;
        $this->total_price = $this->booking->total_price;
        $this->notes = $this->booking->notes;

        // Load selected property details
        if ($this->property_id) {
            $this->selectedProperty = Property::with('compound')->find($this->property_id);
            $this->monthlyRent = $this->selectedProperty->amount ?? 0;
            $this->calculateTotal();
        }

        // Set default agent to current user if they're an agent and no agent selected
        if ($user->hasRole('Agent') && !$this->agent_id) {
            $this->agent_id = $user->id;
        }
    }

    public function updateBooking(): void
    {
        abort_unless(auth()->user()->hasPermissionTo('update-booking'), 403);

        $this->isProcessing = true;

        try {
            $validated = $this->validate();

            // Verify tenant has the correct role
            $tenant = User::find($validated['user_id']);
            if (!$tenant->hasRole('Tenant')) {
                session()->flash('error', 'The selected user is not a tenant.');
                $this->isProcessing = false;
                return;
            }

            // Get the property
            $property = Property::find($validated['property_id']);
            if (!$property) {
                session()->flash('error', 'Property not found.');
                $this->isProcessing = false;
                return;
            }

            $reservationService = app(ManageBookingReservation::class);
            $propertyChanged = (int) $validated['property_id'] !== (int) $this->originalPropertyId;

            if ($propertyChanged && $property->status !== Property::STATUS_AVAILABLE) {
                $this->addError('property_id', 'This property is no longer available for reservation.');

                return;
            }

            try {
                $reservationService->assertNoActiveConflict(
                    (int) $validated['property_id'],
                    $validated['start_date'],
                    $validated['end_date'],
                    (int) $this->bookingId,
                );
            } catch (ValidationException $e) {
                $this->isProcessing = false;
                throw $e;
            }

            // Calculate total price
            $startDate = \Carbon\CarbonImmutable::parse($validated['start_date']);
            $endDate = \Carbon\CarbonImmutable::parse($validated['end_date']);
            $months = $startDate->diffInMonths($endDate);
            $totalPrice = $property->amount * ($months > 0 ? $months : 1);

            DB::transaction(function () use ($validated, $totalPrice, $propertyChanged, $property, $reservationService) {
                $bookingAttributes = [
                    'user_id' => $validated['user_id'],
                    'property_id' => $property->id,
                    'agent_id' => $validated['agent_id'] ?? $this->booking->agent_id,
                    'start_date' => $validated['start_date'],
                    'end_date' => $validated['end_date'],
                    'total_price' => $totalPrice,
                    'notes' => $validated['notes'] ?? null,
                    'updated_by' => Auth::id(),
                ];

                if ($propertyChanged && $this->booking->status === Booking::STATUS_PENDING) {
                    $bookingAttributes['reservation_expires_at'] = now()->addMinutes(Booking::RESERVATION_DURATION_MINUTES);
                }

                $this->booking->forceFill($bookingAttributes)->save();

                if ($propertyChanged) {
                    $reservationService->syncPropertyStatus((int) $this->originalPropertyId);
                }
            });

            session()->flash('success', "Booking '{$this->booking->booking_reference}' updated successfully.");

            // Redirect to booking show page
            if (auth()->user()->can('view-booking')) {
                $this->redirectRoute('booking.show', ['booking' => $this->bookingId], navigate: true);
            } else {
                $this->redirectRoute('profile.edit', navigate: true);
            }

        } catch (ValidationException $e) {
            $this->isProcessing = false;
            throw $e;
        } catch (\Exception $e) {
            session()->flash('error', 'An error occurred: ' . $e->getMessage());
            $this->isProcessing = false;
            
            // Log the error for debugging
            \Log::error('Booking update failed: ' . $e->getMessage(), [
                'booking_id' => $this->bookingId,
                'trace' => $e->getTraceAsString()
            ]);
            
            throw $e;
        }

        $this->isProcessing = false;
    }

    // Calculate total when dates or property changes
    public function updatedStartDate($value)
    {
        $this->calculateTotal();
    }

    public function updatedEndDate($value)
    {
        $this->calculateTotal();
    }

    public function updatedPropertyId($value)
    {
        if ($value) {
            $this->selectedProperty = Property::with('compound')->find($value);
            $this->monthlyRent = $this->selectedProperty->amount ?? 0;
            $this->calculateTotal();
            
            // Emit event for UI updates
            $this->dispatch('property-selected', property: $this->selectedProperty);
        } else {
            $this->selectedProperty = null;
            $this->monthlyRent = 0;
            $this->calculatedTotal = 0;
            $this->totalMonths = 0;
        }
    }

    private function calculateTotal(): void
    {
        if ($this->property_id && $this->start_date && $this->end_date) {
            $property = Property::find($this->property_id);
            if ($property) {
                $startDate = \Carbon\Carbon::parse($this->start_date);
                $endDate = \Carbon\Carbon::parse($this->end_date);
                $this->totalMonths = $startDate->diffInMonths($endDate);
                $this->calculatedTotal = $property->amount * ($this->totalMonths > 0 ? $this->totalMonths : 1);
                $this->total_price = $this->calculatedTotal;
            }
        } else {
            $this->totalMonths = 0;
            $this->calculatedTotal = 0;
            $this->total_price = null;
        }
    }

    // Reset form
    public function resetForm(): void
    {
        // Reload original data
        $this->user_id = $this->booking->user_id;
        $this->property_id = $this->booking->property_id;
        $this->agent_id = $this->booking->agent_id;
        $this->start_date = $this->booking->start_date instanceof \Carbon\Carbon 
            ? $this->booking->start_date->format('Y-m-d') 
            : $this->booking->start_date;
        $this->end_date = $this->booking->end_date instanceof \Carbon\Carbon 
            ? $this->booking->end_date->format('Y-m-d') 
            : $this->booking->end_date;
        $this->total_price = $this->booking->total_price;
        $this->status = $this->booking->status;
        $this->notes = $this->booking->notes;
        
        $this->selectedProperty = Property::with('compound')->find($this->property_id);
        $this->monthlyRent = $this->selectedProperty->amount ?? 0;
        $this->calculateTotal();
        
        $this->resetValidation();
    }
};
?>

<div class="flex h-full w-full flex-1 flex-col gap-4">
    <!-- Header -->
    <div class="flex flex-col gap-4 rounded-xl border border-neutral-200 bg-white dark:bg-transparent p-4 dark:border-neutral-700 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <flux:heading size="xl">Edit Booking</flux:heading>
            <flux:text class="mt-1">
                Edit booking: <strong>{{ $booking->booking_reference ?? 'N/A' }}</strong>
            </flux:text>
        </div>

        @can('view-booking')
            <div class="flex items-center gap-2">
                <flux:button :href="route('booking.show', ['booking' => $bookingId])" variant="ghost" icon="arrow-left">
                    Back to Booking
                </flux:button>
            </div>
        @endcan
    </div>

    <!-- Flash Messages -->
    <x-flash-message />

    <!-- Form -->
    <div class="flex flex-col gap-4 rounded-xl border border-neutral-200 bg-white dark:bg-transparent p-4 dark:border-neutral-700">
        <flux:heading size="lg">Booking Details</flux:heading>

        <form wire:submit.prevent="updateBooking" class="flex flex-col gap-4">
            <!-- Select Tenant & Property -->
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2 rounded-lg border border-neutral-200 bg-white dark:bg-transparent p-4 dark:border-neutral-700">
                @if(!auth()->user()->hasRole('Tenant')) 
                    <flux:select wire:model.live="user_id" label="Select Tenant" required>
                        <option value="">Choose a tenant...</option>
                        @foreach($tenants as $tenant)
                            <option value="{{ $tenant->id }}">
                                {{ $tenant->name }} ({{ $tenant->email }})
                            </option>
                        @endforeach
                    </flux:select>
                @endif

                <flux:select wire:model.live="property_id" label="Select Property" required>
                    <option value="">Choose a property...</option>
                    @foreach($properties as $property)
                        <option value="{{ $property->id }}">
                            {{ $property->compound->name ?? 'Unknown' }} - {{ $property->title }}
                            (₦{{ number_format($property->amount) }}/month)
                            @if($property->status !== 'Available' && $property->id === $booking->property_id)
                                ({{ $property->status }})
                            @endif
                        </option>
                    @endforeach
                </flux:select>
            </div>

            <!-- Property Details (shown when selected) -->
            @if($selectedProperty)
                <div class="rounded-lg border border-blue-200 bg-blue-50 p-4 dark:border-blue-700 dark:bg-blue-900/20">
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 md:grid-cols-4">
                        <div>
                            <flux:text class="text-xs font-medium text-blue-600 dark:text-blue-400">Property</flux:text>
                            <flux:text class="text-sm font-medium">{{ $selectedProperty->title }}</flux:text>
                        </div>
                        <div>
                            <flux:text class="text-xs font-medium text-blue-600 dark:text-blue-400">Compound</flux:text>
                            <flux:text class="text-sm">{{ $selectedProperty->compound->name ?? 'N/A' }}</flux:text>
                        </div>
                        <div>
                            <flux:text class="text-xs font-medium text-blue-600 dark:text-blue-400">Monthly Rent</flux:text>
                            <flux:text class="text-sm font-medium text-blue-700 dark:text-blue-300">
                                ₦{{ number_format($selectedProperty->amount, 2) }}
                            </flux:text>
                        </div>
                        <div>
                            <flux:text class="text-xs font-medium text-blue-600 dark:text-blue-400">Status</flux:text>
                            <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium 
                                {{ $selectedProperty->status === 'Available' ? 'bg-green-100 text-green-800 dark:bg-green-900/30 dark:text-green-400' : 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900/30 dark:text-yellow-400' }}">
                                {{ $selectedProperty->status }}
                            </span>
                        </div>
                    </div>
                </div>
            @endif

            <!-- Date Selection -->
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-3 rounded-lg border border-neutral-200 bg-white dark:bg-transparent p-4 dark:border-neutral-700">
                <flux:input wire:model.live="start_date" label="Start Date" type="date" required />
                <flux:input wire:model.live="end_date" label="End Date" type="date" required />
                <div>
                    <flux:text class="text-sm font-medium text-neutral-700 dark:text-neutral-300">Duration</flux:text>
                    <flux:text class="mt-1 text-lg font-semibold text-neutral-900 dark:text-white">
                        @if($totalMonths > 0)
                            {{ $totalMonths }} month{{ $totalMonths > 1 ? 's' : '' }}
                        @elseif($start_date && $end_date)
                            <span class="text-sm text-neutral-500">Calculate dates</span>
                        @else
                            <span class="text-sm text-neutral-500">Select dates</span>
                        @endif
                    </flux:text>
                </div>
            </div>

            <!-- Price Summary -->
            @if($calculatedTotal > 0)
                <div class="rounded-lg border border-green-200 bg-green-50 p-4 dark:border-green-700 dark:bg-green-900/20">
                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                        <div>
                            <flux:text class="text-sm font-medium text-green-600 dark:text-green-400">Total Price</flux:text>
                            <flux:text class="text-2xl font-bold text-green-700 dark:text-green-300">
                                ₦{{ number_format($calculatedTotal, 2) }}
                            </flux:text>
                        </div>
                        <div class="text-sm text-green-600 dark:text-green-400">
                            ₦{{ number_format($monthlyRent, 2) }} × {{ $totalMonths > 0 ? $totalMonths : 1 }} month{{ $totalMonths > 1 ? 's' : '' }}
                            @if($totalMonths == 0 && $start_date && $end_date)
                                <span class="text-xs">(Minimum 1 month)</span>
                            @endif
                        </div>
                    </div>
                </div>
            @endif

            <!-- Agent & Status -->
            @if(!auth()->user()->hasRole(['Agent', 'Tenant']))
                <div class="grid grid-cols-1 gap-4 rounded-lg border border-neutral-200 bg-white dark:bg-transparent p-4 dark:border-neutral-700">
                    <flux:select wire:model.live="agent_id" label="Assigned Agent (Optional)">
                        <option value="">Select agent...</option>
                        @foreach($agents as $agent)
                            <option value="{{ $agent->id }}">{{ $agent->name }}</option>
                        @endforeach
                    </flux:select>
                </div>
            @endif

            <!-- Notes -->
            <div class="grid grid-cols-1 rounded-lg border border-neutral-200 bg-white dark:bg-transparent p-4 dark:border-neutral-700">
                <flux:textarea wire:model.live="notes" label="Notes" placeholder="Enter any additional notes..." rows="3" />
            </div>

            <!-- Submit -->
            <div class="flex items-center gap-2">
                <flux:button type="submit" variant="primary" wire:loading.attr="disabled">
                    <span wire:loading.remove>Update Booking</span>
                    <span wire:loading>Updating...</span>
                </flux:button>
                <flux:button type="button" variant="ghost" wire:click="resetForm">
                    Reset
                </flux:button>
                @can('view-booking')
                    <flux:button :href="route('booking.show', ['booking' => $bookingId])" variant="ghost">
                        Cancel
                    </flux:button>
                @endcan
            </div>
        </form>
    </div>

    <!-- Booking Information -->
    <div class="rounded-xl border border-neutral-200 bg-white dark:bg-transparent p-4 dark:border-neutral-700">
        <flux:heading size="md" class="mb-3">Booking Information</flux:heading>
        
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 md:grid-cols-4">
            <div>
                <flux:text class="text-xs font-medium text-neutral-500">Reference</flux:text>
                <flux:text class="text-sm font-mono">{{ $booking->booking_reference ?? 'N/A' }}</flux:text>
            </div>
            <div>
                <flux:text class="text-xs font-medium text-neutral-500">Created</flux:text>
                <flux:text class="text-sm">{{ $booking->created_at ? $booking->created_at->format('M d, Y H:i') : 'N/A' }}</flux:text>
            </div>
            <div>
                <flux:text class="text-xs font-medium text-neutral-500">Created By</flux:text>
                <flux:text class="text-sm">{{ $booking->createdBy?->name ?? 'Unknown' }}</flux:text>
            </div>
            <div>
                <flux:text class="text-xs font-medium text-neutral-500">Last Updated</flux:text>
                <flux:text class="text-sm">{{ $booking->updated_at ? $booking->updated_at->format('M d, Y H:i') : 'N/A' }}</flux:text>
            </div>
        </div>
    </div>
</div>