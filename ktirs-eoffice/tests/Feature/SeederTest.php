<?php

namespace Tests\Feature;

use App\Enums\Rank;
use App\Models\Circular;
use App\Models\Delegation;
use App\Models\Department;
use App\Models\Directorate;
use App\Models\Dispatch;
use App\Models\Document;
use App\Models\FileItem;
use App\Models\FileRequest;
use App\Models\LeaveRecord;
use App\Models\LeaveType;
use App\Models\OfficeFile;
use App\Models\Posting;
use App\Models\StaffRecord;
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
        $this->assertSame(10, User::where('staff_id', 'like', 'DEMO-%')->where('rank', 'staff')->whereDoesntHave('roles')->count());
        // A P.A. for the EC and for each ED
        $this->assertSame(3, User::whereNotNull('pa_to_id')->count());
        $this->assertSame(1, User::where('pa_to_id', User::ofRank(Rank::ExecutiveChairman)->value('id'))->count());

        $admin = User::role(Roles::SUPER_ADMIN)->sole();
        $this->assertTrue($admin->must_change_password);

        $ec = User::ofRank(Rank::ExecutiveChairman)->sole();
        $secretary = User::role(Roles::SECRETARY)->sole();
        $this->assertTrue($secretary->canActFor($ec));
        $this->assertSame(1, Delegation::count());

        // Every DEMO login has an HR record; six more staff wait for ICT
        $this->assertSame(0, User::where('staff_id', 'like', 'DEMO-%')->whereDoesntHave('staffRecord')->count());
        $this->assertSame(6, StaffRecord::whereNull('user_id')->count());
        $this->assertSame(8, LeaveType::count());
        $this->assertSame(1, LeaveRecord::count());
        $this->assertSame(1, Posting::where('status', 'scheduled')->count());
        $this->assertSame(1, Document::where('type', 'leave')->count());

        // Registry samples: letters in, letters out, and the dispatch register
        $this->assertSame(3, Document::where('type', 'incoming')->count());
        $this->assertSame(1, Document::where('type', 'incoming')->where('is_confidential', true)->count());
        $this->assertSame(2, Dispatch::where('status', 'pending')->count());
        $this->assertSame(1, Dispatch::where('status', 'delivered')->count());

        // File registry samples
        $this->assertSame(7, OfficeFile::count());
        $this->assertSame(1, OfficeFile::overdue()->count());
        $this->assertSame(1, OfficeFile::where('category', 'personal')->whereNotNull('staff_record_id')->count());
        $this->assertSame(5, Document::whereNotNull('file_id')->count());
        $this->assertSame(0, Document::whereIn('type', ['incoming', 'outgoing'])->where('status', '!=', 'draft')->whereNull('office_id')->count(), 'Every letter belongs to an office');
        $this->assertSame(0, Dispatch::whereNull('office_id')->count());
        $this->assertSame(5, OfficeFile::whereHas('custodian', fn ($q) => $q->whereNotNull('pa_to_id'))->count());
        $this->assertSame(1, FileRequest::where('status', 'pending')->count());

        // Circulars: two published and filed, one draft
        $this->assertSame(2, Circular::where('status', 'published')->whereNotNull('pdf_path')->count());
        $this->assertSame(1, Circular::where('status', 'draft')->count());
        $allStaff = Circular::where('audience', 'all')->where('status', 'published')->sole();
        $this->assertSame(User::where('is_active', true)->count(), $allStaff->reads()->count());
        $this->assertSame(9, $allStaff->reads()->whereNotNull('acknowledged_at')->count(), 'eight staff and the EC');
        $this->assertSame(2, FileItem::whereNotNull('circular_id')->count());
    }

    public function test_seeder_can_run_twice_without_duplicates(): void
    {
        $this->seed(DatabaseSeeder::class);
        $users = User::count();

        $this->seed(DatabaseSeeder::class);

        $this->assertSame($users, User::count());
        $this->assertSame(1, LeaveRecord::count());
        $this->assertSame(3, Dispatch::count());
        $this->assertSame(7, OfficeFile::count());
        $this->assertSame(4, Directorate::count());
    }
}
