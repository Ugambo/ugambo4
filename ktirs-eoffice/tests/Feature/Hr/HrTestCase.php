<?php

namespace Tests\Feature\Hr;

use App\Enums\Rank;
use App\Models\LeaveType;
use App\Models\StaffRecord;
use App\Models\User;
use App\Support\Roles;
use Database\Seeders\LeaveTypeSeeder;
use Tests\Feature\Documents\DocumentTestCase;

/** The document test organisation, with an HR record for every login and a second HR officer. */
abstract class HrTestCase extends DocumentTestCase
{
    protected User $hr2;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(LeaveTypeSeeder::class);

        $this->hr2 = $this->userOfRank(Rank::Staff, ['name' => 'Second HR', 'directorate_id' => $this->b->id])->assignRole(Roles::HR);
        foreach ([$this->ec, $this->ed, $this->dirA, $this->hodA, $this->staffA, $this->staffA2, $this->dirB, $this->staffB, $this->hr, $this->hr2] as $user) {
            StaffRecord::factory()->forUser($user)->create(['gender' => 'male']);
        }
        $this->giveSignature($this->hr);
    }

    protected function record(User $user): StaffRecord
    {
        return $user->staffRecord()->firstOrFail();
    }

    protected function leaveType(string $code): LeaveType
    {
        return LeaveType::where('code', $code)->firstOrFail();
    }
}
