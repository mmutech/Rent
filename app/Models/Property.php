<?php

namespace App\Models;

use Database\Factories\PropertyFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Property extends Model
{
    /** @use HasFactory<PropertyFactory> */
    use HasFactory;

    public const STATUS_AVAILABLE = 'Available';

    public const STATUS_RESERVED = 'Reserved';

    public const STATUS_OCCUPIED = 'Occupied';

    public const STATUS_UNDER_MAINTENANCE = 'Under_Maintenance';

    protected $fillable = [
        'compound_id',
        'category_id',
        'title',
        'description',
        'amount',
        'bedrooms',
        'bathrooms',
        'kitchens',
        'living_rooms',
        'parking_spaces',
        'status',
        'created_by',
        'updated_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'bedrooms' => 'integer',
            'bathrooms' => 'integer',
            'kitchens' => 'integer',
            'living_rooms' => 'integer',
            'parking_spaces' => 'integer',
        ];
    }

    /** @return BelongsTo<PropertyCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(PropertyCategory::class, 'category_id');
    }

    /** @return BelongsTo<Compound, $this> */
    public function compound(): BelongsTo
    {
        return $this->belongsTo(Compound::class, 'compound_id');
    }

    /** @return HasMany<Booking, $this> */
    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class, 'property_id');
    }

    /** @return HasOne<Booking, $this> */
    public function booking(): HasOne
    {
        return $this->hasOne(Booking::class, 'property_id')->latestOfMany();
    }

    /** @return HasMany<MaintenanceRequest, $this> */
    public function maintenanceRequests(): HasMany
    {
        return $this->hasMany(MaintenanceRequest::class, 'unit_id');
    }

    /** @return HasMany<Review, $this> */
    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    /** @return HasMany<PropertyImage, $this> */
    public function images(): HasMany
    {
        return $this->hasMany(PropertyImage::class, 'property_id');
    }

    /**
     * Agents assigned to manage this property. An agent can manage multiple properties.
     *
     * @return BelongsToMany<User, $this>
     */
    public function agents(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'agent_property', 'property_id', 'agent_id')
            ->withTimestamps();
    }

    /** @return HasOne<PropertyImage, $this> */
    public function primaryImage(): HasOne
    {
        return $this->hasOne(PropertyImage::class, 'property_id')->where('is_primary', true);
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
