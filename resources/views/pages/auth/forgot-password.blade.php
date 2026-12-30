<x-layouts::auth :title="__('Forgot password')">
    <div class="flex flex-col gap-6">
        <x-auth-header
            :title="__('Forgot your password?')"
            :description="__('No problem. Enter your email and we?ll send you a reset link.')"
        />

        <x-auth-session-status class="text-center" :status="session('status')" />

        <form method="POST" action="{{ route('password.email') }}" class="flex flex-col gap-5">
            @csrf

            <flux:input
                name="email"
                :label="__('Email address')"
                type="email"
                required
                autofocus
                placeholder="email@example.com"
            />

            <flux:button variant="primary" type="submit" class="w-full" data-test="email-password-reset-link-button">
                {{ __('Email password reset link') }}
            </flux:button>
        </form>

        <div class="text-center text-sm text-slate-600 dark:text-slate-400">
            <span>{{ __('Remembered your password?') }}</span>
            <flux:link :href="route('login')" wire:navigate>{{ __('Back to log in') }}</flux:link>
        </div>
    </div>
</x-layouts::auth>