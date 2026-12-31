<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Route extends Model
{
    use HasFactory;

    public const UPDATED_AT = null;

    protected $fillable = [
        'route_name',
        'route_code',
        'description',
        'start_location',
        'end_location',
        'total_distance',
        'estimated_duration',
        'route_status',
    ];

    protected static function booted(): void
    {
        static::creating(function (Route $route) {
            if (empty($route->route_code)) {
                do {
                    $routeCode = 'RTE-' . strtoupper(Str::random(8));
                } while (static::where('route_code', $routeCode)->exists());

                $route->route_code = $routeCode;
            }
        });
    }

    protected function casts(): array
    {
        return [
            'total_distance' => 'decimal:2',
            'estimated_duration' => 'integer',
        ];
    }

    public function trips(): HasMany
    {
        return $this->hasMany(Trip::class);
    }

    public function stops(): BelongsToMany
    {
        return $this->belongsToMany(
            Stop::class,
            'route_stops',
            'route_id',
            'stop_id'
        )->withPivot([
            'stop_order',
            'pickup_available',
            'drop_available',
            'arrival_time',
            'created_at',
        ]);
    }

    public function routeStops(): HasMany
    {
        return $this->hasMany(RouteStop::class);
    }
}
