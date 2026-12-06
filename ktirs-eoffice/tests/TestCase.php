<?php

namespace Tests;

use App\Enums\Rank;
use App\Models\User;
use App\Support\Roles;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** With RefreshDatabase, roles and permissions are seeded for every test. */
    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    protected function admin(array $attributes = []): User
    {
        return User::factory()->create($attributes)->assignRole(Roles::SUPER_ADMIN);
    }

    protected function userOfRank(Rank $rank, array $attributes = []): User
    {
        return User::factory()->rank($rank)->create($attributes);
    }
}
