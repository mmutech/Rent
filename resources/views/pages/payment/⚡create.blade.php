<?php

use App\Models\Booking;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

new class extends Component
{
    public ?int $booking_id = null;
    public ?int $user_id = null;
    public string $payment_method = 'Bank Transfer';
    public ?float $amount = null;
    public string $status = 'Pending';
    public ?string $notes = null;

    public $bookings = [];
    public $tenants = [];

    public function boot(): void
    {
        abort_unless(auth()->user()?->hasPermissionTo('create-payment'), 403);
    }

    public function mount(): void
    {
        if (! auth()->user()->hasPermissionTo('create-payment')) {
            abort(403);
        }

        $this->bookings = $this->payableBookingsQuery()->latest()->get();
        $this->tenants = User::role('Tenant')->orderBy('name')->get(['id', 'name']);

        $requestedBookingId = request()->integer('booking');
        if ($requestedBookingId && $this->bookings->contains('id', $requestedBookingId)) {
            $this->booking_id = $requestedBookingId;
            $this->fillFromBooking();
        }
    }

    protected function rules(): array
    {
        return [
            'booking_id' => [
                'required',
                'exists:bookings,id',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $booking = Booking::find($value);

                    if (! $booking || in_array($booking->status, [Booking::STATUS_CANCELLED, Booking::STATUS_EXPIRED], true)) {
                        $fail('Payments cannot be recorded for cancelled or expired reservations.');

                        return;
                    }

                    if ($booking->isReservationExpired()) {
                        $fail('This 30-minute reservation has expired. Please create a new booking.');
                    }
                },
            ],
            'user_id' => ['required', 'exists:users,id'],
            'payment_method' => ['required', 'string', 'max:100'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'status' => ['required', 'in:Pending,Completed,Failed'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function updatedBookingId($value): void
    {
        $this->fillFromBooking();
    }

    public function selectedBooking(): ?Booking
    {
        return $this->booking_id ? Booking::find($this->booking_id) : null;
    }

    /** @return Builder<Booking> */
    private function payableBookingsQuery(): Builder
    {
        return Booking::query()
            ->with('user')
            ->whereIn('status', [Booking::STATUS_PENDING, Booking::STATUS_CONFIRMED]);
    }

    private function fillFromBooking(): void
    {
        $booking = $this->booking_id ? Booking::find($this->booking_id) : null;

        if ($booking) {
            $this->user_id = $booking->user_id;
            $remaining = $booking->remainingBalance();
            $this->amount = $remaining > 0 ? $remaining : (float) $booking->total_price;
        }
    }

    public function save(): void
    {
        abort_unless(auth()->user()->hasPermissionTo('create-payment'), 403);

        $validated = $this->validate();

        DB::transaction(function () use ($validated): void {
            Payment::create([
                ...$validated,
                'reference_number' => Payment::generateReferenceNumber(),
                'paid_at' => $validated['status'] === Payment::STATUS_COMPLETED ? now() : null,
            ]);
        });

        session()->flash(
            'success',
            $validated['status'] === Payment::STATUS_COMPLETED
                ? 'Payment recorded. The booking is now secured and a lease was created automatically if one did not already exist.'
                : 'Payment recorded successfully.'
        );
        if (auth()->user()->can('view-payment')) {
            $this->redirectRoute('payment.index', navigate: true);
        } else {
            $this->redirectRoute('profile.edit', navigate: true);
        }
    }
};
?>

<div class="flex h-full w-full flex-1 flex-col gap-4">
    <div class="flex flex-col gap-4 rounded-xl border border-neutral-200 bg-white dark:bg-transparent p-4 dark:border-neutral-700 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <flux:heading size="xl">Record Payment</flux:heading>
            <flux:text class="mt-1">Manually record cash, POS, or bank payments. To pay online via Topify or another gateway, use Pay Online.</flux:text>
        </div>
        <div class="flex flex-wrap gap-2">
            <flux:button variant="primary" icon="credit-card" size="sm" :href="route('payment.checkout', array_filter(['booking' => $booking_id]))" wire:navigate>Pay Online (Gateways)</flux:button>
            @can('view-payment')
                <flux:button variant="ghost" icon="arrow-left" size="sm" :href="route('payment.index')" wire:navigate>Back</flux:button>
            @endcan
        </div>
    </div>

    <x-flash-message />

    <div class="rounded-xl border border-neutral-200 bg-white dark:bg-transparent p-4 dark:border-neutral-700">
        <form wire:submit.prevent="save" class="space-y-4">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <flux:select wire:model.live="booking_id" label="Booking" required>
                        <flux:select.option value="">Select booking</flux:select.option>
                        @foreach($bookings as $booking)
                            <flux:select.option value="{{ $booking->id }}">
                                {{ $booking->booking_reference }} - {{ $booking->user?->name }} ({{ $booking->status }})
                            </flux:select.option>
                        @endforeach
                    </flux:select>
                    @php($selectedReservation = $this->selectedBooking())
                    @if($selectedReservation?->status === 'Pending' && $selectedReservation->reservation_expires_at)
                        <flux:text class="mt-1 text-xs text-amber-600 dark:text-amber-400">
                            Reserved until {{ $selectedReservation->reservation_expires_at->format('H:i') }}. Select status "Completed" to secure the booking.
                        </flux:text>
                    @endif
                </div>

                <flux:select wire:model.live="user_id" label="Tenant" required>
                    <flux:select.option value="">Select tenant</flux:select.option>
                    @foreach($tenants as $tenant)
                        <flux:select.option value="{{ $tenant->id }}">{{ $tenant->name }}</flux:select.option>
                    @endforeach
                </flux:select>

                <flux:select wire:model.live="payment_method" label="Payment Method" required>
                    <flux:select.option value="Bank Transfer">Bank Transfer</flux:select.option>
                    <flux:select.option value="Cash">Cash</flux:select.option>
                    <flux:select.option value="Card">Card</flux:select.option>
                    <flux:select.option value="POS">POS</flux:select.option>
                </flux:select>

                <flux:input wire:model.live="amount" label="Amount" type="number" step="0.01" min="0" required />

                <flux:select wire:model.live="status" label="Status" required>
                    <flux:select.option value="Pending">Pending</flux:select.option>
                    <flux:select.option value="Completed">Completed</flux:select.option>
                    <flux:select.option value="Failed">Failed</flux:select.option>
                </flux:select>
            </div>

            <flux:textarea wire:model.live="notes" label="Notes" rows="3" placeholder="Optional notes" />

            @if($status === \App\Models\Payment::STATUS_COMPLETED)
                <flux:callout variant="info" icon="information-circle">
                    <flux:text>When a payment is marked as <strong>Completed</strong>, a lease is automatically created for the booking if one does not already exist.</flux:text>
                </flux:callout>
            @endif

            <div class="flex items-center gap-2">
                <flux:button type="submit" variant="primary">Save Payment</flux:button>
                @can('view-payment')
                <flux:button :href="route('payment.index')" variant="ghost">Cancel</flux:button>
            @endcan
            </div>
        </form>
    </div>
</div>