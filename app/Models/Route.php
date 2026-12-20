<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Route extends Model
{
    use HasFactory;

    public const UPDATED_AT = null;

    protected $fillable = [
        'route_name',
        'start_location',
        'end_location',
        'total_distance',
        'estimated_duration',
        'route_status',
    ];

    protected function casts(): array
    {
        return [
            'total_distance' => 'decimal:2',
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
            'arrival_time',
            'created_at',
        ]);
    }

    public function routeStops(): HasMany
    {
        return $this->hasMany(RouteStop::class);
    }
}
