<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Bus extends Model
{
    use HasFactory;

    public const UPDATED_AT = null;

    protected $fillable = [
        'bus_number',
        'registration_number',
        'bus_model',
        'seating_capacity',
        'bus_status',
        'driver_id',
    ];

    protected function casts(): array
    {
        return [
            'seating_capacity' => 'integer',
        ];
    }

    public function trips(): HasMany
    {
        return $this->hasMany(Trip::class);
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }

    public function latestTrip(): HasOne
    {
        return $this->hasOne(Trip::class)->latestOfMany('trip_date');
    }
}
