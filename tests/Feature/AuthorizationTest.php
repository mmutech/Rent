<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Property;
use App\Models\PropertyImage;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AuthorizationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    private function resourceRoutes(): array
    {
        return [
            'compound' => ['compound.index', 'compound.create', 'view-compound'],
            'property' => ['property.index', 'property.create', 'view-property'],
            'tenant' => ['tenant.index', 'tenant.create', 'view-tenant'],
            'booking' => ['booking.index', 'booking.create', 'view-booking'],
            'payment' => ['payment.index', 'payment.create', 'view-payment'],
            'maintenance' => ['maintenance.index', 'maintenance.create', 'view-maintenance-request'],
            'agent' => ['agent.index', 'agent.create', 'view-agent'],
            'invoice' => ['invoice.index', 'invoice.create', 'view-invoice'],
            'lease' => ['lease.index', 'lease.create', 'view-lease'],
        ];
    }

    private function makeUser(array $permissions = []): User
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

    public function test_users_without_permissions_cannot_access_any_management_route(): void
    {
        $user = $this->makeUser();
        $this->actingAs($user);

        foreach ($this->resourceRoutes() as [$indexRoute, $createRoute]) {
            $this->get(route($indexRoute))->assertForbidden();
            $this->get(route($createRoute))->assertForbidden();
        }

        $booking = Booking::factory()->create();
        $this->get(route('booking.show', $booking))->assertForbidden();
        $this->get(route('booking.edit', $booking))->assertForbidden();
    }

    public function test_view_permission_grants_index_access_but_hides_create_and_delete_actions(): void
    {
        foreach ($this->resourceRoutes() as [$indexRoute, , $viewPermission]) {
            $user = $this->makeUser([$viewPermission]);
            $this->actingAs($user);

            $response = $this->get(route($indexRoute));
            $response->assertOk();
            $response->assertDontSee('wire:click="confirmDelete(', false);
        }
    }

    public function test_create_permission_is_required_for_create_routes(): void
    {
        $user = $this->makeUser(['view-booking']);
        $this->actingAs($user);

        $this->get(route('booking.index'))->assertOk();
        $this->get(route('booking.create'))->assertForbidden();

        $user->givePermissionTo('create-booking');
        $this->get(route('booking.create'))->assertOk();
    }

    public function test_update_permission_is_required_for_booking_status_actions(): void
    {
        $booking = Booking::factory()->create(['status' => 'Pending']);
        $user = $this->makeUser(['view-booking']);
        $this->actingAs($user);

        Livewire::test('pages::booking.show', ['booking' => $booking])
            ->call('confirmBooking', $booking->id)
            ->assertForbidden();

        $user->givePermissionTo('update-booking');

        Livewire::test('pages::booking.show', ['booking' => $booking])
            ->call('confirmBooking', $booking->id)
            ->assertSet('selectedBooking.id', $booking->id);
    }

    public function test_delete_action_requires_delete_permission(): void
    {
        $booking = Booking::factory()->create();
        $user = $this->makeUser(['view-booking', 'delete-booking']);
        $this->actingAs($user);

        Livewire::test('pages::booking.index')
            ->call('confirmDelete', $booking->id)
            ->assertSet('selectedBooking.id', $booking->id);

        $user->revokePermissionTo('delete-booking');

        Livewire::test('pages::booking.index')
            ->call('confirmDelete', $booking->id)
            ->assertForbidden();

        Livewire::test('pages::booking.index')
            ->call('delete')
            ->assertForbidden();

        $this->assertDatabaseHas('bookings', ['id' => $booking->id]);
    }

    public function test_agent_pages_reject_non_agent_users(): void
    {
        $admin = $this->makeUser(['view-agent', 'update-agent']);
        $tenant = User::factory()->create();
        $this->actingAs($admin);

        $this->get(route('agent.show', $tenant))->assertForbidden();
        $this->get(route('agent.edit', $tenant))->assertForbidden();
    }

    public function test_sidebar_only_shows_permitted_navigation_links(): void
    {
        $tenantUser = $this->makeUser(['view-dashboard', 'view-booking']);
        $this->actingAs($tenantUser);

        $response = $this->get(route('booking.index'));
        $response->assertOk();
        $response->assertSee(route('booking.index'));
        $response->assertDontSee(route('compound.index'));
        $response->assertDontSee(route('property.index'));
        $response->assertDontSee(route('agent.index'));
    }

    public function test_tenant_show_statistics_use_actual_booking_statuses(): void
    {
        $admin = $this->makeUser(['view-tenant']);
        $tenant = User::factory()->create();
        $tenant->assignRole('Tenant');
        $property = Property::factory()->create();

        Booking::factory()->create(['user_id' => $tenant->id, 'property_id' => $property->id, 'status' => 'Confirmed']);
        Booking::factory()->create(['user_id' => $tenant->id, 'property_id' => $property->id, 'status' => 'Pending']);
        Booking::factory()->create(['user_id' => $tenant->id, 'property_id' => $property->id, 'status' => 'Cancelled']);

        $this->actingAs($admin);

        Livewire::test('pages::tenant.show', ['tenant' => $tenant->id])
            ->assertSet('totalBookings', 3)
            ->assertSet('activeBookings', 1)
            ->assertSet('pendingBookings', 1)
            ->assertSet('cancelledBookings', 1);
    }

    public function test_property_edit_image_actions_are_scoped_to_the_edited_property(): void
    {
        $admin = $this->makeUser(['update-property']);
        $property = Property::factory()->create();
        $otherProperty = Property::factory()->create();
        $otherImage = PropertyImage::create([
            'property_id' => $otherProperty->id,
            'image_path' => 'properties/other.jpg',
            'is_primary' => true,
        ]);

        $this->actingAs($admin);

        Livewire::test('pages::property.edit', ['property' => $property])
            ->call('removeExistingImage', $otherImage->id)
            ->call('setExistingImageAsPrimary', $otherImage->id);

        $this->assertDatabaseHas('property_images', [
            'id' => $otherImage->id,
            'is_primary' => true,
        ]);
    }
}
