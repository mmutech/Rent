<?php

use App\Actions\Bookings\ManageBookingReservation;
use App\Models\Booking;
use App\Models\Renewal;
use App\Models\User;
use App\Models\Property;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;

new class extends Component
{
    use AuthorizesRequests;

    public $booking;
    public $bookingId;
    public $tenant;
    public $property;
    public $agent;
    public $compound;

    // Statistics
    public $totalPayments = 0;
    public $totalPaid = 0;
    public $remainingBalance = 0;
    public $paymentStatus = 'Unpaid';

    public ?Booking $selectedBooking = null;

    public function boot(): void
    {
        abort_unless(auth()->user()?->hasPermissionTo('view-booking'), 403);
    }

    public function mount(Booking $booking)
    {
        // Check permission
        if (!auth()->user()->hasPermissionTo('view-booking')) {
            abort(403);
        }

        $user = Auth::user();

        // Load booking with all relationships
        $this->booking = Booking::with([
            'user',
            'property',
            'property.compound',
            'property.category',
            'agent',
            'payments',
            'lease.createdBy',
        ])->findOrFail($booking->id);

        $this->bookingId = $this->booking->id;

        if ($this->booking->isReservationExpired()) {
            app(ManageBookingReservation::class)->expireDue();
            $this->booking->refresh();
        }

        // Set related data
        $this->tenant = $this->booking->user;
        $this->property = $this->booking->property;
        $this->compound = $this->property?->compound;
        $this->agent = $this->booking->agent;

        // Load payment statistics
        $this->loadPaymentStats();
    }

    /**
     * Refresh booking data from storage (used by reservation countdown polling).
     */
    public function refreshState(): void
    {
        abort_unless(auth()->user()->hasPermissionTo('view-booking'), 403);

        if ($this->booking->status === Booking::STATUS_PENDING && $this->booking->isReservationExpired()) {
            app(ManageBookingReservation::class)->expireDue();
        }

        $this->booking->refresh()->load([
            'user',
            'property',
            'property.compound',
            'property.category',
            'agent',
            'payments',
            'lease.createdBy',
        ]);
        $this->tenant = $this->booking->user;
        $this->property = $this->booking->property;
        $this->compound = $this->property?->compound;
        $this->agent = $this->booking->agent;
        $this->loadPaymentStats();
    }

    /**
     * Load payment statistics
     */
    private function loadPaymentStats(): void
    {
        $this->totalPayments = $this->booking->payments()->count();
        $this->totalPaid = $this->booking->payments()
            ->where('status', 'Completed')
            ->sum('amount');

        $this->remainingBalance = $this->booking->total_price - $this->totalPaid;

        if ($this->remainingBalance <= 0) {
            $this->paymentStatus = 'Paid';
        } elseif ($this->totalPaid > 0) {
            $this->paymentStatus = 'Partial';
        } else {
            $this->paymentStatus = 'Unpaid';
        }
    }

    public function isHoldingReservation(): bool
    {
        return $this->booking->status === Booking::STATUS_PENDING
            && $this->booking->reservation_expires_at !== null
            && ! $this->booking->reservation_expires_at->isPast();
    }

    public function getReservationCountdown(): string
    {
        $seconds = $this->booking->remainingReservationSeconds();
        $minutes = intdiv($seconds, 60);
        $remainingSeconds = $seconds % 60;

        return sprintf('%dm %02ds', $minutes, $remainingSeconds);
    }

    /**
     * Get status badge color
     */
    public function getStatusColor($status): string
    {
        return match($status) {
            'Pending' => 'bg-yellow-500',
            'Confirmed' => 'bg-blue-500',
            'Cancelled' => 'bg-red-500',
            'Expired' => 'bg-zinc-500',
            default => 'bg-gray-500',
        };
    }

    /**
     * Get status label
     */
    public function getStatusLabel($status): string
    {
        return match($status) {
            'Pending' => $this->isHoldingReservation() ? 'Reserved (Awaiting Payment)' : 'Pending',
            'Confirmed' => 'Confirmed',
            'Cancelled' => 'Cancelled',
            'Expired' => 'Expired',
            default => ucfirst(str_replace('_', ' ', $status)),
        };
    }

    /**
     * Get payment status color
     */
    public function getPaymentStatusColor($status): string
    {
        return match($status) {
            'Paid' => 'bg-green-500',
            'Partial' => 'bg-yellow-500',
            'Unpaid' => 'bg-red-500',
            default => 'bg-gray-500',
        };
    }

    /**
     * Get formatted price
     */
    public function getFormattedPrice($amount): string
    {
        return '₦' . number_format((float) $amount, 2);
    }

    /**
     * Format date for display
     */
    public function formatDate($date): string
    {
        if (!$date) {
            return 'N/A';
        }
        
        return $date instanceof \Carbon\Carbon 
            ? $date->format('M d, Y') 
            : \Carbon\Carbon::parse($date)->format('M d, Y');
    }

    /**
     * Format datetime for display
     */
    public function formatDateTime($date): string
    {
        if (!$date) {
            return 'N/A';
        }
        
        return $date instanceof \Carbon\Carbon 
            ? $date->format('M d, Y H:i') 
            : \Carbon\Carbon::parse($date)->format('M d, Y H:i');
    }

    /**
     * Calculate days remaining
     */
    public function getDaysRemaining($endDate): ?int
    {
        if (!$endDate) {
            return null;
        }
        
        $end = $endDate instanceof \Carbon\Carbon 
            ? $endDate 
            : \Carbon\Carbon::parse($endDate);
        
        $today = now()->startOfDay();
        
        if ($end->lt($today)) {
            return 0;
        }
        
        return $today->diffInDays($end);
    }

    /**
     * Get booking duration
     */
    public function getBookingDuration($startDate, $endDate): string
    {
        if (!$startDate || !$endDate) {
            return 'N/A';
        }
        
        $start = $startDate instanceof \Carbon\Carbon 
            ? $startDate 
            : \Carbon\Carbon::parse($startDate);
        
        $end = $endDate instanceof \Carbon\Carbon 
            ? $endDate 
            : \Carbon\Carbon::parse($endDate);
        
        $months = $start->diffInMonths($end);
        
        if ($months > 0) {
            return $months . ' month' . ($months > 1 ? 's' : '');
        }
        
        $days = $start->diffInDays($end);
        return $days . ' day' . ($days > 1 ? 's' : '');
    }

    /**
     * Get progress percentage
     */
    public function getProgressPercentage(): int
    {
        if ($this->booking->total_price <= 0) {
            return 0;
        }
        
        return min(100, round(($this->totalPaid / $this->booking->total_price) * 100));
    }

    /**
     * Confirm delete action
     */
    public function confirmDelete(): void
    {
        abort_unless(auth()->user()->hasPermissionTo('delete-booking'), 403);

        $this->selectedBooking = $this->booking;
        Flux::modal('delete-booking')->show();
    }

    public function delete(): void
    {
        abort_unless(auth()->user()->hasPermissionTo('delete-booking'), 403);

        if ($this->booking->payments()->exists() || $this->booking->lease()->exists() || Renewal::where('booking_id', $this->booking->id)->exists()) {
            session()->flash('error', 'This booking has related records and cannot be deleted.');
            Flux::modal('delete-booking')->close();

            return;
        }

        $this->booking->delete();
        Flux::modal('delete-booking')->close();

        session()->flash('success', 'Booking deleted successfully.');

        if (auth()->user()->can('view-booking')) {
            $this->redirectRoute('booking.index', navigate: true);
        } else {
            $this->redirectRoute('profile.edit', navigate: true);
        }
    }

    /**
     * Get tenant initials for avatar
     */
    public function getInitials($name): string
    {
        if (!$name) {
            return '?';
        }
        
        $words = explode(' ', trim($name));
        $initials = '';
        
        foreach ($words as $word) {
            if (!empty($word)) {
                $initials .= strtoupper($word[0]);
            }
        }
        
        return substr($initials, 0, 2);
    }

    /**
     * Get status icon
     */
    public function getStatusIcon($status): string
    {
        return match($status) {
            'Pending' => 'clock',
            'Confirmed' => 'check-badge',
            'Active' => 'check-circle',
            'Completed' => 'check',
            'Cancelled' => 'x-circle',
            'Expired' => 'clock',
            'Overdue' => 'exclamation-triangle',
            default => 'question-mark-circle',
        };
    }

    /**
     * Confirm Booking
     */
    public function confirmBooking(int $id): void
    {
        abort_unless(auth()->user()->hasPermissionTo('update-booking'), 403);

        $this->selectedBooking = Booking::findOrFail($id);
        Flux::modal('confirm-booking')->show();
    }

    public function confirm(): void
    {
        abort_unless(auth()->user()->hasPermissionTo('update-booking'), 403);

        if (! $this->selectedBooking) {
            return;
        }

        try {
            app(ManageBookingReservation::class)->confirm($this->selectedBooking);
            $this->selectedBooking->update(['updated_by' => auth()->id()]);

            session()->flash('success', 'Booking confirmed and reservation secured.');
        } catch (ValidationException $e) {
            session()->flash('error', $e->validator->errors()->first());
        }

        Flux::modal('confirm-booking')->close();
        $this->refreshState();
        $this->reset('selectedBooking');
    }

    /**
     * Cancel Booking
     */
    public function confirmCancel(int $id): void
    {
        abort_unless(auth()->user()->hasPermissionTo('update-booking'), 403);

        $this->selectedBooking = Booking::findOrFail($id);
        Flux::modal('cancel-booking')->show();
    }

    public function cancel(): void
    {
        abort_unless(auth()->user()->hasPermissionTo('update-booking'), 403);

        if (! $this->selectedBooking) {
            return;
        }

        app(ManageBookingReservation::class)->cancel($this->selectedBooking, Auth::id());

        Flux::modal('cancel-booking')->close();

        session()->flash('success', 'Booking cancelled. Property reservation released.');

        $this->refreshState();
        $this->reset('selectedBooking');
    }
};
?>

<div class="flex h-full w-full flex-1 flex-col gap-4" @if($booking->status === 'Pending') wire:poll.15s="refreshState" @endif>
    <!-- Header -->
    <div class="flex flex-col gap-4 rounded-xl border border-neutral-200 bg-white dark:bg-transparent p-4 dark:border-neutral-700 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <div class="flex items-center gap-3">
                <flux:heading size="xl">Booking Details</flux:heading>
                <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium text-white {{ $this->getStatusColor($booking->status) }}">
                    <flux:icon :name="$this->getStatusIcon($booking->status)" class="mr-1 h-3 w-3" />
                    {{ $this->getStatusLabel($booking->status) }}
                </span>
            </div>
            <flux:text class="mt-1 font-mono text-sm">
                Reference: {{ $booking->booking_reference ?? 'N/A' }}
            </flux:text>
        </div>

        <div class="flex items-center gap-2">
            <flux:button :href="route('booking.index')" variant="ghost" icon="arrow-left" size="sm">
                Back to Bookings
            </flux:button>
            
            @can('update-booking')
                <flux:button :href="route('booking.edit', $booking->id)" variant="primary" icon="pencil-square" size="sm">
                    Edit
                </flux:button>
            @endcan
            
            @can('delete-booking')
                <flux:button variant="danger" icon="trash" size="sm" wire:click="confirmDelete">
                    Delete
                </flux:button>
            @endcan
        </div>
    </div>

    <!-- Flash Messages -->
    <x-flash-message />

    @if($this->isHoldingReservation())
        <flux:callout variant="warning" icon="clock" heading="Property reserved — complete payment within 30 minutes">
            <flux:text>
                This property is reserved for <strong>{{ $tenant->name ?? 'this tenant' }}</strong> and returns to <strong>Available</strong> if no payment is completed.
                Time remaining: <strong class="font-mono" data-test="reservation-countdown">{{ $this->getReservationCountdown() }}</strong>
                (expires at {{ $booking->reservation_expires_at->format('M d, Y H:i') }}).
            </flux:text>
            @can('create-payment')
                @php($pendingGatewayPayment = $booking->payments->first(fn ($p) => $p->status === 'Pending' && $p->payment_provider_id !== null))
                <div class="mt-3 flex flex-wrap gap-2">
                    @if($pendingGatewayPayment && auth()->user()->can('view-payment'))
                        <flux:button variant="primary" icon="arrow-path" size="sm" :href="route('payment.gateway', $pendingGatewayPayment)" wire:navigate>
                            Continue Pending Payment (₦{{ number_format((float) $pendingGatewayPayment->amount, 2) }})
                        </flux:button>
                        <flux:button variant="outline" icon="credit-card" size="sm" :href="route('payment.checkout', ['booking' => $booking->id])" wire:navigate>
                            New Payment
                        </flux:button>
                    @else
                        <flux:button variant="primary" icon="credit-card" size="sm" :href="route('payment.checkout', ['booking' => $booking->id])" wire:navigate>
                            Make Payment Now
                        </flux:button>
                    @endif
                </div>
            @endcan
        </flux:callout>
    @elseif($booking->status === 'Expired')
        <flux:callout variant="secondary" icon="clock" heading="Reservation expired">
            <flux:text>
                No payment was completed within {{ \App\Models\Booking::RESERVATION_DURATION_MINUTES }} minutes of booking, so this reservation expired
                and the property is available again.
            </flux:text>
            @can('create-booking')
                <div class="mt-3">
                    <flux:button variant="primary" icon="plus" size="sm" :href="route('booking.create', ['property' => $booking->property_id])" wire:navigate>
                        Book Again
                    </flux:button>
                </div>
            @endcan
        </flux:callout>
    @endif

    <!-- Stats Overview -->
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div class="rounded-xl border border-neutral-200 bg-white p-4 dark:border-neutral-700 dark:bg-neutral-800/50">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm font-medium text-neutral-600 dark:text-neutral-400">Total Price</p>
                    <p class="mt-1 text-2xl font-semibold text-blue-600 dark:text-blue-400">
                        {{ $this->getFormattedPrice($booking->total_price) }}
                    </p>
                </div>
                <div class="rounded-full bg-blue-100 p-3 dark:bg-blue-900/30">
                    <flux:icon.currency-dollar color="blue" />
                </div>
            </div>
        </div>

        <div class="rounded-xl border border-neutral-200 bg-white p-4 dark:border-neutral-700 dark:bg-neutral-800/50">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm font-medium text-neutral-600 dark:text-neutral-400">Total Paid</p>
                    <p class="mt-1 text-2xl font-semibold text-green-600 dark:text-green-400">
                        {{ $this->getFormattedPrice($totalPaid) }}
                    </p>
                </div>
                <div class="rounded-full bg-green-100 p-3 dark:bg-green-900/30">
                    <flux:icon.credit-card color="green" />
                </div>
            </div>
        </div>

        <div class="rounded-xl border border-neutral-200 bg-white p-4 dark:border-neutral-700 dark:bg-neutral-800/50">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm font-medium text-neutral-600 dark:text-neutral-400">Remaining Balance</p>
                    <p class="mt-1 text-2xl font-semibold {{ $remainingBalance > 0 ? 'text-red-600 dark:text-red-400' : 'text-gray-600 dark:text-gray-400' }}">
                        {{ $this->getFormattedPrice($remainingBalance) }}
                    </p>
                </div>
                <div class="rounded-full bg-red-100 p-3 dark:bg-red-900/30">
                    <flux:icon.banknotes color="red" />
                </div>
            </div>
        </div>

        <div class="rounded-xl border border-neutral-200 bg-white p-4 dark:border-neutral-700 dark:bg-neutral-800/50">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm font-medium text-neutral-600 dark:text-neutral-400">Payment Status</p>
                    <p class="mt-1 text-2xl font-semibold">
                        <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium text-white {{ $this->getPaymentStatusColor($paymentStatus) }}">
                            {{ $paymentStatus }}
                        </span>
                    </p>
                </div>
                <div class="rounded-full bg-purple-100 p-3 dark:bg-purple-900/30">
                    <flux:icon.chart-pie color="purple" />
                </div>
            </div>
        </div>
    </div>

    <!-- Lease Details Section -->
    @php($lease = $booking->lease)
    @if($lease && (auth()->user()->can('view-lease') || auth()->user()->can('print-lease') || auth()->user()->can('update-lease')))
        <div class="rounded-xl border border-neutral-200 bg-white p-4 dark:border-neutral-700 dark:bg-neutral-800/50" data-test="booking-lease-details">
            <div class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex flex-wrap items-center gap-3">
                    <flux:heading size="lg">Lease Details</flux:heading>
                    @can('view-lease')
                        <x-status-badge :status="$lease->status" />
                    @endcan
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    @can('print-lease')
                        <flux:button variant="primary" icon="printer" size="sm" :href="route('lease.print', $lease)" data-test="print-lease">
                            Print Lease
                        </flux:button>
                    @endcan
                    @can('view-lease')
                        <flux:button variant="outline" icon="eye" size="sm" :href="route('lease.show', $lease)" wire:navigate>
                            View Lease
                        </flux:button>
                    @endcan
                    @can('update-lease')
                        <flux:button variant="ghost" icon="pencil-square" size="sm" :href="route('lease.edit', $lease)" wire:navigate>
                            Edit Lease
                        </flux:button>
                    @endcan
                </div>
            </div>

            @can('view-lease')
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <div>
                        <flux:text class="text-sm font-medium text-neutral-500">Lease Reference</flux:text>
                        <flux:text class="mt-1 font-mono font-medium">{{ $lease->reference_number }}</flux:text>
                    </div>
                    <div>
                        <flux:text class="text-sm font-medium text-neutral-500">Lease Type</flux:text>
                        <flux:text class="mt-1 font-medium">{{ $lease->lease_type }}</flux:text>
                    </div>
                    <div>
                        <flux:text class="text-sm font-medium text-neutral-500">Payment Frequency</flux:text>
                        <flux:text class="mt-1 font-medium">{{ $lease->payment_frequency }}</flux:text>
                    </div>
                    <div>
                        <flux:text class="text-sm font-medium text-neutral-500">Lease Term</flux:text>
                        <flux:text class="mt-1 font-medium">{{ $this->formatDate($booking->start_date) }} - {{ $this->formatDate($booking->end_date) }}</flux:text>
                        <flux:text class="mt-0.5 text-xs text-neutral-500">{{ $this->getBookingDuration($booking->start_date, $booking->end_date) }} · Total {{ $this->getFormattedPrice($booking->total_price) }}</flux:text>
                    </div>
                </div>

                <div class="mt-4">
                    <flux:text class="text-sm font-medium text-neutral-500">Signatures</flux:text>
                    <div class="mt-2 flex flex-wrap gap-2">
                        <span class="inline-flex items-center gap-2 rounded-full bg-neutral-100 px-3 py-1 text-xs font-medium text-neutral-700 dark:bg-neutral-700/50 dark:text-neutral-200">
                            Tenant
                            <flux:badge size="sm" :color="$lease->signed_by_tenant ? 'green' : 'amber'">{{ $lease->signed_by_tenant ? 'Signed' : 'Pending' }}</flux:badge>
                        </span>
                        <span class="inline-flex items-center gap-2 rounded-full bg-neutral-100 px-3 py-1 text-xs font-medium text-neutral-700 dark:bg-neutral-700/50 dark:text-neutral-200">
                            Landlord
                            <flux:badge size="sm" :color="$lease->signed_by_landlord ? 'green' : 'amber'">{{ $lease->signed_by_landlord ? 'Signed' : 'Pending' }}</flux:badge>
                        </span>
                        @if($booking->agent || $lease->signed_by_agent)
                            <span class="inline-flex items-center gap-2 rounded-full bg-neutral-100 px-3 py-1 text-xs font-medium text-neutral-700 dark:bg-neutral-700/50 dark:text-neutral-200">
                                Agent
                                <flux:badge size="sm" :color="$lease->signed_by_agent ? 'green' : 'amber'">{{ $lease->signed_by_agent ? 'Signed' : 'Pending' }}</flux:badge>
                            </span>
                        @endif
                    </div>
                </div>

                <div class="mt-4 grid grid-cols-1 gap-4 md:grid-cols-2">
                    <div>
                        <flux:text class="text-sm font-medium text-neutral-500">Terms &amp; Conditions</flux:text>
                        <p class="mt-1 whitespace-pre-line text-sm text-neutral-800 dark:text-neutral-200">{{ $lease->terms_and_conditions ?: 'No terms provided.' }}</p>
                    </div>
                    <div>
                        <flux:text class="text-sm font-medium text-neutral-500">Notes</flux:text>
                        <p class="mt-1 whitespace-pre-line text-sm text-neutral-800 dark:text-neutral-200">{{ $lease->notes ?: 'No notes.' }}</p>
                    </div>
                </div>

                <div class="mt-4 flex flex-wrap gap-x-6 gap-y-1 border-t border-neutral-200 pt-3 text-xs text-neutral-500 dark:border-neutral-700 dark:text-neutral-400">
                    <span>Created by {{ $lease->createdBy?->name ?? 'N/A' }}</span>
                    <span>Created {{ $this->formatDateTime($lease->created_at) }}</span>
                    @if($lease->updated_at && $lease->updated_at != $lease->created_at)
                        <span>Updated {{ $this->formatDateTime($lease->updated_at) }}</span>
                    @endif
                </div>
            @endcan
        </div>
    @elseif(! $lease && auth()->user()->can('view-lease'))
        <div class="rounded-xl border border-dashed border-neutral-300 bg-white dark:bg-transparent p-4 dark:border-neutral-700" data-test="booking-lease-empty">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <flux:heading size="lg">Lease Details</flux:heading>
                    <flux:text class="mt-1">No lease agreement has been created for this booking yet. Confirming a payment (status Completed) automatically creates a lease if one does not already exist.</flux:text>
                </div>
                @can('create-lease')
                    <flux:button variant="outline" icon="plus" size="sm" :href="route('lease.create')" wire:navigate>
                        Create Lease
                    </flux:button>
                @endcan
            </div>
        </div>
    @endif

    <!-- Main Content -->
    <div class="grid grid-cols-1 gap-4 lg:grid-cols-3">
        <!-- Left Column - Booking Info -->
        <div class="lg:col-span-2">
            <!-- Booking Information -->
            <div class="rounded-xl border bg-white border-neutral-200 p-4 dark:border-neutral-700">
                <flux:heading size="lg" class="mb-4">Booking Information</flux:heading>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <flux:text class="text-sm font-medium text-neutral-500">Booking Reference</flux:text>
                        <flux:text class="mt-1 font-mono font-medium">{{ $booking->booking_reference ?? 'N/A' }}</flux:text>
                    </div>
                    <div>
                        <flux:text class="text-sm font-medium text-neutral-500">Status</flux:text>
                        <span class="mt-1 inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium text-white {{ $this->getStatusColor($booking->status) }}">
                            {{ $this->getStatusLabel($booking->status) }}
                        </span>
                    </div>
                    <div>
                        <flux:text class="text-sm font-medium text-neutral-500">Start Date</flux:text>
                        <flux:text class="mt-1 font-medium">{{ $this->formatDate($booking->start_date) }}</flux:text>
                    </div>
                    <div>
                        <flux:text class="text-sm font-medium text-neutral-500">End Date</flux:text>
                        <flux:text class="mt-1 font-medium">{{ $this->formatDate($booking->end_date) }}</flux:text>
                    </div>
                    <div>
                        <flux:text class="text-sm font-medium text-neutral-500">Duration</flux:text>
                        <flux:text class="mt-1">{{ $this->getBookingDuration($booking->start_date, $booking->end_date) }}</flux:text>
                    </div>
                    <div>
                        <flux:text class="text-sm font-medium text-neutral-500">Total Price</flux:text>
                        <flux:text class="mt-1 text-lg font-bold text-blue-600">{{ $this->getFormattedPrice($booking->total_price) }}</flux:text>
                    </div>
                    <div class="sm:col-span-2">
                        <flux:text class="text-sm font-medium text-neutral-500">Notes</flux:text>
                        <flux:text class="mt-1">{{ $booking->notes ?? 'No notes provided.' }}</flux:text>
                    </div>
                </div>

                <hr class="my-4 border-neutral-200 dark:border-neutral-700" />

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <flux:text class="text-sm font-medium text-neutral-500">Created By</flux:text>
                        <flux:text class="mt-1">{{ $booking->createdBy?->name ?? 'Unknown' }}</flux:text>
                    </div>
                    <div>
                        <flux:text class="text-sm font-medium text-neutral-500">Created At</flux:text>
                        <flux:text class="mt-1">{{ $this->formatDateTime($booking->created_at) }}</flux:text>
                    </div>
                    @if($booking->updated_at && $booking->updated_at != $booking->created_at)
                        <div>
                            <flux:text class="text-sm font-medium text-neutral-500">Last Updated</flux:text>
                            <flux:text class="mt-1">{{ $this->formatDateTime($booking->updated_at) }}</flux:text>
                        </div>
                        @if($booking->updatedBy)
                            <div>
                                <flux:text class="text-sm font-medium text-neutral-500">Updated By</flux:text>
                                <flux:text class="mt-1">{{ $booking->updatedBy?->name ?? 'Unknown' }}</flux:text>
                            </div>
                        @endif
                    @endif
                </div>
            </div>

            <!-- Payments Section -->
            <div class="mt-4 rounded-xl border border-neutral-200 bg-white dark:bg-transparent p-4 dark:border-neutral-700">
                <div class="flex items-center justify-between mb-4">
                    <flux:heading size="lg">Payments</flux:heading>
                    @can('create-payment')
                        @if(in_array($booking->status, ['Pending', 'Confirmed'], true))
                            <div class="flex flex-wrap gap-2">
                                <flux:button variant="primary" icon="credit-card" size="sm" :href="route('payment.checkout', ['booking' => $booking->id])" wire:navigate>
                                    Pay Online
                                </flux:button>
                                <flux:button variant="outline" icon="plus" size="sm" :href="route('payment.create', ['booking' => $booking->id])" wire:navigate>
                                    Record Payment
                                </flux:button>
                            </div>
                        @endif
                    @endcan
                </div>

                <!-- Payment Progress -->
                <div class="mb-4">
                    <div class="flex justify-between text-sm mb-1">
                        <span class="text-neutral-500">Payment Progress</span>
                        <span class="font-medium">{{ $this->getProgressPercentage() }}%</span>
                    </div>
                    <div class="h-2 w-full overflow-hidden rounded-full bg-neutral-200 dark:bg-neutral-700">
                        <div class="h-full rounded-full bg-blue-600 transition-all duration-500" 
                             style="width: {{ $this->getProgressPercentage() }}%"></div>
                    </div>
                </div>

                @if($booking->payments->count() > 0)
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-neutral-200 dark:divide-neutral-700">
                            <thead class="bg-neutral-50 dark:bg-neutral-800/50">
                                <tr class="text-left text-xs font-medium uppercase tracking-wider text-neutral-500 dark:text-neutral-400">
                                    <th class="px-4 py-3">Date</th>
                                    <th class="px-4 py-3">Amount</th>
                                    <th class="px-4 py-3">Method</th>
                                    <th class="px-4 py-3">Status</th>
                                    <th class="px-4 py-3 text-center">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-neutral-200 bg-white dark:divide-neutral-700 dark:bg-neutral-900/50">
                                @foreach($booking->payments as $payment)
                                    <tr class="hover:bg-neutral-50 dark:hover:bg-neutral-800/50">
                                        <td class="px-4 py-3 text-sm">{{ $this->formatDate($payment->created_at) }}</td>
                                        <td class="px-4 py-3 text-sm font-medium">{{ $this->getFormattedPrice($payment->amount) }}</td>
                                        <td class="px-4 py-3 text-sm">{{ $payment->payment_method ?? 'N/A' }}</td>
                                        <td class="px-4 py-3 text-sm">
                                            <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium 
                                                {{ $payment->status === 'Completed' ? 'bg-green-100 text-green-800 dark:bg-green-900/30 dark:text-green-400' : ($payment->status === 'Failed' ? 'bg-red-100 text-red-800 dark:bg-red-900/30 dark:text-red-400' : 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900/30 dark:text-yellow-400') }}">
                                                {{ ucfirst($payment->status) }}
                                            </span>
                                        </td>
                                        <td class="px-4 py-3 text-center">
                                            <div class="flex items-center justify-center gap-1">
                                                @can('view-payment')
                                                    @if($payment->status === 'Pending' && $payment->payment_provider_id)
                                                        <flux:button size="xs" variant="ghost" icon="arrow-path" aria-label="Resume payment" :href="route('payment.gateway', $payment)" wire:navigate />
                                                    @endif
                                                    <flux:button size="xs" variant="ghost" icon="eye" aria-label="View payment" :href="route('payment.show', $payment)" wire:navigate />
                                                @endcan
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot class="bg-neutral-50 dark:bg-neutral-800/50">
                                <tr class="font-medium">
                                    <td class="px-4 py-3 text-sm text-neutral-500">Total</td>
                                    <td class="px-4 py-3 text-sm">{{ $this->getFormattedPrice($totalPaid) }}</td>
                                    <td class="px-4 py-3" colspan="3"></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                @else
                    <div class="flex flex-col items-center justify-center py-8 text-center">
                        <flux:icon.credit-card class="h-12 w-12 text-neutral-400" />
                        <flux:text class="mt-2 text-neutral-500">No payments recorded yet.</flux:text>
                    </div>
                @endif
            </div>
        </div>

        <!-- Right Column - Related Info -->
        <div class="lg:col-span-1">
            <!-- Actions -->
            <div class="mb-4 rounded-xl border border-neutral-200 bg-white dark:bg-transparent p-4 dark:border-neutral-700">
                <flux:heading size="lg" class="mb-4">Actions</flux:heading>
                
                <div class="flex flex-col gap-2">
                    @can('update-booking')
                        @if($booking->status === 'Pending')
                            <flux:button variant="primary" icon="check" size="sm" class="w-full"  wire:click="confirmBooking({{ $booking->id }})">
                                Confirm Booking
                            </flux:button>
                        @endif

                        @if(in_array($booking->status, ['Pending', 'Confirmed'], true))
                            <flux:button variant="danger" icon="x-circle" size="sm" class="w-full" wire:click="confirmCancel({{ $booking->id }})">
                                Cancel Booking
                            </flux:button>
                        @endif
                    @endcan

                    <flux:button variant="primary" icon="printer" size="sm" class="w-full" onclick="window.print()">
                        Print Booking
                    </flux:button>

                    @can('update-booking')
                        <flux:button variant="primary" icon="pencil-square" size="sm" :href="route('booking.edit', $booking->id)" class="w-full">
                            Edit Booking
                        </flux:button>
                    @endcan
                </div>
            </div>
            <!-- Tenant Information -->
            <div class="rounded-xl border border-neutral-200 bg-white dark:bg-transparent p-4 dark:border-neutral-700">
                <flux:heading size="lg" class="mb-4">Tenant</flux:heading>

                @if($tenant)
                    <div class="flex items-center gap-3 mb-3">
                        <div class="flex h-12 w-12 flex-shrink-0 items-center justify-center rounded-full bg-blue-100 text-blue-600 dark:bg-blue-900/30 dark:text-blue-400">
                            <span class="text-lg font-semibold">{{ $this->getInitials($tenant->name) }}</span>
                        </div>
                        <div>
                            <flux:text class="font-medium">{{ $tenant->name }}</flux:text>
                            <flux:text class="text-sm text-neutral-500">{{ $tenant->email }}</flux:text>
                        </div>
                    </div>

                    <div class="space-y-2">
                        <div>
                            <flux:text class="text-xs font-medium text-neutral-500">Phone</flux:text>
                            <flux:text class="text-sm">{{ $tenant->phone ?? 'N/A' }}</flux:text>
                        </div>
                        <div>
                            <flux:text class="text-xs font-medium text-neutral-500">NIN</flux:text>
                            <flux:text class="text-sm">{{ $tenant->nin ?? 'N/A' }}</flux:text>
                        </div>
                        <div>
                            <flux:text class="text-xs font-medium text-neutral-500">Status</flux:text>
                            <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium {{ $tenant->is_active ? 'bg-green-100 text-green-800 dark:bg-green-900/30 dark:text-green-400' : 'bg-red-100 text-red-800 dark:bg-red-900/30 dark:text-red-400' }}">
                                {{ $tenant->is_active ? 'Active' : 'Inactive' }}
                            </span>
                        </div>
                    </div>

                    @can('view-tenant')
                        <div class="mt-3">
                            <flux:button variant="ghost" icon="eye" size="sm" :href="route('tenant.show', $tenant->id)" class="w-full">
                                View Tenant Profile
                            </flux:button>
                        </div>
                    @endcan
                @else
                    <flux:text class="text-neutral-500">No tenant assigned.</flux:text>
                @endif
            </div>

            <!-- Property Information -->
            <div class="mt-4 rounded-xl border border-neutral-200 bg-white dark:bg-transparent p-4 dark:border-neutral-700">
                <flux:heading size="lg" class="mb-4">Property</flux:heading>

                @if($property)
                    <div class="space-y-2">
                        <div>
                            <flux:text class="font-medium">{{ $property->title }}</flux:text>
                        </div>
                        @if($compound)
                            <div>
                                <flux:text class="text-xs font-medium text-neutral-500">Compound</flux:text>
                                <flux:text class="text-sm">{{ $compound->name }}</flux:text>
                            </div>
                        @endif
                        <div>
                            <flux:text class="text-xs font-medium text-neutral-500">Amount</flux:text>
                            <flux:text class="text-sm font-medium text-blue-600">{{ $this->getFormattedPrice($property->amount) }}</flux:text>
                        </div>
                        <div>
                            <flux:text class="text-xs font-medium text-neutral-500">Status</flux:text>
                            <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium 
                                {{ $property->status === 'Available' ? 'bg-green-100 text-green-800 dark:bg-green-900/30 dark:text-green-400' : 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900/30 dark:text-yellow-400' }}">
                                {{ $property->status }}
                            </span>
                        </div>
                        @if($property->category)
                            <div>
                                <flux:text class="text-xs font-medium text-neutral-500">Category</flux:text>
                                <flux:text class="text-sm">{{ $property->category->name }}</flux:text>
                            </div>
                        @endif
                        <div class="mt-2 grid grid-cols-2 gap-2">
                            <div>
                                <flux:text class="text-xs font-medium text-neutral-500">Bedrooms</flux:text>
                                <flux:text class="text-sm">{{ $property->bedrooms ?? 'N/A' }}</flux:text>
                            </div>
                            <div>
                                <flux:text class="text-xs font-medium text-neutral-500">Bathrooms</flux:text>
                                <flux:text class="text-sm">{{ $property->bathrooms ?? 'N/A' }}</flux:text>
                            </div>
                        </div>
                    </div>

                    @can('view-property')
                        <div class="mt-3">
                            <flux:button variant="ghost" icon="eye" size="sm" :href="route('property.show', $property->id)" class="w-full">
                                View Property Details
                            </flux:button>
                        </div>
                    @endcan
                @else
                    <flux:text class="text-neutral-500">No property assigned.</flux:text>
                @endif
            </div>

            <!-- Agent Information -->
            @if($agent)
                <div class="mt-4 rounded-xl border border-neutral-200 bg-white dark:bg-transparent p-4 dark:border-neutral-700">
                    <flux:heading size="lg" class="mb-4">Agent</flux:heading>

                    <div class="flex items-center gap-3">
                        <div class="flex h-10 w-10 flex-shrink-0 items-center justify-center rounded-full bg-purple-100 text-purple-600 dark:bg-purple-900/30 dark:text-purple-400">
                            <span class="text-sm font-semibold">{{ $this->getInitials($agent->name) }}</span>
                        </div>
                        <div>
                            <flux:text class="font-medium">{{ $agent->name }}</flux:text>
                            <flux:text class="text-sm text-neutral-500">{{ $agent->email }}</flux:text>
                        </div>
                    </div>

                    @if($agent->phone)
                        <div class="mt-2">
                            <flux:text class="text-xs font-medium text-neutral-500">Phone</flux:text>
                            <flux:text class="text-sm">{{ $agent->phone }}</flux:text>
                        </div>
                    @endif
                </div>
            @endif
        </div>
    </div>

    <!-- Confirm Modal -->
    <flux:modal name="confirm-booking" class="md:w-96">
        <div class="space-y-6">
            <div class="flex items-start gap-4">
                <div class="flex-shrink-0 rounded-full bg-red-100 p-2 dark:bg-red-900/30">
                    <svg class="h-6 w-6 text-red-600 dark:text-red-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                    </svg>
                </div>
                <div>
                    <flux:heading size="lg">
                        Confirm Booking
                    </flux:heading>
                    <flux:text class="mt-2">
                        Are you sure you want to confirm
                        <strong class="text-neutral-900 dark:text-white">{{ $selectedBooking?->booking_reference }}</strong>?
                    </flux:text>
                    <div class="mt-2 rounded-lg bg-blue-50 p-3 dark:bg-blue-900/20">
                        <flux:text class="text-sm text-blue-600 dark:text-blue-400">
                            Confirming secures this booking and stops the 30-minute reservation timer.
                        </flux:text>
                    </div>
                </div>
            </div>

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">
                        Cancel
                    </flux:button>
                </flux:modal.close>

                <flux:button
                    variant="primary"
                    icon="check"
                    wire:click="confirm"
                    wire:loading.attr="disabled"
                >
                    <span wire:loading.remove>
                        Confirm Booking
                    </span>
                    <span wire:loading>
                        Confirming...
                    </span>
                </flux:button>
            </div>
        </div>
    </flux:modal>

    <!-- Cancel Modal -->
    <flux:modal name="cancel-booking" class="md:w-96">
        <div class="space-y-6">
            <div class="flex items-start gap-4">
                <div class="flex-shrink-0 rounded-full bg-red-100 p-2 dark:bg-red-900/30">
                    <svg class="h-6 w-6 text-red-600 dark:text-red-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                    </svg>
                </div>
                <div>
                    <flux:heading size="lg">
                        Cancel Booking
                    </flux:heading>
                    <flux:text class="mt-2">
                        Are you sure you want to cancel
                        <strong class="text-neutral-900 dark:text-white">{{ $selectedBooking?->booking_reference }}</strong>?
                    </flux:text>
                    <div class="mt-2 rounded-lg bg-red-50 p-3 dark:bg-red-900/20">
                        <flux:text class="text-sm text-red-600 dark:text-red-400">
                            This action cannot be undone.
                        </flux:text>
                    </div>
                </div>
            </div>

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">
                        Cancel
                    </flux:button>
                </flux:modal.close>

                <flux:button
                    variant="danger"
                    icon="trash"
                    wire:click="cancel"
                    wire:loading.attr="disabled"
                >
                    <span wire:loading.remove>
                        Cancel Booking
                    </span>
                    <span wire:loading>
                        Canceling...
                    </span>
                </flux:button>
            </div>
        </div>
    </flux:modal>

    <!-- Delete Modal -->
    <flux:modal name="delete-booking" class="md:w-96">
        <div class="space-y-6">
            <div class="flex items-start gap-4">
                <div class="flex-shrink-0 rounded-full bg-red-100 p-2 dark:bg-red-900/30">
                    <flux:icon name="trash" class="size-6 text-red-600 dark:text-red-400" />
                </div>
                <div>
                    <flux:heading size="lg">Delete Booking</flux:heading>
                    <flux:text class="mt-2">
                        Are you sure you want to delete
                        <strong class="text-neutral-900 dark:text-white">{{ $selectedBooking?->booking_reference ?? $booking->booking_reference }}</strong>?
                    </flux:text>
                    <div class="mt-2 rounded-lg bg-red-50 p-3 dark:bg-red-900/20">
                        <flux:text class="text-sm text-red-600 dark:text-red-400">
                            This action cannot be undone.
                        </flux:text>
                    </div>
                </div>
            </div>

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">Cancel</flux:button>
                </flux:modal.close>

                <flux:button variant="danger" icon="trash" wire:click="delete" wire:loading.attr="disabled">
                    Delete Booking
                </flux:button>
            </div>
        </div>
    </flux:modal>
</div>