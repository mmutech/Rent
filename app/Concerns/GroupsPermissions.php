<?php

namespace App\Concerns;

use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;

class GroupsPermissions
{
    /**
     * @var array<string, string>
     */
    private static array $permissionGroupLabels = [
        'dashboard' => 'Dashboard',
        'settings' => 'Settings',
        'report' => 'Reports',
        'booking' => 'Bookings',
        'compound' => 'Compounds',
        'property' => 'Properties',
        'property-category' => 'Property Categories',
        'tenant' => 'Tenants',
        'agent' => 'Agents',
        'maintenance-request' => 'Maintenance Requests',
        'renewal' => 'Renewals',
        'payment' => 'Payments',
        'lease' => 'Leases',
        'invoice' => 'Invoices',
        'next-of-kin' => 'Next of Kin',
        'user' => 'Users',
        'role' => 'Roles',
        'permission' => 'Permissions',
        'other' => 'Other Permissions',
    ];

    public static function permissionGroupKey(string $permissionName): string
    {
        if (! str_contains($permissionName, '-')) {
            return 'other';
        }

        $action = Str::before($permissionName, '-');
        $resource = Str::after($permissionName, '-');

        if (in_array($action, ['create', 'view', 'update', 'delete', 'print'], true)) {
            if ($resource === 'dashboard') {
                return 'dashboard';
            }

            return $resource !== '' ? $resource : 'other';
        }

        return match (true) {
            $permissionName === 'manage-settings' => 'settings',
            $action === 'export' && $resource === 'report' => 'report',
            in_array($action, ['manage', 'access'], true) && $resource !== '' => $resource,
            default => 'other',
        };
    }

    public static function permissionGroupLabel(string $groupKey): string
    {
        if (isset(self::$permissionGroupLabels[$groupKey])) {
            return self::$permissionGroupLabels[$groupKey];
        }

        return Str::headline(str_replace('-', ' ', $groupKey));
    }

    public static function permissionActionLabel(string $permissionName, string $groupKey): string
    {
        if (str_contains($permissionName, '-')) {
            $action = Str::before($permissionName, '-');
            $resource = Str::after($permissionName, '-');

            if (in_array($action, ['create', 'view', 'update', 'delete', 'print'], true) && $groupKey === ($resource === 'dashboard' ? 'dashboard' : $resource)) {
                return ucfirst($action);
            }
        }

        return Str::headline($permissionName);
    }

    /**
     * @param  Collection<int, Permission>  $permissions
     * @return array<string, array{key: string, label: string, permissions: Collection<int, Permission>}>
     */
    public static function groupPermissions(Collection $permissions): array
    {
        return $permissions
            ->groupBy(fn (Permission $permission): string => self::permissionGroupKey($permission->name))
            ->map(fn (Collection $group, string $key): array => [
                'key' => $key,
                'label' => self::permissionGroupLabel($key),
                'permissions' => $group->values(),
            ])
            ->sortKeysUsing(fn (string $a, string $b): int => (self::permissionGroupSortOrder($a) <=> self::permissionGroupSortOrder($b)) ?: strcmp(self::permissionGroupLabel($a), self::permissionGroupLabel($b)))
            ->all();
    }

    private static function permissionGroupSortOrder(string $groupKey): int
    {
        return match ($groupKey) {
            'dashboard' => 0,
            'settings' => 1,
            'other' => 999,
            default => 10,
        };
    }
}
