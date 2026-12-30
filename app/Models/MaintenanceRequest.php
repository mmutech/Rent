<?php

namespace App\Models;

use Database\Factories\MaintenanceRequestFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class MaintenanceRequest extends Model
{
    /** @use HasFactory<MaintenanceRequestFactory> */
    use HasFactory;

    protected $fillable = [
        'request_number',
        'unit_id',
        'user_id',
        'request_type',
        'description',
        'priority',
        'status',
        'request_date',
        'completion_date',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'request_date' => 'date:Y-m-d',
            'completion_date' => 'date:Y-m-d',
        ];
    }

    protected static function boot(): void
    {
        parent::boot();

        static::creating(function (self $request): void {
            if (empty($request->request_number)) {
                $request->request_number = self::generateRequestNumber();
            }

            if (empty($request->status)) {
                $request->status = 'Pending';
            }
        });
    }

    /** @return BelongsTo<Property, $this> */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class, 'unit_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function generateRequestNumber(): string
    {
        return 'MR-'.Str::upper(Str::ulid());
    }
}
