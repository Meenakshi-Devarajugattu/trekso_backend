<?php

namespace Database\Factories;

use App\Models\Bus;
use Illuminate\Database\Eloquent\Factories\Factory;

class BusFactory extends Factory
{
    protected $model = Bus::class;

    public function definition(): array
    {
        return [
            'bus_number' => 'TEST-BUS-' . fake()->unique()->numerify('####'),
            'registration_number' => 'TEST-REG-' . fake()->unique()->numerify('########'),
            'bus_model' => fake()->randomElement([
                'Tata Starbus',
                'Ashok Leyland Viking',
                'Eicher Skyline',
                'Volvo B8R',
            ]),
            'seating_capacity' => fake()->randomElement([30, 40, 45, 50]),
            'bus_status' => 'Active',
        ];
    }
}