<?php

namespace Tests\Feature\System;

use App\Enums\AttendanceResolution;
use App\Enums\DocumentStatus;
use App\Enums\DocumentType;
use App\Enums\IdCardKind;
use App\Enums\IdCardStatus;
use App\Enums\MovementAction;
use App\Enums\StaffStatus;
use App\Enums\TaskStatus;
use App\Models\AttendanceDay;
use App\Models\AttendanceException;
use App\Models\Directive;
use App\Models\Document;
use App\Models\IdCard;
use App\Models\LeaveRecord;
use App\Models\StaffRecord;
use App\Models\Task;
use App\Models\User;
use App\Support\Roles;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Documents\DocumentTestCase;

/** Phase 29: bringing records across from the old KTIRS-DAS database (built here as a small old-schema fixture). */
class LegacyImportTest extends DocumentTestCase
{
    private User $admin;

    private string $files;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-14 09:00');
        $this->admin = $this->admin(['name' => 'ICT Admin', 'staff_id' => 'ICT-ADMIN']);
        config(['database.connections.legacy' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => false]]);
        DB::purge('legacy');
        $this->buildOldDatabase();
        $this->files = storage_path('framework/testing/legacy-'.uniqid());
        File::ensureDirectoryExists($this->files.'/staff');
        File::ensureDirectoryExists($this->files.'/memos');
        $img = imagecreatetruecolor(40, 50);
        imagejpeg($img, $this->files.'/staff/p.jpg');
        imagedestroy($img);
        File::put($this->files.'/memos/m.pdf', '%PDF-1.4 old memo attachment');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->files);
        DB::purge('legacy');
        parent::tearDown();
    }

    public function test_a_trial_run_saves_nothing_and_a_committed_run_brings_everything_across_once(): void
    {
        $staffBefore = StaffRecord::count();
        $this->artisan('legacy:import', ['--files' => $this->files])
            ->expectsOutputToContain('Trial run')
            ->assertSuccessful();
        $this->assertSame($staffBefore, StaffRecord::count());
        $this->assertSame(0, DB::table('legacy_links')->count());
        $this->assertSame(0, Document::where('subject', 'Repairs to the Funtua office')->count());

        $this->artisan('legacy:import', ['--files' => $this->files, '--commit' => true])
            ->expectsOutputToContain('Stays in the old system')
            ->assertSuccessful();

        // Staff: posted by matching the structure; the administrator's record (no gender) is left out
        $amina = StaffRecord::where('file_number', 'KT/001')->firstOrFail();
        $this->assertSame('Bello', $amina->surname);
        $this->assertSame($this->a->id, $amina->directorate_id);
        $this->assertSame($this->deptA->id, $amina->department_id);
        $this->assertSame(8, $amina->grade_level);
        $this->assertSame('Senior Officer', $amina->designation);
        $this->assertNotNull($amina->photo_path);
        Storage::disk('local')->assertExists($amina->photo_path);
        $this->assertSame('Musa Bello', $amina->nextOfKin()->first()->name);
        $sani = StaffRecord::where('file_number', 'KT/002')->firstOrFail();
        $this->assertSame(StaffStatus::Retired, $sani->status);
        $this->assertNull($sani->directorate_id); // "Mystery Unit" matches nothing
        $this->assertSame('director', $sani->rank->value);
        $this->assertFalse(StaffRecord::where('file_number', 'ADM-1')->exists());

        // Logins: new password, must change it; role carried; old administrator not carried
        $user = $amina->user;
        $this->assertNotNull($user);
        $this->assertSame('KT/001', $user->staff_id);
        $this->assertTrue($user->must_change_password);
        $this->assertTrue($user->is_active);
        $this->assertTrue($user->hasRole(Roles::HR));
        $this->assertFalse(password_verify('old-secret', $user->password));
        $this->assertFalse($sani->user->is_active); // retired
        $this->assertSame(2, User::where('staff_id', 'like', 'KT/%')->count());

        // History, ID cards (the newer replaces the older), leave granted only
        $this->assertSame('promotion', $amina->history()->first()->kind->value);
        $cards = IdCard::where('staff_record_id', $amina->id)->orderBy('id')->get();
        $this->assertCount(2, $cards);
        $this->assertSame(IdCardStatus::Replaced, $cards[0]->status);
        $this->assertSame(IdCardStatus::Issued, $cards[1]->status);
        $this->assertSame(IdCardKind::Renewal, $cards[1]->kind);
        $this->assertSame($cards[0]->id, $cards[1]->replaces_id);
        $this->assertSame('ID-2026-000002', $cards[1]->number);
        $this->assertSame(1, LeaveRecord::where('staff_record_id', $amina->id)->count());
        $this->assertSame(5, LeaveRecord::where('staff_record_id', $amina->id)->first()->days);

        // Attendance: the day and its exception, closed so nobody is asked to explain it again
        $day = AttendanceDay::where('staff_record_id', $amina->id)->firstOrFail();
        $this->assertSame('late', $day->status->value);
        $this->assertSame('2026-12-01 08:40:00', $day->clock_in_at->toDateTimeString());
        $x = AttendanceException::where('staff_record_id', $amina->id)->firstOrFail();
        $this->assertSame('resolved', $x->status);
        $this->assertSame(AttendanceResolution::NoAction, $x->resolution);
        $this->assertSame($day->id, $x->attendance_day_id);

        // Directive and task, with their old numbers
        $directive = Directive::where('number', 'OLD/DIR/1')->firstOrFail();
        $this->assertSame('open', $directive->status->value);
        $this->assertSame('urgent', $directive->urgency->value);
        $this->assertSame($sani->user_id, $directive->issued_by);
        $this->assertSame('submitted', $directive->assignments()->first()->status->value);
        $task = Task::where('number', 'OLD/TSK/1')->firstOrFail();
        $this->assertSame(TaskStatus::Done, $task->status);
        $this->assertSame($user->id, $task->assigned_to);
        $this->assertTrue($task->comments()->where('body', 'All three reports filed')->exists());

        // Memo: closed, with its trail, cc and attachment; the draft stays behind
        $memo = Document::where('reference', 'KTIRS/OLD/MEMO/1')->firstOrFail();
        $this->assertSame(DocumentType::Memo, $memo->type);
        $this->assertSame(DocumentStatus::Closed, $memo->status);
        $this->assertSame($user->id, $memo->created_by);
        $this->assertSame($sani->user_id, $memo->addressed_to_id);
        $this->assertStringContainsString('<p>Line two</p>', $memo->body);
        $this->assertTrue($memo->movements()->where('minute', 'like', 'Old system: Approved%Fine')->exists());
        $this->assertSame(MovementAction::Closed, $memo->movements()->reorder()->orderByDesc('id')->first()->action);
        $this->assertSame(1, $memo->attachments()->count());
        $this->assertFalse(Document::where('subject', 'Unsent draft')->exists());

        // Incoming letter
        $letter = Document::where('reference', 'IN/1')->firstOrFail();
        $this->assertSame(DocumentType::Incoming, $letter->type);
        $this->assertSame('Ministry of Finance', $letter->external_party);
        $this->assertSame('courier', $letter->received_via->value);
        $this->assertTrue($letter->movements()->where('minute', 'like', '%by Old Admin%Treat as urgent%')->exists());

        // The pages of what came across open (once the first-sign-in password change is done)
        $user->forceFill(['must_change_password' => false])->save();
        $this->actingAs($user)->get(route('documents.show', $memo))->assertOk()->assertSee('Old system: Approved');
        $this->actingAs($this->hr)->get(route('hr.staff.show', $amina))->assertOk();

        // Run again: nothing is brought twice
        $links = DB::table('legacy_links')->count();
        $documents = Document::count();
        $this->artisan('legacy:import', ['--files' => $this->files, '--commit' => true])->assertSuccessful();
        $this->assertSame($links, DB::table('legacy_links')->count());
        $this->assertSame($documents, Document::count());
        $this->assertSame(2, IdCard::where('staff_record_id', $amina->id)->count());
    }

    public function test_a_map_file_places_unmatched_units_and_existing_staff_are_linked_not_copied(): void
    {
        $existing = StaffRecord::factory()->create(['file_number' => 'KT/001', 'surname' => 'Bello', 'first_name' => 'Amina', 'gender' => 'female', 'directorate_id' => null]);
        $map = $this->files.'/map.csv';
        File::put($map, "level,code,directorate,department\nunit,XYZ,DIRB,\n");

        $this->artisan('legacy:import', ['--only' => 'staff,logins', '--map' => $map, '--commit' => true, '--passwords' => true])
            ->expectsOutputToContain('Temporary passwords')->assertSuccessful();

        // "Mystery Unit" is placed by the map; the existing record is linked, never overwritten
        $this->assertSame($this->b->id, StaffRecord::where('file_number', 'KT/002')->first()->directorate_id);
        $this->assertSame(1, StaffRecord::where('file_number', 'KT/001')->count());
        $this->assertSame($existing->id, DB::table('legacy_links')->where('source_table', 'staff')->where('source_id', 2)->value('target_id'));
        $this->assertNull($existing->fresh()->directorate_id);
        $this->assertNotNull($existing->fresh()->user_id);

        // The sheet of temporary passwords lists only logins that can sign in (not the retired officer)
        $sheets = Storage::disk('local')->files('legacy-import');
        $this->assertCount(1, $sheets);
        $this->assertStringContainsString('"KT/001"', Storage::disk('local')->get($sheets[0]));
        $this->assertStringNotContainsString('KT/002', Storage::disk('local')->get($sheets[0]));

        // A map naming a directorate that does not exist, or an unknown section, is refused and nothing is saved
        File::put($map, "level,code,directorate,department\nunit,ASS,NOPE,\n");
        $this->artisan('legacy:import', ['--map' => $map, '--commit' => true])->expectsOutputToContain('NOPE')->assertFailed();
        $this->artisan('legacy:import', ['--only' => 'payroll'])->expectsOutputToContain('Unknown section')->assertFailed();
        $this->assertFalse(Document::where('reference', 'KTIRS/OLD/MEMO/1')->exists());
    }

    public function test_the_qr_code_of_a_card_printed_by_the_old_system_still_checks(): void
    {
        $this->artisan('legacy:import', ['--only' => 'staff,id_cards', '--commit' => true])->assertSuccessful();
        $card = IdCard::where('number', 'ID-2026-000002')->firstOrFail();

        $this->get('/id_verify.php?token='.str_repeat('b', 32).'&staff=KT%2F001')
            ->assertRedirect(route('id-cards.verify', $card->verification_code));
        $this->get('/id_verify.php?token='.str_repeat('f', 32))->assertOk()->assertSee('matches this QR code');
        $this->get('/id_verify.php?token=../../etc')->assertOk()->assertSee('matches this QR code');
    }

    // ------------------------------------------------------------------ the old database

    private function buildOldDatabase(): void
    {
        $s = Schema::connection('legacy');
        $s->create('roles', function (Blueprint $t) {
            $t->id();
            $t->string('code');
            $t->string('name');
        });
        $s->create('directorates', function (Blueprint $t) {
            $t->id();
            $t->string('code');
            $t->string('name');
        });
        $s->create('departments', function (Blueprint $t) {
            $t->id();
            $t->integer('directorate_id');
            $t->string('code');
            $t->string('name');
        });
        $s->create('units', function (Blueprint $t) {
            $t->id();
            $t->integer('department_id');
            $t->string('code');
            $t->string('name');
        });
        $s->create('positions', function (Blueprint $t) {
            $t->id();
            $t->string('title');
        });
        $s->create('staff', function (Blueprint $t) {
            $t->id();
            foreach (['staff_number', 'file_number', 'first_name', 'middle_name', 'last_name', 'gender', 'date_of_birth', 'marital_status', 'nationality', 'state_of_origin', 'lga', 'phone', 'alt_phone', 'email', 'address', 'photo', 'designation', 'grade_level', 'step', 'employment_type', 'date_of_appointment', 'date_of_confirmation', 'date_of_present_appointment', 'status', 'next_of_kin_name', 'next_of_kin_phone', 'next_of_kin_relationship', 'next_of_kin_address', 'emergency_contact_name', 'emergency_contact_phone', 'bank_name', 'bank_account_number', 'pension_pin', 'pension_administrator', 'deleted_at'] as $c) {
                $t->string($c)->nullable();
            }
            foreach (['directorate_id', 'department_id', 'unit_id', 'position_id'] as $c) {
                $t->integer($c)->nullable();
            }
        });
        $s->create('users', function (Blueprint $t) {
            $t->id();
            $t->integer('staff_id')->nullable();
            $t->string('username');
            $t->string('full_name')->nullable();
            $t->string('email')->nullable();
            $t->string('password_hash')->nullable();
            $t->integer('role_id')->nullable();
            $t->boolean('is_super_admin')->default(false);
            $t->string('status')->default('active');
            $t->string('deleted_at')->nullable();
        });
        $s->create('staff_history', function (Blueprint $t) {
            $t->id();
            $t->integer('staff_id');
            foreach (['event_type', 'title', 'description', 'effective_date', 'reference', 'created_at'] as $c) {
                $t->string($c)->nullable();
            }
            $t->integer('created_by')->nullable();
        });
        $s->create('id_cards', function (Blueprint $t) {
            $t->id();
            $t->integer('staff_id');
            $t->integer('version')->default(1);
            foreach (['card_number', 'issue_date', 'expiry_date', 'qr_token', 'status', 'revoked_reason', 'created_at', 'updated_at'] as $c) {
                $t->string($c)->nullable();
            }
        });
        $s->create('leave_types', function (Blueprint $t) {
            $t->id();
            foreach (['code', 'name', 'gender_restriction'] as $c) {
                $t->string($c)->nullable();
            }
            $t->integer('default_days')->default(0);
            $t->boolean('requires_document')->default(false);
        });
        $s->create('leave_applications', function (Blueprint $t) {
            $t->id();
            foreach (['reference', 'start_date', 'end_date', 'reason', 'status'] as $c) {
                $t->string($c)->nullable();
            }
            foreach (['staff_id', 'leave_type_id', 'days_requested', 'approved_by'] as $c) {
                $t->integer($c)->nullable();
            }
        });
        $s->create('attendance', function (Blueprint $t) {
            $t->id();
            $t->integer('staff_id');
            foreach (['work_date', 'check_in', 'check_out', 'status', 'ip_address', 'remarks'] as $c) {
                $t->string($c)->nullable();
            }
            foreach (['late_minutes', 'early_minutes', 'worked_minutes'] as $c) {
                $t->integer($c)->default(0);
            }
        });
        $s->create('attendance_exceptions', function (Blueprint $t) {
            $t->id();
            foreach (['staff_id', 'attendance_id', 'minutes_late', 'minutes_early', 'resolved_by'] as $c) {
                $t->integer($c)->nullable();
            }
            foreach (['exception_date', 'exception_type', 'description', 'status', 'resolution_type', 'resolution_notes', 'resolved_at'] as $c) {
                $t->string($c)->nullable();
            }
        });
        $s->create('directives', function (Blueprint $t) {
            $t->id();
            foreach (['reference', 'subject', 'instruction', 'priority', 'deadline', 'status', 'created_at', 'updated_at'] as $c) {
                $t->string($c)->nullable();
            }
            $t->integer('issued_by')->nullable();
        });
        $s->create('directive_assignments', function (Blueprint $t) {
            $t->id();
            foreach (['directive_id', 'assigned_to', 'progress'] as $c) {
                $t->integer($c)->nullable();
            }
            foreach (['status', 'response', 'responded_at', 'created_at', 'updated_at'] as $c) {
                $t->string($c)->nullable();
            }
        });
        $s->create('tasks', function (Blueprint $t) {
            $t->id();
            foreach (['reference', 'title', 'description', 'priority', 'start_date', 'deadline', 'status', 'completed_at', 'created_at', 'updated_at'] as $c) {
                $t->string($c)->nullable();
            }
            foreach (['assigned_to', 'assigned_by', 'progress'] as $c) {
                $t->integer($c)->nullable();
            }
        });
        $s->create('task_comments', function (Blueprint $t) {
            $t->id();
            $t->integer('task_id');
            $t->integer('user_id')->nullable();
            $t->text('comment')->nullable();
            $t->string('created_at')->nullable();
        });
        $s->create('memos', function (Blueprint $t) {
            $t->id();
            foreach (['reference', 'memo_date', 'subject', 'body', 'priority', 'confidentiality', 'memo_type', 'status', 'created_at', 'updated_at'] as $c) {
                $t->text($c)->nullable();
            }
            $t->integer('from_user_id')->nullable();
        });
        $s->create('memo_recipients', function (Blueprint $t) {
            $t->id();
            foreach (['memo_id', 'user_id', 'step_order'] as $c) {
                $t->integer($c)->nullable();
            }
            $t->string('recipient_type');
            $t->string('read_at')->nullable();
        });
        $s->create('memo_history', function (Blueprint $t) {
            $t->id();
            foreach (['memo_id', 'user_id'] as $c) {
                $t->integer($c)->nullable();
            }
            foreach (['action', 'from_status', 'to_status', 'comment', 'created_at'] as $c) {
                $t->string($c)->nullable();
            }
        });
        $s->create('memo_attachments', function (Blueprint $t) {
            $t->id();
            $t->integer('memo_id');
            foreach (['original_name', 'file_path', 'mime_type'] as $c) {
                $t->string($c)->nullable();
            }
        });
        $s->create('incoming_mail', function (Blueprint $t) {
            $t->id();
            foreach (['reference', 'sender_name', 'sender_organisation', 'sender_address', 'subject', 'date_on_letter', 'date_registered', 'channel', 'category', 'summary', 'attachment_path', 'notes', 'confidentiality', 'priority', 'status', 'date_received', 'chairman_instruction', 'closed_at', 'created_at', 'updated_at'] as $c) {
                $t->text($c)->nullable();
            }
            foreach (['registered_by', 'assigned_user_id'] as $c) {
                $t->integer($c)->nullable();
            }
        });
        $s->create('incoming_mail_movements', function (Blueprint $t) {
            $t->id();
            foreach (['mail_id', 'actor_user_id', 'from_user_id', 'to_user_id'] as $c) {
                $t->integer($c)->nullable();
            }
            foreach (['action', 'instruction', 'notes', 'created_at'] as $c) {
                $t->string($c)->nullable();
            }
        });
        $s->create('incoming_mail_attachments', function (Blueprint $t) {
            $t->id();
            $t->integer('mail_id');
            foreach (['original_name', 'file_path', 'mime_type'] as $c) {
                $t->string($c)->nullable();
            }
        });
        $s->create('audit_logs', function (Blueprint $t) {
            $t->id();
            $t->string('action');
        });

        $db = DB::connection('legacy');
        $db->table('roles')->insert([['id' => 1, 'code' => 'super_admin', 'name' => 'Super Admin'], ['id' => 2, 'code' => 'hr_manager', 'name' => 'HR'], ['id' => 3, 'code' => 'staff', 'name' => 'Staff'], ['id' => 4, 'code' => 'director', 'name' => 'Director']]);
        $db->table('directorates')->insert(['id' => 1, 'code' => 'OLD', 'name' => 'Old Directorate']);
        $db->table('departments')->insert(['id' => 1, 'directorate_id' => 1, 'code' => 'OLDD', 'name' => 'Old Department']);
        $db->table('units')->insert([['id' => 1, 'department_id' => 1, 'code' => 'ASS', 'name' => 'Assessment Unit'], ['id' => 2, 'department_id' => 1, 'code' => 'XYZ', 'name' => 'Mystery Unit']]);
        $db->table('positions')->insert(['id' => 1, 'title' => 'Senior Officer']);
        $db->table('staff')->insert([
            ['id' => 1, 'staff_number' => 'ADM-1', 'file_number' => null, 'first_name' => 'System', 'last_name' => 'Admin', 'gender' => null, 'status' => 'active', 'unit_id' => null, 'position_id' => null, 'grade_level' => null, 'photo' => null, 'next_of_kin_name' => null, 'employment_type' => 'permanent'],
            ['id' => 2, 'staff_number' => 'S-001', 'file_number' => 'KT/001', 'first_name' => 'Amina', 'last_name' => 'Bello', 'gender' => 'female', 'status' => 'active', 'unit_id' => 1, 'position_id' => 1, 'grade_level' => 'GL 08', 'photo' => 'staff/p.jpg', 'next_of_kin_name' => 'Musa Bello', 'employment_type' => 'permanent'],
            ['id' => 3, 'staff_number' => 'S-002', 'file_number' => 'KT/002', 'first_name' => 'Sani', 'last_name' => 'Garba', 'gender' => 'male', 'status' => 'retired', 'unit_id' => 2, 'position_id' => null, 'grade_level' => '14', 'photo' => null, 'next_of_kin_name' => null, 'employment_type' => 'contract'],
        ]);
        $db->table('users')->insert([
            ['id' => 1, 'staff_id' => 1, 'username' => 'admin', 'full_name' => 'Old Admin', 'email' => 'admin@old.test', 'password_hash' => password_hash('old-secret', PASSWORD_BCRYPT), 'role_id' => 1, 'is_super_admin' => true, 'status' => 'active'],
            ['id' => 2, 'staff_id' => 2, 'username' => 'amina', 'full_name' => 'Amina Bello', 'email' => 'amina@old.test', 'password_hash' => password_hash('old-secret', PASSWORD_BCRYPT), 'role_id' => 2, 'is_super_admin' => false, 'status' => 'active'],
            ['id' => 3, 'staff_id' => 3, 'username' => 'sani', 'full_name' => 'Sani Garba', 'email' => null, 'password_hash' => password_hash('old-secret', PASSWORD_BCRYPT), 'role_id' => 4, 'is_super_admin' => false, 'status' => 'active'],
        ]);
        $db->table('staff_history')->insert(['staff_id' => 2, 'event_type' => 'promotion', 'title' => 'Promoted to GL 08', 'effective_date' => '2025-01-01', 'created_by' => 1]);
        $db->table('id_cards')->insert([
            ['staff_id' => 2, 'version' => 1, 'card_number' => 'ID-2026-000001', 'issue_date' => '2024-01-10', 'expiry_date' => '2028-01-09', 'qr_token' => str_repeat('a', 32), 'status' => 'replaced'],
            ['staff_id' => 2, 'version' => 2, 'card_number' => 'ID-2026-000002', 'issue_date' => '2026-06-01', 'expiry_date' => '2030-05-31', 'qr_token' => str_repeat('b', 32), 'status' => 'active'],
        ]);
        $db->table('leave_types')->insert([['id' => 1, 'code' => 'ANNUAL', 'name' => 'Annual Leave', 'default_days' => 30], ['id' => 2, 'code' => 'SPECIAL', 'name' => 'Special Leave', 'default_days' => 5]]);
        $db->table('leave_applications')->insert([
            ['reference' => 'LV/1', 'staff_id' => 2, 'leave_type_id' => 1, 'start_date' => '2026-11-02', 'end_date' => '2026-11-06', 'days_requested' => 5, 'reason' => 'Rest', 'status' => 'APPROVED', 'approved_by' => 3],
            ['reference' => 'LV/2', 'staff_id' => 2, 'leave_type_id' => 2, 'start_date' => '2027-01-04', 'end_date' => '2027-01-05', 'days_requested' => 2, 'reason' => null, 'status' => 'SUBMITTED', 'approved_by' => null],
        ]);
        $db->table('attendance')->insert(['id' => 1, 'staff_id' => 2, 'work_date' => '2026-12-01', 'check_in' => '08:40:00', 'check_out' => '16:00:00', 'status' => 'late', 'late_minutes' => 40]);
        $db->table('attendance_exceptions')->insert(['staff_id' => 2, 'attendance_id' => 1, 'exception_date' => '2026-12-01', 'exception_type' => 'late_arrival', 'minutes_late' => 40, 'status' => 'open']);
        $db->table('directives')->insert(['id' => 1, 'reference' => 'OLD/DIR/1', 'subject' => 'Clear the backlog', 'instruction' => 'Clear all pending returns.', 'priority' => 'high', 'deadline' => '2026-12-31', 'status' => 'in_progress', 'issued_by' => 3]);
        $db->table('directive_assignments')->insert(['directive_id' => 1, 'assigned_to' => 2, 'status' => 'submitted', 'progress' => 90, 'response' => 'Nearly done', 'responded_at' => '2026-12-10 10:00:00']);
        $db->table('tasks')->insert(['id' => 1, 'reference' => 'OLD/TSK/1', 'title' => 'File the reports', 'priority' => 'normal', 'status' => 'completed', 'assigned_to' => 2, 'assigned_by' => 3, 'progress' => 100, 'completed_at' => '2026-12-05 12:00:00']);
        $db->table('task_comments')->insert(['task_id' => 1, 'user_id' => 2, 'comment' => 'All three reports filed', 'created_at' => '2026-12-05 11:00:00']);
        $db->table('memos')->insert([
            ['id' => 1, 'reference' => 'KTIRS/OLD/MEMO/1', 'memo_date' => '2026-12-02', 'subject' => 'Repairs to the Funtua office', 'body' => "Line one\n\nLine two", 'priority' => 'normal', 'confidentiality' => 'internal', 'memo_type' => 'internal', 'status' => 'SUBMITTED', 'from_user_id' => 2, 'created_at' => '2026-12-02 09:00:00', 'updated_at' => '2026-12-03 09:00:00'],
            ['id' => 2, 'reference' => null, 'memo_date' => null, 'subject' => 'Unsent draft', 'body' => 'x', 'priority' => 'normal', 'confidentiality' => 'internal', 'memo_type' => 'internal', 'status' => 'DRAFT', 'from_user_id' => 2, 'created_at' => '2026-12-02 09:00:00', 'updated_at' => null],
        ]);
        $db->table('memo_recipients')->insert([['memo_id' => 1, 'user_id' => 3, 'recipient_type' => 'to', 'step_order' => 1], ['memo_id' => 1, 'user_id' => 1, 'recipient_type' => 'cc', 'step_order' => 2]]);
        $db->table('memo_history')->insert(['memo_id' => 1, 'user_id' => 3, 'action' => 'approved', 'from_status' => 'SUBMITTED', 'to_status' => 'APPROVED', 'comment' => 'Fine', 'created_at' => '2026-12-03 09:00:00']);
        $db->table('memo_attachments')->insert(['memo_id' => 1, 'original_name' => 'quote.pdf', 'file_path' => 'memos/m.pdf', 'mime_type' => 'application/pdf']);
        $db->table('incoming_mail')->insert(['id' => 1, 'reference' => 'IN/1', 'sender_name' => null, 'sender_organisation' => 'Ministry of Finance', 'subject' => 'Budget call circular', 'date_on_letter' => '2026-11-28', 'date_received' => '2026-12-01 10:00:00', 'channel' => 'courier', 'summary' => 'Call for the 2027 budget.', 'status' => 'closed', 'registered_by' => 2, 'priority' => 'high']);
        $db->table('incoming_mail_movements')->insert(['mail_id' => 1, 'actor_user_id' => 1, 'to_user_id' => 3, 'action' => 'forwarded', 'instruction' => 'Treat as urgent', 'created_at' => '2026-12-01 11:00:00']);
        $db->table('audit_logs')->insert(['action' => 'login']);
    }
}
