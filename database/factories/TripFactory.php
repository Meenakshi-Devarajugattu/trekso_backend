<?php

namespace Database\Factories;

use App\Models\Trip;
use App\Models\Bus;
use App\Models\Driver;
use App\Models\Route;
use Illuminate\Database\Eloquent\Factories\Factory;

class TripFactory extends Factory
{
    protected $model = Trip::class;

    public function definition(): array
    {
        return [
            'bus_id' => Bus::factory(),
            'driver_id' => Driver::factory(),
            'route_id' => Route::factory(),
            'trip_date' => fake()->dateTimeBetween('+1 day', '+30 days')->format('Y-m-d'),
            'departure_time' => fake()->time('H:i:s'),
            'arrival_time' => fake()->time('H:i:s'),
            'available_seats' => fake()->numberBetween(1, 30),
            'trip_status' => 'Scheduled',
        ];
    }
}