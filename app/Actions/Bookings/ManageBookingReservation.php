<?php

namespace App\Actions\Bookings;

use App\Models\Booking;
use App\Models\Lease;
use App\Models\Property;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ManageBookingReservation
{
    /**
     * Create a pending booking and place a 30-minute hold on an available property.
     *
     * @param  array<string, mixed>  $attributes
     *
     * @throws ValidationException
     */
    public function createReservation(array $attributes): Booking
    {
        return DB::transaction(function () use ($attributes): Booking {
            $property = Property::query()
                ->whereKey($attributes['property_id'] ?? null)
                ->lockForUpdate()
                ->first();

            if (! $property || $property->status !== Property::STATUS_AVAILABLE) {
                throw ValidationException::withMessages([
                    'property_id' => 'This property is no longer available for reservation.',
                ]);
            }

            $this->assertNoActiveConflict(
                (int) $property->id,
                (string) ($attributes['start_date'] ?? ''),
                (string) ($attributes['end_date'] ?? ''),
                null,
            );

            return Booking::create([
                ...$attributes,
                'status' => Booking::STATUS_PENDING,
                'reservation_expires_at' => now()->addMinutes(Booking::RESERVATION_DURATION_MINUTES),
            ]);
        });
    }

    /**
     * Move a booking reservation to a different property and start a fresh hold window.
     *
     * @throws ValidationException
     */
    public function changeProperty(Booking $booking, int $newPropertyId): void
    {
        DB::transaction(function () use ($booking, $newPropertyId): void {
            $previousPropertyId = (int) $booking->property_id;

            if ($previousPropertyId === $newPropertyId) {
                return;
            }

            $property = Property::query()->whereKey($newPropertyId)->lockForUpdate()->first();

            if (! $property || $property->status !== Property::STATUS_AVAILABLE) {
                throw ValidationException::withMessages([
                    'property_id' => 'This property is no longer available for reservation.',
                ]);
            }

            $startDate = $booking->start_date->format('Y-m-d');
            $endDate = $booking->end_date->format('Y-m-d');

            $this->assertNoActiveConflict((int) $property->id, $startDate, $endDate, $booking->id);

            $attributes = ['property_id' => $property->id];

            if ($booking->status === Booking::STATUS_PENDING) {
                $attributes['reservation_expires_at'] = now()->addMinutes(Booking::RESERVATION_DURATION_MINUTES);
            }

            $booking->forceFill($attributes)->save();
            $this->syncPropertyStatus($previousPropertyId);
        });
    }

    /**
     * Mark unpaid reservations past their window as expired and free their properties.
     *
     * Bookings that already received a completed payment are secured instead of expired.
     */
    public function expireDue(?CarbonInterface $now = null): int
    {
        $now = $now ?? now();

        $candidateIds = Booking::query()
            ->expiredReservations($now)
            ->pluck('id');

        $expiredCount = 0;

        foreach ($candidateIds as $id) {
            $didExpire = DB::transaction(function () use ($id, $now): bool {
                $booking = Booking::query()->whereKey($id)->lockForUpdate()->first();

                if (! $booking || ! $booking->isReservationExpired($now)) {
                    return false;
                }

                if ($booking->hasCompletedPayment()) {
                    $booking->forceFill(['status' => Booking::STATUS_CONFIRMED])->save();

                    return false;
                }

                $booking->forceFill([
                    'status' => Booking::STATUS_EXPIRED,
                    'cancelled_at' => $now->toDateString(),
                    'reservation_expires_at' => null,
                ])->save();

                return true;
            });

            if ($didExpire) {
                $expiredCount++;
            }
        }

        return $expiredCount;
    }

    /**
     * Confirm a pending booking, clearing any unpaid reservation timer.
     *
     * @throws ValidationException
     */
    public function confirm(Booking $booking): void
    {
        $this->expireDue();

        DB::transaction(function () use ($booking): void {
            $locked = Booking::query()->whereKey($booking->id)->lockForUpdate()->firstOrFail();

            if (! in_array($locked->status, [Booking::STATUS_PENDING, Booking::STATUS_CONFIRMED], true)) {
                throw ValidationException::withMessages([
                    'booking' => $locked->status === Booking::STATUS_EXPIRED
                        ? 'This reservation has expired because no payment was completed within '.Booking::RESERVATION_DURATION_MINUTES.' minutes.'
                        : 'Only pending bookings can be confirmed.',
                ]);
            }

            $locked->forceFill([
                'status' => Booking::STATUS_CONFIRMED,
                'confirmed_at' => $locked->confirmed_at ?? now(),
                'reservation_expires_at' => null,
            ])->save();

            $booking->setRawAttributes($locked->getAttributes(), true);
        });
    }

    /**
     * Cancel a booking and release its reservation hold on the property.
     */
    public function cancel(Booking $booking, ?int $updatedBy = null): void
    {
        DB::transaction(function () use ($booking, $updatedBy): void {
            $locked = Booking::query()->whereKey($booking->id)->lockForUpdate()->first();

            if (! $locked || ! in_array($locked->status, [Booking::STATUS_PENDING, Booking::STATUS_CONFIRMED], true)) {
                return;
            }

            $locked->forceFill([
                'status' => Booking::STATUS_CANCELLED,
                'cancelled_at' => $locked->cancelled_at ?? now()->toDateString(),
                'reservation_expires_at' => null,
                'updated_by' => $updatedBy ?? $locked->updated_by,
            ])->save();

            $booking->setRawAttributes($locked->getAttributes(), true);
        });
    }

    /**
     * Secure a booking once payment has been completed so it is never expired for non-payment.
     */
    public function secureWithPayment(int $bookingId): void
    {
        DB::transaction(function () use ($bookingId): void {
            $booking = Booking::query()->whereKey($bookingId)->lockForUpdate()->first();

            if (! $booking || in_array($booking->status, [Booking::STATUS_CANCELLED, Booking::STATUS_EXPIRED], true)) {
                return;
            }

            if ($booking->status === Booking::STATUS_PENDING) {
                $booking->forceFill([
                    'status' => Booking::STATUS_CONFIRMED,
                    'confirmed_at' => now(),
                    'reservation_expires_at' => null,
                ])->save();
            } elseif ($booking->reservation_expires_at !== null) {
                $booking->forceFill(['reservation_expires_at' => null])->save();
            }

            $this->syncPropertyStatus((int) $booking->property_id);
        });
    }

    /**
     * Keep a property's Reserved/Available status aligned with its active bookings.
     */
    public function syncPropertyStatus(int $propertyId, ?CarbonInterface $now = null): void
    {
        $now = $now ?? now();

        $property = Property::query()->whereKey($propertyId)->lockForUpdate()->first();

        if (! $property || in_array($property->status, [Property::STATUS_OCCUPIED, Property::STATUS_UNDER_MAINTENANCE], true)) {
            return;
        }

        $isHeld = Booking::query()
            ->where('property_id', $propertyId)
            ->active($now)
            ->exists();

        if (! $isHeld) {
            $isHeld = Lease::query()
                ->where('status', 'Completed')
                ->whereHas('booking', fn ($query) => $query->where('property_id', $propertyId))
                ->exists();
        }

        $targetStatus = $isHeld ? Property::STATUS_RESERVED : Property::STATUS_AVAILABLE;

        if ($property->status !== $targetStatus) {
            $property->forceFill(['status' => $targetStatus])->save();
        }
    }

    /**
     * @throws ValidationException
     */
    public function assertNoActiveConflict(
        int $propertyId,
        string $startDate,
        string $endDate,
        ?int $ignoreBookingId = null,
    ): void {
        if ($startDate === '' || $endDate === '') {
            return;
        }

        $hasConflict = Booking::query()
            ->where('property_id', $propertyId)
            ->when($ignoreBookingId !== null, fn ($query) => $query->whereKeyNot($ignoreBookingId))
            ->active()
            ->where(function ($query) use ($startDate, $endDate): void {
                $query->where('start_date', '<=', $endDate)
                    ->where('end_date', '>=', $startDate);
            })
            ->exists();

        if ($hasConflict) {
            throw ValidationException::withMessages([
                'property_id' => 'This property is already reserved or booked for the selected dates.',
            ]);
        }
    }
}
