<?php

namespace Tests\Feature;

use App\Concerns\GroupsPermissions;
use App\Models\Booking;
use App\Models\Invoice;
use App\Models\Lease;
use App\Models\Payment;
use App\Models\Property;
use App\Models\PropertyImage;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class RolePermissionManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    /**
     * @param  array<int, string>  $permissions
     */
    private function makeUser(array $permissions = []): User
    {
        $user = User::factory()->create([
            'email_verified_at' => now(),
            'is_verified' => true,
            'is_active' => true,
        ]);

        $user->givePermissionTo($permissions);

        return $user;
    }

    private function makeAdmin(): User
    {
        $admin = $this->makeUser();
        $admin->assignRole('Admin');

        return $admin;
    }

    /**
     * @param  array<int, string>  $names
     * @return array<int, string>
     */
    private function permissionIds(array $names): array
    {
        return Permission::query()
            ->whereIn('name', $names)
            ->pluck('id')
            ->map(fn ($id): string => (string) $id)
            ->all();
    }

    private function makeTenant(): User
    {
        $tenant = $this->makeUser();
        $tenant->assignRole('Tenant');

        return $tenant;
    }

    private function makeAgent(): User
    {
        $agent = $this->makeUser();
        $agent->assignRole('Agent');

        return $agent;
    }

    public function test_seeder_grants_crud_permissions_only_to_admin(): void
    {
        $crud = [
            'create-role', 'view-role', 'update-role', 'delete-role',
            'create-permission', 'view-permission', 'update-permission', 'delete-permission',
        ];

        $this->assertEqualsCanonicalizing($crud, array_values(array_intersect(RolePermissionSeeder::defaultPermissions(), $crud)));
        $adminRole = Role::findByName('Admin');
        foreach ($crud as $permission) {
            $this->assertTrue($adminRole->hasPermissionTo($permission), "Admin must have {$permission}");
        }

        foreach (['Landlord', 'Tenant', 'Agent'] as $roleName) {
            $role = Role::findByName($roleName);
            foreach ($crud as $permission) {
                $this->assertFalse($role->hasPermissionTo($permission), "{$roleName} should not have {$permission}");
            }
        }
    }

    public function test_roles_and_permissions_routes_and_settings_nav_are_permission_protected(): void
    {
        $this->get(route('settings.roles'))->assertRedirect(route('login'));
        $this->get(route('settings.permissions'))->assertRedirect(route('login'));

        $noAccess = $this->makeUser();
        $this->actingAs($noAccess)->get(route('settings.roles'))->assertForbidden();
        $this->actingAs($noAccess)->get(route('settings.permissions'))->assertForbidden();

        $roleViewer = $this->makeUser(['view-role']);
        $this->actingAs($roleViewer)->get(route('settings.roles'))
            ->assertOk()
            ->assertSee(route('settings.roles'), false)
            ->assertDontSee(route('settings.permissions'), false)
            ->assertDontSee('wire:click="createRole"', false);

        $permissionViewer = $this->makeUser(['view-permission']);
        $this->actingAs($permissionViewer)->get(route('settings.permissions'))
            ->assertOk()
            ->assertSee(route('settings.permissions'), false)
            ->assertDontSee(route('settings.roles'), false)
            ->assertDontSee('wire:click="createPermission"', false);

        $admin = $this->makeAdmin();
        $this->actingAs($admin)->get(route('settings.roles'))
            ->assertOk()
            ->assertSee(route('settings.roles'), false)
            ->assertSee(route('settings.permissions'), false);
    }

    public function test_sidebar_navigation_and_logo_follow_permissions_and_fall_back_to_profile(): void
    {
        $user = $this->makeUser(['view-payment', 'view-tenant']);

        $response = $this->actingAs($user)->get(route('profile.edit'));
        $response->assertOk()
            ->assertSee(route('tenant.index'), false)
            ->assertSee(route('payment.index'), false)
            ->assertDontSee(route('payment.checkout'), false)
            ->assertDontSee(route('dashboard'), false)
            ->assertDontSee(route('property.index'), false)
            ->assertDontSee(route('settings.roles'), false)
            ->assertDontSee(route('settings.permissions'), false);

        $this->get(route('dashboard'))->assertForbidden();
        $this->get(route('payment.checkout'))->assertForbidden();
    }

    public function test_role_can_be_created_with_permissions_and_validates_input(): void
    {
        $admin = $this->makeAdmin();
        $ids = $this->permissionIds(['view-property', 'create-property']);

        Livewire::actingAs($admin)->test('pages::settings.roles')
            ->call('createRole')
            ->set('name', '  Property Manager  ')
            ->set('selectedPermissions', $ids)
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('editingId', null)
            ->assertSet('name', '');

        $role = Role::where('name', 'Property Manager')->where('guard_name', 'web')->firstOrFail();
        $this->assertEqualsCanonicalizing(['create-property', 'view-property'], $role->permissions->pluck('name')->all());

        $member = $this->makeUser();
        $member->assignRole($role);
        $this->assertTrue($member->can('view-property'));
        $this->assertFalse($member->can('delete-property'));

        // Duplicate, invalid format, and non-existent permission IDs are rejected.
        Livewire::actingAs($admin)->test('pages::settings.roles')
            ->set('name', 'Property Manager')
            ->call('save')
            ->assertHasErrors(['name']);

        Livewire::actingAs($admin)->test('pages::settings.roles')
            ->set('name', '!!! invalid')
            ->call('save')
            ->assertHasErrors(['name']);

        Livewire::actingAs($admin)->test('pages::settings.roles')
            ->set('name', 'Bad Permissions')
            ->set('selectedPermissions', ['999999'])
            ->call('save')
            ->assertHasErrors(['selectedPermissions.*']);
    }

    public function test_role_group_toggles_select_all_and_copy_from_role(): void
    {
        $admin = $this->makeAdmin();
        $totalPermissions = Permission::where('guard_name', 'web')->count();
        $bookingIds = $this->permissionIds(['view-booking', 'create-booking', 'update-booking', 'delete-booking']);

        Livewire::actingAs($admin)->test('pages::settings.roles')
            ->call('toggleAllPermissions')
            ->assertSet('selectedPermissions', fn (array $selected): bool => count($selected) === $totalPermissions)
            ->call('toggleAllPermissions')
            ->assertSet('selectedPermissions', [])
            ->call('toggleGroupPermissions', 'booking')
            ->assertSet('selectedPermissions', fn (array $selected): bool => count(array_diff($bookingIds, $selected)) === 0)
            ->call('toggleGroupPermissions', 'booking')
            ->assertSet('selectedPermissions', []);

        $agentRole = Role::findByName('Agent');
        $expectedAgentIds = $agentRole->permissions()->pluck('permissions.id')->map(fn ($id): string => (string) $id)->all();

        Livewire::actingAs($admin)->test('pages::settings.roles')
            ->call('createRole')
            ->set('copyFromRoleId', (string) $agentRole->id)
            ->set('name', 'Field Agent Copy')
            ->call('save')
            ->assertHasNoErrors();

        $copied = Role::where('name', 'Field Agent Copy')->firstOrFail();
        $this->assertEqualsCanonicalizing($expectedAgentIds, $copied->permissions()->pluck('permissions.id')->map(fn ($id): string => (string) $id)->all());
    }

    public function test_role_update_and_search_work(): void
    {
        $admin = $this->makeAdmin();
        $role = Role::create(['name' => 'Custom Editor', 'guard_name' => 'web']);
        $role->syncPermissions(['view-property']);

        Livewire::actingAs($admin)->test('pages::settings.roles')
            ->set('search', 'Custom Editor')
            ->assertSee('Custom Editor')
            ->call('editRole', $role->id)
            ->assertSet('name', 'Custom Editor')
            ->assertSet('selectedPermissions', fn (array $ids): bool => count($ids) === 1)
            ->set('name', 'Custom Editor Plus')
            ->set('selectedPermissions', $this->permissionIds(['view-property', 'view-compound']))
            ->call('save')
            ->assertHasNoErrors();

        $role->refresh();
        $this->assertSame('Custom Editor Plus', $role->name);
        $this->assertEqualsCanonicalizing(['view-property', 'view-compound'], $role->permissions->pluck('name')->all());
    }

    public function test_admin_role_is_protected_from_rename_core_permission_removal_and_deletion(): void
    {
        $admin = $this->makeAdmin();
        $adminRole = Role::findByName('Admin');

        Livewire::actingAs($admin)->test('pages::settings.roles')
            ->call('editRole', $adminRole->id)
            ->assertSet('isSystemAdminRole', true)
            ->set('name', 'Renamed Root')
            ->set('selectedPermissions', $this->permissionIds(['view-property']))
            ->call('save')
            ->assertHasNoErrors();

        $adminRole->refresh();
        $this->assertSame('Admin', $adminRole->name);
        foreach (['manage-settings', 'view-role', 'view-permission', 'view-dashboard'] as $core) {
            $this->assertTrue($adminRole->hasPermissionTo($core), "Admin must keep {$core}");
        }
        $this->assertFalse(Role::where('name', 'Renamed Root')->exists());

        $roleDeleter = $this->makeUser(['view-role', 'delete-role']);
        Livewire::actingAs($roleDeleter)->test('pages::settings.roles')
            ->call('confirmDelete', $adminRole->id)
            ->call('delete')
            ->assertOk()
            ->assertSee('The Admin role is protected and cannot be deleted.');

        $this->assertDatabaseHas('roles', ['id' => $adminRole->id, 'name' => 'Admin']);
    }

    public function test_role_with_users_cannot_be_deleted_but_unused_role_is_deleted(): void
    {
        $admin = $this->makeAdmin();
        $busy = Role::create(['name' => 'Busy Role', 'guard_name' => 'web']);
        $busy->givePermissionTo('view-property');
        $unused = Role::create(['name' => 'Unused Role', 'guard_name' => 'web']);
        $unused->givePermissionTo('view-compound');

        $member = $this->makeUser();
        $member->assignRole($busy);

        Livewire::actingAs($admin)->test('pages::settings.roles')
            ->call('confirmDelete', $busy->id)
            ->assertSet('deletingUsersCount', 1)
            ->call('delete')
            ->assertOk()
            ->assertSee('are still assigned to this role');

        $this->assertTrue(Role::whereKey($busy->id)->exists());

        Livewire::actingAs($admin)->test('pages::settings.roles')
            ->call('confirmDelete', $unused->id)
            ->assertSet('deletingUsersCount', 0)
            ->call('delete')
            ->assertOk()
            ->assertSee('Role deleted successfully.');

        $this->assertFalse(Role::whereKey($unused->id)->exists());
        $this->assertDatabaseMissing('role_has_permissions', ['role_id' => $unused->id]);
    }

    public function test_permission_create_normalizes_name_assigns_roles_and_validates(): void
    {
        $admin = $this->makeAdmin();
        $landlord = Role::findByName('Landlord');
        $agent = Role::findByName('Agent');

        Livewire::actingAs($admin)->test('pages::settings.permissions')
            ->call('createPermission')
            ->set('name', '  Export  Invoice  ')
            ->set('selectedRoles', [(string) $landlord->id])
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('name', '');

        $permission = Permission::where('name', 'export-invoice')->where('guard_name', 'web')->firstOrFail();
        $this->assertTrue($landlord->fresh()->hasPermissionTo('export-invoice'));
        $this->assertFalse($agent->fresh()->hasPermissionTo('export-invoice'));

        // Names that normalize to nothing or duplicates are rejected.
        Livewire::actingAs($admin)->test('pages::settings.permissions')
            ->set('name', '!!!')
            ->call('save')
            ->assertHasErrors(['name']);

        Livewire::actingAs($admin)->test('pages::settings.permissions')
            ->set('name', 'view_booking')
            ->call('save')
            ->assertHasErrors(['name']);

        Livewire::actingAs($admin)->test('pages::settings.permissions')
            ->set('name', 'valid-name')
            ->set('selectedRoles', ['999999'])
            ->call('save')
            ->assertHasErrors(['selectedRoles.*']);
    }

    public function test_renaming_permission_preserves_role_assignments(): void
    {
        $admin = $this->makeAdmin();
        $permission = Permission::where('name', 'export-report')->firstOrFail();
        $landlord = Role::findByName('Landlord');
        $landlord->givePermissionTo($permission);

        Livewire::actingAs($admin)->test('pages::settings.permissions')
            ->call('editPermission', $permission->id)
            ->assertSet('name', 'export-report')
            ->assertSet('selectedRoles', fn (array $ids): bool => count($ids) === 2
                && in_array((string) $landlord->id, $ids, true)
                && in_array((string) Role::findByName('Admin')->id, $ids, true))
            ->set('name', 'Export Financial Report')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertFalse(Permission::where('name', 'export-report')->exists());
        $renamed = Permission::where('name', 'export-financial-report')->firstOrFail();
        $this->assertEqualsCanonicalizing(
            ['Admin', 'Landlord'],
            $renamed->roles()->pluck('roles.name')->all()
        );
    }

    public function test_deleting_permission_detaches_roles_and_users(): void
    {
        $admin = $this->makeAdmin();
        $permission = Permission::create(['name' => 'temporary-thing', 'guard_name' => 'web']);
        $landlord = Role::findByName('Landlord');
        $landlord->givePermissionTo($permission);
        $user = $this->makeUser();
        $user->givePermissionTo($permission);

        $this->assertTrue($user->can('temporary-thing'));

        Livewire::actingAs($admin)->test('pages::settings.permissions')
            ->call('confirmDelete', $permission->id)
            ->assertSet('deletingRolesCount', 1)
            ->call('delete')
            ->assertOk()
            ->assertSee('Permission temporary-thing deleted.');

        $this->assertDatabaseMissing('permissions', ['id' => $permission->id]);
        $this->assertDatabaseMissing('role_has_permissions', ['permission_id' => $permission->id]);
        $this->assertDatabaseMissing('model_has_permissions', ['permission_id' => $permission->id]);
        $this->assertFalse($user->fresh()->can('temporary-thing'));
    }

    public function test_sync_default_permissions_is_non_destructive_and_restores_missing_permissions(): void
    {
        $admin = $this->makeAdmin();
        $landlord = Role::findByName('Landlord');

        // Remove one permission entirely, and unassign (but keep) another from Landlord.
        Permission::where('name', 'export-report')->firstOrFail()->delete();
        $landlord->revokePermissionTo('view-report');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $custom = Permission::create(['name' => 'custom-untouched', 'guard_name' => 'web']);
        $landlord->givePermissionTo($custom);

        Livewire::actingAs($admin)->test('pages::settings.permissions')
            ->call('syncDefaultPermissions')
            ->assertOk()
            ->assertSee('Added 1 missing default permission');

        $this->assertTrue(Permission::where('name', 'export-report')->exists());
        $this->assertFalse($landlord->fresh()->hasPermissionTo('view-report'), 'Sync must not auto-assign permissions to roles');
        $this->assertTrue($landlord->fresh()->hasPermissionTo('custom-untouched'));
    }

    public function test_roles_page_methods_enforce_specific_action_permissions_not_just_view(): void
    {
        $viewer = $this->makeUser(['view-role']);
        $role = Role::findByName('Landlord');

        Livewire::actingAs($viewer)->test('pages::settings.roles')
            ->assertOk()
            ->assertDontSee('wire:click="editRole(', false)
            ->assertDontSee('aria-label="Delete role', false);

        $actions = [
            ['createRole', []],
            ['editRole', [$role->id]],
            ['save', []],
            ['confirmDelete', [$role->id]],
            ['delete', []],
            ['toggleAllPermissions', []],
            ['toggleGroupPermissions', ['booking']],
        ];

        foreach ($actions as [$method, $params]) {
            Livewire::actingAs($viewer)->test('pages::settings.roles')
                ->call($method, ...$params)
                ->assertForbidden();
        }

        Livewire::actingAs($viewer)->test('pages::settings.roles')
            ->set('copyFromRoleId', (string) $role->id)
            ->assertForbidden();

        // Create-only user can create but cannot update or delete.
        $creator = $this->makeUser(['view-role', 'create-role']);
        Livewire::actingAs($creator)->test('pages::settings.roles')
            ->call('editRole', $role->id)
            ->assertForbidden();
        Livewire::actingAs($creator)->test('pages::settings.roles')
            ->set('editingId', $role->id)
            ->set('name', 'Nope')
            ->call('save')
            ->assertForbidden();
        Livewire::actingAs($creator)->test('pages::settings.roles')
            ->set('name', 'Creator Role')
            ->call('save')
            ->assertHasNoErrors();
        $this->assertDatabaseHas('roles', ['name' => 'Creator Role']);

        // Update-only user can update existing roles but cannot create or delete.
        $updater = $this->makeUser(['view-role', 'update-role']);
        Livewire::actingAs($updater)->test('pages::settings.roles')
            ->call('createRole')
            ->assertForbidden();
        Livewire::actingAs($updater)->test('pages::settings.roles')
            ->set('name', 'Should Not Create')
            ->call('save')
            ->assertForbidden();
        Livewire::actingAs($updater)->test('pages::settings.roles')
            ->call('editRole', $role->id)
            ->set('name', 'Landlord Renamed')
            ->call('save')
            ->assertHasNoErrors();
        $this->assertSame('Landlord Renamed', $role->fresh()->name);

        // Delete-only user can delete but cannot open edit/create modals.
        $deleter = $this->makeUser(['view-role', 'delete-role']);
        Livewire::actingAs($deleter)->test('pages::settings.roles')
            ->call('editRole', $role->id)
            ->assertForbidden();
        Livewire::actingAs($deleter)->test('pages::settings.roles')
            ->call('confirmDelete', $role->id)
            ->call('delete');
        // Landlord still exists only if assigned users; our Landlord has 0 users so it is deleted.
        $this->assertDatabaseMissing('roles', ['name' => 'Landlord Renamed']);
    }

    public function test_permissions_page_methods_enforce_specific_action_permissions_not_just_view(): void
    {
        $viewer = $this->makeUser(['view-permission']);
        $permission = Permission::where('name', 'view-report')->firstOrFail();

        Livewire::actingAs($viewer)->test('pages::settings.permissions')
            ->assertOk()
            ->assertDontSee('wire:click="editPermission(', false)
            ->assertDontSee('wire:click="createPermission"', false)
            ->assertDontSee('wire:click="syncDefaultPermissions"', false);

        $actions = [
            ['createPermission', []],
            ['editPermission', [$permission->id]],
            ['save', []],
            ['confirmDelete', [$permission->id]],
            ['delete', []],
            ['syncDefaultPermissions', []],
        ];

        foreach ($actions as [$method, $params]) {
            Livewire::actingAs($viewer)->test('pages::settings.permissions')
                ->call($method, ...$params)
                ->assertForbidden();
        }

        $creator = $this->makeUser(['view-permission', 'create-permission']);
        Livewire::actingAs($creator)->test('pages::settings.permissions')
            ->call('editPermission', $permission->id)
            ->assertForbidden();
        Livewire::actingAs($creator)->test('pages::settings.permissions')
            ->set('name', 'creator-made')
            ->call('save')
            ->assertHasNoErrors();
        $this->assertTrue(Permission::where('name', 'creator-made')->exists());
        Livewire::actingAs($creator)->test('pages::settings.permissions')
            ->call('syncDefaultPermissions')
            ->assertOk()
            ->assertSee('default permission');

        $updater = $this->makeUser(['view-permission', 'update-permission']);
        Livewire::actingAs($updater)->test('pages::settings.permissions')
            ->call('createPermission')
            ->assertForbidden();
        Livewire::actingAs($updater)->test('pages::settings.permissions')
            ->call('editPermission', $permission->id)
            ->set('name', 'view-summary-report')
            ->call('save')
            ->assertHasNoErrors();
        $this->assertTrue(Permission::where('name', 'view-summary-report')->exists());
    }

    public function test_revoking_role_permission_immediately_blocks_livewire_calls_and_hides_navigation(): void
    {
        $role = Role::create(['name' => 'Support Staff', 'guard_name' => 'web']);
        $role->givePermissionTo(['view-role', 'view-dashboard', 'view-property']);

        $staff = $this->makeUser();
        $staff->assignRole($role);

        // While role grants view-property and view-role, sidebar shows Properties and Livewire methods work.
        $this->actingAs($staff)->get(route('dashboard'))
            ->assertOk()
            ->assertSee(route('property.index'), false);

        Livewire::actingAs($staff)->test('pages::settings.roles')
            ->call('clearFilters')
            ->assertOk();

        // Simulate an admin editing the role via the Roles CRUD page.
        $admin = $this->makeAdmin();
        Livewire::actingAs($admin)->test('pages::settings.roles')
            ->call('editRole', $role->id)
            ->set('selectedPermissions', $this->permissionIds(['view-role']))
            ->call('save')
            ->assertHasNoErrors();

        // Fresh session: sidebar Properties link is gone, dashboard/property routes now 403.
        auth()->forgetGuards();
        $freshStaff = $staff->fresh();
        $this->actingAs($freshStaff)->get(route('profile.edit'))
            ->assertOk()
            ->assertDontSee(route('property.index'), false)
            ->assertDontSee(route('dashboard'), false);
        $this->get(route('dashboard'))->assertForbidden();
        $this->get(route('property.index'))->assertForbidden();

        // Staff still has view-role: mount Roles page successfully, then revoke view-role mid-session.
        $mounted = Livewire::actingAs($staff->fresh())->test('pages::settings.roles')->assertOk();

        $role->revokePermissionTo('view-role');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        auth()->forgetGuards();

        $mounted->call('clearFilters')->assertForbidden();
        $this->actingAs($staff->fresh())->get(route('settings.roles'))->assertForbidden();
        Livewire::actingAs($staff->fresh())->test('pages::settings.roles')
            ->assertForbidden();
    }

    public function test_deleting_permission_via_crud_immediately_revokes_access_for_role_holders(): void
    {
        $role = Role::create(['name' => 'Report Readers', 'guard_name' => 'web']);
        $role->givePermissionTo(['view-report', 'view-dashboard', 'view-permission', 'delete-permission']);
        $viewer = $this->makeUser();
        $viewer->assignRole($role);

        $this->assertTrue($viewer->fresh()->can('view-report'));

        $admin = $this->makeAdmin();
        $reportPermission = Permission::where('name', 'view-report')->firstOrFail();

        Livewire::actingAs($admin)->test('pages::settings.permissions')
            ->call('confirmDelete', $reportPermission->id)
            ->call('delete')
            ->assertHasNoErrors();

        $this->assertFalse($viewer->fresh()->can('view-report'));
    }

    public function test_cross_page_links_on_booking_show_respect_target_permissions(): void
    {
        $booking = Booking::factory()->create();

        $viewer = $this->makeUser(['view-booking']);
        $this->actingAs($viewer)->get(route('booking.show', $booking))
            ->assertOk()
            ->assertDontSee(route('booking.edit', $booking->id), false)
            ->assertDontSee('wire:click="confirmDelete"', false)
            ->assertDontSee(route('tenant.show', $booking->user_id), false)
            ->assertDontSee(route('property.show', $booking->property_id), false)
            ->assertDontSee(route('payment.create'), false)
            ->assertDontSee(route('payment.checkout'), false);

        $editor = $this->makeUser(['view-booking', 'update-booking', 'view-tenant', 'view-property']);
        $this->actingAs($editor)->get(route('booking.show', $booking))
            ->assertOk()
            ->assertSee(route('booking.edit', $booking->id), false)
            ->assertSee(route('tenant.show', $booking->user_id), false)
            ->assertSee(route('property.show', $booking->property_id), false)
            ->assertDontSee('wire:click="confirmDelete"', false);
    }

    public function test_cross_page_links_on_tenant_show_respect_target_permissions(): void
    {
        $tenant = $this->makeTenant();
        $bookings = Booking::factory()->count(12)->create(['user_id' => $tenant->id]);
        $emptyTenant = $this->makeTenant();

        $viewer = $this->makeUser(['view-tenant']);
        $this->actingAs($viewer)->get(route('tenant.show', $tenant->id))
            ->assertOk()
            ->assertDontSee(route('tenant.edit', $tenant->id), false)
            ->assertDontSee(route('booking.index'), false)
            ->assertDontSee(route('booking.show', $bookings->first()->id), false);
        $this->actingAs($viewer)->get(route('tenant.show', $emptyTenant->id))
            ->assertOk()
            ->assertDontSee(route('booking.create'), false);

        $full = $this->makeUser(['view-tenant', 'update-tenant', 'create-booking', 'view-booking']);
        $this->actingAs($full)->get(route('tenant.show', $tenant->id))
            ->assertOk()
            ->assertSee(route('tenant.edit', $tenant->id), false)
            ->assertSee(route('booking.index'), false)
            ->assertSee(route('booking.show', $bookings->first()->id), false);
        $this->actingAs($full)->get(route('tenant.show', $emptyTenant->id))
            ->assertOk()
            ->assertSee(route('booking.create'), false);
    }

    public function test_cross_page_links_on_property_agent_invoice_lease_and_payment_show(): void
    {
        $property = Property::factory()->create();
        $propertyViewer = $this->makeUser(['view-property']);
        $this->actingAs($propertyViewer)->get(route('property.show', $property))
            ->assertOk()
            ->assertDontSee(route('property.edit', $property), false);

        $propertyEditor = $this->makeUser(['view-property', 'update-property']);
        $this->actingAs($propertyEditor)->get(route('property.show', $property))
            ->assertOk()
            ->assertSee(route('property.edit', $property), false);

        $agent = $this->makeAgent();
        $agentViewer = $this->makeUser(['view-agent']);
        $this->actingAs($agentViewer)->get(route('agent.show', $agent))
            ->assertOk()
            ->assertDontSee(route('agent.edit', $agent), false);

        $agentEditor = $this->makeUser(['view-agent', 'update-agent']);
        $this->actingAs($agentEditor)->get(route('agent.show', $agent))
            ->assertOk()
            ->assertSee(route('agent.edit', $agent), false);

        $invoice = Invoice::factory()->create();
        $invoiceViewer = $this->makeUser(['view-invoice']);
        $this->actingAs($invoiceViewer)->get(route('invoice.show', $invoice))
            ->assertOk()
            ->assertDontSee(route('invoice.edit', $invoice), false)
            ->assertDontSee(route('booking.show', $invoice->booking_id), false)
            ->assertDontSee(route('booking.index'), false);

        $invoiceFull = $this->makeUser(['view-invoice', 'update-invoice', 'view-booking']);
        $this->actingAs($invoiceFull)->get(route('invoice.show', $invoice))
            ->assertOk()
            ->assertSee(route('invoice.edit', $invoice), false)
            ->assertSee(route('booking.show', $invoice->booking_id), false);

        $lease = Lease::factory()->create();
        $leaseViewer = $this->makeUser(['view-lease']);
        $this->actingAs($leaseViewer)->get(route('lease.show', $lease))
            ->assertOk()
            ->assertDontSee(route('lease.edit', $lease), false)
            ->assertDontSee(route('booking.show', $lease->booking_id), false)
            ->assertDontSee(route('booking.index'), false);

        $leaseFull = $this->makeUser(['view-lease', 'update-lease', 'view-booking']);
        $this->actingAs($leaseFull)->get(route('lease.show', $lease))
            ->assertOk()
            ->assertSee(route('lease.edit', $lease), false)
            ->assertSee(route('booking.show', $lease->booking_id), false);

        $payment = Payment::factory()->create(['booking_id' => $invoice->booking_id]);
        $paymentViewer = $this->makeUser(['view-payment']);
        $this->actingAs($paymentViewer)->get(route('payment.show', $payment))
            ->assertOk()
            ->assertDontSee(route('payment.edit', $payment), false)
            ->assertDontSee(route('booking.show', $payment->booking_id), false);

        $paymentEditor = $this->makeUser(['view-payment', 'update-payment']);
        $this->actingAs($paymentEditor)->get(route('payment.show', $payment))
            ->assertOk()
            ->assertSee(route('payment.edit', $payment), false);
    }

    public function test_method_level_guards_block_calls_without_action_permissions(): void
    {
        $booking = Booking::factory()->create();
        $payment = Payment::factory()->create(['booking_id' => $booking->id]);
        $property = Property::factory()->create();
        $image = PropertyImage::create([
            'property_id' => $property->id,
            'image_path' => 'properties/test.jpg',
            'is_primary' => true,
        ]);

        // Users with view-only or wrong permissions are rejected on Livewire mount/calls.
        Livewire::actingAs($this->makeUser(['view-payment']))->test('pages::payment.edit', ['payment' => $payment])
            ->assertForbidden();
        Livewire::actingAs($this->makeUser(['view-property']))->test('pages::property.edit', ['property' => $property])
            ->assertForbidden();
        Livewire::actingAs($this->makeUser(['view-agent']))->test('pages::agent.edit', ['agent' => $this->makeAgent()])
            ->assertForbidden();
        Livewire::actingAs($this->makeUser(['view-tenant']))->test('pages::tenant.create')
            ->assertForbidden();
        Livewire::actingAs($this->makeUser(['view-tenant']))->test('pages::tenant.edit', ['tenant' => $this->makeTenant()->id])
            ->assertForbidden();
        Livewire::actingAs($this->makeUser(['view-booking']))->test('pages::payment.checkout')
            ->assertForbidden();

        // Mid-session permission revocation blocks subsequent Livewire action calls on already-mounted components.
        $updater = $this->makeUser(['update-property']);
        $removeExisting = Livewire::actingAs($updater)->test('pages::property.edit', ['property' => $property])->assertOk();
        $removeTemp = Livewire::actingAs($updater)->test('pages::property.edit', ['property' => $property])->assertOk();
        $setPrimary = Livewire::actingAs($updater)->test('pages::property.edit', ['property' => $property])->assertOk();

        $updater->revokePermissionTo('update-property');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $removeExisting->call('removeExistingImage', $image->id)->assertForbidden();
        $removeTemp->call('removeImage', 0)->assertForbidden();
        $setPrimary->call('setPrimaryImage', 0)->assertForbidden();

        $this->assertDatabaseHas('property_images', ['id' => $image->id]);

        $paymentEditor = $this->makeUser(['update-payment']);
        $paymentTest = Livewire::actingAs($paymentEditor)->test('pages::payment.edit', ['payment' => $payment])->assertOk();
        $paymentEditor->revokePermissionTo('update-payment');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $paymentTest->call('save')->assertForbidden();
    }

    public function test_invoice_and_lease_crud_pages_enforce_permissions_and_redirect_safely(): void
    {
        $booking = Booking::factory()->create();

        // Create invoice: without permission 403; with create-invoice only redirects to profile.edit.
        Livewire::actingAs($this->makeUser())->test('pages::invoice.create')->assertForbidden();
        Livewire::actingAs($this->makeUser(['create-invoice']))->test('pages::invoice.create')
            ->set('booking_id', $booking->id)
            ->set('amount', 1500.50)
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('profile.edit'));

        Livewire::actingAs($this->makeUser(['create-invoice', 'view-invoice']))->test('pages::invoice.create')
            ->set('booking_id', $booking->id)
            ->set('amount', 2000)
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('invoice.index'));

        $invoice = Invoice::where('booking_id', $booking->id)->latest('id')->firstOrFail();

        // Edit invoice: update-invoice without view-invoice falls back to profile.edit; with view-invoice goes to invoice.show.
        Livewire::actingAs($this->makeUser(['view-invoice']))->test('pages::invoice.edit', ['invoice' => $invoice])
            ->assertForbidden();
        Livewire::actingAs($this->makeUser(['update-invoice']))->test('pages::invoice.edit', ['invoice' => $invoice])
            ->set('amount', 1750)
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('profile.edit'));

        Livewire::actingAs($this->makeUser(['update-invoice', 'view-invoice']))->test('pages::invoice.edit', ['invoice' => $invoice])
            ->set('amount', 1800)
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('invoice.show', $invoice));

        $this->assertSame('1800.00', $invoice->fresh()->amount);

        // Create lease.
        Livewire::actingAs($this->makeUser(['view-lease']))->test('pages::lease.create')->assertForbidden();
        Livewire::actingAs($this->makeUser(['create-lease']))->test('pages::lease.create')
            ->set('booking_id', $booking->id)
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('profile.edit'));

        Livewire::actingAs($this->makeUser(['create-lease', 'view-lease']))->test('pages::lease.create')
            ->set('booking_id', $booking->id)
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('lease.index'));

        $lease = Lease::where('booking_id', $booking->id)->latest('id')->firstOrFail();

        Livewire::actingAs($this->makeUser(['view-lease']))->test('pages::lease.edit', ['lease' => $lease])
            ->assertForbidden();
        Livewire::actingAs($this->makeUser(['update-lease']))->test('pages::lease.edit', ['lease' => $lease])
            ->set('terms_and_conditions', 'Updated terms')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('profile.edit'));

        Livewire::actingAs($this->makeUser(['update-lease', 'view-lease']))->test('pages::lease.edit', ['lease' => $lease])
            ->set('terms_and_conditions', 'Final terms')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('lease.show', $lease));

        $this->assertSame('Final terms', $lease->fresh()->terms_and_conditions);
    }

    public function test_agent_create_and_edit_redirect_safely_without_view_agent_permission(): void
    {
        $agent = $this->makeAgent();

        Livewire::actingAs($this->makeUser(['create-agent']))->test('pages::agent.create')
            ->set('name', 'Fallback Agent')
            ->set('email', 'fallback-agent@example.com')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('profile.edit'));

        $this->assertTrue(User::where('email', 'fallback-agent@example.com')->role('Agent')->exists());

        Livewire::actingAs($this->makeUser(['update-agent']))->test('pages::agent.edit', ['agent' => $agent])
            ->set('name', 'Updated Agent Name')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('profile.edit'));

        Livewire::actingAs($this->makeUser(['update-agent', 'view-agent']))->test('pages::agent.edit', ['agent' => $agent])
            ->set('name', 'Named Agent Two')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('agent.show', $agent));
    }

    public function test_dashboard_and_gateway_pages_enforce_permissions_on_mount_and_methods(): void
    {
        $payment = Payment::factory()->create(['status' => Payment::STATUS_PENDING]);

        Livewire::actingAs($this->makeUser())->test('pages::dashboard.index')->assertForbidden();
        Livewire::actingAs($this->makeUser())->test('pages::payment.gateway', ['payment' => $payment])->assertForbidden();

        // Polling gateway status requires view-payment even if called after revocation.
        $watcher = $this->makeUser(['view-payment']);
        $pollTest = Livewire::actingAs($watcher)->test('pages::payment.gateway', ['payment' => $payment])->assertOk();
        $checkTest = Livewire::actingAs($watcher)->test('pages::payment.gateway', ['payment' => $payment])->assertOk();

        $watcher->revokePermissionTo('view-payment');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $pollTest->call('pollStatus')->assertForbidden();
        $checkTest->call('checkStatus')->assertForbidden();
    }

    public function test_tenant_booking_and_hook_guards_apply_mid_session_and_on_partial_roles(): void
    {
        $tenant = $this->makeTenant();
        $booking = Booking::factory()->create(['user_id' => $tenant->id]);

        $tenantCreator = $this->makeUser(['create-tenant']);
        $tenantCreateTest = Livewire::actingAs($tenantCreator)->test('pages::tenant.create')->assertOk();
        $tenantCreator->revokePermissionTo('create-tenant');
        $tenantCreateTest->call('createTenant')->assertForbidden();

        $tenantUpdater = $this->makeUser(['update-tenant']);
        $tenantEditTest = Livewire::actingAs($tenantUpdater)->test('pages::tenant.edit', ['tenant' => $tenant->id])->assertOk();
        $tenantUpdater->revokePermissionTo('update-tenant');
        $tenantEditTest->call('updateTenant')->assertForbidden();

        $bookingViewer = $this->makeUser(['view-booking']);
        $bookingShowTest = Livewire::actingAs($bookingViewer)->test('pages::booking.show', ['booking' => $booking->id])->assertOk();
        $bookingViewer->revokePermissionTo('view-booking');
        $bookingShowTest->call('refreshState')->assertForbidden();

        // A non-admin role with only view-role + create-role can copy from another role, without update/delete rights.
        $partialCreator = $this->makeUser(['view-role', 'create-role']);
        $landlord = Role::findByName('Landlord');
        $expectedIds = $landlord->permissions()->pluck('permissions.id')->map(fn ($id): string => (string) $id)->all();

        Livewire::actingAs($partialCreator)->test('pages::settings.roles')
            ->call('createRole')
            ->set('copyFromRoleId', (string) $landlord->id)
            ->set('name', 'Partial Copy')
            ->call('save')
            ->assertHasNoErrors();

        $copied = Role::where('name', 'Partial Copy')->firstOrFail();
        $this->assertEqualsCanonicalizing(
            $expectedIds,
            $copied->permissions()->pluck('permissions.id')->map(fn ($id): string => (string) $id)->all()
        );
        $this->assertSame($booking->id, $booking->fresh()->id);
    }

    public function test_permission_grouping_helper_maps_and_sorts_groups(): void
    {
        $this->assertSame('settings', GroupsPermissions::permissionGroupKey('manage-settings'));
        $this->assertSame('dashboard', GroupsPermissions::permissionGroupKey('view-dashboard'));
        $this->assertSame('role', GroupsPermissions::permissionGroupKey('create-role'));
        $this->assertSame('permission', GroupsPermissions::permissionGroupKey('view-permission'));
        $this->assertSame('maintenance-request', GroupsPermissions::permissionGroupKey('view-maintenance-request'));
        $this->assertSame('report', GroupsPermissions::permissionGroupKey('export-report'));
        $this->assertSame('other', GroupsPermissions::permissionGroupKey('customstandalone'));

        $this->assertSame('Create', GroupsPermissions::permissionActionLabel('create-booking', 'booking'));
        $this->assertSame('Manage Settings', GroupsPermissions::permissionActionLabel('manage-settings', 'settings'));

        $permissions = Permission::whereIn('name', ['view-role', 'view-dashboard', 'manage-settings', 'view-booking'])->get();
        $groups = GroupsPermissions::groupPermissions($permissions);
        $this->assertSame(['dashboard', 'settings', 'booking', 'role'], array_keys($groups));
        $this->assertSame('Dashboard', $groups['dashboard']['label']);
        $this->assertCount(1, $groups['role']['permissions']);
    }

    public function test_profile_verification_resend_redirects_safely_without_dashboard_permission(): void
    {
        $user = $this->makeUser();
        $this->assertTrue($user->hasVerifiedEmail());
        $this->assertFalse($user->can('view-dashboard'));

        Livewire::actingAs($user)->test('pages::settings.profile')
            ->call('resendVerificationNotification')
            ->assertRedirect('/settings/profile');
    }
}
