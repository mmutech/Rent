<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-slate-100 text-slate-900 antialiased dark:bg-slate-950 dark:text-slate-100">
        <div class="relative flex min-h-svh w-full items-center justify-center overflow-x-hidden p-4 sm:p-6 lg:p-8">
            <div class="pointer-events-none absolute inset-0 bg-[radial-gradient(circle_at_top_left,_rgba(30,58,138,0.16),_transparent_35%),radial-gradient(circle_at_bottom_right,_rgba(15,23,42,0.10),_transparent_30%)] dark:bg-[radial-gradient(circle_at_top_left,_rgba(59,130,246,0.14),_transparent_30%)]"></div>

            <div class="relative grid w-full max-w-5xl grid-cols-1 overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-xl shadow-slate-200/60 dark:border-slate-800 dark:bg-slate-900 dark:shadow-black/20 lg:grid-cols-2">
                <div class="hidden flex-col justify-between bg-[#102a63] p-10 text-white lg:flex">
                    <div>
                        <a href="{{ route('home') }}" class="inline-flex items-center gap-3" wire:navigate>
                            <span class="flex h-12 w-12 items-center justify-center rounded-xl bg-white/10 ring-1 ring-white/15">
                                <x-app-logo-icon class="size-8 text-white" />
                            </span>
                            <div>
                                <p class="text-lg font-semibold tracking-tight">Rent Manager</p>
                                <p class="text-sm text-blue-100/80">Property operations, simplified</p>
                            </div>
                        </a>

                        <div class="mt-14 max-w-md">
                            <p class="text-sm font-medium uppercase tracking-[0.2em] text-blue-100/70">Welcome back</p>
                            <h1 class="mt-4 text-4xl font-semibold leading-tight">Manage properties, tenants, and payments in one place.</h1>
                            <p class="mt-4 text-base leading-7 text-blue-100/85">A clean workspace for bookings, leases, invoices, and maintenance tracking.</p>
                        </div>
                    </div>

                    <div class="space-y-3 text-sm text-blue-100/85">
                        <div class="flex items-center gap-3"><span class="h-1.5 w-1.5 rounded-full bg-blue-200"></span><span>Track occupancy and bookings</span></div>
                        <div class="flex items-center gap-3"><span class="h-1.5 w-1.5 rounded-full bg-blue-200"></span><span>Monitor payments and invoices</span></div>
                        <div class="flex items-center gap-3"><span class="h-1.5 w-1.5 rounded-full bg-blue-200"></span><span>Keep maintenance requests organized</span></div>
                    </div>
                </div>

                <div class="flex min-w-0 items-center justify-center p-5 sm:p-8 lg:p-10">
                    <div class="w-full max-w-md">
                        <a href="{{ route('home') }}" class="mb-8 inline-flex items-center gap-3 lg:hidden" wire:navigate>
                            <span class="flex h-11 w-11 items-center justify-center rounded-xl bg-[#102a63] text-white shadow-sm">
                                <x-app-logo-icon class="size-7 text-white" />
                            </span>
                            <span class="text-base font-semibold text-slate-900 dark:text-white">Rent Manager</span>
                        </a>

                        {{ $slot }}
                    </div>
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
