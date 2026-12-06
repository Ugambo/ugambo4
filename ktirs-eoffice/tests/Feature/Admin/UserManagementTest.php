<?php

namespace Tests\Feature\Admin;

use App\Enums\Rank;
use App\Models\Department;
use App\Models\Directorate;
use App\Models\User;
use App\Support\Roles;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $overrides = []): array
    {
        $dir = Directorate::factory()->create();
        $dept = Department::factory()->create(['directorate_id' => $dir->id]);

        return array_merge([
            'staff_id' => 'KT20001',
            'name' => 'Musa Ibrahim',
            'email' => 'Musa.Ibrahim@Example.org',
            'phone' => '08030000000',
            'rank' => 'staff',
            'directorate_id' => $dir->id,
            'department_id' => $dept->id,
            'designation' => 'Revenue Officer',
            'is_active' => '1',
            'email_notifications' => '1',
            'roles' => [],
        ], $overrides);
    }

    /** @dataProvider nonAdminRanks */
    public function test_non_admins_cannot_reach_user_management(Rank $rank): void
    {
        $user = $this->userOfRank($rank);

        $this->actingAs($user)->get('/admin/users')->assertForbidden();
        $this->actingAs($user)->post('/admin/users', [])->assertForbidden();
        $this->actingAs($user)->get('/admin/directorates')->assertForbidden();
        $this->actingAs($user)->get('/admin/settings')->assertForbidden();
        $this->actingAs($user)->get('/admin/delegations')->assertForbidden();
    }

    public static function nonAdminRanks(): array
    {
        return array_map(fn ($r) => [$r], array_combine(array_map(fn ($r) => $r->value, Rank::cases()), Rank::cases()));
    }

    public function test_hr_and_registry_roles_do_not_grant_user_management(): void
    {
        foreach ([Roles::HR, Roles::REGISTRY, Roles::SECRETARY] as $role) {
            $user = User::factory()->create()->assignRole($role);
            $this->actingAs($user)->get('/admin/users')->assertForbidden();
        }
    }

    public function test_admin_can_list_and_search_users(): void
    {
        $admin = $this->admin();
        User::factory()->create(['name' => 'Zainab Findme', 'staff_id' => 'KT77777']);
        User::factory()->create(['name' => 'Other Person']);

        $this->actingAs($admin)->get('/admin/users?q=KT77777')
            ->assertOk()->assertSee('Zainab Findme')->assertDontSee('Other Person');
    }

    public function test_admin_creates_user_with_temporary_password_and_forced_change(): void
    {
        $admin = $this->admin();
        $data = $this->payload(['roles' => [Roles::HR]]);

        $response = $this->actingAs($admin)->post('/admin/users', $data);

        $user = User::where('staff_id', 'KT20001')->firstOrFail();
        $response->assertRedirect(route('admin.users.show', $user));
        $tempPassword = session('temporary_password');
        $this->assertNotEmpty($tempPassword);
        $this->assertTrue(Hash::check($tempPassword, $user->password));
        $this->assertTrue($user->must_change_password);
        $this->assertSame('musa.ibrahim@example.org', $user->email);
        $this->assertTrue($user->hasRole(Roles::HR));

        $this->actingAs($admin)->get(route('admin.users.show', $user))->assertSee('Temporary password');
        $this->assertDatabaseHas('activity_log', ['log_name' => 'admin', 'subject_id' => $user->id, 'event' => 'created']);
    }

    public function test_staff_id_and_email_must_be_unique(): void
    {
        $admin = $this->admin();
        User::factory()->create(['staff_id' => 'KT20001', 'email' => 'taken@example.org']);

        $this->actingAs($admin)->post('/admin/users', $this->payload(['email' => 'taken@example.org']))
            ->assertSessionHasErrors(['staff_id', 'email']);
    }

    public function test_department_must_belong_to_the_chosen_directorate(): void
    {
        $admin = $this->admin();
        $otherDept = Department::factory()->create();

        $this->actingAs($admin)->post('/admin/users', $this->payload(['department_id' => $otherDept->id]))
            ->assertSessionHasErrors('department_id');
    }

    public function test_admin_can_update_user_rank_and_roles(): void
    {
        $admin = $this->admin();
        $user = User::factory()->create();

        $this->actingAs($admin)->put(route('admin.users.update', $user), $this->payload([
            'staff_id' => $user->staff_id, 'email' => $user->email, 'rank' => 'director', 'roles' => [Roles::REGISTRY],
        ]))->assertRedirect(route('admin.users.show', $user));

        $user->refresh();
        $this->assertSame(Rank::Director, $user->rank);
        $this->assertTrue($user->hasRole(Roles::REGISTRY));
        $this->assertDatabaseHas('activity_log', ['log_name' => 'admin', 'event' => 'access_changed', 'subject_id' => $user->id]);
    }

    public function test_admin_cannot_remove_own_admin_role_or_deactivate_self(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->put(route('admin.users.update', $admin), $this->payload([
            'staff_id' => $admin->staff_id, 'email' => $admin->email, 'roles' => [],
        ]))->assertSessionHasErrors('roles');

        $this->actingAs($admin)->patch(route('admin.users.toggle-active', $admin))->assertSessionHasErrors('is_active');
        $this->assertTrue($admin->fresh()->is_active);
        $this->assertTrue($admin->fresh()->isSuperAdmin());
    }

    public function test_deactivating_keeps_the_record_and_blocks_sign_in(): void
    {
        $admin = $this->admin();
        $user = User::factory()->create();

        $this->actingAs($admin)->patch(route('admin.users.toggle-active', $user))->assertRedirect();

        $this->assertDatabaseHas('users', ['id' => $user->id, 'is_active' => false, 'deleted_at' => null]);
        auth()->logout();
        $this->post('/login', ['login' => $user->email, 'password' => UserFactory::PASSWORD]);
        $this->assertGuest();

        // There is no delete route for users at all
        $this->actingAs($admin)->delete('/admin/users/'.$user->id)->assertStatus(405);
    }

    public function test_admin_can_issue_a_temporary_password(): void
    {
        $admin = $this->admin();
        $user = User::factory()->create();

        $this->actingAs($admin)->post(route('admin.users.reset-password', $user))->assertRedirect(route('admin.users.show', $user));

        $user->refresh();
        $this->assertTrue($user->must_change_password);
        $this->assertTrue(Hash::check(session('temporary_password'), $user->password));
        $this->assertFalse(Hash::check(UserFactory::PASSWORD, $user->password));
    }

    public function test_confidential_audit_permission_is_granted_and_revoked_explicitly(): void
    {
        $admin = $this->admin();
        $user = User::factory()->create();

        $this->actingAs($admin)->put(route('admin.users.update', $user), $this->payload([
            'staff_id' => $user->staff_id, 'email' => $user->email, 'roles' => [Roles::AUDITOR], 'audit_confidential' => '1',
        ]));
        $this->assertTrue($user->fresh()->hasDirectPermission(Roles::AUDIT_CONFIDENTIAL));

        $this->actingAs($admin)->put(route('admin.users.update', $user), $this->payload([
            'staff_id' => $user->staff_id, 'email' => $user->email, 'roles' => [Roles::AUDITOR], 'audit_confidential' => '0',
        ]));
        $this->assertFalse($user->fresh()->hasDirectPermission(Roles::AUDIT_CONFIDENTIAL));

        // A super admin does not have confidential access by default
        $this->assertFalse($admin->can(Roles::AUDIT_CONFIDENTIAL));
    }
}
