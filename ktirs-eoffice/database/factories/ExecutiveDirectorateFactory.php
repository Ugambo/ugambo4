<?php

namespace Database\Factories;

use App\Models\ExecutiveDirectorate;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ExecutiveDirectorate> */
class ExecutiveDirectorateFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->words(2, true).' Directorate',
            'abbreviation' => strtoupper(fake()->unique()->lexify('???D')),
            'is_active' => true,
        ];
    }
}
