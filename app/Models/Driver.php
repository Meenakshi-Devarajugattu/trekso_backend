<?php

namespace App\Models;


use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Driver extends Model
{
    use HasFactory;

    public const UPDATED_AT = null;

    protected $fillable = [
        'user_id',
        'driver_code',
        'license_number',
        'license_expiry',
        'experience_years',
        'availability_status',
    ];

    protected function casts(): array
    {
        return [
            'license_expiry' => 'date',
            'experience_years' => 'integer',
        ];
    }

    // A driver belongs to one user.
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    // A driver can handle multiple trips.
    public function trips(): HasMany
    {
        return $this->hasMany(Trip::class);
    }

    public function latestTrip(): HasOne
    {
        return $this->hasOne(Trip::class)->latestOfMany('trip_date');
    }

    public function assignedBus(): HasOne
    {
        return $this->hasOne(Bus::class, 'driver_id');
    }

    // A driver can verify multiple boarding records.
    public function boardingRecords(): HasMany
    {
        return $this->hasMany(
            BoardingRecord::class,
            'verified_by'
        );
    }
}
