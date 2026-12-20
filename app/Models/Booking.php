<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Booking extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'employee_id',
        'trip_id',
        'pickup_stop_id',
        'dropoff_stop_id',
        'seat_number',
        'booking_date',
        'booking_status',
        'cancellation_reason',
    ];

    protected function casts(): array
    {
        return [
            'booking_date' => 'datetime',
        ];
    }

    // A booking belongs to one employee.
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    // A booking belongs to one trip.
    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }

    // The employee's pickup stop.
    public function pickupStop(): BelongsTo
    {
        return $this->belongsTo(
            Stop::class,
            'pickup_stop_id'
        );
    }

    // The employee's drop-off stop.
    public function dropoffStop(): BelongsTo
    {
        return $this->belongsTo(
            Stop::class,
            'dropoff_stop_id'
        );
    }

    // A booking can have one boarding record.
    public function boardingRecord(): HasOne
    {
        return $this->hasOne(BoardingRecord::class);
    }
}
