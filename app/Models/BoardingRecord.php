<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BoardingRecord extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'booking_id',
        'boarding_time',
        'boarding_status',
        'verified_by',
    ];

    protected function casts(): array
    {
        return [
            'boarding_time' => 'datetime',
        ];
    }

    // A boarding record belongs to one booking.
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    // The driver who verified the boarding.
    public function verifiedBy(): BelongsTo
    {
        return $this->belongsTo(
            Driver::class,
            'verified_by'
        );
    }
}
