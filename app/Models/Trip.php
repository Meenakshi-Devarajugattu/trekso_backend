<?php

namespace App\Models;


use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Trip extends Model
{
    use HasFactory;

    public const UPDATED_AT = null;

    protected $fillable = [
        'bus_id',
        'driver_id',
        'route_id',
        'trip_date',
        'departure_time',
        'arrival_time',
        'available_seats',
        'trip_status',
    ];

    protected function casts(): array
    {
        return [
            'trip_date' => 'date',
            'available_seats' => 'integer',
        ];
    }

    // A trip belongs to one bus.
    public function bus(): BelongsTo
    {
        return $this->belongsTo(Bus::class);
    }

    // A trip belongs to one driver.
    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }

    // A trip belongs to one route.
    public function route(): BelongsTo
    {
        return $this->belongsTo(Route::class);
    }

    // A trip can have multiple bookings.
    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }
}
    