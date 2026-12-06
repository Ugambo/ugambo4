<?php

namespace Database\Factories;

use App\Enums\EmploymentType;
use App\Enums\Rank;
use App\Enums\StaffStatus;
use App\Models\StaffRecord;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<StaffRecord> */
class StaffRecordFactory extends Factory
{
    public function definition(): array
    {
        $gender = fake()->randomElement(['male', 'female']);

        return [
            'file_number' => 'KT'.fake()->unique()->numerify('5####'),
            'surname' => fake()->lastName(),
            'first_name' => fake()->firstName($gender),
            'gender' => $gender,
            'date_of_birth' => fake()->dateTimeBetween('-55 years', '-25 years')->format('Y-m-d'),
            'phone' => '080'.fake()->numerify('########'),
            'rank' => Rank::Staff,
            'designation' => 'Revenue Officer',
            'grade_level' => 8,
            'step' => 2,
            'employment_type' => EmploymentType::Permanent,
            'date_of_first_appointment' => fake()->dateTimeBetween('-20 years', '-2 years')->format('Y-m-d'),
            'state_of_origin' => 'Katsina',
        ];
    }

    public function configure(): static
    {
        return $this->afterMaking(function (StaffRecord $record) {
            $record->status ??= StaffStatus::Active;
        });
    }

    /** A record for an existing login, carrying its current details. */
    public function forUser(User $user): static
    {
        $parts = preg_split('/\s+/', trim($user->name));

        return $this->state(fn () => [
            'file_number' => $user->staff_id,
            'first_name' => $parts[0] ?? $user->name,
            'surname' => count($parts) > 1 ? end($parts) : 'Staff',
            'rank' => $user->rank,
            'designation' => $user->designation,
            'phone' => $user->phone,
            'email' => $user->email,
        ])->afterMaking(function (StaffRecord $record) use ($user) {
            $record->user_id = $user->id;
            $record->directorate_id = $user->directorate_id;
            $record->department_id = $user->department_id;
        });
    }
}
