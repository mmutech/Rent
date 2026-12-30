<?php

namespace App\Models;

use Database\Factories\CompoundFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Compound extends Model
{
    /** @use HasFactory<CompoundFactory> */
    use HasFactory;

    protected $fillable = [
        'name',
        'address',
        'description',
        'fence_walled',
        'gated',
        'security_guard',
        'cctv',
        'street_lights',
        'playground',
        'total_properties',
        'latitude',
        'longitude',
        'google_map_url',
        'landmark',
        'city',
        'state',
        'zip_code',
        'is_active',
        'created_by',
        'updated_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'fence_walled' => 'boolean',
            'gated' => 'boolean',
            'security_guard' => 'boolean',
            'cctv' => 'boolean',
            'street_lights' => 'boolean',
            'playground' => 'boolean',
            'total_properties' => 'integer',
            'latitude' => 'decimal:2',
            'longitude' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    /** @return HasMany<Property, $this> */
    public function properties(): HasMany
    {
        return $this->hasMany(Property::class);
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
}
