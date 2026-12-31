<?php

use App\Concerns\GroupsPermissions;
use Database\Seeders\RolePermissionSeeder;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

new #[Title('Permissions')] class extends Component
{
    public string $search = '';

    public string $group = '';

    public ?int $editingId = null;

    public string $name = '';

    /** @var array<int, string> */
    public array $selectedRoles = [];

    public ?int $deletingId = null;

    public ?string $deletingName = null;

    public int $deletingRolesCount = 0;

    public function boot(): void
    {
        abort_unless(auth()->user()?->can('view-permission'), 403);
    }

    /** @return Collection<int, Permission> */
    public function getPermissionsProperty(): Collection
    {
        $permissions = Permission::query()
            ->where('guard_name', 'web')
            ->with('roles:id,name')
            ->withCount('roles')
            ->when($this->search !== '', fn (\Illuminate\Database\Eloquent\Builder $query) => $query->where('name', 'like', '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $this->search).'%'))
            ->orderBy('name')
            ->get();

        if ($this->group !== '') {
            $permissions = $permissions
                ->filter(fn (Permission $permission): bool => GroupsPermissions::permissionGroupKey($permission->name) === $this->group)
                ->values();
        }

        return $permissions;
    }

    /** @return Collection<int, Permission> */
    public function getAllPermissionsProperty(): Collection
    {
        return Permission::query()
            ->where('guard_name', 'web')
            ->orderBy('name')
            ->get();
    }

    /** @return array<string, array{key: string, label: string, permissions: Collection<int, Permission>}> */
    public function getGroupOptionsProperty(): array
    {
        return GroupsPermissions::groupPermissions($this->allPermissions);
    }

    /** @return \Illuminate\Database\Eloquent\Collection<int, Role> */
    public function getRolesListProperty(): \Illuminate\Database\Eloquent\Collection
    {
        return Role::query()->where('guard_name', 'web')->orderBy('name')->get();
    }

    public function clearFilters(): void
    {
        abort_unless(auth()->user()->can('view-permission'), 403);

        $this->reset('search', 'group');
    }

    public function createPermission(): void
    {
        abort_unless(auth()->user()->can('create-permission'), 403);

        $this->resetForm();
        Flux::modal('permission-form')->show();
    }

    public function editPermission(int $id): void
    {
        abort_unless(auth()->user()->can('update-permission'), 403);

        $permission = Permission::query()->where('guard_name', 'web')->with('roles:id')->findOrFail($id);

        $this->editingId = $permission->id;
        $this->name = $permission->name;
        $this->selectedRoles = $permission->roles->pluck('id')->map(fn ($id): string => (string) $id)->all();

        $this->resetValidation();
        Flux::modal('permission-form')->show();
    }

    protected function rules(): array
    {
        return [
            'name' => [
                'required',
                'string',
                'max:100',
                'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/',
                Rule::unique('permissions', 'name')->where(fn ($query) => $query->where('guard_name', 'web'))->ignore($this->editingId),
            ],
            'selectedRoles' => ['array'],
            'selectedRoles.*' => ['integer', Rule::exists('roles', 'id')],
        ];
    }

    public function save(): void
    {
        abort_unless(auth()->user()->can($this->editingId ? 'update-permission' : 'create-permission'), 403);

        $this->name = $this->normalizePermissionName($this->name);
        $validated = $this->validate();

        $existing = $this->editingId ? Permission::query()->where('guard_name', 'web')->findOrFail($this->editingId) : null;
        $roleIds = array_map('intval', $validated['selectedRoles'] ?? []);

        DB::transaction(function () use ($existing, $validated, $roleIds): void {
            $permission = $existing ?? new Permission(['guard_name' => 'web']);
            $permission->name = $validated['name'];
            $permission->save();

            $permission->syncRoles($roleIds);
        });

        $this->forgetPermissionCaches();
        Flux::modal('permission-form')->close();

        session()->flash('success', "Permission {$validated['name']} ".($existing ? 'updated' : 'created').' successfully.');
        $this->resetForm();
    }

    public function confirmDelete(int $id): void
    {
        abort_unless(auth()->user()->can('delete-permission'), 403);

        $permission = Permission::query()->where('guard_name', 'web')->withCount('roles')->findOrFail($id);

        $this->deletingId = $permission->id;
        $this->deletingName = $permission->name;
        $this->deletingRolesCount = (int) $permission->roles_count;

        Flux::modal('delete-permission')->show();
    }

    public function delete(): void
    {
        abort_unless(auth()->user()->can('delete-permission'), 403);

        if (! $this->deletingId) {
            return;
        }

        $permission = Permission::query()->where('guard_name', 'web')->find($this->deletingId);
        $name = $permission?->name ?? $this->deletingName;

        if ($permission) {
            DB::transaction(function () use ($permission): void {
                $permission->roles()->detach();
                $permission->delete();
            });
        }

        $this->forgetPermissionCaches();
        Flux::modal('delete-permission')->close();
        $this->reset('deletingId', 'deletingName', 'deletingRolesCount');

        session()->flash('success', "Permission {$name} deleted.");
    }

    public function syncDefaultPermissions(): void
    {
        abort_unless(auth()->user()->can('create-permission'), 403);

        $existing = Permission::query()->where('guard_name', 'web')->pluck('name')->all();
        $missing = array_values(array_diff(RolePermissionSeeder::defaultPermissions(), $existing));

        foreach ($missing as $permissionName) {
            Permission::firstOrCreate(['name' => $permissionName, 'guard_name' => 'web']);
        }

        $this->forgetPermissionCaches();

        session()->flash('success', $missing !== []
            ? 'Added '.count($missing).' missing default permission(s). Existing role assignments were left unchanged.'
            : 'All default permissions already exist.');
    }

    private function normalizePermissionName(string $value): string
    {
        return Str::of($value)
            ->trim()
            ->lower()
            ->replaceMatches('/[\s_]+/', '-')
            ->replaceMatches('/[^a-z0-9-]/', '')
            ->replaceMatches('/-+/', '-')
            ->trim('-')
            ->toString();
    }

    private function forgetPermissionCaches(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        auth()->user()?->unsetRelation('roles');
        auth()->user()?->unsetRelation('permissions');
    }

    private function resetForm(): void
    {
        $this->reset(['editingId', 'name', 'selectedRoles']);
        $this->resetValidation();
    }
};
?>

<x-pages::settings.layout :wide="true">
    <div class="flex w-full min-w-0 flex-col gap-4">
        <div class="flex flex-col gap-3 rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <flux:heading size="xl">Permissions</flux:heading>
                <flux:text class="mt-1">Define granular permissions and assign them to roles. Permission names use lowercase hyphenated format (e.g. export-ledger).</flux:text>
            </div>
            <div class="flex flex-wrap gap-2">
                @can('view-role')
                    <flux:button variant="outline" icon="shield-check" :href="route('settings.roles')" wire:navigate class="shrink-0">Roles</flux:button>
                @endcan
                @can('create-permission')
                    <flux:button variant="outline" icon="arrow-path" wire:click="syncDefaultPermissions" wire:loading.attr="disabled" class="shrink-0">Sync Default Permissions</flux:button>
                    <flux:button variant="primary" icon="plus" wire:click="createPermission" class="shrink-0">Add Permission</flux:button>
                @endcan
            </div>
        </div>

        <x-flash-message />

        <div class="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
            <x-stat-card label="Total Permissions" :value="Permission::where('guard_name', 'web')->count()" color="blue">
                <flux:icon.key class="size-5" />
            </x-stat-card>
            <x-stat-card label="Permission Groups" :value="count($this->groupOptions)" color="purple">
                <flux:icon.squares-2x2 class="size-5" />
            </x-stat-card>
            <x-stat-card label="Roles" :value="Role::where('guard_name', 'web')->count()" color="green">
                <flux:icon.shield-check class="size-5" />
            </x-stat-card>
            <x-stat-card label="Unassigned Permissions" :value="Permission::where('guard_name', 'web')->whereDoesntHave('roles')->count()" color="amber">
                <flux:icon.exclamation-triangle class="size-5" />
            </x-stat-card>
        </div>

        <div class="overflow-hidden rounded-xl border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
            <div class="flex flex-col gap-3 p-4 sm:flex-row sm:items-end">
                <div class="min-w-0 flex-1">
                    <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" placeholder="Search permissions..." aria-label="Search" class="w-full" />
                </div>
                <div class="w-full sm:w-56">
                    <flux:select wire:model.live="group" aria-label="Group">
                        <option value="">All Groups</option>
                        @foreach($this->groupOptions as $groupKey => $groupInfo)
                            <option value="{{ $groupKey }}">{{ $groupInfo['label'] }}</option>
                        @endforeach
                    </flux:select>
                </div>
                <div class="w-full sm:w-auto">
                    <flux:button variant="danger" icon="x-mark" wire:click="clearFilters" size="sm">Clear Filters</flux:button>
                </div>
            </div>

            <div class="overflow-x-auto border-t border-slate-200 dark:border-slate-800">
                <table class="w-full min-w-[760px] divide-y divide-slate-200 dark:divide-slate-800 [&_td]:px-4 [&_td]:py-3 [&_td]:text-sm [&_td]:text-slate-700 [&_td]:dark:text-slate-300 [&_th]:px-4 [&_th]:py-3 [&_th]:text-left [&_th]:text-xs [&_th]:font-medium [&_th]:uppercase [&_th]:tracking-wider [&_th]:text-slate-500 [&_th]:dark:text-slate-400">
                    <thead class="bg-slate-50 dark:bg-slate-800/60">
                        <tr>
                            <th scope="col">Permission</th>
                            <th scope="col">Group</th>
                            <th scope="col">Assigned Roles</th>
                            <th scope="col" class="text-center">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200 bg-white dark:divide-slate-800 dark:bg-slate-900/40">
                        @forelse ($this->permissions as $permission)
                            @php($groupKey = \App\Concerns\GroupsPermissions::permissionGroupKey($permission->name))
                            <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/50" wire:key="permission-{{ $permission->id }}">
                                <td>
                                    <div class="font-mono text-xs font-medium text-slate-900 dark:text-white">{{ $permission->name }}</div>
                                    <div class="text-xs text-slate-500">{{ Str::headline($permission->name) }}</div>
                                </td>
                                <td>
                                    <flux:badge size="sm" color="zinc">{{ \App\Concerns\GroupsPermissions::permissionGroupLabel($groupKey) }}</flux:badge>
                                </td>
                                <td class="max-w-md">
                                    <div class="flex flex-wrap gap-1">
                                        @forelse ($permission->roles->take(4) as $role)
                                            <flux:badge size="sm" color="blue">{{ $role->name }}</flux:badge>
                                        @empty
                                            <span class="text-xs text-slate-500">Not assigned to any role</span>
                                        @endforelse
                                        @if($permission->roles->count() > 4)
                                            <flux:badge size="sm" color="zinc" title="{{ $permission->roles->pluck('name')->implode(', ') }}">
                                                +{{ $permission->roles->count() - 4 }} more
                                            </flux:badge>
                                        @endif
                                    </div>
                                </td>
                                <td class="whitespace-nowrap text-center">
                                    <div class="flex flex-wrap justify-end gap-1">
                                        @can('update-permission')
                                            <flux:button size="xs" variant="ghost" icon="pencil-square" wire:click="editPermission({{ $permission->id }})">Edit</flux:button>
                                        @endcan
                                        @can('delete-permission')
                                            <flux:button size="xs" variant="ghost" icon="trash" wire:click="confirmDelete({{ $permission->id }})" aria-label="Delete permission {{ $permission->name }}" />
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="py-12 text-center">
                                    <p class="text-sm text-slate-500 dark:text-slate-400">No permissions found.</p>
                                    @if($search !== '' || $group !== '')
                                        <div class="mt-3">
                                            <flux:button variant="ghost" size="sm" wire:click="clearFilters">Clear filters</flux:button>
                                        </div>
                                    @endif
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <flux:modal name="permission-form" class="md:max-w-2xl">
            <form wire:submit.prevent="save" class="space-y-5">
                <div>
                    <flux:heading size="lg">{{ $editingId ? 'Edit Permission' : 'Create Permission' }}</flux:heading>
                    <flux:text class="mt-1">Choose a descriptive name (e.g. approve-refund or export-ledger) and optionally assign it to roles right away.</flux:text>
                </div>

                <flux:input
                    wire:model="name"
                    label="Permission Name"
                    placeholder="e.g. approve-refund"
                    description="Lowercase letters, numbers, and hyphens. Spaces and underscores are converted to hyphens."
                    required
                />

                <div class="space-y-2">
                    <flux:label>Assign to Roles (optional)</flux:label>
                    <div class="max-h-60 space-y-1 overflow-y-auto rounded-lg border border-slate-200 bg-white dark:bg-transparent p-3 dark:border-slate-700">
                        @forelse($this->rolesList as $role)
                            <label class="flex items-center gap-2 rounded-md px-2 py-1.5 text-sm hover:bg-slate-50 dark:hover:bg-slate-800/50" wire:key="role-check-{{ $role->id }}">
                                <input
                                    type="checkbox"
                                    wire:model="selectedRoles"
                                    value="{{ $role->id }}"
                                    @checked(in_array((string) $role->id, array_map('strval', $this->selectedRoles), true))
                                    class="rounded border-slate-300 text-blue-600 focus:ring-blue-500"
                                />
                                <span>{{ $role->name }}</span>
                            </label>
                        @empty
                            <p class="text-sm text-slate-500">No roles exist yet.</p>
                        @endforelse
                    </div>
                    @error('selectedRoles.*')
                        <p class="text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                    @enderror
                </div>

                <div class="flex justify-end gap-2">
                    <flux:modal.close>
                        <flux:button type="button" variant="ghost">Cancel</flux:button>
                    </flux:modal.close>
                    <flux:button type="submit" variant="primary" icon="check" wire:loading.attr="disabled">
                        {{ $editingId ? 'Save Changes' : 'Create Permission' }}
                    </flux:button>
                </div>
            </form>
        </flux:modal>

        <flux:modal name="delete-permission" class="md:w-96">
            <div class="space-y-6">
                <div>
                    <flux:heading size="lg">Delete Permission</flux:heading>
                    <flux:text class="mt-2">
                        Delete <strong class="font-mono">{{ $deletingName }}</strong>?
                        @if($deletingRolesCount > 0)
                            It will be revoked from {{ $deletingRolesCount }} role(s) and any users holding it directly.
                        @endif
                        Any menu items or buttons protected by it will be hidden.
                    </flux:text>
                </div>
                <div class="flex justify-end gap-2">
                    <flux:modal.close>
                        <flux:button variant="ghost">Cancel</flux:button>
                    </flux:modal.close>
                    <flux:button variant="danger" icon="trash" wire:click="delete" wire:loading.attr="disabled">Delete Permission</flux:button>
                </div>
            </div>
        </flux:modal>
    </div>
</x-pages::settings.layout>
