<?php

use App\Models\Booking;
use App\Models\Invoice;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

new class extends Component
{
    public ?int $booking_id = null;

    public ?float $amount = null;

    public ?string $invoice_date = null;

    public ?string $due_date = null;

    public string $status = 'Pending';

    public ?string $notes = null;

    public $bookings = [];

    public function boot(): void
    {
        abort_unless(auth()->user()?->hasPermissionTo('create-invoice'), 403);
    }

    public function mount(): void
    {
        abort_unless(auth()->user()->hasPermissionTo('create-invoice'), 403);

        $this->invoice_date = now()->toDateString();
        $this->due_date = now()->addDays(7)->toDateString();
        $this->bookings = Booking::with('user')->latest()->get();
    }

    protected function rules(): array
    {
        return [
            'booking_id' => ['required', 'exists:bookings,id'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'invoice_date' => ['required', 'date'],
            'due_date' => ['required', 'date', 'after_or_equal:invoice_date'],
            'status' => ['required', 'in:Pending,Paid,Overdue'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function save(): void
    {
        abort_unless(auth()->user()->hasPermissionTo('create-invoice'), 403);

        $validated = $this->validate();
        DB::transaction(fn () => Invoice::create([
            ...$validated,
            'invoice_number' => Invoice::generateInvoiceNumber(),
        ]));

        session()->flash('success', 'Invoice created successfully.');

        if (auth()->user()->can('view-invoice')) {
            $this->redirectRoute('invoice.index', navigate: true);
        } else {
            $this->redirectRoute('profile.edit', navigate: true);
        }
    }
};
?>

<div class="flex h-full w-full flex-1 flex-col gap-4">
    <div class="flex items-center justify-between rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
        <div>
            <flux:heading size="xl">New Invoice</flux:heading>
            <flux:text class="mt-1">Create an invoice for a booking.</flux:text>
        </div>
        @can('view-invoice')
            <flux:button variant="ghost" icon="arrow-left" :href="route('invoice.index')">Back</flux:button>
        @endcan
    </div>

    <div class="rounded-xl border border-neutral-200 p-4 dark:border-neutral-700">
        <form wire:submit.prevent="save" class="space-y-4">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <flux:select wire:model.live="booking_id" label="Booking" required>
                    <flux:select.option value="">Select booking</flux:select.option>
                    @foreach($bookings as $booking)
                        <flux:select.option value="{{ $booking->id }}">{{ $booking->booking_reference }} - {{ $booking->user?->name }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:input wire:model.live="amount" type="number" step="0.01" min="0" label="Amount" required />
                <flux:input wire:model.live="invoice_date" type="date" label="Invoice Date" required />
                <flux:input wire:model.live="due_date" type="date" label="Due Date" required />
                <flux:select wire:model.live="status" label="Status" required>
                    <flux:select.option value="Pending">Pending</flux:select.option>
                    <flux:select.option value="Paid">Paid</flux:select.option>
                    <flux:select.option value="Overdue">Overdue</flux:select.option>
                </flux:select>
            </div>
            <flux:textarea wire:model.live="notes" label="Notes" rows="3" />
            <div class="flex gap-2">
                <flux:button type="submit" variant="primary">Create Invoice</flux:button>
                @can('view-invoice')
                    <flux:button :href="route('invoice.index')" variant="ghost">Cancel</flux:button>
                @endcan
            </div>
        </form>
    </div>
</div>
