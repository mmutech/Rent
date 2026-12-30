<?php

use App\Models\Payment;
use Flux\Flux;
use Livewire\Component;
use Livewire\WithPagination;

new class extends Component
{
    use WithPagination;

    public string $search = '';
    public string $status = '';
    public ?Payment $selectedPayment = null;

    public function boot(): void
    {
        abort_unless(auth()->user()?->hasPermissionTo('view-payment'), 403);
    }

    public function mount(): void
    {
        if (! auth()->user()->hasPermissionTo('view-payment')) {
            abort(403);
        }
    }

    public function getPaymentsProperty()
    {
        return Payment::query()
            ->with(['booking', 'user', 'provider'])
            ->when($this->search, function ($query): void {
                $query->where(function ($q): void {
                    $q->where('reference_number', 'like', "%{$this->search}%")
                        ->orWhere('payment_method', 'like', "%{$this->search}%")
                        ->orWhereHas('user', fn ($uq) => $uq->where('name', 'like', "%{$this->search}%"));
                });
            })
            ->when($this->status !== '', fn ($query) => $query->where('status', $this->status))
            ->latest()
            ->paginate(10);
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingStatus(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'status');
        $this->resetPage();
    }

    public function confirmDelete(int $id): void
    {
        abort_unless(auth()->user()->hasPermissionTo('delete-payment'), 403);

        $this->selectedPayment = Payment::findOrFail($id);
        Flux::modal('delete-payment')->show();
    }

    public function delete(): void
    {
        abort_unless(auth()->user()->hasPermissionTo('delete-payment'), 403);

        if (! $this->selectedPayment) {
            return;
        }

        $this->selectedPayment->delete();
        Flux::modal('delete-payment')->close();
        $this->selectedPayment = null;
        session()->flash('success', 'Payment deleted successfully.');
        $this->resetPage();
    }
};
?>

<x-index-table
    title="Payments"
    description="Track rent and booking payments."
    :count="$this->payments->total()"
    :paginator="$this->payments"
    create-route="payment.create"
    create-label="New Payment"
    search-placeholder="Search reference, method, tenant..."
    :status-options="['Pending' => 'Pending', 'Completed' => 'Completed', 'Failed' => 'Failed']"
    :colspan="8"
    empty-message="No payments found matching your filters."
    :clear-filters="true"
    delete-modal="delete-payment"
    delete-title="Delete Payment"
    :selected-name="$selectedPayment?->reference_number"
    delete-label="Delete Payment"
>
    <x-slot:stats>
        <x-stat-card label="Total Payments" :value="Payment::count()" color="blue">
            <flux:icon.banknotes class="size-5" />
        </x-stat-card>
        <x-stat-card label="Completed" :value="Payment::where('status', 'Completed')->count()" color="green">
            <flux:icon.check-circle class="size-5" />
        </x-stat-card>
        <x-stat-card label="Pending" :value="Payment::where('status', 'Pending')->count()" color="amber">
            <flux:icon.clock class="size-5" />
        </x-stat-card>
        <x-stat-card label="Failed" :value="Payment::where('status', 'Failed')->count()" color="red">
            <flux:icon.x-circle class="size-5" />
        </x-stat-card>
    </x-slot:stats>

    <x-slot:head>
        <tr>
            <th scope="col">Reference</th>
            <th scope="col">Tenant</th>
            <th scope="col">Booking</th>
            <th scope="col">Method</th>
            <th scope="col" class="text-right">Amount</th>
            <th scope="col" class="text-center">Status</th>
            <th scope="col">Date</th>
            <th scope="col" class="text-center">Actions</th>
        </tr>
    </x-slot:head>

    <x-slot:body>
        @foreach ($this->payments as $payment)
            <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/50">
                <td class="font-medium whitespace-nowrap text-slate-900 dark:text-white">
                    <a href="{{ route('payment.show', $payment) }}" class="hover:underline" wire:navigate>{{ $payment->reference_number }}</a>
                </td>
                <td>{{ $payment->user?->name ?? 'N/A' }}</td>
                <td>{{ $payment->booking?->booking_reference ?? 'N/A' }}</td>
                <td>
                    <div>{{ $payment->provider?->name ?? $payment->payment_method }}</div>
                    @if($payment->payment_provider_id && $payment->provider?->driver !== 'manual')
                        <div class="text-xs text-slate-500">Online gateway</div>
                    @endif
                </td>
                <td class="whitespace-nowrap text-right font-medium">₦{{ number_format((float) $payment->amount, 2) }}</td>
                <td class="whitespace-nowrap text-center">
                    <x-status-badge :status="$payment->status" />
                    @if($payment->status === \App\Models\Payment::STATUS_PENDING && $payment->payment_provider_id)
                        <div class="mt-1">
                            <a href="{{ route('payment.gateway', $payment) }}" wire:navigate class="text-xs font-medium text-blue-600 hover:underline dark:text-blue-400">
                                {{ $payment->provider?->driver === 'manual' ? 'View instructions' : 'Continue payment' }}
                            </a>
                        </div>
                    @endif
                </td>
                <td class="whitespace-nowrap">{{ $payment->created_at?->format('M d, Y') }}</td>
                <x-index-actions show-route="payment.show" edit-route="payment.edit" :model="$payment" />
            </tr>
        @endforeach
    </x-slot:body>
</x-index-table>
