<?php

namespace Database\Seeders;

use App\Enums\DocumentType;
use App\Enums\EmploymentType;
use App\Enums\HistoryKind;
use App\Enums\Rank;
use App\Enums\StaffStatus;
use App\Models\Directorate;
use App\Models\Document;
use App\Models\LeaveType;
use App\Models\Posting;
use App\Models\StaffRecord;
use App\Models\User;
use App\Services\DocumentWorkflow;
use App\Services\Hr\LeaveService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Sample HR data for the DEMO users: a personnel record for each, a few staff
 * registered by HR who have no login yet, leave, a posting and a pending
 * leave application. Run by DemoSeeder; does nothing if already seeded.
 */
class DemoHrSeeder extends Seeder
{
    private const FEMALE = ['Hauwa', 'Fatima', 'Zainab', 'Maryam', 'Aisha', 'Khadija', 'Rakiya', 'Halima', 'Binta', 'Hadiza', 'Asmau', 'Safiya'];

    public function run(): void
    {
        if (StaffRecord::where('file_number', 'like', 'DEMO-%')->exists()) {
            return;
        }
        $hr = User::where('staff_id', 'DEMO-0030')->first();
        $i = 0;

        User::where('staff_id', 'like', 'DEMO-%')->orderBy('staff_id')->get()->each(function (User $user) use (&$i, $hr) {
            $i++;
            [$first, $surname] = array_pad(explode(' ', $user->name, 2), 2, 'Staff');
            $grade = match ($user->rank) {
                Rank::ExecutiveChairman, Rank::ExecutiveDirector => 17,
                Rank::Director => 16,
                Rank::HeadOfDepartment => 14,
                Rank::Staff => str_contains((string) $user->designation, 'Senior') ? 10 : 8,
            };
            $record = new StaffRecord([
                'file_number' => $user->staff_id,
                'title' => in_array($first, self::FEMALE, true) ? 'Hajiya' : 'Mal.',
                'surname' => $surname,
                'first_name' => $first,
                'gender' => in_array($first, self::FEMALE, true) ? 'female' : 'male',
                // One Director close to retirement, to show the retirement report
                'date_of_birth' => $user->staff_id === 'DEMO-0010' ? '1967-02-14' : Carbon::create(1975 + ($i % 15), ($i % 12) + 1, ($i % 27) + 1)->toDateString(),
                'marital_status' => 'married',
                'blood_group' => ['O+', 'A+', 'B+', 'O-', 'AB+', 'A-'][$i % 6],
                'state_of_origin' => 'Katsina',
                'lga' => ['Katsina', 'Daura', 'Funtua', 'Malumfashi', 'Dutsin-Ma'][$i % 5],
                'phone' => $user->phone,
                'email' => $user->email,
                'employment_type' => EmploymentType::Permanent,
                'cadre' => $user->rank->canApprove() ? 'Administration' : 'Revenue',
                'grade_level' => $grade,
                'step' => ($i % 5) + 1,
                'designation' => $user->designation,
                'rank' => $user->rank,
                'date_of_first_appointment' => Carbon::create(1998 + ($i % 18), (($i * 5) % 12) + 1, 1)->toDateString(),
                'pfa_name' => 'Sample PFA Ltd',
            ]);
            $record->user_id = $user->id;
            $record->directorate_id = $user->directorate_id;
            $record->department_id = $user->department_id;
            $record->date_posted_to_current = $record->date_of_first_appointment;
            $record->status = StaffStatus::Active;
            $record->created_by = $hr?->id;
            $record->saveQuietly();

            $record->nextOfKin()->create(['name' => 'Next of kin of '.$first, 'relationship' => $record->gender === 'female' ? 'Husband' : 'Wife', 'phone' => '0803000'.str_pad((string) $i, 4, '0', STR_PAD_LEFT)]);
            $record->qualifications()->create(['qualification' => $grade >= 14 ? 'M.Sc / M.A / MBA' : 'HND', 'course' => 'Accountancy', 'institution' => 'Hassan Usman Katsina Polytechnic', 'year_obtained' => 1995 + ($i % 20)]);
        });

        // Registered by HR, waiting for ICT to create their logins
        $dirs = Directorate::with('departments')->orderBy('sort_order')->get();
        foreach (['Abubakar Tukur', 'Hadiza Lawal', 'Kabiru Sada', 'Asmau Bello', 'Musa Yar\'Adua', 'Safiya Dikko'] as $n => $name) {
            [$first, $surname] = explode(' ', $name, 2);
            $dir = $dirs[$n % max(1, $dirs->count())] ?? null;
            $record = new StaffRecord([
                'file_number' => 'DEMO-'.(40 + $n), 'surname' => $surname, 'first_name' => $first,
                'gender' => in_array($first, self::FEMALE, true) ? 'female' : 'male', 'date_of_birth' => Carbon::create(1992 + $n, 3, 10 + $n)->toDateString(),
                'employment_type' => $n === 5 ? EmploymentType::Contract : EmploymentType::Permanent, 'grade_level' => 7, 'step' => 1,
                'rank' => Rank::Staff, 'designation' => 'Revenue Officer II', 'cadre' => 'Revenue', 'state_of_origin' => 'Katsina',
                'date_of_first_appointment' => now()->subMonths(2)->startOfMonth()->toDateString(),
            ]);
            $record->directorate_id = $dir?->id;
            $record->department_id = $dir?->departments->first()?->id;
            $record->date_posted_to_current = $record->date_of_first_appointment;
            $record->status = StaffStatus::Active;
            $record->created_by = $hr?->id;
            $record->saveQuietly();
        }

        if (! $hr) {
            return;
        }

        // A promotion in someone's history
        $bashir = StaffRecord::where('file_number', 'DEMO-0011')->first();
        $bashir?->history()->create(['kind' => HistoryKind::Promotion, 'event_date' => now()->subYear()->startOfYear(), 'title' => 'Promoted from GL 09 to GL 10 (Senior Revenue Officer)',
            'reference' => 'KTIRS/HR/PRM/'.now()->subYear()->year.'/014', 'data' => ['before' => ['grade_level' => 9], 'after' => ['grade_level' => 10]], 'recorded_by' => $hr->id]);
        $bashir?->update(['date_of_present_appointment' => now()->subYear()->startOfYear()]);
        $bashir?->history()->create(['kind' => HistoryKind::Training, 'event_date' => now()->subMonths(4), 'title' => 'Tax audit techniques workshop (CITN)', 'recorded_by' => $hr->id]);

        // Someone on annual leave right now
        $annual = LeaveType::where('code', 'ANNUAL')->first();
        $onLeave = StaffRecord::where('file_number', 'DEMO-0015')->first();
        if ($annual && $onLeave) {
            // Leave may not cross a year end, so keep the sample inside this calendar year.
            $from = today()->subDays(2)->max(today()->startOfYear());
            $to = today()->addDays(9)->min(today()->endOfYear()->startOfDay());
            app(LeaveService::class)->record($onLeave, $annual, $from, $to, $hr, ['note' => 'Sample leave']);
        }

        // A posting waiting to take effect
        $mover = StaffRecord::where('file_number', 'DEMO-0012')->first();
        $target = $dirs->firstWhere('abbreviation', 'AGSD');
        if ($mover && $target) {
            $posting = new Posting(['to_directorate_id' => $target->id, 'to_department_id' => $target->departments->first()?->id,
                'effective_date' => now()->addWeeks(2)->toDateString(), 'reference' => 'KTIRS/HR/PST/'.now()->year.'/003', 'reason' => 'Routine redeployment']);
            $posting->staff_record_id = $mover->id;
            $posting->from_directorate_id = $mover->directorate_id;
            $posting->from_department_id = $mover->department_id;
            $posting->status = 'scheduled';
            $posting->recorded_by = $hr->id;
            $posting->save();
        }

        // A leave application waiting for the Director's approval
        $applicant = User::where('staff_id', 'DEMO-0014')->first();
        if ($annual && $applicant && ($director = $applicant->directorate?->head)) {
            $start = today()->addWeeks(3)->startOfWeek();
            if ($start->copy()->addDays(11)->year !== $start->year) {
                $start = $start->copy()->addYear()->startOfYear()->addWeek()->startOfWeek(); // early January instead
            }
            $doc = new Document(['type' => DocumentType::LeaveApplication, 'subject' => 'Application for annual leave', 'is_confidential' => true,
                'addressed_to_id' => $director->id, 'body' => '<div>I wish to proceed on my annual leave.</div>',
                'meta' => ['leave_type_id' => $annual->id, 'start_date' => $start->toDateString(), 'end_date' => $start->copy()->addDays(11)->toDateString()]]);
            $doc->created_by = $applicant->id;
            $doc->directorate_id = $applicant->directorate_id;
            $doc->department_id = $applicant->department_id;
            $doc->save();
            app(DocumentWorkflow::class)->send($doc, $applicant, $applicant, $director, 'For your approval, please.');
        }
    }
}
