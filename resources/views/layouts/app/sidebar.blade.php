<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="h-dvh overflow-hidden bg-slate-50 text-slate-900 antialiased dark:bg-slate-950 dark:text-slate-100">
        @php
            $navGroups = [
                __('Platform') => [
                    ['label' => __('Dashboard'), 'icon' => 'home', 'route' => 'dashboard', 'active' => 'dashboard', 'permission' => 'view-dashboard'],
                ],
                __('Main') => [
                    ['label' => __('Compound'), 'icon' => 'building-office-2', 'route' => 'compound.index', 'active' => 'compound.*', 'permission' => 'view-compound'],
                    ['label' => __('Properties'), 'icon' => 'home-modern', 'route' => 'property.index', 'active' => 'property.*', 'permission' => 'view-property'],
                    ['label' => __('Tenants'), 'icon' => 'user-group', 'route' => 'tenant.index', 'active' => 'tenant.*', 'permission' => 'view-tenant'],
                    ['label' => __('Bookings'), 'icon' => 'calendar-days', 'route' => 'booking.index', 'active' => 'booking.*', 'permission' => 'view-booking'],
                    ['label' => __('Payments'), 'icon' => 'banknotes', 'route' => 'payment.index', 'active' => 'payment.*', 'active_exclude' => 'payment.checkout', 'permission' => 'view-payment'],
                    ['label' => __('Pay Online'), 'icon' => 'credit-card', 'route' => 'payment.checkout', 'active' => 'payment.checkout', 'permission' => 'create-payment'],
                    ['label' => __('Invoices'), 'icon' => 'document-text', 'route' => 'invoice.index', 'active' => 'invoice.*', 'permission' => 'view-invoice'],
                    ['label' => __('Leases'), 'icon' => 'document-duplicate', 'route' => 'lease.index', 'active' => 'lease.*', 'permission' => 'view-lease'],
                    ['label' => __('Agents'), 'icon' => 'user-circle', 'route' => 'agent.index', 'active' => 'agent.*', 'permission' => 'view-agent'],
                    ['label' => __('Maintenance Requests'), 'icon' => 'wrench-screwdriver', 'route' => 'maintenance.index', 'active' => 'maintenance.*', 'permission' => 'view-maintenance-request'],
                ],
            ];

            $navItems = array_merge(...array_values($navGroups));
            $settingsItem = ['label' => __('Settings'), 'icon' => 'cog', 'route' => 'profile.edit', 'active' => ['profile.edit', 'appearance.edit', 'security.edit', 'settings.payment-providers', 'settings.roles', 'settings.permissions']];
            $homeUrl = auth()->user()->can('view-dashboard') ? route('dashboard') : route('profile.edit');
        @endphp

        <div class="flex h-dvh flex-col overflow-hidden lg:flex-row">
            {{-- Mobile header: just the brand and a button that reveals the menus --}}
            <div data-print-hide class="flex shrink-0 items-center justify-between gap-2 border-b border-slate-200 bg-white px-4 py-3 dark:border-slate-800 dark:bg-slate-900 lg:hidden">
                <x-app-logo :href="$homeUrl" wire:navigate />

                <flux:dropdown position="bottom" align="end">
                    <flux:button
                        variant="ghost"
                        icon="bars-3"
                        aria-label="{{ __('Open navigation menu') }}"
                        data-test="mobile-menu-button"
                    />

                    <flux:menu class="grid w-[min(24rem,calc(100vw-2rem))] max-w-none grid-cols-2 gap-1 p-2" style="max-height: none; overflow: visible;">
                        @foreach ([...$navItems, $settingsItem] as $item)
                            @if (! isset($item['permission']) || auth()->user()->can($item['permission']))
                                <flux:menu.item :href="route($item['route'])" :icon="$item['icon']" wire:navigate>
                                    {{ $item['label'] }}
                                </flux:menu.item>
                            @endif
                        @endforeach

                        <flux:menu.separator class="col-span-full" />

                        <form method="POST" action="{{ route('logout') }}" class="col-span-full">
                            @csrf
                            <flux:menu.item
                                as="button"
                                type="submit"
                                icon="arrow-right-start-on-rectangle"
                                class="w-full cursor-pointer"
                                data-test="logout-button"
                            >
                                {{ __('Log out') }}
                            </flux:menu.item>
                        </form>
                    </flux:menu>
                </flux:dropdown>
            </div>

            {{-- Desktop static sidebar: fixed height, no scrolling --}}
            <aside class="hidden h-dvh w-64 shrink-0 flex-col overflow-hidden border-e border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900 lg:flex">
                <div class="px-0 pb-4">
                    <x-app-logo :href="$homeUrl" wire:navigate />
                </div>

                <nav aria-label="{{ __('Main navigation') }}" class="flex flex-col gap-6">
                    @foreach ($navGroups as $heading => $items)
                        @php($visibleItems = array_filter($items, fn (array $item): bool => auth()->user()->can($item['permission'])))
                        @if ($visibleItems !== [])
                            <div class="grid gap-1">
                                <flux:subheading class="px-3 pb-1 text-xs uppercase tracking-wider text-slate-400 dark:text-slate-500">
                                    {{ $heading }}
                                </flux:subheading>
                                @foreach ($visibleItems as $item)
                                    @php($isActive = request()->routeIs($item['active']) && (! isset($item['active_exclude']) || ! request()->routeIs($item['active_exclude'])))
                                    <a
                                        href="{{ route($item['route']) }}"
                                        wire:navigate
                                        @class([
                                            'flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition-colors',
                                            'bg-accent/10 text-accent dark:bg-accent/20 dark:text-accent-content' => $isActive,
                                            'text-slate-600 hover:bg-slate-100 hover:text-slate-900 dark:text-slate-400 dark:hover:bg-slate-800 dark:hover:text-white' => ! $isActive,
                                        ])
                                    >
                                        <flux:icon :name="$item['icon']" class="size-5 shrink-0" />
                                        <span class="truncate">{{ $item['label'] }}</span>
                                    </a>
                                @endforeach
                            </div>
                        @endif
                    @endforeach
                </nav>

                <div class="mt-auto grid gap-1 border-t border-slate-200 pt-4 dark:border-slate-800">
                    <a
                        href="{{ route('profile.edit') }}"
                        wire:navigate
                        @class([
                            'flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition-colors',
                            'bg-accent/10 text-accent dark:bg-accent/20 dark:text-accent-content' => request()->routeIs(...$settingsItem['active']),
                            'text-slate-600 hover:bg-slate-100 hover:text-slate-900 dark:text-slate-400 dark:hover:bg-slate-800 dark:hover:text-white' => ! request()->routeIs(...$settingsItem['active']),
                        ])
                    >
                        <flux:icon name="cog" class="size-5 shrink-0" />
                        {{ __('Settings') }}
                    </a>

                    <x-desktop-user-menu :name="auth()->user()->name" />
                </div>
            </aside>

            {{-- Only the content area is scrollable --}}
            <main class="min-h-0 min-w-0 flex-1 overflow-y-auto p-4 sm:p-6 lg:p-8">
                <div class="mx-auto w-full max-w-7xl">
                    {{ $slot }}
                </div>
            </main>
        </div>

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
