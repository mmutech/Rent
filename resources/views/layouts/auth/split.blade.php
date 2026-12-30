<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-slate-100 text-slate-900 antialiased dark:bg-slate-950 dark:text-slate-100">
        <div class="relative grid min-h-svh w-full grid-cols-1 lg:grid-cols-2">
            <div class="hidden flex-col justify-between bg-[#102a63] p-10 text-white lg:flex">
                <a href="{{ route('home') }}" class="inline-flex items-center gap-3 text-lg font-medium" wire:navigate>
                    <span class="flex h-10 w-10 items-center justify-center rounded-lg bg-white/10 ring-1 ring-white/15">
                        <x-app-logo-icon class="size-7 text-white" />
                    </span>
                    <span>{{ config('app.name', 'Laravel') }}</span>
                </a>

                @php
                    [$message, $author] = str(Illuminate\Foundation\Inspiring::quotes()->random())->explode('-');
                @endphp

                <div class="mt-auto">
                    <blockquote class="space-y-2">
                        <flux:heading size="lg">&ldquo;{{ trim($message) }}&rdquo;</flux:heading>
                        <footer><flux:heading>{{ trim($author) }}</flux:heading></footer>
                    </blockquote>
                </div>
            </div>

            <div class="flex w-full min-w-0 items-center justify-center p-6 sm:p-10">
                <div class="flex w-full max-w-md flex-col gap-6">
                    <a href="{{ route('home') }}" class="z-20 flex flex-col items-center gap-2 font-medium lg:hidden" wire:navigate>
                        <span class="flex h-11 w-11 items-center justify-center rounded-xl bg-[#102a63] text-white">
                            <x-app-logo-icon class="size-7 text-white" />
                        </span>
                        <span class="sr-only">{{ config('app.name', 'Laravel') }}</span>
                    </a>

                    {{ $slot }}
                </div>
            </div>
        </div>

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
