<?php

namespace Tests\Feature\Admin;

use App\Enums\Rank;
use App\Models\Department;
use App\Models\Directorate;
use App\Models\StaffRecord;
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

    public function test_new_logins_are_made_only_from_an_hr_record(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('admin.users.create'))->assertRedirect(route('admin.accounts.index'));
        $this->actingAs($admin)->post('/admin/users', ['email' => 'x@example.org'])->assertSessionHasErrors('staff_record_id');
        $this->assertSame(1, User::count());
    }

    public function test_admin_creates_login_from_staff_record_with_temporary_password(): void
    {
        $admin = $this->admin();
        $dir = Directorate::factory()->create();
        $staff = StaffRecord::factory()->create([
            'file_number' => 'KT20001', 'first_name' => 'Musa', 'surname' => 'Ibrahim', 'rank' => Rank::Director,
            'designation' => 'Director', 'directorate_id' => $dir->id,
        ]);

        $this->actingAs($admin)->get(route('admin.users.create', ['staff' => $staff->id]))->assertOk()->assertSee('From the HR record');

        $response = $this->actingAs($admin)->post('/admin/users', [
            'staff_record_id' => $staff->id, 'email' => 'Musa.Ibrahim@Example.org', 'email_notifications' => '1',
            'roles' => [Roles::HR],
            // HR-managed fields sent by a tampered form are ignored
            'name' => 'Someone Else', 'rank' => 'ec',
        ]);

        $user = User::where('staff_id', 'KT20001')->firstOrFail();
        $response->assertRedirect(route('admin.users.show', $user));
        $tempPassword = session('temporary_password');
        $this->assertTrue(Hash::check($tempPassword, $user->password));
        $this->assertTrue($user->must_change_password);
        $this->assertTrue($user->is_active);
        $this->assertSame('Musa Ibrahim', $user->name);
        $this->assertSame(Rank::Director, $user->rank);
        $this->assertSame($dir->id, $user->directorate_id);
        $this->assertSame('musa.ibrahim@example.org', $user->email);
        $this->assertTrue($user->hasRole(Roles::HR));
        $this->assertSame($user->id, $staff->fresh()->user_id);

        // A second login for the same record is refused
        $this->actingAs($admin)->post('/admin/users', ['staff_record_id' => $staff->id])->assertSessionHasErrors('staff_record_id');
        $this->assertDatabaseHas('activity_log', ['log_name' => 'admin', 'event' => 'account_created', 'subject_id' => $user->id]);
    }

    public function test_login_email_must_be_unique(): void
    {
        $admin = $this->admin();
        User::factory()->create(['email' => 'taken@example.org']);
        $staff = StaffRecord::factory()->create();

        $this->actingAs($admin)->post('/admin/users', ['staff_record_id' => $staff->id, 'email' => 'taken@example.org'])
            ->assertSessionHasErrors('email');
    }

    public function test_bulk_account_creation_shows_passwords_once(): void
    {
        $admin = $this->admin();
        $a = StaffRecord::factory()->create(['email' => 'a@example.org']);
        $b = StaffRecord::factory()->create(['email' => 'taken@example.org']);
        User::factory()->create(['email' => 'taken@example.org']);
        $left = StaffRecord::factory()->create(['status' => 'retired']);

        $this->actingAs($admin)->get(route('admin.accounts.index'))->assertOk()->assertSee($a->formalName())->assertDontSee($left->formalName());

        $this->actingAs($admin)->post(route('admin.accounts.store'), ['staff_record_ids' => [$a->id, $b->id, $left->id]])
            ->assertRedirect(route('admin.accounts.index'));
        $created = session('created_accounts');
        $this->assertCount(2, $created);
        $this->assertNotNull($a->fresh()->user_id);
        $this->assertNull($b->fresh()->user->email, 'an email used by another login is left blank');
        $this->assertNull($left->fresh()->user_id);
        $this->assertTrue(Hash::check($created[0]['password'], $a->fresh()->user->password));
    }

    public function test_hr_fields_are_read_only_for_linked_accounts(): void
    {
        $admin = $this->admin();
        $user = User::factory()->create(['name' => 'Aisha Bello']);
        $staff = StaffRecord::factory()->forUser($user)->create();

        $this->actingAs($admin)->put(route('admin.users.update', $user), [
            'name' => 'Changed', 'rank' => 'ec', 'email' => 'new@example.org', 'is_active' => '1', 'roles' => [Roles::REGISTRY],
        ])->assertRedirect(route('admin.users.show', $user));

        $user->refresh();
        $this->assertSame('Aisha Bello', $user->name);
        $this->assertSame(Rank::Staff, $user->rank);
        $this->assertSame('new@example.org', $user->email);
        $this->assertTrue($user->hasRole(Roles::REGISTRY));

        // An officer HR has retired cannot be reactivated by ICT
        $staff->forceFill(['status' => 'retired'])->save();
        $this->assertFalse($user->fresh()->is_active);
        $this->actingAs($admin)->patch(route('admin.users.toggle-active', $user))->assertSessionHasErrors('is_active');
        $this->assertFalse($user->fresh()->is_active);
    }

    public function test_older_account_can_be_linked_to_its_hr_record(): void
    {
        $admin = $this->admin();
        $user = User::factory()->create(['staff_id' => 'OLD1']);
        $staff = StaffRecord::factory()->create(['file_number' => 'KT30030', 'first_name' => 'Halima', 'surname' => 'Yusuf']);

        $this->actingAs($admin)->get(route('admin.users.index', ['hr' => 'missing']))->assertSee($user->name);
        $this->actingAs($admin)->post(route('admin.users.link-staff', $user), ['staff_record_id' => $staff->id])->assertRedirect();

        $user->refresh();
        $this->assertSame('KT30030', $user->staff_id);
        $this->assertSame('Halima Yusuf', $user->name);
    }

    public function test_department_must_belong_to_the_chosen_directorate_for_unlinked_accounts(): void
    {
        $admin = $this->admin();
        $user = User::factory()->create();
        $otherDept = Department::factory()->create();

        $this->actingAs($admin)->put(route('admin.users.update', $user), $this->payload([
            'staff_id' => $user->staff_id, 'email' => $user->email, 'department_id' => $otherDept->id,
        ]))->assertSessionHasErrors('department_id');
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
