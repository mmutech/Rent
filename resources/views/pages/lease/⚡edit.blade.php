<?php

use App\Models\Booking;
use App\Models\Lease;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Component;

new class extends Component
{
    public Lease $lease;

    public ?int $booking_id = null;

    public string $lease_type = 'Rental';

    public string $status = 'Draft';

    public string $payment_frequency = 'Monthly';

    public ?string $terms_and_conditions = null;

    public ?string $notes = null;

    public bool $signed_by_tenant = false;

    public bool $signed_by_agent = false;

    public bool $signed_by_landlord = false;

    public $bookings = [];

    public function boot(): void
    {
        abort_unless(auth()->user()?->hasPermissionTo('update-lease'), 403);
    }

    public function mount(Lease $lease): void
    {
        abort_unless(auth()->user()->hasPermissionTo('update-lease'), 403);

        $this->lease = $lease;
        $this->fill($lease->only(['booking_id', 'lease_type', 'status', 'payment_frequency', 'terms_and_conditions', 'notes', 'signed_by_tenant', 'signed_by_agent', 'signed_by_landlord']));
        $this->bookings = Booking::with('user', 'property')
            ->where(fn ($query) => $query->whereDoesntHave('lease')->orWhere('bookings.id', $lease->booking_id))
            ->latest()
            ->get();
    }

    protected function rules(): array
    {
        return [
            'booking_id' => ['required', 'exists:bookings,id', Rule::unique('leases', 'booking_id')->ignore($this->lease->id)],
            'lease_type' => ['required', 'string', 'max:100'],
            'status' => ['required', 'in:Draft,Completed,Terminated,Expired'],
            'payment_frequency' => ['required', 'string', 'max:100'],
            'terms_and_conditions' => ['nullable', 'string'],
            'notes' => ['nullable', 'string'],
            'signed_by_tenant' => ['boolean'],
            'signed_by_agent' => ['boolean'],
            'signed_by_landlord' => ['boolean'],
        ];
    }

    public function save(): void
    {
        abort_unless(auth()->user()->hasPermissionTo('update-lease'), 403);

        $validated = $this->validate();
        DB::transaction(fn () => $this->lease->update([
            ...$validated,
            'updated_by' => Auth::id(),
        ]));

        session()->flash('success', 'Lease updated successfully.');

        if (auth()->user()->can('view-lease')) {
            $this->redirectRoute('lease.show', $this->lease, navigate: true);
        } else {
            $this->redirectRoute('profile.edit', navigate: true);
        }
    }
};
?>

<div class="flex h-full w-full flex-1 flex-col gap-4">
    <div class="flex items-center justify-between rounded-xl border border-neutral-200 bg-white dark:bg-transparent p-4 dark:border-neutral-700">
        <div>
            <flux:heading size="xl">Edit Lease</flux:heading>
            <flux:text class="mt-1">{{ $lease->reference_number }}</flux:text>
        </div>
        @can('view-lease')
            <flux:button variant="ghost" icon="arrow-left" :href="route('lease.show', $lease)">Back</flux:button>
        @endcan
    </div>

    <div class="rounded-xl border border-neutral-200 bg-white dark:bg-transparent p-4 dark:border-neutral-700">
        <form wire:submit.prevent="save" class="space-y-4">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <flux:select wire:model.live="booking_id" label="Booking" required>
                    @foreach($bookings as $booking)
                        <flux:select.option value="{{ $booking->id }}">{{ $booking->booking_reference }} - {{ $booking->user?->name }} ({{ $booking->property?->title }})</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:input wire:model.live="lease_type" label="Lease Type" required />
                <flux:input wire:model.live="payment_frequency" label="Payment Frequency" required />
                <flux:select wire:model.live="status" label="Status" required>
                    <flux:select.option value="Draft">Draft</flux:select.option>
                    <flux:select.option value="Completed">Completed</flux:select.option>
                    <flux:select.option value="Terminated">Terminated</flux:select.option>
                    <flux:select.option value="Expired">Expired</flux:select.option>
                </flux:select>
            </div>
            <flux:textarea wire:model.live="terms_and_conditions" label="Terms and Conditions" rows="5" />
            <flux:textarea wire:model.live="notes" label="Notes" rows="3" />
            <div class="grid grid-cols-1 gap-2 sm:grid-cols-3 rounded-lg border border-neutral-200 bg-white dark:bg-transparent p-4 dark:border-neutral-700">
                <flux:checkbox wire:model.live="signed_by_tenant" label="Signed by Tenant" />
                <flux:checkbox wire:model.live="signed_by_agent" label="Signed by Agent" />
                <flux:checkbox wire:model.live="signed_by_landlord" label="Signed by Landlord" />
            </div>
            <div class="flex gap-2">
                <flux:button type="submit" variant="primary">Update Lease</flux:button>
                @can('view-lease')
                    <flux:button :href="route('lease.show', $lease)" variant="ghost">Cancel</flux:button>
                @endcan
            </div>
        </form>
    </div>
</div>
