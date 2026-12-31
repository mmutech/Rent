<?php

use App\Concerns\GroupsPermissions;
use Flux\Flux;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

new #[Title('Roles')] class extends Component
{
    /** @var array<int, string> */
    private const SYSTEM_ROLES = ['Admin', 'Landlord', 'Tenant', 'Agent'];

    /** @var array<int, string> */
    private const ADMIN_CORE_PERMISSIONS = ['manage-settings', 'view-role', 'view-permission', 'view-dashboard'];

    public string $search = '';

    public ?int $editingId = null;

    public string $name = '';

    public bool $isSystemAdminRole = false;

    /** @var array<int, string> */
    public array $selectedPermissions = [];

    public ?string $copyFromRoleId = null;

    public ?int $deletingId = null;

    public ?string $deletingName = null;

    public int $deletingUsersCount = 0;

    public function boot(): void
    {
        abort_unless(auth()->user()?->can('view-role'), 403);
    }

    /** @return \Illuminate\Database\Eloquent\Collection<int, Role> */
    public function getRolesProperty(): \Illuminate\Database\Eloquent\Collection
    {
        return Role::query()
            ->where('guard_name', 'web')
            ->with('permissions:id,name')
            ->withCount(['permissions', 'users'])
            ->when($this->search !== '', fn (\Illuminate\Database\Eloquent\Builder $query) => $query->where('name', 'like', '%'.$this->search.'%'))
            ->orderByRaw("CASE WHEN name = 'Admin' THEN 0 ELSE 1 END")
            ->orderBy('name')
            ->get();
    }

    /** @return \Illuminate\Database\Eloquent\Collection<int, Permission> */
    public function getAllPermissionsProperty(): \Illuminate\Database\Eloquent\Collection
    {
        return Permission::query()
            ->where('guard_name', 'web')
            ->orderBy('name')
            ->get();
    }

    /** @return array<string, array{key: string, label: string, permissions: \Illuminate\Support\Collection<int, Permission>}> */
    public function getPermissionGroupsProperty(): array
    {
        return GroupsPermissions::groupPermissions($this->allPermissions);
    }

    public function isPermissionSelected(int $id): bool
    {
        return in_array((string) $id, array_map('strval', $this->selectedPermissions), true);
    }

    public function isSystemRole(string $roleName): bool
    {
        return in_array($roleName, self::SYSTEM_ROLES, true);
    }

    public function clearFilters(): void
    {
        abort_unless(auth()->user()->can('view-role'), 403);

        $this->reset('search');
    }

    public function createRole(): void
    {
        abort_unless(auth()->user()->can('create-role'), 403);

        $this->resetForm();
        Flux::modal('role-form')->show();
    }

    public function editRole(int $id): void
    {
        abort_unless(auth()->user()->can('update-role'), 403);

        $role = Role::query()->where('guard_name', 'web')->with('permissions:id')->findOrFail($id);

        $this->editingId = $role->id;
        $this->name = $role->name;
        $this->isSystemAdminRole = $role->name === 'Admin';
        $this->selectedPermissions = $role->permissions->pluck('id')->map(fn ($id): string => (string) $id)->all();
        $this->copyFromRoleId = null;

        $this->resetValidation();
        Flux::modal('role-form')->show();
    }

    public function updatedCopyFromRoleId(?string $value): void
    {
        abort_unless(auth()->user()->can('create-role'), 403);

        if ($this->editingId || ! $value) {
            return;
        }

        $role = Role::query()->where('guard_name', 'web')->whereKey((int) $value)->first();
        if ($role) {
            $this->selectedPermissions = $role->permissions()->pluck('permissions.id')->map(fn ($id): string => (string) $id)->all();
        }
    }

    public function toggleGroupPermissions(string $group): void
    {
        abort_unless(auth()->user()->can('create-role') || auth()->user()->can('update-role'), 403);

        $groups = $this->permissionGroups;
        if (! isset($groups[$group])) {
            return;
        }

        $ids = $groups[$group]['permissions']->pluck('id')->map(fn ($id): string => (string) $id)->all();
        $selected = array_map('strval', $this->selectedPermissions);

        if (array_diff($ids, $selected) === []) {
            $this->selectedPermissions = array_values(array_diff($selected, $ids));
        } else {
            $this->selectedPermissions = array_values(array_unique(array_merge($selected, $ids)));
        }
    }

    public function toggleAllPermissions(): void
    {
        abort_unless(auth()->user()->can('create-role') || auth()->user()->can('update-role'), 403);

        if (count($this->selectedPermissions) >= $this->allPermissions->count()) {
            $this->selectedPermissions = [];
        } else {
            $this->selectedPermissions = $this->allPermissions->pluck('id')->map(fn ($id): string => (string) $id)->all();
        }
    }

    protected function rules(): array
    {
        return [
            'name' => [
                'required',
                'string',
                'max:100',
                'regex:/^[A-Za-z0-9][A-Za-z0-9 _-]*$/',
                Rule::unique('roles', 'name')->where(fn ($query) => $query->where('guard_name', 'web'))->ignore($this->editingId),
            ],
            'selectedPermissions' => ['array'],
            'selectedPermissions.*' => ['integer', Rule::exists('permissions', 'id')],
            'copyFromRoleId' => ['nullable', 'integer', Rule::exists('roles', 'id')],
        ];
    }

    public function save(): void
    {
        abort_unless(auth()->user()->can($this->editingId ? 'update-role' : 'create-role'), 403);

        $this->name = trim($this->name);
        $validated = $this->validate();

        $existing = $this->editingId ? Role::query()->where('guard_name', 'web')->findOrFail($this->editingId) : null;
        $isAdminRole = $existing?->name === 'Admin';

        $name = $isAdminRole ? 'Admin' : $validated['name'];
        $permissionIds = array_map('intval', $validated['selectedPermissions'] ?? []);

        if ($isAdminRole) {
            $coreIds = Permission::query()
                ->where('guard_name', 'web')
                ->whereIn('name', self::ADMIN_CORE_PERMISSIONS)
                ->pluck('id')
                ->all();

            $permissionIds = array_values(array_unique(array_merge($permissionIds, array_map('intval', $coreIds))));
        }

        DB::transaction(function () use ($existing, $name, $permissionIds): void {
            $role = $existing ?? new Role(['guard_name' => 'web']);
            $role->name = $name;
            $role->save();

            $role->syncPermissions($permissionIds);
        });

        $this->forgetPermissionCaches();
        Flux::modal('role-form')->close();

        session()->flash('success', "Role {$name} ".($existing ? 'updated' : 'created').' successfully.');
        $this->resetForm();
    }

    public function confirmDelete(int $id): void
    {
        abort_unless(auth()->user()->can('delete-role'), 403);

        $role = Role::query()->where('guard_name', 'web')->withCount('users')->findOrFail($id);

        $this->deletingId = $role->id;
        $this->deletingName = $role->name;
        $this->deletingUsersCount = (int) $role->users_count;

        Flux::modal('delete-role')->show();
    }

    public function delete(): void
    {
        abort_unless(auth()->user()->can('delete-role'), 403);

        if (! $this->deletingId) {
            return;
        }

        $role = Role::query()->where('guard_name', 'web')->withCount('users')->find($this->deletingId);

        if ($role && $role->name === 'Admin') {
            Flux::modal('delete-role')->close();
            $this->reset('deletingId', 'deletingName', 'deletingUsersCount');
            session()->flash('error', 'The Admin role is protected and cannot be deleted.');

            return;
        }

        if ($role && (int) $role->users_count > 0) {
            Flux::modal('delete-role')->close();
            $this->reset('deletingId', 'deletingName', 'deletingUsersCount');
            session()->flash('error', "Cannot delete {$role->name}: {$role->users_count} user(s) are still assigned to this role. Reassign them first.");

            return;
        }

        if ($role) {
            DB::transaction(function () use ($role): void {
                $role->syncPermissions([]);
                $role->delete();
            });
        }

        $this->forgetPermissionCaches();
        Flux::modal('delete-role')->close();
        $this->reset('deletingId', 'deletingName', 'deletingUsersCount');

        session()->flash('success', 'Role deleted successfully.');
    }

    private function forgetPermissionCaches(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        auth()->user()?->unsetRelation('roles');
        auth()->user()?->unsetRelation('permissions');
    }

    private function resetForm(): void
    {
        $this->reset(['editingId', 'name', 'selectedPermissions', 'copyFromRoleId', 'isSystemAdminRole']);
        $this->resetValidation();
    }
};
?>

<x-pages::settings.layout :wide="true">
    <div class="flex w-full min-w-0 flex-col gap-4">
        <div class="flex flex-col gap-3 rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <flux:heading size="xl">Roles</flux:heading>
                <flux:text class="mt-1">Create roles and control exactly which menus, pages, and actions they can access.</flux:text>
            </div>
            <div class="flex flex-wrap gap-2">
                @can('view-permission')
                    <flux:button variant="outline" icon="key" :href="route('settings.permissions')" wire:navigate class="shrink-0">Permissions</flux:button>
                @endcan
                @can('create-role')
                    <flux:button variant="primary" icon="plus" wire:click="createRole" class="shrink-0">Add Role</flux:button>
                @endcan
            </div>
        </div>

        <x-flash-message />

        <div class="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
            <x-stat-card label="Total Roles" :value="Role::where('guard_name', 'web')->count()" color="blue">
                <flux:icon.shield-check class="size-5" />
            </x-stat-card>
            <x-stat-card label="System Roles" :value="Role::where('guard_name', 'web')->whereIn('name', ['Admin', 'Landlord', 'Tenant', 'Agent'])->count()" color="purple">
                <flux:icon.lock-closed class="size-5" />
            </x-stat-card>
            <x-stat-card label="Custom Roles" :value="Role::where('guard_name', 'web')->whereNotIn('name', ['Admin', 'Landlord', 'Tenant', 'Agent'])->count()" color="green">
                <flux:icon.user-group class="size-5" />
            </x-stat-card>
            <x-stat-card label="Available Permissions" :value="Permission::where('guard_name', 'web')->count()" color="amber">
                <flux:icon.key class="size-5" />
            </x-stat-card>
        </div>

        <div class="overflow-hidden rounded-xl border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
            <div class="flex flex-col gap-3 p-4 sm:flex-row sm:items-end">
                <div class="min-w-0 flex-1">
                    <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" placeholder="Search roles..." aria-label="Search" class="w-full" />
                </div>
                <div class="w-full sm:w-auto">
                    <flux:button variant="danger" icon="x-mark" wire:click="clearFilters" size="sm">Clear Filters</flux:button>
                </div>
            </div>

            <div class="overflow-x-auto border-t border-slate-200 dark:border-slate-800">
                <table class="w-full min-w-[760px] divide-y divide-slate-200 dark:divide-slate-800 [&_td]:px-4 [&_td]:py-3 [&_td]:text-sm [&_td]:text-slate-700 [&_td]:dark:text-slate-300 [&_th]:px-4 [&_th]:py-3 [&_th]:text-left [&_th]:text-xs [&_th]:font-medium [&_th]:uppercase [&_th]:tracking-wider [&_th]:text-slate-500 [&_th]:dark:text-slate-400">
                    <thead class="bg-slate-50 dark:bg-slate-800/60">
                        <tr>
                            <th scope="col">Role</th>
                            <th scope="col">Permissions</th>
                            <th scope="col" class="text-center">Users</th>
                            <th scope="col" class="text-center">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200 bg-white dark:divide-slate-800 dark:bg-slate-900/40">
                        @forelse ($this->roles as $role)
                            <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/50" wire:key="role-{{ $role->id }}">
                                <td>
                                    <div class="flex flex-wrap items-center gap-2 font-medium text-slate-900 dark:text-white">
                                        <span>{{ $role->name }}</span>
                                        @if($role->name === 'Admin')
                                            <flux:badge size="sm" color="red">Protected</flux:badge>
                                        @elseif($this->isSystemRole($role->name))
                                            <flux:badge size="sm" color="blue">System</flux:badge>
                                        @endif
                                    </div>
                                    <div class="text-xs text-slate-500">{{ $role->permissions_count }} permission(s) assigned</div>
                                </td>
                                <td class="max-w-md">
                                    <div class="flex flex-wrap gap-1">
                                        @forelse ($role->permissions->take(4) as $permission)
                                            <flux:badge size="sm" color="zinc">{{ $permission->name }}</flux:badge>
                                        @empty
                                            <span class="text-xs text-slate-500">No permissions assigned</span>
                                        @endforelse
                                        @if($role->permissions->count() > 4)
                                            <flux:badge size="sm" color="blue" title="{{ $role->permissions->pluck('name')->implode(', ') }}">
                                                +{{ $role->permissions->count() - 4 }} more
                                            </flux:badge>
                                        @endif
                                    </div>
                                </td>
                                <td class="whitespace-nowrap text-center">{{ $role->users_count }}</td>
                                <td class="whitespace-nowrap text-center">
                                    <div class="flex flex-wrap justify-end gap-1">
                                        @can('update-role')
                                            <flux:button size="xs" variant="ghost" icon="pencil-square" wire:click="editRole({{ $role->id }})">Edit</flux:button>
                                        @endcan
                                        @can('delete-role')
                                            @if($role->name !== 'Admin')
                                                <flux:button size="xs" variant="ghost" icon="trash" wire:click="confirmDelete({{ $role->id }})" aria-label="Delete role {{ $role->name }}" />
                                            @endif
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="py-12 text-center">
                                    <p class="text-sm text-slate-500 dark:text-slate-400">No roles found.</p>
                                    @can('create-role')
                                        <div class="mt-3">
                                            <flux:button variant="primary" size="sm" wire:click="createRole">Add First Role</flux:button>
                                        </div>
                                    @endcan
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <flux:modal name="role-form" class="md:max-w-4xl">
            <form wire:submit.prevent="save" class="space-y-5">
                <div>
                    <flux:heading size="lg">{{ $editingId ? 'Edit Role' : 'Create Role' }}</flux:heading>
                    <flux:text class="mt-1">Select which permissions users with this role should have. Sidebar menus and page actions update automatically.</flux:text>
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <flux:input
                        wire:model="name"
                        label="Role Name"
                        placeholder="e.g. Property Manager"
                        required
                        :disabled="$isSystemAdminRole"
                    />
                    @if(! $editingId)
                        <flux:select wire:model.live="copyFromRoleId" label="Copy permissions from (optional)">
                            <option value="">Start with no permissions</option>
                            @foreach($this->roles as $existingRole)
                                <option value="{{ $existingRole->id }}">{{ $existingRole->name }} ({{ $existingRole->permissions_count }} permissions)</option>
                            @endforeach
                        </flux:select>
                    @endif
                </div>

                @if($isSystemAdminRole)
                    <flux:callout variant="warning" icon="shield-check">
                        The Admin role is a protected system role. Its name cannot be changed and it always keeps core administrative permissions.
                    </flux:callout>
                @endif

                <div class="space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <flux:label>Permissions ({{ count($this->selectedPermissions) }} selected)</flux:label>
                        <div class="flex gap-2">
                            <flux:button type="button" size="xs" variant="outline" wire:click="toggleAllPermissions">Select / Clear All</flux:button>
                        </div>
                    </div>

                    @if(count($selectedPermissions) === 0 && $this->allPermissions->isNotEmpty())
                        <flux:text class="text-xs text-amber-600 dark:text-amber-400">This role currently has no permissions selected. Users with only this role will not be able to open the dashboard or menus.</flux:text>
                    @endif

                    <div class="max-h-[46vh] space-y-3 overflow-y-auto pr-1">
                        @foreach($this->permissionGroups as $group)
                            @php
                                $groupIds = $group['permissions']->pluck('id')->all();
                                $selectedInGroup = collect($groupIds)->filter(fn ($id): bool => $this->isPermissionSelected((int) $id))->count();
                            @endphp
                            <div class="rounded-lg border border-slate-200 bg-white dark:bg-transparent dark:border-slate-700" wire:key="group-{{ $group['key'] }}">
                                <div class="flex items-center justify-between border-b border-slate-200 bg-slate-50 px-3 py-2 dark:border-slate-700 dark:bg-slate-800/60">
                                    <div class="text-sm font-semibold text-slate-800 dark:text-slate-100">
                                        {{ $group['label'] }}
                                        <span class="ml-1 text-xs font-normal text-slate-500">({{ $selectedInGroup }}/{{ count($groupIds) }})</span>
                                    </div>
                                    <flux:button type="button" size="xs" variant="ghost" wire:click="toggleGroupPermissions('{{ $group['key'] }}')">
                                        {{ $selectedInGroup === count($groupIds) && count($groupIds) > 0 ? 'Clear' : 'Select all' }}
                                    </flux:button>
                                </div>
                                <div class="grid grid-cols-1 gap-2 p-3 sm:grid-cols-2 lg:grid-cols-3">
                                    @foreach($group['permissions'] as $permission)
                                        <label class="flex cursor-pointer items-start gap-2 rounded-md border border-slate-100 p-2 hover:bg-slate-50 dark:border-slate-800 dark:hover:bg-slate-800/50" wire:key="perm-{{ $permission->id }}">
                                            <input
                                                type="checkbox"
                                                wire:model="selectedPermissions"
                                                value="{{ $permission->id }}"
                                                @checked($this->isPermissionSelected($permission->id))
                                                class="mt-0.5 rounded border-slate-300 text-blue-600 focus:ring-blue-500"
                                            />
                                            <span class="min-w-0">
                                                <span class="block text-xs font-medium text-slate-800 dark:text-slate-200">{{ \App\Concerns\GroupsPermissions::permissionActionLabel($permission->name, $group['key']) }}</span>
                                                <span class="block font-mono text-[11px] break-all text-slate-500">{{ $permission->name }}</span>
                                            </span>
                                        </label>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
                    </div>

                    @error('selectedPermissions')
                        <p class="text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                    @enderror
                    @error('selectedPermissions.*')
                        <p class="text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                    @enderror
                </div>

                <div class="flex justify-end gap-2">
                    <flux:modal.close>
                        <flux:button type="button" variant="ghost">Cancel</flux:button>
                    </flux:modal.close>
                    <flux:button type="submit" variant="primary" icon="check" wire:loading.attr="disabled">
                        {{ $editingId ? 'Save Changes' : 'Create Role' }}
                    </flux:button>
                </div>
            </form>
        </flux:modal>

        <flux:modal name="delete-role" class="md:w-96">
            <div class="space-y-6">
                <div>
                    <flux:heading size="lg">Delete Role</flux:heading>
                    @if($deletingUsersCount > 0)
                        <flux:text class="mt-2"><strong>{{ $deletingName }}</strong> is currently assigned to <strong>{{ $deletingUsersCount }}</strong> user(s). Reassign those users before deleting this role.</flux:text>
                    @else
                        <flux:text class="mt-2">Remove role <strong>{{ $deletingName }}</strong>? This action cannot be undone.</flux:text>
                    @endif
                </div>
                <div class="flex justify-end gap-2">
                    <flux:modal.close>
                        <flux:button variant="ghost">Cancel</flux:button>
                    </flux:modal.close>
                    <flux:button variant="danger" icon="trash" wire:click="delete" wire:loading.attr="disabled">Delete Role</flux:button>
                </div>
            </div>
        </flux:modal>
    </div>
</x-pages::settings.layout>
