<?php

namespace App\Models;

use App\Actions\Bookings\ManageBookingReservation;
use App\Actions\Leases\GenerateLeaseForBooking;
use Carbon\CarbonInterface;
use Database\Factories\PaymentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class Payment extends Model
{
    /** @use HasFactory<PaymentFactory> */
    use HasFactory;

    public const STATUS_PENDING = 'Pending';

    public const STATUS_COMPLETED = 'Completed';

    public const STATUS_FAILED = 'Failed';

    protected static function booted(): void
    {
        static::creating(function (self $payment): void {
            if (empty($payment->reference_number)) {
                $payment->reference_number = self::generateReferenceNumber();
            }

            if (empty($payment->status)) {
                $payment->status = self::STATUS_PENDING;
            }
        });

        static::saved(function (self $payment): void {
            if ($payment->status === self::STATUS_COMPLETED && ($payment->wasRecentlyCreated || $payment->wasChanged(['status', 'booking_id']))) {
                app(ManageBookingReservation::class)->secureWithPayment((int) $payment->booking_id);
                app(GenerateLeaseForBooking::class)->handle((int) $payment->booking_id, null, $payment->reference_number);

                $booking = Booking::query()->whereKey($payment->booking_id)->first(['id', 'status']);

                if ($booking && in_array($booking->status, [Booking::STATUS_CANCELLED, Booking::STATUS_EXPIRED], true)) {
                    $warning = 'WARNING: Payment settled after the booking became '.$booking->status.' — review for refund.';

                    if (! str_contains((string) $payment->notes, 'review for refund')) {
                        $payment->forceFill(['notes' => trim(((string) $payment->notes).' '.$warning)])->saveQuietly();
                    }
                }
            }
        });
    }

    protected $fillable = [
        'reference_number',
        'booking_id',
        'user_id',
        'payment_provider_id',
        'payment_method',
        'amount',
        'notes',
        'status',
        'gateway_reference',
        'gateway_response',
        'paid_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'gateway_response' => 'array',
            'paid_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Booking, $this> */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<PaymentProvider, $this> */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(PaymentProvider::class, 'payment_provider_id');
    }

    /**
     * Mark a verified payment as completed exactly once, securing its booking.
     *
     * @param  array<string, mixed>  $gatewayResponse
     */
    public function markAsCompleted(?string $gatewayReference = null, array $gatewayResponse = [], ?CarbonInterface $paidAt = null): void
    {
        if ($this->status === self::STATUS_COMPLETED) {
            return;
        }

        $this->forceFill([
            'status' => self::STATUS_COMPLETED,
            'paid_at' => $paidAt ?? now(),
            'gateway_reference' => $gatewayReference ?? $this->gateway_reference,
            'gateway_response' => $gatewayResponse !== [] ? $gatewayResponse : $this->gateway_response,
        ])->save();
    }

    public static function generateReferenceNumber(): string
    {
        return 'PAY-'.Str::upper(Str::ulid());
    }
}
