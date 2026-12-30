<?php

namespace App\Models;

use Database\Factories\LeaseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class Lease extends Model
{
    /** @use HasFactory<LeaseFactory> */
    use HasFactory;

    protected static function boot(): void
    {
        parent::boot();

        static::creating(function (self $lease): void {
            if (empty($lease->reference_number)) {
                $lease->reference_number = self::generateLeaseReference();
            }

            if (empty($lease->status)) {
                $lease->status = 'Draft';
            }
        });
    }

    protected $fillable = [
        'booking_id',
        'reference_number',
        'lease_type',
        'terms_and_conditions',
        'signed_by_tenant',
        'signed_by_agent',
        'signed_by_landlord',
        'notes',
        'status',
        'payment_frequency',
        'created_by',
        'updated_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'signed_by_tenant' => 'boolean',
            'signed_by_agent' => 'boolean',
            'signed_by_landlord' => 'boolean',
        ];
    }

    /** @return BelongsTo<Booking, $this> */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /** @return BelongsTo<User, $this> */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public static function generateLeaseReference(): string
    {
        return 'LR-'.Str::upper(Str::ulid());
    }
}
