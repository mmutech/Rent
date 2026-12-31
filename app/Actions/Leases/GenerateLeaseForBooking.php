<?php

namespace App\Actions\Leases;

use App\Models\Booking;
use App\Models\Lease;
use Illuminate\Support\Facades\DB;

class GenerateLeaseForBooking
{
    /**
     * Idempotently generate a draft lease for a booking once payment succeeds.
     */
    public function handle(int $bookingId, ?int $createdBy = null, ?string $paymentReference = null): ?Lease
    {
        return DB::transaction(function () use ($bookingId, $createdBy, $paymentReference): ?Lease {
            $booking = Booking::query()
                ->with(['property'])
                ->whereKey($bookingId)
                ->lockForUpdate()
                ->first();

            if (! $booking || in_array($booking->status, [Booking::STATUS_CANCELLED, Booking::STATUS_EXPIRED], true)) {
                return null;
            }

            $existingLease = Lease::query()
                ->where('booking_id', $booking->id)
                ->first();

            if ($existingLease !== null) {
                return $existingLease;
            }

            return Lease::create([
                'booking_id' => $booking->id,
                'lease_type' => 'Rental',
                'status' => 'Draft',
                'payment_frequency' => 'Monthly',
                'terms_and_conditions' => $this->defaultTerms($booking),
                'notes' => filled($paymentReference)
                    ? 'Automatically generated after successful payment (Payment Ref: '.$paymentReference.').'
                    : 'Automatically generated after successful payment.',
                'created_by' => auth()->id() ?? $createdBy ?? $booking->agent_id ?? $booking->user_id,
            ]);
        });
    }

    private function defaultTerms(Booking $booking): string
    {
        $propertyTitle = $booking->property->title ?? 'the rented property';
        $startDate = $booking->start_date->format('F j, Y');
        $endDate = $booking->end_date->format('F j, Y');
        $totalRent = '₦'.number_format((float) $booking->total_price, 2);

        return implode("\n", [
            "1. The Tenant agrees to lease {$propertyTitle} from the Landlord for the term commencing on {$startDate} and ending on {$endDate}.",
            "2. The total rent payable for the lease term is {$totalRent}, payable Monthly as stated in this agreement.",
            '3. The Tenant shall use the property for lawful residential purposes only and shall keep it in good condition, fair wear and tear excepted.',
            '4. This agreement is binding on the parties upon execution by the Tenant and the Landlord.',
        ]);
    }
}
