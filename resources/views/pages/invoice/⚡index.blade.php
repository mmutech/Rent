<?php

use App\Models\Invoice;
use Flux\Flux;
use Livewire\Component;
use Livewire\WithPagination;

new class extends Component
{
    use WithPagination;

    public string $search = '';
    public string $status = '';
    public ?Invoice $selectedInvoice = null;

    public function boot(): void
    {
        abort_unless(auth()->user()?->hasPermissionTo('view-invoice'), 403);
    }

    public function mount(): void
    {
        if (! auth()->user()->hasPermissionTo('view-invoice')) {
            abort(403);
        }
    }

    public function getInvoicesProperty()
    {
        return Invoice::query()
            ->with(['booking.user'])
            ->when($this->search, function ($q): void {
                $q->where(fn ($qq) => $qq->where('invoice_number', 'like', "%{$this->search}%")
                    ->orWhereHas('booking.user', fn ($u) => $u->where('name', 'like', "%{$this->search}%")));
            })
            ->when($this->status !== '', fn ($q) => $q->where('status', $this->status))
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
        abort_unless(auth()->user()->hasPermissionTo('delete-invoice'), 403);

        $this->selectedInvoice = Invoice::findOrFail($id);
        Flux::modal('delete-invoice')->show();
    }

    public function delete(): void
    {
        abort_unless(auth()->user()->hasPermissionTo('delete-invoice'), 403);

        if (! $this->selectedInvoice) {
            return;
        }
        $this->selectedInvoice->delete();
        Flux::modal('delete-invoice')->close();
        $this->selectedInvoice = null;
        session()->flash('success', 'Invoice deleted successfully.');
        $this->resetPage();
    }
};
?>

<x-index-table
    title="Invoices"
    description="Manage booking invoices."
    :count="$this->invoices->total()"
    :paginator="$this->invoices"
    create-route="invoice.create"
    create-label="New Invoice"
    search-placeholder="Search invoice or tenant..."
    :status-options="['Pending' => 'Pending', 'Paid' => 'Paid', 'Overdue' => 'Overdue']"
    :colspan="6"
    empty-message="No invoices found matching your filters."
    :clear-filters="true"
    delete-modal="delete-invoice"
    delete-title="Delete Invoice"
    :selected-name="$selectedInvoice?->invoice_number"
    delete-label="Delete Invoice"
>
    <x-slot:stats>
        <x-stat-card label="Total Invoices" :value="Invoice::count()" color="blue">
            <flux:icon.document-text class="size-5" />
        </x-stat-card>
        <x-stat-card label="Pending" :value="Invoice::where('status', 'Pending')->count()" color="amber">
            <flux:icon.clock class="size-5" />
        </x-stat-card>
        <x-stat-card label="Paid" :value="Invoice::where('status', 'Paid')->count()" color="green">
            <flux:icon.check-circle class="size-5" />
        </x-stat-card>
        <x-stat-card label="Overdue" :value="Invoice::where('status', 'Overdue')->count()" color="red">
            <flux:icon.exclamation-triangle class="size-5" />
        </x-stat-card>
    </x-slot:stats>

    <x-slot:head>
        <tr>
            <th scope="col">Invoice #</th>
            <th scope="col">Booking / Tenant</th>
            <th scope="col" class="text-right">Amount</th>
            <th scope="col">Due Date</th>
            <th scope="col" class="text-center">Status</th>
            <th scope="col" class="text-center">Actions</th>
        </tr>
    </x-slot:head>

    <x-slot:body>
        @foreach ($this->invoices as $invoice)
            <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/50">
                <td class="font-medium whitespace-nowrap text-slate-900 dark:text-white">
                    <a href="{{ route('invoice.show', $invoice) }}" class="hover:underline" wire:navigate>{{ $invoice->invoice_number }}</a>
                </td>
                <td>
                    <div class="font-medium">{{ $invoice->booking?->booking_reference ?? 'N/A' }}</div>
                    <div class="text-xs text-slate-500 dark:text-slate-400">{{ $invoice->booking?->user?->name ?? 'N/A' }}</div>
                </td>
                <td class="whitespace-nowrap text-right font-medium">₦{{ number_format((float) $invoice->amount, 2) }}</td>
                <td class="whitespace-nowrap">{{ \Illuminate\Support\Carbon::parse($invoice->due_date)->format('M d, Y') }}</td>
                <td class="whitespace-nowrap text-center"><x-status-badge :status="$invoice->status" /></td>
                <x-index-actions show-route="invoice.show" edit-route="invoice.edit" :model="$invoice" />
            </tr>
        @endforeach
    </x-slot:body>
</x-index-table>
