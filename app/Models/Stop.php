<?php

namespace App\Models;


use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Stop extends Model
{
    use HasFactory;

    public const UPDATED_AT = null;

    protected $fillable = [
        'stop_name',
        'location',
        'latitude',
        'longitude',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
        ];
    }

    // A stop can belong to multiple routes.
    public function routes(): BelongsToMany
{
    return $this->belongsToMany(
        Route::class,
        'route_stops',
        'stop_id',
        'route_id'
    )->withPivot([
        'stop_order',
        'pickup_available',
        'drop_available',
        'arrival_time',
        'created_at',
    ]);
}

    // Bookings where this stop is the pickup location.
    public function pickupBookings(): HasMany
    {
        return $this->hasMany(
            Booking::class,
            'pickup_stop_id'
        );
    }

    // Bookings where this stop is the drop-off location.
    public function dropoffBookings(): HasMany
    {
        return $this->hasMany(
            Booking::class,
            'dropoff_stop_id'
        );
    }

    // Access junction records for this stop.
    public function routeStops(): HasMany
    {
        return $this->hasMany(RouteStop::class);
    }
}
