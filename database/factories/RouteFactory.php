<?php

namespace Database\Factories;

use App\Models\Route;
use Illuminate\Database\Eloquent\Factories\Factory;

class RouteFactory extends Factory
{
    protected $model = Route::class;

    public function definition(): array
    {
        $start = fake()->city();
        $end = fake()->unique()->city();

        return [
            'route_name' => $start . ' to ' . $end,
            'start_location' => $start,
            'end_location' => $end,
            'total_distance' => fake()->randomFloat(2, 5, 100),
            'estimated_duration' => fake()->numberBetween(15, 180),
            'route_status' => 'Active',
        ];
    }
}