@props([
    'heading' => '',
    'subheading' => '',
    'wide' => false,
])

<div class="flex items-start max-md:flex-col">
    <div class="me-10 w-full pb-4 md:w-[230px] md:shrink-0">
        <flux:navlist aria-label="{{ __('Settings') }}">
            <flux:navlist.item :href="route('profile.edit')" :current="request()->routeIs('profile.edit')" icon="user" wire:navigate>{{ __('Profile') }}</flux:navlist.item>
            <flux:navlist.item :href="route('security.edit')" :current="request()->routeIs('security.edit')" icon="lock-closed" wire:navigate>{{ __('Security') }}</flux:navlist.item>
            <flux:navlist.item :href="route('appearance.edit')" :current="request()->routeIs('appearance.edit')" icon="paint-brush" wire:navigate>{{ __('Appearance') }}</flux:navlist.item>
            @can('view-role')
                <flux:navlist.item :href="route('settings.roles')" :current="request()->routeIs('settings.roles')" icon="shield-check" wire:navigate>{{ __('Roles') }}</flux:navlist.item>
            @endcan
            @can('view-permission')
                <flux:navlist.item :href="route('settings.permissions')" :current="request()->routeIs('settings.permissions')" icon="key" wire:navigate>{{ __('Permissions') }}</flux:navlist.item>
            @endcan
            @can('manage-settings')
                <flux:navlist.item :href="route('settings.payment-providers')" :current="request()->routeIs('settings.payment-providers')" icon="credit-card" wire:navigate>{{ __('Payment Providers') }}</flux:navlist.item>
            @endcan
        </flux:navlist>
    </div>

    <flux:separator class="md:hidden" />

    <div class="min-w-0 flex-1 self-stretch max-md:pt-6">
        @if ($heading !== '')
            <flux:heading>{{ $heading }}</flux:heading>
            @if ($subheading !== '')
                <flux:subheading>{{ $subheading }}</flux:subheading>
            @endif
        @endif

        <div class="w-full {{ $wide ? 'max-w-none' : 'max-w-lg' }} {{ $heading !== '' ? 'mt-5' : '' }}">
            {{ $slot }}
        </div>
    </div>
</div>
