<?php

namespace Database\Factories;

use App\Models\Driver;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class DriverFactory extends Factory
{
    protected $model = Driver::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'driver_code' => 'TEST-DRV-' . fake()->unique()->numerify('####'),
            'license_number' => 'TEST-DL-' . fake()->unique()->numerify('########'),
            'license_expiry' => fake()->dateTimeBetween('+1 year', '+5 years')->format('Y-m-d'),
            'experience_years' => fake()->numberBetween(1, 25),
            'availability_status' => fake()->randomElement([
                'Available',
                'Unavailable',
            ]),
        ];
    }
}