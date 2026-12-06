<?php

namespace Tests\Feature\Admin;

use App\Enums\Rank;
use App\Models\Department;
use App\Models\Directorate;
use App\Models\User;
use App\Support\Roles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserImportTest extends TestCase
{
    use RefreshDatabase;

    private function csv(array $rows): UploadedFile
    {
        $lines = ["\xEF\xBB\xBFstaff_id,name,email,phone,rank,directorate,department,designation,roles"];
        foreach ($rows as $row) {
            $lines[] = implode(',', $row);
        }

        return UploadedFile::fake()->createWithContent('users.csv', implode("\n", $lines)."\n");
    }

    private function org(): void
    {
        $dir = Directorate::factory()->create(['abbreviation' => 'DIRA', 'name' => 'Directorate A']);
        Department::factory()->create(['directorate_id' => $dir->id, 'name' => 'Department A1']);
    }

    public function test_template_downloads(): void
    {
        $this->actingAs($this->admin())->get(route('admin.users.import.template'))
            ->assertOk()->assertHeader('content-type', 'text/csv; charset=utf-8');
    }

    public function test_valid_file_imports_all_rows_with_temporary_passwords(): void
    {
        $this->org();
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('admin.users.import.store'), ['file' => $this->csv([
            ['KT1', 'Musa Ibrahim', 'musa@example.org', '0803', 'staff', 'DIRA', 'Department A1', 'Officer', ''],
            ['KT2', 'Amina Sani', 'AMINA@example.org', '', 'Director', 'directorate a', '', '', ''],
            ['KT3', 'Hadiza Lawal', 'hadiza@example.org', '', 'staff', '', '', 'HR Officer', 'hr;registry'],
        ])])->assertRedirect(route('admin.users.import'));

        $imported = session('imported');
        $this->assertCount(3, $imported);
        $this->assertSame(4, User::count()); // + admin

        $musa = User::where('staff_id', 'KT1')->first();
        $this->assertSame('Department A1', $musa->department->name);
        $this->assertTrue($musa->must_change_password);
        $this->assertTrue(Hash::check($imported[0]['password'], $musa->password));

        $amina = User::where('staff_id', 'KT2')->first();
        $this->assertSame(Rank::Director, $amina->rank);
        $this->assertSame('amina@example.org', $amina->email);
        $this->assertSame('Director', $amina->designation);

        $this->assertTrue(User::where('staff_id', 'KT3')->first()->hasAllRoles([Roles::HR, Roles::REGISTRY]));
    }

    public function test_any_bad_row_means_nothing_is_imported(): void
    {
        $this->org();
        $admin = $this->admin();
        User::factory()->create(['email' => 'taken@example.org']);

        $response = $this->actingAs($admin)->post(route('admin.users.import.store'), ['file' => $this->csv([
            ['KT1', 'Good Row', 'good@example.org', '', 'staff', 'DIRA', '', '', ''],
            ['KT2', 'Bad Rank', 'bad@example.org', '', 'boss', 'DIRA', '', '', ''],
            ['KT3', 'Bad Dir', 'dir@example.org', '', 'staff', 'NOPE', '', '', ''],
            ['KT4', 'Taken', 'taken@example.org', '', 'staff', '', '', '', ''],
            ['KT1', 'Duplicate', 'dupe@example.org', '', 'staff', '', '', '', ''],
            ['KT6', 'Admin Grab', 'grab@example.org', '', 'staff', '', '', '', 'super_admin'],
        ])]);

        $response->assertOk()->assertSee('Nothing was imported')
            ->assertSee('rank &quot;boss&quot;', false)
            ->assertSee('directorate &quot;NOPE&quot; not found', false)
            ->assertSee('appears twice')
            ->assertSee('Super Admin cannot be granted by import');
        $this->assertSame(2, User::count()); // admin + the pre-existing user only
    }

    public function test_missing_required_column_is_reported(): void
    {
        $file = UploadedFile::fake()->createWithContent('users.csv', "staff_id,name\nKT1,Someone\n");

        $this->actingAs($this->admin())->post(route('admin.users.import.store'), ['file' => $file])
            ->assertSessionHasErrors('file');
    }

    public function test_non_admin_cannot_import(): void
    {
        $this->actingAs(User::factory()->create())->post(route('admin.users.import.store'), ['file' => $this->csv([])])
            ->assertForbidden();
    }
}
