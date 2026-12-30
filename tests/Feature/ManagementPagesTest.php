<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Compound;
use App\Models\Invoice;
use App\Models\Lease;
use App\Models\MaintenanceRequest;
use App\Models\Payment;
use App\Models\Property;
use App\Models\PropertyCategory;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

    public function test_invoice_index_page_can_be_rendered(): void
    {
        $user = $this->makeUserWithPermission('view-invoice');

        $response = $this->actingAs($user)->get(route('invoice.index'));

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
            'invoice.index',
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

    public function test_app_shell_uses_a_static_sidebar_and_working_popup_markup(): void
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
        $response->assertSee('data-test="mobile-menu-button"', false);
        $response->assertSee('<aside class="hidden h-dvh w-64 shrink-0 flex-col overflow-hidden', false);
        $response->assertSee('<main class="min-h-0 min-w-0 flex-1 overflow-y-auto', false);
        $response->assertDontSee('data-flux-sidebar', false);
        $response->assertDontSee('Toggle sidebar', false);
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

    public function test_invoice_can_be_created(): void
    {
        $this->seedPermissions();
        $admin = User::factory()->create(['email_verified_at' => now()]);
        $tenant = User::factory()->create(['email_verified_at' => now()]);
        $tenant->assignRole('Tenant');

        $compound = Compound::create(['name' => 'C', 'address' => 'A', 'description' => 'D', 'landmark' => 'L', 'total_properties' => 1, 'created_by' => $admin->id]);
        $category = PropertyCategory::create(['name' => 'Cat', 'description' => 'D', 'created_by' => $admin->id]);
        $property = Property::create(['compound_id' => $compound->id, 'category_id' => $category->id, 'title' => 'U', 'description' => 'D', 'amount' => 1000, 'bedrooms' => 1, 'bathrooms' => 1, 'kitchens' => 1, 'living_rooms' => 1, 'parking_spaces' => 1, 'status' => 'Available', 'created_by' => $admin->id]);
        $booking = Booking::create(['booking_reference' => Booking::generateBookingReference(), 'user_id' => $tenant->id, 'property_id' => $property->id, 'start_date' => now()->toDateString(), 'end_date' => now()->addMonth()->toDateString(), 'total_price' => 1000, 'status' => 'Pending']);

        $invoice = Invoice::create([
            'invoice_number' => Invoice::generateInvoiceNumber(),
            'booking_id' => $booking->id,
            'amount' => 1000,
            'invoice_date' => now()->toDateString(),
            'due_date' => now()->addDays(7)->toDateString(),
            'notes' => 'Test',
            'status' => 'Pending',
        ]);

        $this->assertDatabaseHas('invoices', ['id' => $invoice->id, 'booking_id' => $booking->id]);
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
