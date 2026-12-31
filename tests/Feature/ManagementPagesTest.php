<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Compound;
use App\Models\Lease;
use App\Models\MaintenanceRequest;
use App\Models\Payment;
use App\Models\Property;
use App\Models\PropertyCategory;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class ManagementPagesTest extends TestCase
{
    use RefreshDatabase;

    private function seedPermissions(): void
    {
        $this->seed(RolePermissionSeeder::class);
    }

    private function makeUserWithPermission(string $permission): User
    {
        $this->seedPermissions();

        $user = User::factory()->create([
            'email_verified_at' => now(),
            'is_verified' => true,
            'is_active' => true,
        ]);
        $user->givePermissionTo($permission);

        return $user;
    }

    public function test_payment_index_page_can_be_rendered(): void
    {
        $user = $this->makeUserWithPermission('view-payment');

        $response = $this->actingAs($user)->get(route('payment.index'));

        $response->assertOk();
    }

    public function test_maintenance_index_page_can_be_rendered(): void
    {
        $user = $this->makeUserWithPermission('view-maintenance-request');

        $response = $this->actingAs($user)->get(route('maintenance.index'));

        $response->assertOk();
    }

    public function test_agent_index_page_can_be_rendered(): void
    {
        $user = $this->makeUserWithPermission('view-agent');

        $response = $this->actingAs($user)->get(route('agent.index'));

        $response->assertOk();
    }

    public function test_lease_index_page_can_be_rendered(): void
    {
        $user = $this->makeUserWithPermission('view-lease');

        $response = $this->actingAs($user)->get(route('lease.index'));

        $response->assertOk();
    }

    public function test_all_index_pages_share_one_responsive_table_design(): void
    {
        $this->seedPermissions();

        $admin = User::factory()->create([
            'email_verified_at' => now(),
            'is_active' => true,
            'is_verified' => true,
        ]);
        $admin->assignRole('Admin');

        $indexRoutes = [
            'booking.index',
            'compound.index',
            'property.index',
            'tenant.index',
            'payment.index',
            'maintenance.index',
            'agent.index',
            'lease.index',
        ];

        foreach ($indexRoutes as $routeName) {
            $response = $this->actingAs($admin)->get(route($routeName));

            $response->assertOk();
            $response->assertSee('<div class="overflow-x-auto border-t', false);
            $response->assertSee('<table class="w-full min-w-[680px]', false);
            $response->assertSee('wire:click="clearFilters"', false);
            $response->assertDontSee('data-flux-table', false);
        }
    }

    public function test_app_shell_uses_default_collapsible_sidebar_and_drawer_markup(): void
    {
        $this->seedPermissions();

        $admin = User::factory()->create([
            'email_verified_at' => now(),
            'is_active' => true,
            'is_verified' => true,
        ]);
        $admin->assignRole('Admin');

        $response = $this->actingAs($admin)->get(route('booking.index'));

        $response->assertOk();
        $response->assertSee('data-flux-sidebar', false);
        $response->assertSee('collapsible="mobile"', false);
        $response->assertSee('data-flux-sidebar-toggle', false);
        $response->assertSee('data-test="mobile-menu-button"', false);
        $response->assertSee('data-flux-header', false);
        $response->assertSee('data-flux-main', false);
        $response->assertSee('data-flux-dropdown', false);
        $response->assertSee('data-flux-menu', false);
        $response->assertSee('data-modal="delete-booking"', false);
        $response->assertSee('data-flux-modal-close', false);
        $response->assertSee('data-test="logout-button"', false);
    }

    public function test_payment_can_be_created(): void
    {
        $this->seedPermissions();
        $admin = User::factory()->create(['email_verified_at' => now()]);
        $admin->givePermissionTo(['create-payment', 'view-payment']);

        $tenant = User::factory()->create(['email_verified_at' => now()]);
        $tenant->assignRole('Tenant');

        $compound = Compound::create([
            'name' => 'Test Compound',
            'address' => '123 Test St',
            'description' => 'Desc',
            'landmark' => 'Near Test Road',
            'total_properties' => 1,
            'created_by' => $admin->id,
        ]);

        $category = PropertyCategory::create([
            'name' => 'Apartment',
            'description' => 'Desc',
            'created_by' => $admin->id,
        ]);

        $property = Property::create([
            'compound_id' => $compound->id,
            'category_id' => $category->id,
            'title' => 'Unit A',
            'description' => 'Desc',
            'amount' => 1000,
            'bedrooms' => 2,
            'bathrooms' => 1,
            'kitchens' => 1,
            'living_rooms' => 1,
            'parking_spaces' => 1,
            'status' => 'Available',
            'created_by' => $admin->id,
        ]);

        $booking = Booking::create([
            'booking_reference' => Booking::generateBookingReference(),
            'user_id' => $tenant->id,
            'property_id' => $property->id,
            'agent_id' => $admin->id,
            'start_date' => now()->toDateString(),
            'end_date' => now()->addMonth()->toDateString(),
            'total_price' => 1000,
            'status' => 'Pending',
        ]);

        $payment = Payment::create([
            'reference_number' => Payment::generateReferenceNumber(),
            'booking_id' => $booking->id,
            'user_id' => $tenant->id,
            'payment_method' => 'Cash',
            'amount' => 500,
            'status' => 'Completed',
            'notes' => 'Test payment',
        ]);

        $this->assertDatabaseHas('payments', [
            'id' => $payment->id,
            'booking_id' => $booking->id,
            'status' => 'Completed',
        ]);
    }

    public function test_invoice_feature_is_removed(): void
    {
        $this->assertFalse(Schema::hasTable('invoices'));
        $this->assertFalse(Route::has('invoice.index'));
        $this->assertFalse(Route::has('invoice.create'));
        $this->assertFalse(Route::has('invoice.show'));
        $this->assertFalse(Route::has('invoice.edit'));

        $this->seedPermissions();

        $admin = User::factory()->create(['email_verified_at' => now(), 'is_active' => true, 'is_verified' => true]);
        $admin->assignRole('Admin');

        $this->actingAs($admin)->get('/invoice/index')->assertNotFound();

        $this->actingAs($admin)->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('Invoices')
            ->assertDontSee('Pending invoices')
            ->assertDontSee('/invoice/', false);

        $invoiceDefaults = array_filter(RolePermissionSeeder::defaultPermissions(), fn (string $name): bool => str_contains($name, 'invoice'));
        $this->assertSame([], $invoiceDefaults);
        $this->assertFalse(Permission::query()->where('name', 'like', '%invoice%')->exists());
    }

    public function test_maintenance_request_can_be_created(): void
    {
        $this->seedPermissions();
        $admin = User::factory()->create(['email_verified_at' => now()]);
        $tenant = User::factory()->create(['email_verified_at' => now()]);
        $tenant->assignRole('Tenant');
        $compound = Compound::create(['name' => 'C2', 'address' => 'A', 'description' => 'D', 'landmark' => 'L', 'total_properties' => 1, 'created_by' => $admin->id]);
        $category = PropertyCategory::create(['name' => 'Cat2', 'description' => 'D', 'created_by' => $admin->id]);
        $property = Property::create(['compound_id' => $compound->id, 'category_id' => $category->id, 'title' => 'U2', 'description' => 'D', 'amount' => 1000, 'bedrooms' => 1, 'bathrooms' => 1, 'kitchens' => 1, 'living_rooms' => 1, 'parking_spaces' => 1, 'status' => 'Available', 'created_by' => $admin->id]);

        $request = MaintenanceRequest::create([
            'unit_id' => $property->id,
            'user_id' => $tenant->id,
            'request_type' => 'Plumbing',
            'description' => 'Leak',
            'priority' => 'High',
            'status' => 'Pending',
            'request_date' => now()->toDateString(),
        ]);

        $this->assertDatabaseHas('maintenance_requests', [
            'id' => $request->id,
            'unit_id' => $property->id,
            'request_type' => 'Plumbing',
        ]);
        $this->assertNotNull($request->fresh()->request_number);
    }

    public function test_sidebar_excludes_leases_and_pay_online_links(): void
    {
        $this->seedPermissions();

        $admin = User::factory()->create([
            'email_verified_at' => now(),
            'is_active' => true,
            'is_verified' => true,
        ]);
        $admin->assignRole('Admin');

        $response = $this->actingAs($admin)->get(route('booking.index'));

        $response->assertOk();
        $response->assertSee(route('booking.index'), false);
        $response->assertSee(route('payment.index'), false);
        $response->assertDontSee(route('lease.index'), false);
        $response->assertDontSee(route('payment.checkout'), false);
        $response->assertDontSee('Pay Online', false);

        $this->actingAs($admin)->get(route('lease.index'))->assertOk();
    }

    public function test_booking_show_displays_lease_details_and_respects_permissions(): void
    {
        $this->seedPermissions();

        $booking = Booking::factory()->create([
            'start_date' => '2026-03-01',
            'end_date' => '2027-03-01',
            'total_price' => 3000000,
            'status' => 'Confirmed',
        ]);

        $lease = Lease::factory()->create([
            'booking_id' => $booking->id,
            'lease_type' => 'Commercial',
            'payment_frequency' => 'Quarterly',
            'terms_and_conditions' => '1. No subletting allowed.',
            'notes' => 'Pay before the 5th of each quarter.',
            'status' => 'Completed',
            'signed_by_tenant' => true,
            'signed_by_landlord' => false,
        ]);

        $viewer = User::factory()->create(['email_verified_at' => now()]);
        $viewer->givePermissionTo(['view-booking', 'view-lease']);

        $this->actingAs($viewer)->get(route('booking.show', $booking))
            ->assertOk()
            ->assertSee('data-test="booking-lease-details"', false)
            ->assertSee('Lease Details', false)
            ->assertSee($lease->reference_number, false)
            ->assertSee('Commercial', false)
            ->assertSee('Quarterly', false)
            ->assertSee('1. No subletting allowed.', false)
            ->assertSee('Pay before the 5th of each quarter.', false)
            ->assertSee(route('lease.show', $lease), false)
            ->assertDontSee('data-test="print-lease"', false)
            ->assertDontSee('data-test="booking-lease-empty"', false);

        $editor = User::factory()->create(['email_verified_at' => now()]);
        $editor->givePermissionTo(['view-booking', 'view-lease', 'update-lease']);

        $this->actingAs($editor)->get(route('booking.show', $booking))
            ->assertOk()
            ->assertSee(route('lease.edit', $lease), false)
            ->assertSee('Edit Lease', false);

        $unpermitted = User::factory()->create(['email_verified_at' => now()]);
        $unpermitted->givePermissionTo(['view-booking']);

        $this->actingAs($unpermitted)->get(route('booking.show', $booking))
            ->assertOk()
            ->assertDontSee('data-test="booking-lease-details"', false)
            ->assertDontSee($lease->reference_number, false)
            ->assertDontSee('1. No subletting allowed.', false);

        $unleasedBooking = Booking::factory()->create();
        $creator = User::factory()->create(['email_verified_at' => now()]);
        $creator->givePermissionTo(['view-booking', 'view-lease', 'create-lease']);

        $this->actingAs($creator)->get(route('booking.show', $unleasedBooking))
            ->assertOk()
            ->assertSee('data-test="booking-lease-empty"', false)
            ->assertSee(route('lease.create'), false)
            ->assertDontSee('data-test="booking-lease-details"', false);
    }

    public function test_lease_can_be_created(): void
    {
        $this->seedPermissions();
        $admin = User::factory()->create(['email_verified_at' => now()]);
        $tenant = User::factory()->create(['email_verified_at' => now()]);
        $tenant->assignRole('Tenant');
        $compound = Compound::create(['name' => 'C3', 'address' => 'A', 'description' => 'D', 'landmark' => 'L', 'total_properties' => 1, 'created_by' => $admin->id]);
        $category = PropertyCategory::create(['name' => 'Cat3', 'description' => 'D', 'created_by' => $admin->id]);
        $property = Property::create(['compound_id' => $compound->id, 'category_id' => $category->id, 'title' => 'U3', 'description' => 'D', 'amount' => 1000, 'bedrooms' => 1, 'bathrooms' => 1, 'kitchens' => 1, 'living_rooms' => 1, 'parking_spaces' => 1, 'status' => 'Available', 'created_by' => $admin->id]);
        $booking = Booking::create(['booking_reference' => Booking::generateBookingReference(), 'user_id' => $tenant->id, 'property_id' => $property->id, 'start_date' => now()->toDateString(), 'end_date' => now()->addMonth()->toDateString(), 'total_price' => 1000, 'status' => 'Pending']);

        $lease = Lease::create([
            'booking_id' => $booking->id,
            'lease_type' => 'Rental',
            'terms_and_conditions' => 'Terms',
            'status' => 'Draft',
            'payment_frequency' => 'Monthly',
            'created_by' => $admin->id,
        ]);

        $this->assertDatabaseHas('leases', ['id' => $lease->id, 'booking_id' => $booking->id]);
        $this->assertStringStartsWith('LR-', (string) $lease->fresh()->reference_number);
    }
}
