<?php

namespace Tests\Feature\Admin;

use App\Enums\Rank;
use App\Models\Department;
use App\Models\Directorate;
use App\Models\Document;
use App\Models\ExecutiveDirectorate;
use App\Services\Routing;
use Database\Seeders\OrganisationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class StructureTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_departments_supervising_ed_follows_its_directorate(): void
    {
        $ed1 = $this->userOfRank(Rank::ExecutiveDirector);
        $ed2 = $this->userOfRank(Rank::ExecutiveDirector);
        $rod = ExecutiveDirectorate::create(['name' => 'Revenue Operations Directorate', 'abbreviation' => 'ROD', 'ed_user_id' => $ed1->id]);
        $pit = Directorate::factory()->create(['executive_directorate_id' => $rod->id]);
        $this->assertSame($ed1->id, $pit->supervising_ed_id);

        $rod->update(['ed_user_id' => $ed2->id]);
        $this->assertSame($ed2->id, $pit->fresh()->supervising_ed_id, 'A new ED takes over all its departments');

        $pit->update(['executive_directorate_id' => null]);
        $this->assertNull($pit->fresh()->supervising_ed_id);
        $this->assertTrue($pit->fresh()->reportsToEc());
    }

    public function test_admin_manages_directorates_and_assigns_departments(): void
    {
        $admin = $this->admin();
        $ed = $this->userOfRank(Rank::ExecutiveDirector);

        $this->actingAs($admin)->post(route('admin.executive-directorates.store'), [
            'name' => 'Corporate Service Directorate', 'abbreviation' => 'csd', 'ed_user_id' => $ed->id, 'is_active' => '1',
        ])->assertRedirect(route('admin.executive-directorates.index'));
        $csd = ExecutiveDirectorate::where('abbreviation', 'CSD')->sole();

        // One ED leads one Directorate
        $this->actingAs($admin)->post(route('admin.executive-directorates.store'), [
            'name' => 'Other', 'abbreviation' => 'OTH', 'ed_user_id' => $ed->id,
        ])->assertSessionHasErrors('ed_user_id');

        $this->actingAs($admin)->post(route('admin.directorates.store'), [
            'name' => 'Finance & Accounts', 'abbreviation' => 'fad', 'executive_directorate_id' => $csd->id, 'is_active' => '1',
        ])->assertRedirect();
        $fad = Directorate::where('abbreviation', 'FAD')->sole();
        $this->assertSame($ed->id, $fad->supervising_ed_id);

        $this->actingAs($admin)->get(route('admin.executive-directorates.index'))->assertOk()->assertSee('Corporate Service Directorate')->assertSee('FAD');
        $this->actingAs($admin)->get(route('admin.directorates.index'))->assertOk()->assertSee('Corporate Service Directorate')->assertSee('Finance &amp; Accounts', false);

        $this->actingAs($admin)->delete(route('admin.executive-directorates.destroy', $csd))->assertSessionHasErrors('directorate');
        $this->assertNotSoftDeleted($csd);
    }

    public function test_desks_belong_to_an_area_office_and_take_its_department(): void
    {
        $admin = $this->admin();
        $fod = Directorate::factory()->create(['abbreviation' => 'FOD']);
        $other = Directorate::factory()->create();
        $office = Department::create(['directorate_id' => $fod->id, 'name' => 'Funtua Area Revenue Office', 'type' => 'area_office', 'abbreviation' => 'ARO-FUN']);

        $this->actingAs($admin)->post(route('admin.departments.store'), ['directorate_id' => $other->id, 'name' => 'Funtua – Collections', 'type' => 'desk'])
            ->assertSessionHasErrors('parent_id');
        $this->actingAs($admin)->post(route('admin.departments.store'), [
            'directorate_id' => $other->id, 'name' => 'Funtua – Collections', 'type' => 'desk', 'parent_id' => $office->id, 'is_active' => '1',
        ])->assertSessionHasNoErrors();

        $desk = Department::where('name', 'Funtua – Collections')->sole();
        $this->assertSame([$office->id, $fod->id], [$desk->parent_id, $desk->directorate_id]);

        $this->actingAs($admin)->get(route('admin.departments.index', ['type' => 'desk']))->assertOk()->assertSee('Funtua – Collections')->assertDontSee('Funtua Area Revenue Office (ARO-FUN)');
        $this->actingAs($admin)->get(route('admin.departments.edit', $desk))->assertOk()->assertSee('Area Revenue Office');
        $this->actingAs($admin)->get(route('admin.departments.create'))->assertOk();
        $this->actingAs($admin)->get(route('admin.directorates.edit', $fod))->assertOk()->assertSee('None: a unit of the Executive Chairman');
        $this->actingAs($admin)->get(route('admin.executive-directorates.create'))->assertOk();
        $this->actingAs($admin)->get(route('admin.structure.import'))->assertOk()->assertSee('download the current structure');

        $this->actingAs($admin)->delete(route('admin.departments.destroy', $office))->assertSessionHasErrors('department');
        $this->assertNotSoftDeleted($office);
    }

    public function test_memos_go_up_through_the_desk_the_controller_the_director_and_the_ed(): void
    {
        $ec = $this->userOfRank(Rank::ExecutiveChairman);
        $ed = $this->userOfRank(Rank::ExecutiveDirector);
        $rod = ExecutiveDirectorate::create(['name' => 'Revenue Operations Directorate', 'abbreviation' => 'ROD', 'ed_user_id' => $ed->id]);
        $fod = Directorate::factory()->create(['executive_directorate_id' => $rod->id]);
        $director = $this->userOfRank(Rank::Director, ['directorate_id' => $fod->id]);
        $fod->update(['head_user_id' => $director->id]);
        $office = Department::create(['directorate_id' => $fod->id, 'name' => 'Funtua Area Revenue Office', 'type' => 'area_office']);
        $desk = Department::create(['directorate_id' => $fod->id, 'parent_id' => $office->id, 'name' => 'Funtua – Collections', 'type' => 'desk']);
        $controller = $this->userOfRank(Rank::HeadOfDepartment, ['directorate_id' => $fod->id, 'department_id' => $office->id]);
        $office->update(['head_user_id' => $controller->id]);
        $officer = $this->userOfRank(Rank::Staff, ['directorate_id' => $fod->id, 'department_id' => $desk->id]);

        $routing = app(Routing::class);
        $this->assertTrue($routing->suggestedNext($officer)->is($controller), 'A desk with no head goes to the Area Revenue Controller');
        $this->assertTrue($routing->suggestedNext($controller)->is($director));
        $this->assertTrue($routing->suggestedNext($director)->is($ed));

        $deskHead = $this->userOfRank(Rank::Staff, ['directorate_id' => $fod->id, 'department_id' => $desk->id]);
        $desk->update(['head_user_id' => $deskHead->id]);
        $this->assertTrue($routing->suggestedNext($officer->fresh())->is($deskHead));
        $this->assertTrue($routing->suggestedNext($deskHead->fresh())->is($controller));

        // A vacant Director's post: up to the ED. A unit of the EC's office: to the EC.
        $pit = Directorate::factory()->create(['executive_directorate_id' => $rod->id]);
        $this->assertTrue($routing->suggestedNext($this->userOfRank(Rank::Staff, ['directorate_id' => $pit->id]))->is($ed));
        $audit = Directorate::factory()->create(['executive_directorate_id' => null]);
        $auditHead = $this->userOfRank(Rank::Director, ['directorate_id' => $audit->id]);
        $this->assertTrue($routing->suggestedNext($auditHead)->is($ec));

        // The Controller reads the register of the whole office, desks included
        $this->assertEqualsCanonicalizing([$office->id, $desk->id], Document::registerScope($controller)['departments']);
    }

    public function test_everyone_sees_the_organisation_chart(): void
    {
        $this->seed(OrganisationSeeder::class);
        $staff = $this->userOfRank(Rank::Staff);

        $this->actingAs($staff)->get(route('organisation'))->assertOk()
            ->assertSee('Revenue Operations Directorate')->assertSee('Personal Income Tax')->assertSee('Internal Audit')
            ->assertSee('18 Area Revenue Offices')->assertSee('Funtua Area Revenue Office')->assertSee('Zaria Road, opposite GGDSS Funtua')
            ->assertDontSee('Download (CSV)');
        $this->actingAs($staff)->get(route('admin.structure.import'))->assertForbidden();
    }

    public function test_the_structure_downloads_and_imports_from_csv(): void
    {
        $this->seed(OrganisationSeeder::class);
        $admin = $this->admin();

        $csv = $this->actingAs($admin)->get(route('admin.structure.export'))->streamedContent();
        $this->assertStringContainsString('department,FOD,"Field Operations",ROD', $csv);
        $this->assertStringContainsString('desk,FUN-COL,"Funtua – Collections",ARO-FUN', $csv);

        // Re-importing the download changes nothing
        $this->actingAs($admin)->post(route('admin.structure.import.store'), ['file' => UploadedFile::fake()->createWithContent('s.csv', $csv)])
            ->assertRedirect(route('organisation'))->assertSessionHas('status', 'Structure imported: 0 added, 0 updated.');

        // A problem anywhere: nothing is imported, every problem is listed
        $bad = "level,code,name,parent_code\noffice,X1,Somewhere,\narea_office,ARO-ZNG,Zango Area Revenue Office,ROD\ndesk,ZNG-COL,Zango – Collections,\n";
        $this->actingAs($admin)->post(route('admin.structure.import.store'), ['file' => UploadedFile::fake()->createWithContent('s.csv', $bad)])
            ->assertOk()->assertSee('level must be one of')->assertSee('parent_code ROD must be the code of a department')
            ->assertSee('parent_code is required for a desk');
        $this->assertNull(Department::where('abbreviation', 'ARO-ZNG')->first());

        $good = "level,code,name,parent_code,location,sort_order,active\n"
            ."desk,ZNG-COL,Zango – Collections,ARO-ZNG,,,\n"
            ."area_office,ARO-ZNG,Zango Area Revenue Office,FOD,Zango Town,,\n"
            ."department,IAU,Internal Audit Unit,,,,\n"
            ."directorate,ROD,Revenue Operations Directorate,,,,no\n";
        $this->actingAs($admin)->post(route('admin.structure.import.store'), ['file' => UploadedFile::fake()->createWithContent('s.csv', $good)])
            ->assertSessionHas('status', 'Structure imported: 2 added, 2 updated.');

        $office = Department::where('abbreviation', 'ARO-ZNG')->sole();
        $this->assertSame(['area_office', 'Zango Town', 'FOD'], [$office->type, $office->location, $office->directorate->abbreviation]);
        $this->assertSame($office->id, Department::where('abbreviation', 'ZNG-COL')->sole()->parent_id);
        $this->assertSame('Internal Audit Unit', Directorate::where('abbreviation', 'IAU')->sole()->name);
        $this->assertFalse(ExecutiveDirectorate::where('abbreviation', 'ROD')->sole()->is_active);
        $this->assertDatabaseHas('activity_log', ['log_name' => 'admin', 'event' => 'import']);
    }

    public function test_the_structure_seeder_can_run_again(): void
    {
        $this->seed(OrganisationSeeder::class);
        $this->seed(OrganisationSeeder::class);

        $this->assertSame(4, ExecutiveDirectorate::count());
        $this->assertSame(17, Directorate::count());
        $this->assertSame(109, Department::count());
        $this->assertSame(['PITD', 'NTRD', 'RTD', 'FOD'], ExecutiveDirectorate::where('abbreviation', 'ROD')->sole()->departments->pluck('abbreviation')->all());
    }
}
