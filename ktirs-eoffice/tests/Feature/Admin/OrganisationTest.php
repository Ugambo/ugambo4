<?php

namespace Tests\Feature\Admin;

use App\Enums\Rank;
use App\Models\Department;
use App\Models\Directorate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrganisationTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_and_rename_a_directorate(): void
    {
        $admin = $this->admin();
        $director = $this->userOfRank(Rank::Director);
        $ed = $this->userOfRank(Rank::ExecutiveDirector);

        $this->actingAs($admin)->post(route('admin.directorates.store'), [
            'name' => 'Directorate A', 'abbreviation' => 'dira', 'head_user_id' => $director->id, 'supervising_ed_id' => $ed->id, 'is_active' => '1',
        ])->assertRedirect(route('admin.directorates.index'));

        $dir = Directorate::where('abbreviation', 'DIRA')->firstOrFail();
        $this->assertTrue($dir->head->is($director));

        $this->actingAs($admin)->put(route('admin.directorates.update', $dir), [
            'name' => 'Directorate of Tax Administration', 'abbreviation' => 'DTA', 'is_active' => '1',
        ])->assertRedirect();

        $this->assertSame('Directorate of Tax Administration', $dir->fresh()->name);
        $this->assertDatabaseHas('activity_log', ['log_name' => 'admin', 'subject_type' => Directorate::class, 'event' => 'updated']);
    }

    public function test_directorate_head_must_be_a_director_and_abbreviation_unique(): void
    {
        $admin = $this->admin();
        Directorate::factory()->create(['abbreviation' => 'DIRA']);
        $staff = User::factory()->create();

        $this->actingAs($admin)->post(route('admin.directorates.store'), [
            'name' => 'New', 'abbreviation' => 'DIRA', 'head_user_id' => $staff->id,
        ])->assertSessionHasErrors(['abbreviation', 'head_user_id']);
    }

    public function test_directorate_with_staff_cannot_be_archived(): void
    {
        $admin = $this->admin();
        $dir = Directorate::factory()->create();
        User::factory()->inDirectorate($dir)->create();

        $this->actingAs($admin)->delete(route('admin.directorates.destroy', $dir))->assertSessionHasErrors('directorate');
        $this->assertNotSoftDeleted($dir);

        $empty = Directorate::factory()->create();
        $this->actingAs($admin)->delete(route('admin.directorates.destroy', $empty))->assertRedirect();
        $this->assertSoftDeleted($empty);
    }

    public function test_admin_can_manage_departments(): void
    {
        $admin = $this->admin();
        $dir = Directorate::factory()->create();
        $head = User::factory()->inDirectorate($dir)->create();

        $this->actingAs($admin)->post(route('admin.departments.store'), [
            'directorate_id' => $dir->id, 'name' => 'Audit Unit', 'abbreviation' => 'au', 'type' => 'unit', 'head_user_id' => $head->id, 'is_active' => '1',
        ])->assertRedirect(route('admin.departments.index'));

        $this->assertDatabaseHas('departments', ['name' => 'Audit Unit', 'abbreviation' => 'AU', 'type' => 'unit', 'head_user_id' => $head->id]);
    }

    public function test_department_head_must_belong_to_the_same_directorate(): void
    {
        $admin = $this->admin();
        $dir = Directorate::factory()->create();
        $outsider = User::factory()->inDirectorate(Directorate::factory()->create())->create();

        $this->actingAs($admin)->post(route('admin.departments.store'), [
            'directorate_id' => $dir->id, 'name' => 'X', 'type' => 'department', 'head_user_id' => $outsider->id,
        ])->assertSessionHasErrors('head_user_id');
    }

    public function test_department_names_are_unique_within_a_directorate_only(): void
    {
        $admin = $this->admin();
        $a = Directorate::factory()->create();
        $b = Directorate::factory()->create();
        Department::factory()->create(['directorate_id' => $a->id, 'name' => 'Admin']);

        $this->actingAs($admin)->post(route('admin.departments.store'), ['directorate_id' => $a->id, 'name' => 'Admin', 'type' => 'department'])
            ->assertSessionHasErrors('name');
        $this->actingAs($admin)->post(route('admin.departments.store'), ['directorate_id' => $b->id, 'name' => 'Admin', 'type' => 'department'])
            ->assertSessionHasNoErrors();
    }
}
