<?php

use App\Models\Lease;
use App\Models\User;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Print Lease')] class extends Component
{
    public Lease $lease;

    public function boot(): void
    {
        abort_unless(auth()->user()?->hasPermissionTo('print-lease'), 403);
    }

    public function mount(Lease $lease): void
    {
        abort_unless(auth()->user()->hasPermissionTo('print-lease'), 403);

        $this->lease = $lease->load([
            'booking.user',
            'booking.agent',
            'booking.property.category',
            'booking.property.createdBy',
            'booking.property.compound.createdBy',
            'createdBy',
        ]);
    }

    public function getLandlordProperty(): ?User
    {
        $candidates = [
            $this->lease->booking?->property?->createdBy,
            $this->lease->booking?->property?->compound?->createdBy,
            $this->lease->createdBy,
        ];

        foreach ($candidates as $candidate) {
            if ($candidate?->hasRole('Landlord')) {
                return $candidate;
            }
        }

        return $candidates[0] ?? $candidates[2];
    }

    public function getPropertyAddressProperty(): string
    {
        $compound = $this->lease->booking?->property?->compound;

        if (! $compound) {
            return 'Address not specified';
        }

        $parts = array_values(array_filter([
            $compound->address,
            $compound->city,
            $compound->state,
            $compound->zip_code,
        ], fn (?string $part): bool => filled($part)));

        return $parts !== [] ? implode(', ', $parts) : 'Address not specified';
    }

    public function getPropertyFeaturesProperty(): string
    {
        $property = $this->lease->booking?->property;

        if (! $property) {
            return '';
        }

        $features = [];

        if ($property->bedrooms !== null) {
            $features[] = $property->bedrooms.' bedroom'.($property->bedrooms === 1 ? '' : 's');
        }

        if ($property->bathrooms !== null) {
            $features[] = $property->bathrooms.' bathroom'.($property->bathrooms === 1 ? '' : 's');
        }

        return implode(', ', $features);
    }

    public function getTermDurationProperty(): string
    {
        $start = $this->lease->booking?->start_date;
        $end = $this->lease->booking?->end_date;

        if (! $start || ! $end || $end->lessThan($start)) {
            return 'Not specified';
        }

        $months = (int) $start->diffInMonths($end);

        if ($months >= 1 && $start->copy()->addMonthsNoOverflow($months)->equalTo($end)) {
            return $months.' month'.($months === 1 ? '' : 's');
        }

        $days = (int) $start->diffInDays($end);

        return $days.' day'.($days === 1 ? '' : 's');
    }

    /**
     * @return array<int, array{role: string, name: string, signed: bool}>
     */
    public function getSignaturePartiesProperty(): array
    {
        $tenant = $this->lease->booking?->user;
        $landlord = $this->landlord;
        $agent = $this->lease->booking?->agent;

        $parties = [
            ['role' => 'Tenant / Lessee', 'name' => $tenant?->name ?? 'N/A', 'signed' => (bool) $this->lease->signed_by_tenant],
            ['role' => 'Landlord / Lessor', 'name' => $landlord?->name ?? 'N/A', 'signed' => (bool) $this->lease->signed_by_landlord],
        ];

        if ($agent !== null || $this->lease->signed_by_agent) {
            $parties[] = ['role' => 'Agent / Representative', 'name' => $agent?->name ?? 'N/A', 'signed' => (bool) $this->lease->signed_by_agent];
        }

        return $parties;
    }

    public function formatMoney(float|string|null $amount): string
    {
        return '₦'.number_format((float) ($amount ?? 0), 2);
    }
};
?>

<div class="lease-print-page w-full">
    <style>
        @page {
            size: A4;
            margin: 14mm 16mm;
        }

        @media print {
            html,
            body {
                height: auto !important;
                min-height: 0 !important;
                overflow: visible !important;
                margin: 0 !important;
                padding: 0 !important;
                background: #ffffff !important;
                color: #111827 !important;
                font-size: 10.5pt !important;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }

            body,
            body > div.h-dvh,
            body > div:has(> main) {
                display: block !important;
                height: auto !important;
                overflow: visible !important;
            }

            body aside,
            [data-flux-sidebar],
            [data-flux-sidebar-backdrop],
            [data-flux-header],
            [data-print-hide],
            .lease-print-toolbar,
            [data-flux-toast],
            [data-flux-toast-group],
            ui-toast-group,
            ui-toast,
            dialog {
                display: none !important;
            }

            main,
            [data-flux-main] {
                display: block !important;
                height: auto !important;
                min-height: 0 !important;
                overflow: visible !important;
                margin: 0 !important;
                padding: 0 !important;
            }

            main > div,
            [data-flux-main] > div {
                max-width: none !important;
                width: 100% !important;
                margin: 0 !important;
                padding: 0 !important;
            }

            .lease-print-page {
                margin: 0 !important;
                padding: 0 !important;
            }

            .lease-document {
                max-width: none !important;
                width: 100% !important;
                margin: 0 !important;
                padding: 0 !important;
                border: 0 !important;
                border-radius: 0 !important;
                box-shadow: none !important;
                background: #ffffff !important;
                color: #111827 !important;
            }

            .lease-document * {
                color: #111827 !important;
                box-shadow: none !important;
            }

            .lease-avoid-break {
                break-inside: avoid;
                page-break-inside: avoid;
            }

            .lease-terms {
                white-space: pre-line !important;
            }

            .lease-grid-2 {
                grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
                gap: 0.85rem !important;
            }

            .lease-detail-table {
                display: table !important;
                table-layout: fixed;
                width: 100% !important;
            }

            .lease-detail-table tbody {
                display: table-row-group !important;
            }

            .lease-detail-table tr {
                display: table-row !important;
                padding: 0 !important;
            }

            .lease-detail-table th {
                display: table-cell !important;
                width: 32% !important;
                padding: 0.45rem 0.75rem 0.45rem 0 !important;
            }

            .lease-detail-table td {
                display: table-cell !important;
                width: auto !important;
                padding: 0.45rem 0 !important;
            }

            .lease-section-title {
                break-after: avoid;
                page-break-after: avoid;
            }
        }

        @media screen and (max-width: 639px) {
            .lease-detail-table,
            .lease-detail-table tbody,
            .lease-detail-table tr,
            .lease-detail-table th,
            .lease-detail-table td {
                display: block;
                width: 100% !important;
            }

            .lease-detail-table tr {
                padding: 0.55rem 0 !important;
            }

            .lease-detail-table th {
                padding: 0 0 0.15rem 0 !important;
            }

            .lease-detail-table td {
                padding: 0 !important;
            }
        }
    </style>

    @php
        $booking = $lease->booking;
        $property = $booking?->property;
        $tenant = $booking?->user;
        $agent = $booking?->agent;
        $landlord = $this->landlord;
    @endphp

    <div class="lease-print-toolbar mx-auto mb-3 flex w-full max-w-4xl flex-col gap-3 rounded-xl border border-neutral-200 bg-white p-3 dark:border-neutral-700 dark:bg-slate-900 sm:mb-4 sm:flex-row sm:items-center sm:justify-between sm:p-4">
        <div class="flex flex-wrap items-center gap-1 sm:gap-2">
            @can('view-lease')
                <flux:button variant="ghost" icon="arrow-left" size="sm" :href="route('lease.show', $lease)">Back to Lease</flux:button>
            @else
                <flux:button variant="ghost" icon="arrow-left" size="sm" :href="route('profile.edit')">Back to Profile</flux:button>
            @endcan
            @can('update-lease')
                <flux:button variant="ghost" icon="pencil-square" size="sm" :href="route('lease.edit', $lease)">Edit</flux:button>
            @endcan
        </div>
        <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:gap-4">
            <span class="text-xs text-neutral-500 dark:text-neutral-400">Print or choose &ldquo;Save as PDF&rdquo; in the print dialog.</span>
            <flux:button variant="primary" icon="printer" size="sm" class="w-full justify-center sm:w-auto" data-test="print-lease-button" onclick="window.print()">Print / Save PDF</flux:button>
        </div>
    </div>

    <article class="lease-document mx-auto w-full max-w-4xl rounded-xl border border-neutral-200 bg-white p-4 text-neutral-900 shadow-sm sm:p-6 md:p-8 lg:p-10 dark:border-neutral-700" style="overflow-wrap: anywhere;">
        <header class="flex flex-col gap-4 border-b border-neutral-300 pb-5 sm:flex-row sm:items-start sm:justify-between sm:pb-6">
            <div class="min-w-0">
                <p class="text-xs font-semibold uppercase tracking-widest text-neutral-500">Rental Agreement</p>
                <h1 class="mt-1 text-xl font-bold tracking-tight text-neutral-900 sm:text-2xl">LEASE AGREEMENT</h1>
                <p class="mt-2 text-xs font-medium text-neutral-700 sm:text-sm">Reference: <span class="font-mono">{{ $lease->reference_number }}</span></p>
            </div>
            <div class="shrink-0 text-left sm:text-right">
                <span class="inline-block rounded border border-neutral-300 px-2.5 py-0.5 text-xs font-semibold uppercase tracking-wider text-neutral-800">
                    {{ $lease->status }}
                </span>
                <p class="mt-2 text-xs text-neutral-600">Date Issued: {{ $lease->created_at?->format('F j, Y') }}</p>
                <p class="text-xs text-neutral-600">Lease Type: {{ $lease->lease_type }}</p>
            </div>
        </header>

        <section class="mt-5 sm:mt-6">
            <h2 class="lease-section-title text-sm font-bold uppercase tracking-wider text-neutral-800">1. Parties to this Agreement</h2>
            <div class="lease-grid-2 mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2 sm:gap-4">
                <div class="lease-avoid-break min-w-0 rounded-lg border border-neutral-200 bg-white dark:bg-transparent p-3 sm:p-4">
                    <p class="text-xs font-semibold uppercase tracking-wider text-neutral-500">Landlord / Lessor</p>
                    <p class="mt-1 text-base font-bold text-neutral-900">{{ $landlord?->name ?? 'N/A' }}</p>
                    <div class="mt-2 space-y-0.5 text-xs text-neutral-700">
                        @if($landlord?->phone)<p>Phone: {{ $landlord->phone }}</p>@endif
                        @if($landlord?->email)<p>Email: {{ $landlord->email }}</p>@endif
                        @if($landlord?->address)<p>Address: {{ $landlord->address }}</p>@endif
                    </div>
                </div>
                <div class="lease-avoid-break min-w-0 rounded-lg border border-neutral-200 bg-white dark:bg-transparent p-3 sm:p-4">
                    <p class="text-xs font-semibold uppercase tracking-wider text-neutral-500">Tenant / Lessee</p>
                    <p class="mt-1 text-base font-bold text-neutral-900">{{ $tenant?->name ?? 'N/A' }}</p>
                    <div class="mt-2 space-y-0.5 text-xs text-neutral-700">
                        @if($tenant?->phone)<p>Phone: {{ $tenant->phone }}</p>@endif
                        @if($tenant?->email)<p>Email: {{ $tenant->email }}</p>@endif
                        @if($tenant?->address)<p>Address: {{ $tenant->address }}</p>@endif
                    </div>
                </div>
                @if($agent)
                    <div class="lease-avoid-break min-w-0 rounded-lg border border-neutral-200 bg-white dark:bg-transparent p-3 sm:col-span-2 sm:p-4">
                        <p class="text-xs font-semibold uppercase tracking-wider text-neutral-500">Agent / Broker</p>
                        <p class="mt-1 text-sm font-bold text-neutral-900">{{ $agent->name }}</p>
                        <div class="mt-1 flex flex-col gap-x-6 gap-y-0.5 text-xs text-neutral-700 sm:flex-row sm:flex-wrap">
                            @if($agent->phone)<p>Phone: {{ $agent->phone }}</p>@endif
                            @if($agent->email)<p>Email: {{ $agent->email }}</p>@endif
                        </div>
                    </div>
                @endif
            </div>
        </section>

        <section class="mt-5 sm:mt-6">
            <h2 class="lease-section-title text-sm font-bold uppercase tracking-wider text-neutral-800">2. Leased Premises and Rental Terms</h2>
            <table class="lease-detail-table mt-2 w-full border-collapse text-sm sm:mt-3">
                <tbody>
                    <tr class="block border-b border-neutral-200 sm:table-row">
                        <th scope="row" class="w-full text-left align-top text-xs font-semibold uppercase tracking-wider text-neutral-500 sm:w-1/3 sm:py-2 sm:pr-4">Property</th>
                        <td class="align-top font-medium text-neutral-900 sm:py-2">
                            {{ $property?->title ?? 'N/A' }}
                            @if($property?->category)
                                <span class="text-neutral-600">({{ $property->category->name }})</span>
                            @endif
                        </td>
                    </tr>
                    <tr class="block border-b border-neutral-200 sm:table-row">
                        <th scope="row" class="w-full text-left align-top text-xs font-semibold uppercase tracking-wider text-neutral-500 sm:w-1/3 sm:py-2 sm:pr-4">Property Address</th>
                        <td class="align-top font-medium text-neutral-900 sm:py-2">{{ $this->propertyAddress }}</td>
                    </tr>
                    @if($this->propertyFeatures !== '')
                        <tr class="block border-b border-neutral-200 sm:table-row">
                            <th scope="row" class="w-full text-left align-top text-xs font-semibold uppercase tracking-wider text-neutral-500 sm:w-1/3 sm:py-2 sm:pr-4">Features</th>
                            <td class="align-top font-medium text-neutral-900 sm:py-2">{{ $this->propertyFeatures }}</td>
                        </tr>
                    @endif
                    <tr class="block border-b border-neutral-200 sm:table-row">
                        <th scope="row" class="w-full text-left align-top text-xs font-semibold uppercase tracking-wider text-neutral-500 sm:w-1/3 sm:py-2 sm:pr-4">Booking Reference</th>
                        <td class="align-top font-medium text-neutral-900 sm:py-2">{{ $booking?->booking_reference ?? 'N/A' }}</td>
                    </tr>
                    <tr class="block border-b border-neutral-200 sm:table-row">
                        <th scope="row" class="w-full text-left align-top text-xs font-semibold uppercase tracking-wider text-neutral-500 sm:w-1/3 sm:py-2 sm:pr-4">Lease Term</th>
                        <td class="align-top font-medium text-neutral-900 sm:py-2">
                            {{ $booking?->start_date?->format('F j, Y') ?? 'N/A' }} &ndash; {{ $booking?->end_date?->format('F j, Y') ?? 'N/A' }}
                            <span class="text-neutral-600">({{ $this->termDuration }})</span>
                        </td>
                    </tr>
                    <tr class="block border-b border-neutral-200 sm:table-row">
                        <th scope="row" class="w-full text-left align-top text-xs font-semibold uppercase tracking-wider text-neutral-500 sm:w-1/3 sm:py-2 sm:pr-4">Monthly Rent</th>
                        <td class="align-top font-bold text-neutral-900 sm:py-2">{{ $this->formatMoney($property?->amount) }}</td>
                    </tr>
                    <tr class="block border-b border-neutral-200 sm:table-row">
                        <th scope="row" class="w-full text-left align-top text-xs font-semibold uppercase tracking-wider text-neutral-500 sm:w-1/3 sm:py-2 sm:pr-4">Payment Frequency</th>
                        <td class="align-top font-medium text-neutral-900 sm:py-2">{{ $lease->payment_frequency }}</td>
                    </tr>
                    <tr class="block border-b border-neutral-200 sm:table-row">
                        <th scope="row" class="w-full text-left align-top text-xs font-semibold uppercase tracking-wider text-neutral-500 sm:w-1/3 sm:py-2 sm:pr-4">Total Rent for Term</th>
                        <td class="align-top font-bold text-neutral-900 sm:py-2">{{ $this->formatMoney($booking?->total_price) }}</td>
                    </tr>
                </tbody>
            </table>
        </section>

        <section class="mt-5 sm:mt-6">
            <h2 class="lease-section-title text-sm font-bold uppercase tracking-wider text-neutral-800">3. Terms and Conditions</h2>
            <div class="lease-terms mt-3 whitespace-pre-line rounded-lg border border-neutral-200 bg-white dark:bg-transparent p-3 text-sm leading-relaxed text-neutral-800 sm:p-4">{{ $lease->terms_and_conditions ?: 'No specific terms and conditions have been recorded for this lease agreement.' }}</div>
        </section>

        @if(filled($lease->notes))
            <section class="lease-avoid-break mt-5 sm:mt-6">
                <h2 class="lease-section-title text-sm font-bold uppercase tracking-wider text-neutral-800">4. Additional Notes</h2>
                <p class="mt-3 whitespace-pre-line text-sm leading-relaxed text-neutral-800">{{ $lease->notes }}</p>
            </section>
        @endif

        <section class="mt-6 sm:mt-8">
            <h2 class="lease-section-title text-sm font-bold uppercase tracking-wider text-neutral-800">Signatures</h2>
            <p class="mt-2 text-xs leading-relaxed text-neutral-600">
                By signing below, the parties acknowledge that they have read, understood, and agreed to the terms and conditions of this lease agreement.
            </p>
            <div class="lease-grid-2 mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2 sm:gap-5">
                @foreach($this->signatureParties as $party)
                    <div wire:key="signature-party-{{ \Illuminate\Support\Str::slug($party['role']) }}" class="lease-avoid-break min-w-0 rounded-lg border border-neutral-200 bg-white dark:bg-transparent p-3 sm:p-4">
                        <p class="text-xs font-semibold uppercase tracking-wider text-neutral-500">{{ $party['role'] }}</p>
                        <div class="h-14 sm:h-16"></div>
                        <div class="border-b border-neutral-700"></div>
                        <p class="mt-2 text-sm font-semibold text-neutral-900">{{ $party['name'] }}</p>
                        <p class="mt-2 text-xs text-neutral-600">
                            Status: <span class="font-semibold text-neutral-900">{{ $party['signed'] ? 'Signed' : 'Pending signature' }}</span>
                        </p>
                        <p class="mt-2 flex flex-wrap items-center gap-2 text-xs text-neutral-600">
                            <span>Date:</span>
                            <span class="inline-block h-3 w-28 border-b border-neutral-500 sm:w-32"></span>
                        </p>
                    </div>
                @endforeach
            </div>
        </section>

        <footer class="mt-6 flex flex-col gap-1 border-t border-neutral-200 pt-3 text-xs text-neutral-500 sm:mt-8 sm:flex-row sm:items-center sm:justify-between">
            <span>{{ config('app.name', 'Rent') }} &mdash; Lease Agreement</span>
            <span class="font-mono">{{ $lease->reference_number }}</span>
        </footer>
    </article>

    @script
    <script>
        setTimeout(() => window.print(), 500)
    </script>
    @endscript
</div>
