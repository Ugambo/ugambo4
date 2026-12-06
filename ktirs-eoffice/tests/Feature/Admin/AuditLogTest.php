<?php

namespace Tests\Feature\Admin;

use App\Enums\Rank;
use App\Models\User;
use App\Support\Roles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class AuditLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_ec_and_auditor_can_view_the_audit_log(): void
    {
        activity('auth')->log('Signed in');

        $this->actingAs($this->admin())->get('/admin/audit-log')->assertOk()->assertSee('Signed in');
        $this->actingAs($this->userOfRank(Rank::ExecutiveChairman))->get('/admin/audit-log')->assertOk();
        $this->actingAs(User::factory()->create()->assignRole(Roles::AUDITOR))->get('/admin/audit-log')->assertOk();
    }

    public function test_others_cannot_view_the_audit_log(): void
    {
        foreach ([Rank::ExecutiveDirector, Rank::Director, Rank::Staff] as $rank) {
            $this->actingAs($this->userOfRank($rank))->get('/admin/audit-log')->assertForbidden();
        }
        $this->actingAs(User::factory()->create()->assignRole(Roles::HR))->get('/admin/audit-log')->assertForbidden();
    }

    public function test_audit_log_can_be_filtered(): void
    {
        $actor = User::factory()->create(['name' => 'Filter Target']);
        activity('admin')->causedBy($actor)->log('Changed something');
        activity('auth')->log('Unrelated entry');

        $this->actingAs($this->admin())->get('/admin/audit-log?log=admin&user='.$actor->id)
            ->assertOk()->assertSee('Changed something')->assertDontSee('Unrelated entry');
    }

    public function test_password_hashes_are_never_written_to_the_audit_log(): void
    {
        $user = User::factory()->create();
        $user->update(['password' => 'Another2026x', 'name' => 'Renamed']);

        $this->assertDatabaseMissing('activity_log', ['properties' => '%password%']);
        foreach (Activity::all() as $a) {
            $this->assertStringNotContainsString('password', json_encode($a->properties));
            $this->assertStringNotContainsString('$2y$', json_encode($a->properties));
        }
    }
}
