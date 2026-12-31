<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-dvh bg-slate-50 text-slate-900 antialiased dark:bg-slate-950 dark:text-slate-100">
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
                    ['label' => __('Agents'), 'icon' => 'user-circle', 'route' => 'agent.index', 'active' => 'agent.*', 'permission' => 'view-agent'],
                    ['label' => __('Maintenance Requests'), 'icon' => 'wrench-screwdriver', 'route' => 'maintenance.index', 'active' => 'maintenance.*', 'permission' => 'view-maintenance-request'],
                ],
            ];

            $settingsItem = ['label' => __('Settings'), 'icon' => 'cog', 'route' => 'profile.edit', 'active' => ['profile.edit', 'appearance.edit', 'security.edit', 'settings.payment-providers', 'settings.roles', 'settings.permissions']];
            $homeUrl = auth()->user()->can('view-dashboard') ? route('dashboard') : route('profile.edit');
        @endphp

        <flux:sidebar sticky collapsible="mobile" data-print-hide class="border-e border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
            <flux:sidebar.header>
                <x-app-logo :sidebar="true" :href="$homeUrl" wire:navigate />
                <flux:sidebar.collapse class="lg:hidden" />
            </flux:sidebar.header>

            <flux:sidebar.nav>
                @foreach ($navGroups as $heading => $items)
                    @php($visibleItems = array_filter($items, fn (array $item): bool => ! isset($item['permission']) || auth()->user()->can($item['permission'])))
                    @if ($visibleItems !== [])
                        <flux:sidebar.group :heading="$heading" class="mb-2 grid">
                            @foreach ($visibleItems as $item)
                                @php($isActive = request()->routeIs($item['active']) && (! isset($item['active_exclude']) || ! request()->routeIs($item['active_exclude'])))
                                <flux:sidebar.item
                                    :icon="$item['icon']"
                                    :href="route($item['route'])"
                                    :current="$isActive"
                                    wire:navigate
                                >
                                    {{ $item['label'] }}
                                </flux:sidebar.item>
                            @endforeach
                        </flux:sidebar.group>
                    @endif
                @endforeach
            </flux:sidebar.nav>

            <flux:spacer />

            <flux:sidebar.nav>
                <flux:sidebar.item
                    :icon="$settingsItem['icon']"
                    :href="route($settingsItem['route'])"
                    :current="request()->routeIs(...$settingsItem['active'])"
                    wire:navigate
                >
                    {{ $settingsItem['label'] }}
                </flux:sidebar.item>
            </flux:sidebar.nav>

            <x-desktop-user-menu class="hidden lg:block" :name="auth()->user()->name" />
        </flux:sidebar>

        <!-- Mobile header -->
        <flux:header data-print-hide class="border-b border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900 lg:hidden">
            <flux:sidebar.toggle icon="bars-2" inset="left" data-test="mobile-menu-button" />

            <flux:spacer />

            <flux:dropdown position="bottom" align="end">
                <flux:profile
                    :initials="auth()->user()->initials()"
                    icon-trailing="chevron-down"
                />

                <flux:menu>
                    <flux:menu.radio.group>
                        <div class="p-0 text-sm font-normal">
                            <div class="flex items-center gap-2 px-1 py-1.5 text-start text-sm">
                                <flux:avatar
                                    :name="auth()->user()->name"
                                    :initials="auth()->user()->initials()"
                                />

                                <div class="grid flex-1 text-start text-sm leading-tight">
                                    <flux:heading class="truncate">{{ auth()->user()->name }}</flux:heading>
                                    <flux:text class="truncate">{{ auth()->user()->email }}</flux:text>
                                </div>
                            </div>
                        </div>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <flux:menu.radio.group>
                        <flux:menu.item :href="route('profile.edit')" icon="cog" wire:navigate>
                            {{ __('Settings') }}
                        </flux:menu.item>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <form method="POST" action="{{ route('logout') }}" class="w-full">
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
        </flux:header>

        <flux:main container>
            {{ $slot }}
        </flux:main>

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
