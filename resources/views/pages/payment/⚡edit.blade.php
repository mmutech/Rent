<?php

use App\Models\Booking;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

new class extends Component
{
    public Payment $payment;
    public ?int $booking_id = null;
    public ?int $user_id = null;
    public string $payment_method = '';
    public ?float $amount = null;
    public string $status = 'Pending';
    public ?string $notes = null;

    public $bookings = [];
    public $tenants = [];

    public function boot(): void
    {
        abort_unless(auth()->user()?->hasPermissionTo('update-payment'), 403);
    }

    public function mount(Payment $payment): void
    {
        if (! auth()->user()->hasPermissionTo('update-payment')) {
            abort(403);
        }

        $this->payment = $payment;
        $this->booking_id = $payment->booking_id;
        $this->user_id = $payment->user_id;
        $this->payment_method = $payment->payment_method;
        $this->amount = (float) $payment->amount;
        $this->status = $payment->status;
        $this->notes = $payment->notes;
        $this->bookings = Booking::with('user')
            ->whereIn('status', [Booking::STATUS_PENDING, Booking::STATUS_CONFIRMED])
            ->orWhere('id', $payment->booking_id)
            ->latest()
            ->get();
        $this->tenants = User::role('Tenant')->orderBy('name')->get(['id', 'name']);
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
                        $fail('Payments cannot be attached to cancelled or expired reservations.');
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

    public function save(): void
    {
        abort_unless(auth()->user()->hasPermissionTo('update-payment'), 403);

        $validated = $this->validate();
        DB::transaction(fn () => $this->payment->update($validated));

        session()->flash(
            'success',
            $validated['status'] === Payment::STATUS_COMPLETED
                ? 'Payment updated. The booking is secured and a lease was created automatically if one did not already exist.'
                : 'Payment updated successfully.'
        );
        if (auth()->user()->can('view-payment')) {
            $this->redirectRoute('payment.show', $this->payment, navigate: true);
        } else {
            $this->redirectRoute('profile.edit', navigate: true);
        }
    }
};
?>

<div class="flex h-full w-full flex-1 flex-col gap-4">
    <div class="flex items-center justify-between rounded-xl border border-neutral-200 bg-white dark:bg-transparent p-4 dark:border-neutral-700">
        <div><flux:heading size="xl">Edit Payment</flux:heading><flux:text class="mt-1">Update payment details.</flux:text></div>
        @can('view-payment')
            <flux:button variant="ghost" icon="arrow-left" :href="route('payment.show', $payment)">Back</flux:button>
        @endcan
    </div>
    <div class="rounded-xl border border-neutral-200 bg-white dark:bg-transparent p-4 dark:border-neutral-700">
        <form wire:submit.prevent="save" class="space-y-4">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <flux:select wire:model.live="booking_id" label="Booking" required>
                    @foreach($bookings as $booking)
                        <flux:select.option value="{{ $booking->id }}">{{ $booking->booking_reference }} - {{ $booking->user?->name }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:select wire:model.live="user_id" label="Tenant" required>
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
            <flux:textarea wire:model.live="notes" label="Notes" rows="3" />

            @if($status === \App\Models\Payment::STATUS_COMPLETED)
                <flux:callout variant="info" icon="information-circle">
                    <flux:text>When a payment is marked as <strong>Completed</strong>, a lease is automatically created for the booking if one does not already exist.</flux:text>
                </flux:callout>
            @endif

            <div class="flex gap-2"><flux:button type="submit" variant="primary">Update Payment</flux:button>@can('view-payment')<flux:button :href="route('payment.show', $payment)" variant="ghost">Cancel</flux:button>@endcan</div>
        </form>
    </div>
</div>