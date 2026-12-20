<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RouteStop extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'route_id',
        'stop_id',
        'stop_order',
        'arrival_time',
    ];

    protected function casts(): array
    {
        return [
            'stop_order' => 'integer',
        ];
    }

    public function route(): BelongsTo
    {
        return $this->belongsTo(Route::class);
    }

    public function stop(): BelongsTo
    {
        return $this->belongsTo(Stop::class);
    }
}
