<?php

use App\Models\Booking;
use App\Models\Renewal;
use Flux\Flux;
use Livewire\Component;
use Livewire\WithPagination;

new class extends Component
{
    use WithPagination;

    public string $search = '';
    public string $status = '';
    public string $sortField = 'created_at';
    public string $sortDirection = 'desc';

    public ?Booking $selectedBooking = null;

    protected $queryString = [
        'search' => ['except' => ''],
        'status' => ['except' => ''],
        'sortField' => ['except' => 'created_at'],
        'sortDirection' => ['except' => 'desc'],
    ];

    public function boot(): void
    {
        abort_unless(auth()->user()?->hasPermissionTo('view-booking'), 403);
    }

    public function mount(): void
    {
        if (! auth()->user()->hasPermissionTo('view-booking')) {
            abort(403);
        }
    }

    public function getBookingsProperty()
    {
        return Booking::query()
            ->with(['user', 'property', 'property.compound', 'agent'])
            ->when($this->search, function ($query): void {
                $query->where(function ($q): void {
                    $q->where('booking_reference', 'like', "%{$this->search}%")
                        ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$this->search}%")
                            ->orWhere('email', 'like', "%{$this->search}%")
                            ->orWhere('phone', 'like', "%{$this->search}%"))
                        ->orWhereHas('property', fn ($p) => $p->where('title', 'like', "%{$this->search}%"))
                        ->orWhere('total_price', 'like', "%{$this->search}%");
                });
            })
            ->when($this->status !== '', fn ($query) => $query->where('status', $this->status))
            ->orderBy($this->sortField, $this->sortDirection)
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

    public function sortBy(string $field): void
    {
        if (! in_array($field, ['id', 'booking_reference', 'user_id', 'property_id', 'start_date', 'end_date', 'total_price', 'status', 'created_at'], true)) {
            return;
        }

        if ($this->sortField === $field) {
            $this->sortDirection = $this->sortDirection === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sortField = $field;
            $this->sortDirection = 'asc';
        }
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'status', 'sortField', 'sortDirection');
        $this->resetPage();
    }

    public function confirmDelete(int $id): void
    {
        abort_unless(auth()->user()->hasPermissionTo('delete-booking'), 403);

        $this->selectedBooking = Booking::findOrFail($id);
        Flux::modal('delete-booking')->show();
    }

    public function delete(): void
    {
        abort_unless(auth()->user()->hasPermissionTo('delete-booking'), 403);

        if (! $this->selectedBooking) {
            return;
        }

        if ($this->selectedBooking->payments()->exists() || $this->selectedBooking->invoice()->exists() || $this->selectedBooking->lease()->exists() || Renewal::where('booking_id', $this->selectedBooking->id)->exists()) {
            session()->flash('error', 'This booking has related records and cannot be deleted.');
            Flux::modal('delete-booking')->close();

            return;
        }

        $this->selectedBooking->delete();
        Flux::modal('delete-booking')->close();

        session()->flash('success', 'Booking deleted successfully.');

        $this->reset('selectedBooking');
        $this->resetPage();
    }
};
?>

<x-index-table
    title="Bookings"
    description="Manage all bookings and their statuses."
    :count="$this->bookings->total()"
    :paginator="$this->bookings"
    create-route="booking.create"
    create-label="New Booking"
    search-placeholder="Search by reference, tenant, property, or amount..."
    :status-options="['Pending' => 'Pending (Reserved)', 'Confirmed' => 'Confirmed', 'Cancelled' => 'Cancelled', 'Expired' => 'Expired']"
    :colspan="9"
    empty-message="No bookings found matching your filters."
    :clear-filters="true"
    delete-modal="delete-booking"
    delete-title="Delete Booking"
    :selected-name="$selectedBooking?->booking_reference"
    delete-label="Delete Booking"
>
    <x-slot:stats>
        <x-stat-card label="Total Bookings" :value="Booking::count()" color="blue">
            <flux:icon.calendar-days class="size-5" />
        </x-stat-card>
        <x-stat-card label="Reserved (30-min)" :value="Booking::where('status', 'Pending')->where('reservation_expires_at', '>', now())->count()" color="amber">
            <flux:icon.clock class="size-5" />
        </x-stat-card>
        <x-stat-card label="Confirmed" :value="Booking::where('status', 'Confirmed')->count()" color="green">
            <flux:icon.check-circle class="size-5" />
        </x-stat-card>
        <x-stat-card label="Expired" :value="Booking::where('status', 'Expired')->count()" color="zinc">
            <flux:icon.x-circle class="size-5" />
        </x-stat-card>
    </x-slot:stats>

    <x-slot:head>
        <tr>
            <x-index-sort-header field="id" label="#" :sort-field="$sortField" :sort-direction="$sortDirection" align="center" />
            <x-index-sort-header field="booking_reference" label="Reference" :sort-field="$sortField" :sort-direction="$sortDirection" />
            <x-index-sort-header field="user_id" label="Tenant" :sort-field="$sortField" :sort-direction="$sortDirection" />
            <x-index-sort-header field="property_id" label="Property" :sort-field="$sortField" :sort-direction="$sortDirection" />
            <x-index-sort-header field="start_date" label="Start Date" :sort-field="$sortField" :sort-direction="$sortDirection" align="center" />
            <x-index-sort-header field="end_date" label="End Date" :sort-field="$sortField" :sort-direction="$sortDirection" align="center" />
            <x-index-sort-header field="total_price" label="Amount" :sort-field="$sortField" :sort-direction="$sortDirection" align="right" />
            <x-index-sort-header field="status" label="Status" :sort-field="$sortField" :sort-direction="$sortDirection" align="center" />
            <th scope="col" class="text-center">Actions</th>
        </tr>
    </x-slot:head>

    <x-slot:body>
        @foreach ($this->bookings as $booking)
            <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/50">
                <td class="whitespace-nowrap text-slate-500 dark:text-slate-400">{{ $loop->iteration }}</td>
                <td class="font-medium whitespace-nowrap text-slate-900 dark:text-white">
                    <a href="{{ route('booking.show', $booking) }}" class="hover:underline" wire:navigate>{{ $booking->booking_reference }}</a>
                </td>
                <td>
                    <div class="font-medium text-slate-900 dark:text-white">{{ $booking->user?->name ?? 'N/A' }}</div>
                    @if ($booking->user?->phone)
                        <div class="text-xs text-slate-500 dark:text-slate-400">{{ $booking->user->phone }}</div>
                    @endif
                </td>
                <td>
                    <div class="font-medium text-slate-900 dark:text-white">{{ $booking->property?->title ?? 'N/A' }}</div>
                    @if ($booking->property?->compound?->name)
                        <div class="text-xs text-slate-500 dark:text-slate-400">{{ $booking->property->compound->name }}</div>
                    @endif
                </td>
                <td class="whitespace-nowrap text-center">{{ $booking->start_date }}</td>
                <td class="whitespace-nowrap text-center">{{ $booking->end_date }}</td>
                <td class="whitespace-nowrap text-right font-medium">₦{{ number_format((float) $booking->total_price, 2) }}</td>
                <td class="whitespace-nowrap text-center">
                    <x-status-badge :status="$booking->status === 'Pending' && $booking->isReservationExpired() ? 'Expired' : $booking->status" />
                    @if($booking->status === 'Pending' && $booking->reservation_expires_at)
                        <div class="mt-1 text-xs text-slate-500 dark:text-slate-400">
                            until {{ $booking->reservation_expires_at->format('H:i') }}
                        </div>
                    @endif
                </td>
                <x-index-actions show-route="booking.show" edit-route="booking.edit" :model="$booking" />
            </tr>
        @endforeach
    </x-slot:body>
</x-index-table>
