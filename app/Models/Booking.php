<?php

namespace App\Models;

use App\Actions\Bookings\ManageBookingReservation;
use Carbon\CarbonInterface;
use Database\Factories\BookingFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class Booking extends Model
{
    /** @use HasFactory<BookingFactory> */
    use HasFactory;

    public const STATUS_PENDING = 'Pending';

    public const STATUS_CONFIRMED = 'Confirmed';

    public const STATUS_CANCELLED = 'Cancelled';

    public const STATUS_EXPIRED = 'Expired';

    public const RESERVATION_DURATION_MINUTES = 30;

    /**
     * Boot the model.
     */
    protected static function booted(): void
    {
        static::creating(function (self $booking): void {
            if (empty($booking->booking_reference)) {
                $booking->booking_reference = self::generateBookingReference();
            }

            if (empty($booking->status)) {
                $booking->status = self::STATUS_PENDING;
            }
        });

        static::saving(function (self $booking): void {
            if ($booking->status === self::STATUS_PENDING) {
                if (empty($booking->reservation_expires_at)) {
                    $booking->reservation_expires_at = now()->addMinutes(self::RESERVATION_DURATION_MINUTES);
                }
            } else {
                $booking->reservation_expires_at = null;
            }

            if ($booking->status === self::STATUS_CONFIRMED && empty($booking->confirmed_at)) {
                $booking->confirmed_at = now();
            }

            if ($booking->status === self::STATUS_CANCELLED && empty($booking->cancelled_at)) {
                $booking->cancelled_at = now();
            }
        });

        static::created(function (self $booking): void {
            app(ManageBookingReservation::class)->syncPropertyStatus((int) $booking->property_id);
        });

        static::updated(function (self $booking): void {
            if ($booking->wasChanged(['status', 'property_id', 'reservation_expires_at'])) {
                $reservations = app(ManageBookingReservation::class);
                $reservations->syncPropertyStatus((int) $booking->property_id);

                if ($booking->wasChanged('property_id') && $booking->getOriginal('property_id') !== null) {
                    $reservations->syncPropertyStatus((int) $booking->getOriginal('property_id'));
                }
            }
        });

        static::deleted(function (self $booking): void {
            app(ManageBookingReservation::class)->syncPropertyStatus((int) $booking->property_id);
        });
    }

    protected $fillable = [
        'booking_reference',
        'user_id',
        'property_id',
        'agent_id',
        'start_date',
        'end_date',
        'total_price',
        'notes',
        'status',
        'reservation_expires_at',
        'confirmed_at',
        'cancelled_at',
        'updated_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'start_date' => 'date:Y-m-d',
            'end_date' => 'date:Y-m-d',
            'reservation_expires_at' => 'datetime',
            'confirmed_at' => 'date:Y-m-d',
            'cancelled_at' => 'date:Y-m-d',
            'total_price' => 'decimal:2',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Property, $this> */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class, 'property_id');
    }

    /** @return BelongsTo<User, $this> */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'agent_id');
    }

    /** @return BelongsTo<User, $this> */
    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * Get the payments associated with the booking.
     *
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * Get the invoice associated with the booking.
     *
     * @return HasOne<Invoice, $this>
     */
    public function invoice(): HasOne
    {
        return $this->hasOne(Invoice::class);
    }

    /**
     * Get the lease/contract associated with the booking.
     *
     * @return HasOne<Lease, $this>
     */
    public function lease(): HasOne
    {
        return $this->hasOne(Lease::class);
    }

    /**
     * Bookings that currently hold the property (confirmed or unexpired reservation).
     *
     * @param  Builder<Booking>  $query
     * @return Builder<Booking>
     */
    public function scopeActive(Builder $query, ?CarbonInterface $now = null): Builder
    {
        $now = $now ?? now();

        return $query->where(function (Builder $query) use ($now): void {
            $query->where('status', self::STATUS_CONFIRMED)
                ->orWhere(function (Builder $query) use ($now): void {
                    $query->where('status', self::STATUS_PENDING)
                        ->where('reservation_expires_at', '>', $now);
                });
        });
    }

    /**
     * Unpaid pending reservations past their expiry window.
     *
     * @param  Builder<Booking>  $query
     * @return Builder<Booking>
     */
    public function scopeExpiredReservations(Builder $query, ?CarbonInterface $now = null): Builder
    {
        return $query->where('status', self::STATUS_PENDING)
            ->whereNotNull('reservation_expires_at')
            ->where('reservation_expires_at', '<=', $now ?? now());
    }

    public function isReservationExpired(?CarbonInterface $now = null): bool
    {
        return $this->status === self::STATUS_PENDING
            && $this->reservation_expires_at !== null
            && $this->reservation_expires_at->lte($now ?? now());
    }

    public function remainingReservationSeconds(?CarbonInterface $now = null): int
    {
        if ($this->reservation_expires_at === null) {
            return 0;
        }

        return max(0, (int) ($now ?? now())->diffInSeconds($this->reservation_expires_at, false));
    }

    public function hasCompletedPayment(): bool
    {
        return $this->payments()->where('status', Payment::STATUS_COMPLETED)->exists();
    }

    public function isPayable(): bool
    {
        if ($this->status === self::STATUS_CONFIRMED) {
            return true;
        }

        return $this->status === self::STATUS_PENDING && ! $this->isReservationExpired();
    }

    public function remainingBalance(): float
    {
        $paid = (float) $this->payments()->where('status', Payment::STATUS_COMPLETED)->sum('amount');

        return max(0, round(((float) $this->total_price) - $paid, 2));
    }

    public static function generateBookingReference(): string
    {
        return 'BR-'.Str::upper(Str::ulid());
    }
}
