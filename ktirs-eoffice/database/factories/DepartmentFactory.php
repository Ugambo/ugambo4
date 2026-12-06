<?php

namespace Database\Factories;

use App\Models\Directorate;
use Illuminate\Database\Eloquent\Factories\Factory;

class DepartmentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'directorate_id' => Directorate::factory(),
            'name' => 'Department '.fake()->unique()->word(),
            'type' => 'department',
            'is_active' => true,
        ];
    }
}
