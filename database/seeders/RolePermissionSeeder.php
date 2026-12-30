<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolePermissionSeeder extends Seeder
{
    /**
     * @return array<int, string>
     */
    public static function defaultPermissions(): array
    {
        return [
            'create-booking',
            'view-booking',
            'update-booking',
            'delete-booking',

            'create-compound',
            'view-compound',
            'update-compound',
            'delete-compound',

            'create-property',
            'view-property',
            'update-property',
            'delete-property',

            'create-property-category',
            'view-property-category',
            'update-property-category',
            'delete-property-category',

            'create-tenant',
            'view-tenant',
            'update-tenant',
            'delete-tenant',

            'create-agent',
            'view-agent',
            'update-agent',
            'delete-agent',

            'create-maintenance-request',
            'view-maintenance-request',
            'update-maintenance-request',
            'delete-maintenance-request',

            'create-renewal',
            'view-renewal',
            'update-renewal',
            'delete-renewal',

            'create-payment',
            'view-payment',
            'update-payment',
            'delete-payment',

            'create-lease',
            'view-lease',
            'update-lease',
            'delete-lease',
            'print-lease',

            'create-invoice',
            'view-invoice',
            'update-invoice',
            'delete-invoice',

            'create-next-of-kin',
            'view-next-of-kin',
            'update-next-of-kin',
            'delete-next-of-kin',

            'create-user',
            'view-user',
            'update-user',
            'delete-user',

            'create-role',
            'view-role',
            'update-role',
            'delete-role',

            'create-permission',
            'view-permission',
            'update-permission',
            'delete-permission',

            'view-report',
            'export-report',

            'view-dashboard',
            'manage-settings',
        ];
    }

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $permissions = self::defaultPermissions();

        foreach ($permissions as $permission) {
            Permission::query()->firstOrCreate([
                'name' => $permission,
                'guard_name' => 'web',
            ]);
        }

        $roles = [
            'Admin' => $permissions,

            'Landlord' => [
                'view-dashboard',
                'create-compound',
                'view-compound',
                'update-compound',
                'delete-compound',
                'create-property',
                'view-property',
                'update-property',
                'delete-property',
                'create-property-category',
                'view-property-category',
                'create-booking',
                'view-booking',
                'update-booking',
                'delete-booking',
                'create-maintenance-request',
                'view-maintenance-request',
                'update-maintenance-request',
                'delete-maintenance-request',
                'create-renewal',
                'view-renewal',
                'update-renewal',
                'delete-renewal',
                'create-payment',
                'view-payment',
                'create-lease',
                'view-lease',
                'update-lease',
                'delete-lease',
                'print-lease',
                'create-invoice',
                'view-invoice',
                'create-tenant',
                'view-tenant',
                'update-tenant',
                'create-agent',
                'view-agent',
                'update-agent',
                'view-report',
            ],

            'Tenant' => [
                'view-dashboard',
                'view-property',
                'create-booking',
                'view-booking',
                'create-maintenance-request',
                'view-maintenance-request',
                'update-maintenance-request',
                'view-renewal',
                'create-payment',
                'view-payment',
                'view-lease',
                'view-invoice',
                'view-next-of-kin',
                'update-next-of-kin',
            ],

            'Agent' => [
                'view-dashboard',
                'view-property',
                'create-booking',
                'view-booking',
                'update-booking',
                'create-maintenance-request',
                'view-maintenance-request',
                'update-maintenance-request',
                'view-renewal',
                'view-payment',
                'view-lease',
                'view-invoice',
                'create-tenant',
                'view-tenant',
                'update-tenant',
                'view-report',
            ],
        ];

        foreach ($roles as $roleName => $rolePermissions) {
            $role = Role::query()->firstOrCreate([
                'name' => $roleName,
                'guard_name' => 'web',
            ]);

            $permissionsToSync = Permission::query()
                ->whereIn('name', $rolePermissions)
                ->where('guard_name', 'web')
                ->get();

            $role->syncPermissions($permissionsToSync);
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }
}
