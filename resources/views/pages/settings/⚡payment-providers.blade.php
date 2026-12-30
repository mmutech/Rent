<?php

use App\Actions\Payments\PaymentGatewayManager;
use App\Models\PaymentProvider;
use Flux\Flux;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Payment Providers')] class extends Component
{
    public string $search = '';

    public string $status = '';

    public ?int $editingId = null;

    public string $name = '';

    public string $slug = '';

    public string $driver = 'topify';

    public string $description = '';

    public bool $is_active = true;

    public bool $is_default = false;

    public int $sort_order = 0;

    public string $mode = 'sandbox';

    public string $public_key = '';

    public string $secret_key = '';

    public string $webhook_secret = '';

    public string $base_url = '';

    public string $bank_name = '';

    public string $account_number = '';

    public string $account_name = '';

    public string $instructions = '';

    public ?int $deletingId = null;

    public ?string $deletingName = null;

    public function boot(): void
    {
        abort_unless(auth()->user()?->hasPermissionTo('manage-settings'), 403);
    }

    public function mount(): void
    {
        abort_unless(auth()->user()->hasPermissionTo('manage-settings'), 403);
    }

    public function driverOptions(): array
    {
        return app(PaymentGatewayManager::class)->driverOptions();
    }

    /** @return \Illuminate\Database\Eloquent\Collection<int, PaymentProvider> */
    public function getProvidersProperty(): \Illuminate\Database\Eloquent\Collection
    {
        return PaymentProvider::query()
            ->ordered()
            ->when($this->search !== '', function (\Illuminate\Database\Eloquent\Builder $query): void {
                $query->where(function (\Illuminate\Database\Eloquent\Builder $q): void {
                    $q->where('name', 'like', "%{$this->search}%")
                        ->orWhere('slug', 'like', "%{$this->search}%")
                        ->orWhere('driver', 'like', "%{$this->search}%");
                });
            })
            ->when($this->status === 'active', fn (\Illuminate\Database\Eloquent\Builder $query) => $query->where('is_active', true))
            ->when($this->status === 'inactive', fn (\Illuminate\Database\Eloquent\Builder $query) => $query->where('is_active', false))
            ->get();
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'status');
    }

    public function updatedName(string $value): void
    {
        if (! $this->editingId) {
            $this->slug = Str::slug($value, '-');
        }
    }

    public function updatedDriver(string $value): void
    {
        $defaults = config('services.'.$value, []);
        $this->base_url = is_string($defaults['base_url'] ?? null) ? $defaults['base_url'] : '';

        if (! $this->editingId) {
            $defaultSlug = match ($value) {
                PaymentProvider::DRIVER_MANUAL => 'bank-transfer',
                default => $value,
            };
            $this->slug = $defaultSlug;
            $this->mode = is_string($defaults['mode'] ?? null) ? $defaults['mode'] : 'sandbox';
        }
    }

    public function updatedSecretKey(string $value): void
    {
        if (str_starts_with($value, 'sk_live_')) {
            $this->mode = 'live';
        } elseif (str_starts_with($value, 'sk_test_')) {
            $this->mode = 'sandbox';
        }
    }

    public function createProvider(): void
    {
        abort_unless(auth()->user()->hasPermissionTo('manage-settings'), 403);

        $this->resetForm();
        $this->driver = PaymentProvider::DRIVER_TOPIFY;
        $this->updatedDriver($this->driver);
        $this->sort_order = (int) (PaymentProvider::max('sort_order') ?? 0) + 1;

        Flux::modal('payment-provider-form')->show();
    }

    public function editProvider(int $id): void
    {
        abort_unless(auth()->user()->hasPermissionTo('manage-settings'), 403);

        $provider = PaymentProvider::findOrFail($id);
        $bank = $provider->displayConfig();

        $this->editingId = $provider->id;
        $this->name = $provider->name;
        $this->slug = $provider->slug;
        $this->driver = $provider->driver;
        $this->description = (string) ($provider->description ?? '');
        $this->is_active = $provider->is_active;
        $this->is_default = $provider->is_default;
        $this->sort_order = (int) $provider->sort_order;
        $this->mode = $provider->mode ?: 'sandbox';
        $this->public_key = (string) ($provider->public_key ?? '');
        $this->secret_key = '';
        $this->webhook_secret = '';
        $this->base_url = (string) ($provider->base_url ?? '');
        $this->bank_name = (string) ($bank['bank_name'] ?? '');
        $this->account_number = (string) ($bank['account_number'] ?? '');
        $this->account_name = (string) ($bank['account_name'] ?? '');
        $this->instructions = (string) ($bank['instructions'] ?? '');

        $this->resetValidation();
        Flux::modal('payment-provider-form')->show();
    }

    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'slug' => [
                'required',
                'string',
                'alpha_dash',
                'max:100',
                Rule::unique('payment_providers', 'slug')->ignore($this->editingId),
            ],
            'driver' => ['required', 'string', Rule::in(array_keys($this->driverOptions()))],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['boolean'],
            'is_default' => ['boolean'],
            'sort_order' => ['integer', 'min:0', 'max:99999'],
            'mode' => ['required', Rule::in(['sandbox', 'live'])],
            'public_key' => ['nullable', 'string', 'max:255'],
            'secret_key' => ['nullable', 'string', 'max:500'],
            'webhook_secret' => ['nullable', 'string', 'max:500'],
            'base_url' => ['nullable', 'url', 'max:255'],
            'bank_name' => [Rule::requiredIf(fn (): bool => $this->driver === PaymentProvider::DRIVER_MANUAL), 'nullable', 'string', 'max:100'],
            'account_number' => [Rule::requiredIf(fn (): bool => $this->driver === PaymentProvider::DRIVER_MANUAL), 'nullable', 'string', 'max:50'],
            'account_name' => ['nullable', 'string', 'max:150'],
            'instructions' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function save(): void
    {
        abort_unless(auth()->user()->hasPermissionTo('manage-settings'), 403);

        $validated = $this->validate();

        $existing = $this->editingId ? PaymentProvider::findOrFail($this->editingId) : null;
        $effectiveSecret = $this->secret_key !== '' ? $this->secret_key : ($existing ? (string) $existing->secret_key : '');

        if (in_array($validated['driver'], [PaymentProvider::DRIVER_TOPIFY, PaymentProvider::DRIVER_PAYSTACK], true) && $effectiveSecret === '') {
            $this->addError('secret_key', 'A secret API key is required for this online payment provider.');

            return;
        }

        if ($this->is_default && ! $this->is_active) {
            $this->addError('is_default', 'Only an active provider can be set as the default payment provider.');

            return;
        }

        $payload = [
            'name' => $validated['name'],
            'slug' => Str::lower($validated['slug']),
            'driver' => $validated['driver'],
            'description' => $validated['description'] ?: null,
            'is_active' => $this->is_active,
            'is_default' => $this->is_default,
            'sort_order' => (int) $validated['sort_order'],
            'mode' => $validated['mode'],
            'public_key' => $this->public_key !== '' ? trim($this->public_key) : null,
            'base_url' => $this->base_url !== '' ? rtrim(trim($this->base_url), '/') : null,
        ];

        if ($validated['driver'] === PaymentProvider::DRIVER_MANUAL) {
            $payload['config'] = array_filter([
                'bank_name' => trim($this->bank_name),
                'account_number' => trim($this->account_number),
                'account_name' => trim($this->account_name),
                'instructions' => trim($this->instructions),
            ], fn ($value): bool => $value !== '');
        }

        if ($this->secret_key !== '') {
            $payload['secret_key'] = trim($this->secret_key);
        }

        if ($this->webhook_secret !== '') {
            $payload['webhook_secret'] = trim($this->webhook_secret);
        }

        if ($existing) {
            $existing->update($payload);
            $provider = $existing->fresh();
        } else {
            $provider = PaymentProvider::create($payload);
        }

        if (! $provider->is_active && $provider->is_default) {
            $provider->forceFill(['is_default' => false])->save();

            $fallback = PaymentProvider::query()->active()->ordered()->first();
            if ($fallback && ! PaymentProvider::query()->where('is_default', true)->where('is_active', true)->exists()) {
                $fallback->forceFill(['is_default' => true])->save();
            }
        }

        Flux::modal('payment-provider-form')->close();

        session()->flash('success', "Payment provider {$provider->name} saved. Webhook URL: ".route('webhooks.payment', $provider->slug));
        $this->resetForm();
    }

    public function toggleActive(int $id): void
    {
        abort_unless(auth()->user()->hasPermissionTo('manage-settings'), 403);

        $provider = PaymentProvider::findOrFail($id);

        if ($provider->is_active) {
            $updates = ['is_active' => false];
            if ($provider->is_default) {
                $updates['is_default'] = false;
            }
            $provider->forceFill($updates)->save();

            $fallback = PaymentProvider::query()
                ->active()
                ->get()
                ->first(fn (PaymentProvider $p): bool => $p->hasCredentials());

            if ($fallback && ! PaymentProvider::query()->where('is_default', true)->where('is_active', true)->exists()) {
                $fallback->forceFill(['is_default' => true])->save();
            }

            session()->flash('success', "{$provider->name} has been deactivated.");

            return;
        }

        if (! $provider->hasCredentials()) {
            session()->flash('error', "Cannot enable {$provider->name}: please add its API secret key or bank account details first.");
            $this->editProvider($provider->id);

            return;
        }

        $provider->forceFill(['is_active' => true])->save();

        if (! PaymentProvider::query()->where('is_default', true)->where('is_active', true)->exists()) {
            $provider->forceFill(['is_default' => true])->save();
        }

        session()->flash('success', "{$provider->name} is now active and available at checkout.");
    }

    public function makeDefault(int $id): void
    {
        abort_unless(auth()->user()->hasPermissionTo('manage-settings'), 403);

        $provider = PaymentProvider::findOrFail($id);

        if (! $provider->isAvailable()) {
            session()->flash('error', 'Enable this provider and complete its configuration before setting it as default.');

            return;
        }

        $provider->forceFill(['is_default' => true])->save();
        session()->flash('success', "{$provider->name} is now the default payment method.");
    }

    public function confirmDelete(int $id): void
    {
        abort_unless(auth()->user()->hasPermissionTo('manage-settings'), 403);

        $provider = PaymentProvider::findOrFail($id);
        $this->deletingId = $provider->id;
        $this->deletingName = $provider->name;

        Flux::modal('delete-payment-provider')->show();
    }

    public function delete(): void
    {
        abort_unless(auth()->user()->hasPermissionTo('manage-settings'), 403);

        if (! $this->deletingId) {
            return;
        }

        PaymentProvider::whereKey($this->deletingId)->delete();
        Flux::modal('delete-payment-provider')->close();
        $this->reset('deletingId', 'deletingName');

        session()->flash('success', 'Payment provider removed. Past payment records are kept.');
    }

    private function resetForm(): void
    {
        $this->reset([
            'editingId',
            'name',
            'slug',
            'description',
            'is_active',
            'is_default',
            'sort_order',
            'public_key',
            'secret_key',
            'webhook_secret',
            'base_url',
            'bank_name',
            'account_number',
            'account_name',
            'instructions',
        ]);
        $this->driver = PaymentProvider::DRIVER_TOPIFY;
        $this->mode = 'sandbox';
        $this->resetValidation();
    }
};
?>

<x-pages::settings.layout :wide="true">
<div class="flex w-full min-w-0 flex-col gap-4">
    <div class="flex flex-col gap-3 rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <flux:heading size="xl">Payment Providers</flux:heading>
            <flux:text class="mt-1">Configure one or more payment gateways. Enabled providers with credentials appear on the payment checkout page.</flux:text>
        </div>
        <flux:button variant="primary" icon="plus" wire:click="createProvider" class="shrink-0">Add Payment Provider</flux:button>
    </div>

    <x-flash-message />

    <div class="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
        <x-stat-card label="Total Providers" :value="PaymentProvider::count()" color="blue">
            <flux:icon.credit-card class="size-5" />
        </x-stat-card>
        <x-stat-card label="Active" :value="PaymentProvider::where('is_active', true)->count()" color="green">
            <flux:icon.check-circle class="size-5" />
        </x-stat-card>
        <x-stat-card label="Ready for Checkout" :value="app(\App\Actions\Payments\PaymentGatewayManager::class)->selectableProviders()->count()" color="purple">
            <flux:icon.bolt class="size-5" />
        </x-stat-card>
        <x-stat-card label="Missing Credentials" :value="PaymentProvider::all()->filter(fn (PaymentProvider $p): bool => ! $p->hasCredentials())->count()" color="amber">
            <flux:icon.key class="size-5" />
        </x-stat-card>
    </div>

    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
        <div class="flex flex-col gap-3 p-4 sm:flex-row sm:items-end">
            <div class="min-w-0 flex-1">
                <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" placeholder="Search name, slug, or driver..." aria-label="Search" class="w-full" />
            </div>
            <div class="w-full sm:w-48">
                <flux:select wire:model.live="status" aria-label="Status">
                    <option value="">All Status</option>
                    <option value="active">Active</option>
                    <option value="inactive">Inactive</option>
                </flux:select>
            </div>
            <div class="w-full sm:w-auto">
                <flux:button variant="danger" icon="x-mark" wire:click="clearFilters" size="sm">Clear Filters</flux:button>
            </div>
        </div>

        <div class="overflow-x-auto border-t border-slate-200 dark:border-slate-800">
            <table class="w-full min-w-[680px] divide-y divide-slate-200 dark:divide-slate-800 [&_td]:px-4 [&_td]:py-3 [&_td]:text-sm [&_td]:text-slate-700 [&_td]:dark:text-slate-300 [&_th]:px-4 [&_th]:py-3 [&_th]:text-left [&_th]:text-xs [&_th]:font-medium [&_th]:uppercase [&_th]:tracking-wider [&_th]:text-slate-500 [&_th]:dark:text-slate-400">
                <thead class="bg-slate-50 dark:bg-slate-800/60">
                    <tr>
                        <th scope="col">Provider</th>
                        <th scope="col">Driver</th>
                        <th scope="col">Mode</th>
                        <th scope="col">Credentials</th>
                        <th scope="col" class="text-center">Status</th>
                        <th scope="col" class="text-center">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200 bg-white dark:divide-slate-800 dark:bg-slate-900/40">
                    @forelse ($this->providers as $provider)
                        <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/50">
                            <td>
                                <div class="font-medium text-slate-900 dark:text-white">
                                    {{ $provider->name }}
                                    @if($provider->is_default)
                                        <flux:badge size="sm" color="blue" class="ml-1">Default</flux:badge>
                                    @endif
                                </div>
                                <div class="text-xs text-slate-500">{{ $provider->slug }}</div>
                            </td>
                            <td>
                                <div>{{ ucfirst((string) $provider->driver) }}</div>
                                <div class="text-xs text-slate-500 font-mono">{{ $provider->driver }}</div>
                            </td>
                            <td>
                                <x-status-badge :status="$provider->mode === 'live' ? 'Live' : 'Sandbox'" :colors="['Live' => 'green', 'Sandbox' => 'amber']" />
                            </td>
                            <td>
                                @if($provider->driver === \App\Models\PaymentProvider::DRIVER_MANUAL)
                                    <div class="text-xs">{{ $provider->displayConfig()['bank_name'] ?: 'No bank set' }} • {{ $provider->displayConfig()['account_number'] ?: '—' }}</div>
                                @else
                                    <div class="font-mono text-xs">{{ $provider->maskedSecretKey() ?: 'No secret key' }}</div>
                                    <div class="text-xs text-slate-500">Key: {{ $provider->public_key ? 'set' : '—' }} • Webhook: {{ $provider->driverConfig()['webhook_secret'] ? 'set' : 'not set' }}</div>
                                @endif
                            </td>
                            <td class="whitespace-nowrap text-center">
                                <x-status-badge :status="$provider->is_active ? 'Active' : 'Inactive'" />
                            </td>
                            <td class="whitespace-nowrap text-center">
                                <div class="flex flex-wrap justify-end gap-1">
                                    <flux:button size="xs" variant="ghost" wire:click="editProvider({{ $provider->id }})">Edit</flux:button>
                                    <flux:button size="xs" variant="ghost" wire:click="toggleActive({{ $provider->id }})">
                                        {{ $provider->is_active ? 'Disable' : 'Enable' }}
                                    </flux:button>
                                    @if(! $provider->is_default)
                                        <flux:button size="xs" variant="ghost" wire:click="makeDefault({{ $provider->id }})">Set Default</flux:button>
                                    @endif
                                    <flux:button size="xs" variant="ghost" icon="trash" wire:click="confirmDelete({{ $provider->id }})" aria-label="Delete provider" />
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-12 text-center">
                                <p class="text-sm text-slate-500 dark:text-slate-400">No payment providers found.</p>
                                <div class="mt-3">
                                    <flux:button variant="primary" size="sm" wire:click="createProvider">Add First Provider</flux:button>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <flux:modal name="payment-provider-form" class="md:max-w-3xl">
        <form wire:submit.prevent="save" class="space-y-5">
            <div>
                <flux:heading size="lg">{{ $editingId ? 'Edit Payment Provider' : 'Add Payment Provider' }}</flux:heading>
                <flux:text class="mt-1">Secrets are encrypted at rest. Leave secret fields blank when editing to keep the existing values.</flux:text>
            </div>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <flux:select wire:model.live="driver" label="Gateway Driver" required>
                    @foreach($this->driverOptions() as $key => $label)
                        <flux:select.option value="{{ $key }}">{{ $label }}</flux:select.option>
                    @endforeach
                </flux:select>

                <flux:select wire:model="mode" label="Mode" required>
                    <flux:select.option value="sandbox">Sandbox (Test)</flux:select.option>
                    <flux:select.option value="live">Live (Production)</flux:select.option>
                </flux:select>

                <flux:input wire:model.live="name" label="Display Name" placeholder="e.g. Topify (Instant Transfer)" required />
                <flux:input wire:model="slug" label="URL Slug" placeholder="e.g. topify" required />
            </div>

            <flux:textarea wire:model="description" label="Description shown to customers" rows="2" placeholder="Short description of how this method works" />

            @if($driver !== \App\Models\PaymentProvider::DRIVER_MANUAL)
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <flux:input wire:model.live="secret_key" label="Secret API Key {{ $editingId ? '(leave blank to keep)' : '' }}" type="password" placeholder="sk_test_... or sk_live_..." autocomplete="off" />
                    <flux:input wire:model="public_key" label="Public Key (optional)" placeholder="pk_test_..." autocomplete="off" />
                    <flux:input wire:model="webhook_secret" label="Webhook Secret {{ $editingId ? '(leave blank to keep)' : '' }}" type="password" placeholder="Topify HMAC secret / Paystack secret" autocomplete="off" />
                    <flux:input wire:model="base_url" label="API Base URL" placeholder="https://apipay.topify.ng" />
                </div>
            @else
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <flux:input wire:model="bank_name" label="Bank Name" placeholder="e.g. PalmPay MFB, GTBank" required />
                    <flux:input wire:model="account_number" label="Account Number" placeholder="10-digit NUBAN" required />
                    <flux:input wire:model="account_name" label="Account Name" placeholder="Account holder name" />
                    <flux:textarea wire:model="instructions" label="Transfer Instructions" rows="2" placeholder="Any instructions for customers..." />
                </div>
            @endif

            <div class="grid grid-cols-1 gap-4 rounded-lg bg-slate-50 p-4 dark:bg-slate-800/40 sm:grid-cols-3">
                <label class="flex items-center gap-2 text-sm font-medium">
                    <input type="checkbox" wire:model="is_active" class="rounded border-slate-300 text-blue-600 focus:ring-blue-500" />
                    Active (visible at checkout)
                </label>
                <label class="flex items-center gap-2 text-sm font-medium">
                    <input type="checkbox" wire:model="is_default" class="rounded border-slate-300 text-blue-600 focus:ring-blue-500" />
                    Default provider
                </label>
                <flux:input wire:model="sort_order" label="Sort Order" type="number" min="0" class="mt-0" />
            </div>

            <div class="rounded-lg border border-blue-200 bg-blue-50 p-3 text-xs text-blue-800 dark:border-blue-900 dark:bg-blue-950/30 dark:text-blue-200 space-y-1">
                <p class="font-semibold">Webhook URL to add in your gateway dashboard:</p>
                <p class="font-mono break-all" data-test="webhook-url">{{ route('webhooks.payment', $slug ?: $driver) }}</p>
                @if($driver === 'topify')
                    <p>Header: <span class="font-mono">X-Topify-Signature</span> (HMAC-SHA512 using Webhook Secret). Topify also needs this secret for webhook verification.</p>
                @elseif($driver === 'paystack')
                    <p>Header: <span class="font-mono">x-paystack-signature</span> (signed with your Paystack secret key).</p>
                @endif
            </div>

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button type="button" variant="ghost">Cancel</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary" wire:loading.attr="disabled">
                    {{ $editingId ? 'Save Changes' : 'Create Provider' }}
                </flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="delete-payment-provider" class="md:w-96">
        <div class="space-y-6">
            <div>
                <flux:heading size="lg">Delete Payment Provider</flux:heading>
                <flux:text class="mt-2">Remove <strong>{{ $deletingName }}</strong>? Historical payments stay intact and simply lose their provider link.</flux:text>
            </div>
            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">Cancel</flux:button>
                </flux:modal.close>
                <flux:button variant="danger" icon="trash" wire:click="delete">Delete Provider</flux:button>
            </div>
        </div>
    </flux:modal>
</div>
</x-pages::settings.layout>
