<?php

namespace Database\Factories;

use App\Models\Employee;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class EmployeeFactory extends Factory
{
    protected $model = Employee::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'employee_code' => 'TEST-EMP-' . fake()->unique()->numerify('####'),
            'department' => fake()->randomElement([
                'Technology',
                'Human Resources',
                'Finance',
                'Operations',
            ]),
            'designation' => fake()->jobTitle(),
            'office_location' => fake()->city(),
            'joining_date' => fake()->dateTimeBetween('-5 years', 'now')->format('Y-m-d'),
        ];
    }
}