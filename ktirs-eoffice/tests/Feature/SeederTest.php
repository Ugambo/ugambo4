<?php

namespace Tests\Feature;

use App\Enums\Rank;
use App\Models\Delegation;
use App\Models\Department;
use App\Models\Directorate;
use App\Models\User;
use App\Support\Roles;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_builds_the_demo_organisation(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(4, Directorate::count());
        $this->assertSame(8, Department::count());
        foreach (Directorate::all() as $dir) {
            $this->assertSame(2, $dir->departments()->count());
            $this->assertSame(Rank::Director, $dir->head->rank);
            $this->assertSame(Rank::ExecutiveDirector, $dir->supervisingEd->rank);
        }

        $this->assertSame(1, User::ofRank(Rank::ExecutiveChairman)->count());
        $this->assertSame(2, User::ofRank(Rank::ExecutiveDirector)->count());
        $this->assertSame(4, User::ofRank(Rank::Director)->count());
        $this->assertSame(1, User::role(Roles::HR)->count());
        $this->assertSame(1, User::role(Roles::REGISTRY)->count());
        $this->assertSame(1, User::role(Roles::SECRETARY)->count());
        $this->assertSame(8, User::where('staff_id', 'like', 'DEMO-%')->where('rank', 'staff')->whereDoesntHave('roles')->count());

        $admin = User::role(Roles::SUPER_ADMIN)->sole();
        $this->assertTrue($admin->must_change_password);

        $ec = User::ofRank(Rank::ExecutiveChairman)->sole();
        $secretary = User::role(Roles::SECRETARY)->sole();
        $this->assertTrue($secretary->canActFor($ec));
        $this->assertSame(1, Delegation::count());
    }

    public function test_seeder_can_run_twice_without_duplicates(): void
    {
        $this->seed(DatabaseSeeder::class);
        $users = User::count();

        $this->seed(DatabaseSeeder::class);

        $this->assertSame($users, User::count());
        $this->assertSame(4, Directorate::count());
    }
}
