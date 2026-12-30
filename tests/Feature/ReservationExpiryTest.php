<?php

namespace Tests\Feature;

use App\Actions\Bookings\ManageBookingReservation;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\Property;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class ReservationExpiryTest extends TestCase
{
    use RefreshDatabase;

    private function createUserWithPermissions(array $permissions): User
    {
        $this->seed(RolePermissionSeeder::class);

        $user = User::factory()->create([
            'email_verified_at' => now(),
            'is_verified' => true,
            'is_active' => true,
        ]);
        $user->givePermissionTo($permissions);

        return $user;
    }

    private function createTenantUser(): User
    {
        $this->seed(RolePermissionSeeder::class);

        $user = User::factory()->create([
            'email_verified_at' => now(),
            'is_verified' => true,
            'is_active' => true,
        ]);
        $user->assignRole('Tenant');

        return $user;
    }

    private function createAvailableProperty(): Property
    {
        return Property::factory()->create([
            'status' => Property::STATUS_AVAILABLE,
        ]);
    }

    private function makeReservation(Property $property, User $tenant): Booking
    {
        return app(ManageBookingReservation::class)->createReservation([
            'user_id' => $tenant->id,
            'property_id' => $property->id,
            'start_date' => now()->addDay()->toDateString(),
            'end_date' => now()->addMonth()->toDateString(),
            'total_price' => $property->amount,
        ]);
    }

    private function makeCompletedPayment(Booking $booking): Payment
    {
        return Payment::create([
            'booking_id' => $booking->id,
            'user_id' => $booking->user_id,
            'payment_method' => 'Bank Transfer',
            'amount' => $booking->total_price,
            'status' => Payment::STATUS_COMPLETED,
        ]);
    }

    public function test_creating_booking_reserves_property_for_thirty_minutes(): void
    {
        $admin = $this->createUserWithPermissions(['create-booking', 'view-booking']);
        $tenant = $this->createTenantUser();
        $property = $this->createAvailableProperty();

        $this->freezeSecond();

        Livewire::actingAs($admin)
            ->test('pages::booking.create')
            ->set('user_id', $tenant->id)
            ->set('property_id', $property->id)
            ->set('start_date', now()->addDay()->toDateString())
            ->set('end_date', now()->addMonth()->toDateString())
            ->call('createBooking')
            ->assertHasNoErrors()
            ->assertRedirect();

        $booking = Booking::query()->where('property_id', $property->id)->firstOrFail();

        $this->assertSame(Booking::STATUS_PENDING, $booking->status);
        $this->assertNotNull($booking->reservation_expires_at);
        $this->assertTrue($booking->reservation_expires_at->equalTo(now()->addMinutes(30)));
        $this->assertSame(Property::STATUS_RESERVED, $property->fresh()->status);
    }

    public function test_tenant_role_is_automatically_assigned_as_booking_tenant(): void
    {
        $tenant = $this->createTenantUser();
        $otherTenant = $this->createTenantUser();
        $property = $this->createAvailableProperty();

        Livewire::actingAs($tenant)
            ->test('pages::booking.create')
            ->assertSet('user_id', $tenant->id)
            ->set('user_id', $otherTenant->id)
            ->set('property_id', $property->id)
            ->set('start_date', now()->addDay()->toDateString())
            ->set('end_date', now()->addMonth()->toDateString())
            ->call('createBooking')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('bookings', [
            'property_id' => $property->id,
            'user_id' => $tenant->id,
        ]);
        $this->assertDatabaseMissing('bookings', [
            'property_id' => $property->id,
            'user_id' => $otherTenant->id,
        ]);
    }

    public function test_cannot_reserve_unavailable_property(): void
    {
        $this->createTenantUser();
        $tenant = User::role('Tenant')->firstOrFail();
        $property = Property::factory()->create(['status' => Property::STATUS_OCCUPIED]);

        try {
            $this->makeReservation($property, $tenant);
            $this->fail('Expected ValidationException for unavailable property.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('property_id', $e->errors());
        }

        $this->assertSame(0, Booking::where('property_id', $property->id)->count());
    }

    public function test_overlapping_active_reservation_blocks_but_expired_one_frees_dates(): void
    {
        $tenant = $this->createTenantUser();
        $property = $this->createAvailableProperty();

        $first = $this->makeReservation($property, $tenant);
        $this->assertSame(Property::STATUS_RESERVED, $property->fresh()->status);

        try {
            $this->makeReservation($property, $tenant);
            $this->fail('Expected ValidationException for conflicting reservation.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('property_id', $e->errors());
        }

        $this->travel(31)->minutes();
        app(ManageBookingReservation::class)->expireDue();

        $this->assertSame(Booking::STATUS_EXPIRED, $first->fresh()->status);
        $this->assertSame(Property::STATUS_AVAILABLE, $property->fresh()->status);

        $second = $this->makeReservation($property, $tenant);
        $this->assertSame(Booking::STATUS_PENDING, $second->status);
        $this->assertSame(Property::STATUS_RESERVED, $property->fresh()->status);
    }

    public function test_unpaid_reservation_expires_after_30_minutes_and_returns_property_to_available(): void
    {
        $tenant = $this->createTenantUser();
        $property = $this->createAvailableProperty();
        $booking = $this->makeReservation($property, $tenant);

        $this->travel(29)->minutes();
        $this->artisan('bookings:expire-reservations')
            ->assertSuccessful();

        $this->assertSame(Booking::STATUS_PENDING, $booking->fresh()->status);
        $this->assertSame(Property::STATUS_RESERVED, $property->fresh()->status);

        $this->travel(2)->minutes();
        $this->artisan('bookings:expire-reservations')
            ->assertSuccessful();

        $expired = $booking->fresh();
        $this->assertSame(Booking::STATUS_EXPIRED, $expired->status);
        $this->assertNull($expired->reservation_expires_at);
        $this->assertNotNull($expired->cancelled_at);
        $this->assertSame(Property::STATUS_AVAILABLE, $property->fresh()->status);
    }

    public function test_completed_payment_within_window_secures_booking_from_expiry(): void
    {
        $tenant = $this->createTenantUser();
        $property = $this->createAvailableProperty();
        $booking = $this->makeReservation($property, $tenant);

        $this->travel(10)->minutes();
        $this->makeCompletedPayment($booking);

        $secured = $booking->fresh();
        $this->assertSame(Booking::STATUS_CONFIRMED, $secured->status);
        $this->assertNull($secured->reservation_expires_at);
        $this->assertSame(Property::STATUS_RESERVED, $property->fresh()->status);

        $this->travel(45)->minutes();
        $this->artisan('bookings:expire-reservations')->assertSuccessful();

        $this->assertSame(Booking::STATUS_CONFIRMED, $booking->fresh()->status);
        $this->assertSame(Property::STATUS_RESERVED, $property->fresh()->status);
    }

    public function test_non_completed_payment_does_not_secure_reservation(): void
    {
        $tenant = $this->createTenantUser();
        $property = $this->createAvailableProperty();
        $booking = $this->makeReservation($property, $tenant);

        $payment = Payment::create([
            'booking_id' => $booking->id,
            'user_id' => $tenant->id,
            'payment_method' => 'Bank Transfer',
            'amount' => $booking->total_price,
            'status' => Payment::STATUS_PENDING,
        ]);

        $this->assertSame(Booking::STATUS_PENDING, $booking->fresh()->status);

        $this->travel(31)->minutes();
        $this->assertSame(1, app(ManageBookingReservation::class)->expireDue());

        $this->assertSame(Booking::STATUS_EXPIRED, $booking->fresh()->status);
        $this->assertSame(Property::STATUS_AVAILABLE, $property->fresh()->status);

        $payment->refresh()->update(['status' => Payment::STATUS_FAILED]);
        $this->assertSame(Booking::STATUS_EXPIRED, $booking->fresh()->status);
    }

    public function test_completed_payment_after_window_before_sweep_still_secures_booking(): void
    {
        $tenant = $this->createTenantUser();
        $property = $this->createAvailableProperty();
        $booking = $this->makeReservation($property, $tenant);

        $this->travel(32)->minutes();
        $this->makeCompletedPayment($booking);

        $this->assertSame(0, app(ManageBookingReservation::class)->expireDue());
        $this->assertSame(Booking::STATUS_CONFIRMED, $booking->fresh()->status);
        $this->assertSame(Property::STATUS_RESERVED, $property->fresh()->status);
    }

    public function test_cancel_and_delete_release_property_reservation(): void
    {
        $admin = $this->createUserWithPermissions(['view-booking', 'update-booking', 'delete-booking']);
        $tenant = $this->createTenantUser();
        $property = $this->createAvailableProperty();
        $booking = $this->makeReservation($property, $tenant);

        Livewire::actingAs($admin)
            ->test('pages::booking.show', ['booking' => $booking])
            ->call('confirmCancel', $booking->id)
            ->call('cancel')
            ->assertHasNoErrors();

        $this->assertSame(Booking::STATUS_CANCELLED, $booking->fresh()->status);
        $this->assertNull($booking->fresh()->reservation_expires_at);
        $this->assertSame(Property::STATUS_AVAILABLE, $property->fresh()->status);

        $secondProperty = $this->createAvailableProperty();
        $secondBooking = $this->makeReservation($secondProperty, $tenant);

        Livewire::actingAs($admin)
            ->test('pages::booking.show', ['booking' => $secondBooking])
            ->call('confirmDelete')
            ->call('delete')
            ->assertRedirect(route('booking.index'));

        $this->assertDatabaseMissing('bookings', ['id' => $secondBooking->id]);
        $this->assertSame(Property::STATUS_AVAILABLE, $secondProperty->fresh()->status);
    }

    public function test_expiry_does_not_release_property_held_by_another_active_booking(): void
    {
        $tenant = $this->createTenantUser();
        $property = $this->createAvailableProperty();

        $pending = Booking::create([
            'user_id' => $tenant->id,
            'property_id' => $property->id,
            'start_date' => now()->addDay()->toDateString(),
            'end_date' => now()->addDays(10)->toDateString(),
            'total_price' => 1000,
            'status' => Booking::STATUS_PENDING,
            'reservation_expires_at' => now()->addMinutes(30),
        ]);

        Booking::create([
            'user_id' => $tenant->id,
            'property_id' => $property->id,
            'start_date' => now()->addDays(20)->toDateString(),
            'end_date' => now()->addDays(40)->toDateString(),
            'total_price' => 2000,
            'status' => Booking::STATUS_CONFIRMED,
        ]);

        $this->assertSame(Property::STATUS_RESERVED, $property->fresh()->status);

        $this->travel(31)->minutes();
        app(ManageBookingReservation::class)->expireDue();

        $this->assertSame(Booking::STATUS_EXPIRED, $pending->fresh()->status);
        $this->assertSame(Property::STATUS_RESERVED, $property->fresh()->status);
    }

    public function test_manual_confirm_after_expiry_fails_and_expires_reservation(): void
    {
        $tenant = $this->createTenantUser();
        $property = $this->createAvailableProperty();
        $booking = $this->makeReservation($property, $tenant);

        $this->travel(31)->minutes();

        try {
            app(ManageBookingReservation::class)->confirm($booking);
            $this->fail('Expected ValidationException confirming expired reservation.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('booking', $e->errors());
        }

        $this->assertSame(Booking::STATUS_EXPIRED, $booking->fresh()->status);
        $this->assertSame(Property::STATUS_AVAILABLE, $property->fresh()->status);
    }

    public function test_payment_create_prefills_booking_and_rejects_expired_or_cancelled(): void
    {
        $admin = $this->createUserWithPermissions(['create-payment', 'view-payment']);
        $tenant = $this->createTenantUser();
        $property = $this->createAvailableProperty();
        $booking = $this->makeReservation($property, $tenant);

        Livewire::actingAs($admin)
            ->withQueryParams(['booking' => (string) $booking->id])
            ->test('pages::payment.create')
            ->assertSet('booking_id', $booking->id)
            ->assertSet('user_id', $tenant->id);

        $this->travel(31)->minutes();

        Livewire::actingAs($admin)
            ->test('pages::payment.create')
            ->set('booking_id', $booking->id)
            ->set('user_id', $tenant->id)
            ->set('payment_method', 'Bank Transfer')
            ->set('amount', 1000)
            ->set('status', Payment::STATUS_COMPLETED)
            ->call('save')
            ->assertHasErrors(['booking_id']);

        $this->assertSame(0, Payment::where('booking_id', $booking->id)->count());

        app(ManageBookingReservation::class)->expireDue();
        $cancelledBooking = $this->makeReservation($property->fresh(), $tenant);
        app(ManageBookingReservation::class)->cancel($cancelledBooking);

        Livewire::actingAs($admin)
            ->test('pages::payment.create')
            ->set('booking_id', $cancelledBooking->id)
            ->set('user_id', $tenant->id)
            ->set('payment_method', 'Bank Transfer')
            ->set('amount', 1000)
            ->set('status', Payment::STATUS_COMPLETED)
            ->call('save')
            ->assertHasErrors(['booking_id']);

        $this->assertSame(0, Payment::whereIn('booking_id', [$booking->id, $cancelledBooking->id])->count());
    }

    public function test_web_middleware_expires_stale_reservations_on_request(): void
    {
        $admin = $this->createUserWithPermissions(['view-booking']);
        $tenant = $this->createTenantUser();
        $property = $this->createAvailableProperty();
        $booking = $this->makeReservation($property, $tenant);

        $this->travel(31)->minutes();

        $this->actingAs($admin)->get(route('booking.index'))->assertOk();

        $this->assertSame(Booking::STATUS_EXPIRED, $booking->fresh()->status);
        $this->assertSame(Property::STATUS_AVAILABLE, $property->fresh()->status);
    }

    public function test_booking_show_displays_reservation_countdown_and_expired_state(): void
    {
        $admin = $this->createUserWithPermissions(['view-booking']);
        $tenant = $this->createTenantUser();
        $property = $this->createAvailableProperty();
        $booking = $this->makeReservation($property, $tenant);

        Livewire::actingAs($admin)
            ->test('pages::booking.show', ['booking' => $booking])
            ->assertSee('Property reserved')
            ->assertSee('data-test="reservation-countdown"', false);

        $this->travel(31)->minutes();

        Livewire::actingAs($admin)
            ->test('pages::booking.show', ['booking' => $booking->fresh()])
            ->assertSee('Reservation expired');

        $this->assertSame(Booking::STATUS_EXPIRED, $booking->fresh()->status);
    }
}
