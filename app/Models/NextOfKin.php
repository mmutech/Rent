<?php

namespace App\Models;

use Database\Factories\NextOfKinFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NextOfKin extends Model
{
    /** @use HasFactory<NextOfKinFactory> */
    use HasFactory;

    protected $table = 'next_of_kin';

    protected $fillable = [
        'user_id',
        'name',
        'relationship',
        'phone_number',
        'email',
        'address',
        'nin',
        'is_verified',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_verified' => 'boolean',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function verifyIdentification(): self
    {
        $this->forceFill(['is_verified' => true])->save();

        return $this;
    }
}
