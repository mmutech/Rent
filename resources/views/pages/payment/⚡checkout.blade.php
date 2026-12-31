<?php

use App\Actions\Bookings\ManageBookingReservation;
use App\Actions\Payments\PaymentGatewayManager;
use App\Exceptions\PaymentGatewayException;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\PaymentProvider;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Pay for Booking')] class extends Component
{
    public ?int $booking_id = null;

    public ?int $payment_provider_id = null;

    public ?float $amount = null;

    public ?string $notes = null;

    public function boot(): void
    {
        abort_unless(auth()->user()?->hasPermissionTo('create-payment'), 403);
    }

    public function mount(): void
    {
        abort_unless(auth()->user()->hasPermissionTo('create-payment'), 403);

        $manager = app(PaymentGatewayManager::class);
        $providers = $manager->selectableProviders();

        $requestedProvider = request()->query('provider');
        $selectedProvider = null;

        if (is_string($requestedProvider) && $requestedProvider !== '') {
            $selectedProvider = $providers->firstWhere('slug', $requestedProvider)
                ?? $providers->firstWhere('driver', $requestedProvider);
        }

        $selectedProvider ??= $manager->defaultProvider();
        $this->payment_provider_id = $selectedProvider?->id;

        $requestedBookingId = request()->integer('booking');
        if ($requestedBookingId > 0) {
            $this->booking_id = $requestedBookingId;
            $this->fillAmountFromBooking();
        }
    }

    public function updatedBookingId(mixed $value): void
    {
        $this->booking_id = is_numeric($value) ? (int) $value : null;
        $this->fillAmountFromBooking();
        $this->resetValidation('amount');
    }

    public function selectProvider(int $providerId): void
    {
        $this->payment_provider_id = $providerId;
        $this->resetValidation('payment_provider_id');
    }

    public function updatedPaymentProviderId(): void
    {
        $this->resetValidation('payment_provider_id');
    }

    /** @return Collection<int, Booking> */
    public function payableBookings(): Collection
    {
        return Booking::query()
            ->with(['property', 'user'])
            ->whereIn('status', [Booking::STATUS_PENDING, Booking::STATUS_CONFIRMED])
            ->latest('id')
            ->get();
    }

    /** @return Collection<int, PaymentProvider> */
    public function activeProviders(): Collection
    {
        $models = app(PaymentGatewayManager::class)->selectableProviders();

        return new Collection($models->all());
    }

    public function selectedBooking(): ?Booking
    {
        return $this->booking_id
            ? Booking::query()->with(['property', 'user'])->find($this->booking_id)
            : null;
    }

    public function selectedProvider(): ?PaymentProvider
    {
        return $this->payment_provider_id
            ? PaymentProvider::find($this->payment_provider_id)
            : null;
    }

    private function fillAmountFromBooking(): void
    {
        $booking = $this->selectedBooking();

        if ($booking) {
            $remaining = $booking->remainingBalance();
            $this->amount = $remaining > 0 ? $remaining : (float) $booking->total_price;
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
                        $fail('Payments cannot be made for cancelled or expired reservations.');

                        return;
                    }

                    if ($booking->isReservationExpired()) {
                        app(ManageBookingReservation::class)->expireDue();
                        $fail('This 30-minute reservation has expired. Please create a new booking.');

                        return;
                    }

                    if ($booking->remainingBalance() <= 0) {
                        $fail('This booking is already fully paid.');
                    }
                },
            ],
            'payment_provider_id' => [
                'required',
                'exists:payment_providers,id',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $provider = PaymentProvider::find($value);

                    if (! $provider || ! $provider->isAvailable()) {
                        $fail('The selected payment provider is not active or has no API credentials configured.');
                    }
                },
            ],
            'amount' => [
                'required',
                'numeric',
                'min:0.01',
                'max:9999999999999',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $booking = $this->selectedBooking();

                    if (! $booking || ! is_numeric($value)) {
                        return;
                    }

                    $remaining = $booking->remainingBalance();

                    if ($remaining > 0 && (float) $value > $remaining) {
                        $fail('Amount cannot exceed the remaining booking balance of ₦'.number_format($remaining, 2).'.');
                    }
                },
            ],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function pay(): void
    {
        abort_unless(auth()->user()->hasPermissionTo('create-payment'), 403);

        $validated = $this->validate();

        $provider = PaymentProvider::findOrFail((int) $validated['payment_provider_id']);

        try {
            $payment = DB::transaction(function () use ($validated, $provider): Payment {
                $booking = Booking::query()->whereKey($validated['booking_id'])->lockForUpdate()->firstOrFail();

                if (! $booking->isPayable()) {
                    throw ValidationException::withMessages([
                        'booking_id' => 'This reservation is no longer payable.',
                    ]);
                }

                return Payment::create([
                    'booking_id' => $booking->id,
                    'user_id' => $booking->user_id,
                    'payment_provider_id' => $provider->id,
                    'payment_method' => $provider->name,
                    'amount' => $validated['amount'],
                    'status' => Payment::STATUS_PENDING,
                    'notes' => $validated['notes'],
                ]);
            });
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());

            return;
        }

        try {
            $init = app(PaymentGatewayManager::class)->for($provider)->initialize($payment, $provider);

            $payment->forceFill([
                'gateway_reference' => $init->reference,
                'gateway_response' => $init->toStorageArray(),
            ])->save();
        } catch (PaymentGatewayException $e) {
            $payment->forceFill([
                'status' => Payment::STATUS_FAILED,
                'notes' => trim(((string) $payment->notes).' '.$e->getMessage()),
            ])->save();

            session()->flash('error', $e->getMessage());

            return;
        } catch (\Throwable $e) {
            report($e);

            $payment->forceFill([
                'status' => Payment::STATUS_FAILED,
            ])->save();

            session()->flash('error', 'Could not start payment with '.$provider->name.'. Please try another provider or try again.');

            return;
        }

        if ($init->mode === 'redirect' && $init->checkoutUrl) {
            $this->redirect($init->checkoutUrl);

            return;
        }

        session()->flash('success', 'Payment started. Complete the payment instructions below to secure your reservation.');
        if (auth()->user()->can('view-payment')) {
            $this->redirectRoute('payment.gateway', $payment, navigate: true);
        } else {
            $this->redirectRoute('profile.edit', navigate: true);
        }
    }
};
?>

<div class="flex h-full w-full flex-1 flex-col gap-4">
    <div class="flex flex-col gap-4 rounded-xl border border-neutral-200 bg-white dark:bg-transparent p-4 dark:border-neutral-700 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <flux:heading size="xl">Pay for Booking</flux:heading>
            <flux:text class="mt-1">Choose how you would like to pay. Online payments secure your 30-minute reservation automatically, and a lease is created once payment is confirmed.</flux:text>
        </div>
        <div class="flex flex-wrap gap-2">
            @can('create-payment')
                <flux:button variant="ghost" size="sm" :href="route('payment.create')" wire:navigate>Record Manual Payment</flux:button>
            @endcan
            @can('view-booking')
                <flux:button variant="ghost" icon="arrow-left" :href="route('booking.index')" wire:navigate>Back</flux:button>
            @endcan
        </div>
    </div>

    <x-flash-message />

    <form wire:submit.prevent="pay" class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <div class="rounded-xl border border-neutral-200 bg-white p-5 dark:border-neutral-700 dark:bg-neutral-900/40 space-y-4">
                <flux:heading size="lg">1. Booking &amp; Amount</flux:heading>

                <flux:select wire:model.live="booking_id" label="Booking" required>
                    <flux:select.option value="">Select a booking</flux:select.option>
                    @foreach($this->payableBookings() as $booking)
                        <flux:select.option value="{{ $booking->id }}">
                            {{ $booking->booking_reference }} — {{ $booking->property?->title ?? 'Property' }} ({{ $booking->status }})
                        </flux:select.option>
                    @endforeach
                </flux:select>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <flux:input
                        wire:model="amount"
                        label="Amount to pay (₦)"
                        type="number"
                        step="0.01"
                        min="0.01"
                        required
                    />
                    <flux:textarea wire:model="notes" label="Notes (optional)" rows="2" placeholder="Any payment notes..." class="sm:col-span-1" />
                </div>
            </div>

            <div class="rounded-xl border border-neutral-200 bg-white p-5 dark:border-neutral-700 dark:bg-neutral-900/40 space-y-4">
                <div>
                    <flux:heading size="lg">2. Payment Provider</flux:heading>
                    <flux:text class="mt-1">Select a payment channel. Providers can be added or enabled by an admin under Settings → Payment Providers.</flux:text>
                </div>

                @php($activeProviders = $this->activeProviders())

                @if($activeProviders->isEmpty())
                    <flux:callout variant="warning" icon="exclamation-triangle" heading="No online payment providers active">
                        <flux:text>
                            An administrator needs to configure and activate at least one payment provider (Topify, Paystack, or Bank Transfer) before online checkout is available.
                        </flux:text>
                        @can('manage-settings')
                            <div class="mt-3">
                                <flux:button size="sm" variant="primary" :href="route('settings.payment-providers')" wire:navigate>Configure Payment Providers</flux:button>
                            </div>
                        @endcan
                    </flux:callout>
                @else
                    <div class="grid grid-cols-1 gap-3">
                        @foreach($activeProviders as $provider)
                            @php($isSelected = (int) $payment_provider_id === $provider->id)
                            <label
                                wire:key="provider-{{ $provider->id }}"
                                class="{{ $isSelected ? 'border-blue-600 bg-blue-50/60 ring-1 ring-blue-600 dark:border-blue-500 dark:bg-blue-950/30' : 'border-neutral-200 hover:border-blue-300 dark:border-neutral-700' }} flex cursor-pointer items-start gap-4 rounded-xl border p-4 transition"
                            >
                                <input
                                    type="radio"
                                    name="payment_provider_card"
                                    value="{{ $provider->id }}"
                                    wire:model.live="payment_provider_id"
                                    class="mt-1 text-blue-600 focus:ring-blue-500"
                                />
                                <div class="min-w-0 flex-1">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="font-semibold text-slate-900 dark:text-white">{{ $provider->name }}</span>
                                        @if($provider->is_default)
                                            <flux:badge size="sm" color="blue">Default</flux:badge>
                                        @endif
                                        @if($provider->driver !== 'manual' && $provider->mode === 'sandbox')
                                            <flux:badge size="sm" color="amber">Test mode</flux:badge>
                                        @endif
                                    </div>
                                    @if($provider->description)
                                        <p class="mt-1 text-sm text-slate-600 dark:text-slate-400">{{ $provider->description }}</p>
                                    @endif
                                    <p class="mt-2 text-xs font-medium text-slate-500 dark:text-slate-400">
                                        @if($provider->driver === 'topify')
                                            Generates a 30-minute bank transfer account • Instant auto-confirmation
                                        @elseif($provider->driver === 'paystack')
                                            Secure Paystack checkout • Card, Bank Transfer, USSD
                                        @else
                                            Offline transfer to company bank account • Confirmed by staff
                                        @endif
                                    </p>
                                </div>
                            </label>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>

        <div class="lg:col-span-1">
            <div class="sticky top-4 rounded-xl border border-neutral-200 bg-white p-5 dark:border-neutral-700 dark:bg-neutral-900/40 space-y-4">
                <flux:heading size="lg">Order Summary</flux:heading>

                @php($booking = $this->selectedBooking())
                @php($provider = $this->selectedProvider())

                @if($booking)
                    <div class="space-y-3 text-sm">
                        <div>
                            <p class="text-neutral-500">Property</p>
                            <p class="font-medium">{{ $booking->property?->title ?? 'N/A' }}</p>
                        </div>
                        <div>
                            <p class="text-neutral-500">Booking Reference</p>
                            <p class="font-mono font-medium">{{ $booking->booking_reference }}</p>
                        </div>
                        @if($booking->status === \App\Models\Booking::STATUS_PENDING && $booking->reservation_expires_at)
                            <div class="rounded-lg bg-amber-50 p-3 text-amber-800 dark:bg-amber-950/30 dark:text-amber-300">
                                <p class="font-medium">Reserved until {{ $booking->reservation_expires_at->format('M d, H:i') }}</p>
                                <p class="mt-0.5 text-xs">Complete payment within 30 minutes to secure this property.</p>
                            </div>
                        @endif
                        <div class="flex justify-between border-t border-neutral-200 pt-3 dark:border-neutral-700">
                            <span class="text-neutral-500">Total Price</span>
                            <span class="font-medium">₦{{ number_format((float) $booking->total_price, 2) }}</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-neutral-500">Already Paid</span>
                            <span class="font-medium text-green-600">₦{{ number_format((float) $booking->total_price - $booking->remainingBalance(), 2) }}</span>
                        </div>
                        <div class="flex justify-between border-t border-neutral-200 pt-3 text-base dark:border-neutral-700">
                            <span class="font-semibold">Paying Now</span>
                            <span class="font-bold text-blue-600">₦{{ number_format((float) ($amount ?? 0), 2) }}</span>
                        </div>
                    </div>
                @else
                    <flux:text>Select a booking to see the payment summary.</flux:text>
                @endif

                <flux:button
                    type="submit"
                    variant="primary"
                    class="w-full"
                    icon="lock-closed"
                    wire:loading.attr="disabled"
                    :disabled="$activeProviders->isEmpty()"
                >
                    <span wire:loading.remove wire:target="pay">Continue to Payment</span>
                    <span wire:loading wire:target="pay">Processing...</span>
                </flux:button>

                @if($provider)
                    <p class="text-xs text-neutral-500">
                        You will pay with <strong>{{ $provider->name }}</strong>. Never send funds to an account not displayed on this application.
                    </p>
                @endif
            </div>
        </div>
    </form>
</div>
