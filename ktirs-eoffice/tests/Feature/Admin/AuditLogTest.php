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

    public function test_audit_log_filters_by_event_and_ip(): void
    {
        activity('auth')->event('login')->withProperties(['ip' => '102.89.1.5'])->log('Signed in from Katsina');
        activity('auth')->event('failed_login')->withProperties(['ip' => '41.58.9.9'])->log('Failed sign-in elsewhere');

        $this->actingAs($this->admin())->get('/admin/audit-log?event=login')->assertOk()
            ->assertSee('Signed in from Katsina')->assertDontSee('Failed sign-in elsewhere');
        $this->actingAs($this->admin())->get('/admin/audit-log?ip=41.58')->assertOk()
            ->assertSee('Failed sign-in elsewhere')->assertDontSee('Signed in from Katsina');
    }

    public function test_audit_log_exports_to_csv_and_pdf_and_records_the_export(): void
    {
        $admin = $this->admin();
        activity('admin')->causedBy($admin)->withProperties(['ip' => '10.0.0.1', 'key' => 'org_name'])->log('Changed a setting');
        activity('auth')->log('=cmd|evil');

        $csv = $this->actingAs($admin)->get('/admin/audit-log?export=csv');
        $csv->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $body = $csv->streamedContent();
        $this->assertStringContainsString('Changed a setting', $body);
        $this->assertStringContainsString('"{""key"":""org_name""}"', $body, 'details exclude the IP, which has its own column');
        $this->assertStringContainsString("'=cmd|evil", $body, 'formulas are neutralised');

        $this->actingAs($admin)->get('/admin/audit-log?export=pdf&log=admin')->assertOk()->assertHeader('content-type', 'application/pdf');

        $this->assertSame(2, Activity::where('event', 'audit_export')->where('causer_id', $admin->id)->count());
        $this->actingAs($this->userOfRank(Rank::Staff))->get('/admin/audit-log?export=csv')->assertForbidden();
    }
}
