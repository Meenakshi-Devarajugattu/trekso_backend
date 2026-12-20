<?php

namespace Database\Factories;

use App\Models\Stop;
use Illuminate\Database\Eloquent\Factories\Factory;

class StopFactory extends Factory
{
    protected $model = Stop::class;

    public function definition(): array
    {
        return [
            'stop_name' => fake()->unique()->streetName() . ' Stop',
            'location' => fake()->city(),
            'latitude' => fake()->latitude(8, 37),
            'longitude' => fake()->longitude(68, 97),
        ];
    }
}