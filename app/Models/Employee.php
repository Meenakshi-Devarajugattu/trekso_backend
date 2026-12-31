<?php

namespace App\Models;


use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Employee extends Model
{
    use HasFactory;

    public const UPDATED_AT = null;

    protected $fillable = [
        'user_id',
        'employee_code',
        'department',
        'designation',
        'office_location',
        'address',
        'joining_date',
    ];

    protected function casts(): array
    {
        return [
            'joining_date' => 'date',
        ];
    }

    // An employee belongs to one user.
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    // An employee can have multiple bookings.
    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }
}
