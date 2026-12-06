<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

class DirectorateFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => 'Directorate '.fake()->unique()->word(),
            'abbreviation' => strtoupper(fake()->unique()->lexify('D??')),
            'is_active' => true,
        ];
    }
}
