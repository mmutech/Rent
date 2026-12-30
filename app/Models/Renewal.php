<?php

namespace App\Models;

use Database\Factories\RenewalFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class Renewal extends Model
{
    /** @use HasFactory<RenewalFactory> */
    use HasFactory;

    protected static function boot(): void
    {
        parent::boot();

        static::creating(function (self $renewal): void {
            if (empty($renewal->renewal_number)) {
                $renewal->renewal_number = self::generateRenewalNumber();
            }

            if (empty($renewal->status)) {
                $renewal->status = 'Pending';
            }
        });
    }

    protected $fillable = [
        'renewal_number',
        'user_id',
        'booking_id',
        'old_end_date',
        'new_end_date',
        'new_rent_amount',
        'status',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'old_end_date' => 'date:Y-m-d',
            'new_end_date' => 'date:Y-m-d',
            'new_rent_amount' => 'decimal:2',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Booking, $this> */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public static function generateRenewalNumber(): string
    {
        return 'RN-'.Str::upper(Str::ulid());
    }
}
