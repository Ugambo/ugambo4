<?php

namespace Database\Factories;

use App\Enums\Rank;
use App\Models\Directorate;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /** Default test password (meets the password policy). */
    public const PASSWORD = 'Password123';

    protected static ?string $password;

    public function definition(): array
    {
        return [
            'staff_id' => 'KT'.fake()->unique()->numerify('#####'),
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => fake()->numerify('080########'),
            'rank' => Rank::Staff,
            'designation' => 'Officer',
            'is_active' => true,
            'must_change_password' => false,
            'email_notifications' => true,
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make(self::PASSWORD),
            'remember_token' => Str::random(10),
        ];
    }

    public function rank(Rank $rank): static
    {
        return $this->state(fn () => ['rank' => $rank, 'designation' => $rank->label()]);
    }

    public function inDirectorate(Directorate $directorate): static
    {
        return $this->state(fn () => ['directorate_id' => $directorate->id]);
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }

    public function mustChangePassword(): static
    {
        return $this->state(fn () => ['must_change_password' => true]);
    }

    public function unverified(): static
    {
        return $this->state(fn () => ['email_verified_at' => null]);
    }
}
