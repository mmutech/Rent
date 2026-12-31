<?php

namespace Tests\Feature;

use App\Actions\Bookings\ManageBookingReservation;
use App\Models\Booking;
use App\Models\Lease;
use App\Models\Payment;
use App\Models\PaymentProvider;
use App\Models\Property;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class AutoLeaseGenerationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();

        config([
            'services.topify.secret_key' => null,
            'services.topify.public_key' => null,
            'services.topify.webhook_secret' => null,
            'services.paystack.secret_key' => null,
            'services.paystack.public_key' => null,
            'services.paystack.webhook_secret' => null,
        ]);

        $this->seed(RolePermissionSeeder::class);
    }

    /**
     * @param  array<int, string>  $permissions
     */
    private function makeUser(array $permissions = [], ?string $role = null): User
    {
        $user = User::factory()->create([
            'email_verified_at' => now(),
            'is_verified' => true,
            'is_active' => true,
        ]);

        if ($role !== null) {
            $user->assignRole($role);
        }

        if ($permissions !== []) {
            $user->givePermissionTo($permissions);
        }

        return $user;
    }

    private function makeAdmin(): User
    {
        return $this->makeUser([], 'Admin');
    }

    private function makeTenant(): User
    {
        return $this->makeUser([], 'Tenant');
    }

    private function makeReservation(?float $amount = 2500.00): Booking
    {
        $property = Property::factory()->create([
            'status' => Property::STATUS_AVAILABLE,
            'amount' => $amount ?? 2500.00,
        ]);

        return app(ManageBookingReservation::class)->createReservation([
            'user_id' => $this->makeTenant()->id,
            'property_id' => $property->id,
            'start_date' => now()->addDay()->toDateString(),
            'end_date' => now()->addYear()->toDateString(),
            'total_price' => $amount ?? (float) $property->amount,
        ]);
    }

    private function makeTopifyProvider(array $overrides = []): PaymentProvider
    {
        return PaymentProvider::factory()->create([
            'name' => 'Topify',
            'slug' => 'topify-'.uniqid(),
            'driver' => PaymentProvider::DRIVER_TOPIFY,
            'is_active' => true,
            'is_default' => false,
            'mode' => 'sandbox',
            'base_url' => 'https://apipay.topify.ng',
            'public_key' => 'pk_test_1234567890',
            'secret_key' => 'sk_test_topifysecret123456',
            'webhook_secret' => 'whsec_topifywebhooksecret',
            ...$overrides,
        ]);
    }

    private function createPendingGatewayPayment(Booking $booking, PaymentProvider $provider, float $amount): Payment
    {
        return Payment::create([
            'booking_id' => $booking->id,
            'user_id' => $booking->user_id,
            'payment_provider_id' => $provider->id,
            'payment_method' => $provider->name,
            'amount' => $amount,
            'status' => Payment::STATUS_PENDING,
        ]);
    }

    private function postTopifyWebhook(PaymentProvider $provider, array $payload)
    {
        $raw = json_encode($payload, JSON_THROW_ON_ERROR);

        return $this->call(
            'POST',
            route('webhooks.payment', ['provider' => $provider->slug]),
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_TOPIFY_SIGNATURE' => hash_hmac('sha512', $raw, (string) $provider->webhook_secret),
                'HTTP_X_TOPIFY_EVENT' => (string) ($payload['event'] ?? ''),
            ],
            $raw,
        );
    }

    public function test_successful_gateway_payment_auto_generates_lease_once_and_is_idempotent(): void
    {
        $booking = $this->makeReservation(1500.00);
        $provider = $this->makeTopifyProvider(['slug' => 'topify-lease']);
        $payment = $this->createPendingGatewayPayment($booking, $provider, 1500.00);

        $this->assertSame(0, Lease::count());

        Http::fake([
            'https://apipay.topify.ng/api/v1/*' => fn () => Http::response([
                'status' => true,
                'data' => [
                    'reference' => $payment->reference_number,
                    'status' => 'successful',
                    'amount' => 150000,
                ],
            ], 200),
        ]);

        $payload = [
            'event' => 'charge.success',
            'data' => [
                'reference' => $payment->reference_number,
                'amount' => 150000,
                'status' => 'success',
            ],
        ];

        $this->postTopifyWebhook($provider, $payload)->assertOk();

        $this->assertSame(Payment::STATUS_COMPLETED, $payment->fresh()->status);
        $this->assertSame(Booking::STATUS_CONFIRMED, $booking->fresh()->status);
        $this->assertSame(1, Lease::count());

        $lease = Lease::query()->sole();
        $this->assertSame($booking->id, $lease->booking_id);
        $this->assertSame('Rental', $lease->lease_type);
        $this->assertSame('Draft', $lease->status);
        $this->assertSame('Monthly', $lease->payment_frequency);
        $this->assertStringStartsWith('LR-', $lease->reference_number);
        $this->assertNotNull($lease->created_by);
        $this->assertNotEmpty($lease->terms_and_conditions);
        $this->assertStringContainsString($payment->reference_number, (string) $lease->notes);

        // Duplicate webhook delivery must not create a second lease.
        $this->postTopifyWebhook($provider, $payload)->assertOk();
        $this->assertSame(1, Lease::count());

        // Subsequent installment payments for the same booking must not duplicate or overwrite the lease.
        $lease->forceFill(['terms_and_conditions' => 'Manually refined lease terms'])->save();

        $secondPayment = Payment::create([
            'booking_id' => $booking->id,
            'user_id' => $booking->user_id,
            'payment_method' => 'Bank Transfer',
            'amount' => 1000.00,
            'status' => Payment::STATUS_COMPLETED,
        ]);

        $this->assertSame(Payment::STATUS_COMPLETED, $secondPayment->status);
        $this->assertSame(1, Lease::count());
        $this->assertSame('Manually refined lease terms', $lease->fresh()->terms_and_conditions);

        // The generated lease is printable on the dedicated lease print page.
        $this->actingAs($this->makeAdmin())
            ->get(route('lease.print', $lease))
            ->assertOk()
            ->assertSee($lease->reference_number)
            ->assertSee($booking->booking_reference)
            ->assertSee('Manually refined lease terms');
    }

    public function test_pending_failed_and_unverified_payments_do_not_generate_leases(): void
    {
        $booking = $this->makeReservation(1000.00);
        $provider = $this->makeTopifyProvider();

        $payment = $this->createPendingGatewayPayment($booking, $provider, 1000.00);
        $this->assertSame(0, Lease::count());

        $payment->update(['status' => Payment::STATUS_FAILED]);
        $this->assertSame(0, Lease::count());

        // Webhook claims success, but server verification says pending.
        Http::fake([
            'https://apipay.topify.ng/api/v1/*' => Http::response([
                'status' => true,
                'data' => ['reference' => $payment->reference_number, 'status' => 'pending', 'amount' => 100000],
            ], 200),
        ]);

        $payment->update(['status' => Payment::STATUS_PENDING]);

        $this->postTopifyWebhook($provider, [
            'event' => 'charge.success',
            'data' => ['reference' => $payment->reference_number, 'amount' => 100000, 'status' => 'success'],
        ])->assertOk();

        $this->assertSame(Payment::STATUS_PENDING, $payment->fresh()->status);
        $this->assertSame(0, Lease::count());
    }

    public function test_manual_payment_recorded_or_edited_to_completed_generates_lease_once(): void
    {
        $admin = $this->makeUser(['create-payment', 'update-payment', 'view-payment']);

        $bookingA = $this->makeReservation(2000.00);
        $bookingB = $this->makeReservation(3000.00);

        Livewire::actingAs($admin)
            ->test('pages::payment.create')
            ->set('booking_id', $bookingA->id)
            ->set('user_id', $bookingA->user_id)
            ->set('payment_method', 'Cash')
            ->set('amount', 2000)
            ->set('status', Payment::STATUS_COMPLETED)
            ->call('save')
            ->assertHasNoErrors();

        $leaseA = Lease::query()->where('booking_id', $bookingA->id)->sole();
        $this->assertSame($admin->id, $leaseA->created_by);
        $this->assertSame($bookingA->id, $leaseA->booking_id);

        // Editing a pending payment to completed generates a lease for booking B.
        $paymentB = Payment::create([
            'booking_id' => $bookingB->id,
            'user_id' => $bookingB->user_id,
            'payment_method' => 'Bank Transfer',
            'amount' => 3000.00,
            'status' => Payment::STATUS_PENDING,
        ]);

        Livewire::actingAs($admin)
            ->test('pages::payment.edit', ['payment' => $paymentB])
            ->set('status', Payment::STATUS_COMPLETED)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(1, Lease::query()->where('booking_id', $bookingB->id)->count());

        // Recording another completed payment for booking B does not create a second lease.
        Livewire::actingAs($admin)
            ->test('pages::payment.create')
            ->set('booking_id', $bookingB->id)
            ->set('user_id', $bookingB->user_id)
            ->set('payment_method', 'POS')
            ->set('amount', 500)
            ->set('status', Payment::STATUS_COMPLETED)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(1, Lease::query()->where('booking_id', $bookingB->id)->count());
        $this->assertSame(2, Lease::count());
    }

    public function test_gateway_staff_confirmation_auto_creates_lease_and_displays_lease_notes(): void
    {
        $staff = $this->makeUser(['view-payment', 'update-payment', 'view-lease']);
        $booking = $this->makeReservation(4000.00);
        $provider = $this->makeTopifyProvider(['driver' => PaymentProvider::DRIVER_MANUAL, 'name' => 'Bank Transfer']);
        $payment = $this->createPendingGatewayPayment($booking, $provider, 4000.00);

        Livewire::actingAs($staff)
            ->test('pages::payment.gateway', ['payment' => $payment])
            ->assertOk()
            ->assertSee('Note: confirming payment automatically creates a lease for the booking if one does not already exist.', false)
            ->assertSee('wire:click="markAsCompleted"', false)
            ->call('markAsCompleted')
            ->assertHasNoErrors()
            ->assertSee('A lease is automatically created once payment is confirmed', false)
            ->assertSee('View Lease', false);

        $this->assertSame(Payment::STATUS_COMPLETED, $payment->fresh()->status);
        $this->assertSame(Booking::STATUS_CONFIRMED, $booking->fresh()->status);

        $lease = Lease::query()->where('booking_id', $booking->id)->sole();
        $this->assertStringContainsString($payment->reference_number, (string) $lease->notes);

        $this->actingAs($staff)
            ->get(route('payment.gateway', $payment))
            ->assertOk()
            ->assertSee(route('lease.show', $lease), false)
            ->assertSee('A lease is automatically created once payment is confirmed', false);

        $creator = $this->makeUser(['create-payment', 'view-payment']);

        Livewire::actingAs($creator)
            ->test('pages::payment.create')
            ->assertDontSee('When a payment is marked as', false)
            ->set('status', Payment::STATUS_COMPLETED)
            ->assertSee('When a payment is marked as', false);

        $editor = $this->makeUser(['update-payment', 'view-payment']);
        $pendingPayment = $this->createPendingGatewayPayment($this->makeReservation(2500.00), $provider, 2500.00);

        Livewire::actingAs($editor)
            ->test('pages::payment.edit', ['payment' => $pendingPayment])
            ->assertDontSee('When a payment is marked as', false)
            ->set('status', Payment::STATUS_COMPLETED)
            ->assertSee('When a payment is marked as', false);
    }

    public function test_payment_settling_on_cancelled_or_expired_booking_does_not_generate_lease(): void
    {
        $booking = $this->makeReservation(1000.00);
        app(ManageBookingReservation::class)->cancel($booking);

        $payment = Payment::create([
            'booking_id' => $booking->id,
            'user_id' => $booking->user_id,
            'payment_method' => 'Bank Transfer',
            'amount' => 1000.00,
            'status' => Payment::STATUS_COMPLETED,
        ]);

        $this->assertStringContainsString('review for refund', (string) $payment->fresh()->notes);
        $this->assertSame(Booking::STATUS_CANCELLED, $booking->fresh()->status);
        $this->assertSame(0, Lease::count());

        $expiringBooking = $this->makeReservation(1200.00);
        $this->travel(31)->minutes();
        app(ManageBookingReservation::class)->expireDue();

        Payment::create([
            'booking_id' => $expiringBooking->id,
            'user_id' => $expiringBooking->user_id,
            'payment_method' => 'Bank Transfer',
            'amount' => 1200.00,
            'status' => Payment::STATUS_COMPLETED,
        ]);

        $this->assertSame(Booking::STATUS_EXPIRED, $expiringBooking->fresh()->status);
        $this->assertSame(0, Lease::count());
    }

    public function test_existing_manual_lease_is_preserved_when_payment_succeeds(): void
    {
        $booking = $this->makeReservation(1800.00);
        $manualLease = Lease::factory()->create([
            'booking_id' => $booking->id,
            'status' => 'Draft',
            'terms_and_conditions' => 'Bespoke manual agreement terms',
        ]);

        Payment::create([
            'booking_id' => $booking->id,
            'user_id' => $booking->user_id,
            'payment_method' => 'Bank Transfer',
            'amount' => 1800.00,
            'status' => Payment::STATUS_COMPLETED,
        ]);

        $this->assertSame(1, Lease::count());
        $this->assertSame($manualLease->id, Lease::query()->sole()->id);
        $this->assertSame('Bespoke manual agreement terms', $manualLease->fresh()->terms_and_conditions);
    }

    public function test_booking_show_print_lease_visibility_and_route_authorization(): void
    {
        $booking = $this->makeReservation(2200.00);

        $viewerWithPrint = $this->makeUser(['view-booking', 'print-lease', 'view-lease']);
        $viewerWithoutPrint = $this->makeUser(['view-booking', 'view-lease']);
        $viewerPrintOnly = $this->makeUser(['view-booking', 'print-lease']);
        $viewerOnly = $this->makeUser(['view-booking']);

        // No lease yet: Print Lease and View Lease are hidden even for authorized printers.
        $this->actingAs($viewerWithPrint)
            ->get(route('booking.show', $booking))
            ->assertOk()
            ->assertDontSee('data-test="print-lease"', false)
            ->assertDontSee('View Lease', false);

        // Completing a payment generates the lease; polling refresh picks it up without a page reload.
        Livewire::actingAs($viewerWithPrint)
            ->test('pages::booking.show', ['booking' => $booking])
            ->assertDontSee('data-test="print-lease"', false);

        Payment::create([
            'booking_id' => $booking->id,
            'user_id' => $booking->user_id,
            'payment_method' => 'Bank Transfer',
            'amount' => 2200.00,
            'status' => Payment::STATUS_COMPLETED,
        ]);

        $lease = $booking->fresh()->lease()->firstOrFail();

        Livewire::actingAs($viewerWithPrint)
            ->test('pages::booking.show', ['booking' => $booking])
            ->call('refreshState')
            ->assertSee('data-test="print-lease"', false)
            ->assertSee(route('lease.print', $lease), false)
            ->assertSee('View Lease', false);

        $this->actingAs($viewerWithPrint)
            ->get(route('booking.show', $booking))
            ->assertOk()
            ->assertSee('data-test="print-lease"', false)
            ->assertSee(route('lease.print', $lease), false)
            ->assertSee('View Lease', false);

        $this->actingAs($viewerWithPrint)->get(route('lease.print', $lease))->assertOk();

        // User with view-lease but without print-lease sees View Lease only and gets 403 on lease.print.
        $this->actingAs($viewerWithoutPrint)
            ->get(route('booking.show', $booking))
            ->assertOk()
            ->assertDontSee('Print Lease', false)
            ->assertDontSee('data-test="print-lease"', false)
            ->assertSee('View Lease', false);
        $this->actingAs($viewerWithoutPrint)->get(route('lease.print', $lease))->assertForbidden();

        // User with print-lease but without view-lease sees Print Lease but not View Lease.
        $this->actingAs($viewerPrintOnly)
            ->get(route('booking.show', $booking))
            ->assertOk()
            ->assertSee('data-test="print-lease"', false)
            ->assertDontSee('View Lease', false)
            ->assertDontSee(route('lease.show', $lease), false);
        $this->actingAs($viewerPrintOnly)->get(route('lease.print', $lease))->assertOk();

        // User without either permission sees neither and cannot print.
        $this->actingAs($viewerOnly)
            ->get(route('booking.show', $booking))
            ->assertOk()
            ->assertDontSee('Print Lease', false)
            ->assertDontSee('View Lease', false);
        $this->actingAs($viewerOnly)->get(route('lease.print', $lease))->assertForbidden();
    }

    public function test_manual_lease_create_and_edit_enforce_one_lease_per_booking(): void
    {
        $creator = $this->makeUser(['create-lease', 'view-lease']);
        $editor = $this->makeUser(['update-lease', 'view-lease']);

        $bookingWithLease = $this->makeReservation(1000.00);
        $anotherLeasedBooking = $this->makeReservation(1500.00);
        $freeBooking = $this->makeReservation(2000.00);

        $lease = Lease::factory()->create([
            'booking_id' => $bookingWithLease->id,
            'terms_and_conditions' => 'Original terms',
        ]);
        Lease::factory()->create(['booking_id' => $anotherLeasedBooking->id]);

        Livewire::actingAs($creator)
            ->test('pages::lease.create')
            ->assertDontSee((string) $bookingWithLease->booking_reference, false)
            ->set('booking_id', $bookingWithLease->id)
            ->call('save')
            ->assertHasErrors(['booking_id']);

        $this->assertSame(2, Lease::count());

        Livewire::actingAs($creator)
            ->test('pages::lease.create')
            ->set('booking_id', $freeBooking->id)
            ->call('save')
            ->assertHasNoErrors();

        // Edit can save its own booking, but cannot move onto another lease's booking.
        Livewire::actingAs($editor)
            ->test('pages::lease.edit', ['lease' => $lease->fresh()])
            ->set('terms_and_conditions', 'Updated lease terms')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('Updated lease terms', $lease->fresh()->terms_and_conditions);

        Livewire::actingAs($editor)
            ->test('pages::lease.edit', ['lease' => $lease->fresh()])
            ->set('booking_id', $anotherLeasedBooking->id)
            ->call('save')
            ->assertHasErrors(['booking_id']);
    }
}
