<?php

namespace Database\Seeders;

use App\Enums\Rank;
use App\Models\Delegation;
use App\Models\Department;
use App\Models\Directorate;
use App\Models\ExecutiveDirectorate;
use App\Models\User;
use App\Support\DemoSignature;
use App\Support\Password;
use App\Support\Roles;
use App\Support\SignatureImage;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Sample (DEMO) staff for demonstrations and training, placed in the real
 * KTIRS structure: 1 EC, 4 EDs, 4 Directors (Field Operations, Personal
 * Income Tax, Administration & General Services, Finance & Accounts) with two
 * officers each, an Area Revenue Controller (Funtua) and an officer there,
 * an HR officer, a Registry officer, P.A.s and a storekeeper. All share one random password, printed once.
 * Staff IDs start with DEMO- so they are easy to find and deactivate.
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (User::where('staff_id', 'like', 'DEMO-%')->exists()) {
            $this->command?->info('Demo users already exist; skipped.');

            return;
        }

        $password = Password::generate();
        $hash = Hash::make($password); // hash once for all demo users
        $dirs = Directorate::orderBy('sort_order')->get()->keyBy('abbreviation');
        $make = function (string $staffId, string $name, Rank $rank, string $designation, ?Directorate $dir = null, ?Department $dept = null, array $roles = []) use ($hash) {
            $user = User::create([
                'staff_id' => $staffId,
                'name' => $name,
                'email' => strtolower($staffId).'@demo.ktirs.local',
                'phone' => '0800000'.substr(preg_replace('/\D/', '', $staffId), -4),
                'rank' => $rank,
                'directorate_id' => $dir?->id,
                'department_id' => $dept?->id,
                'designation' => $designation,
                'is_active' => true,
                'must_change_password' => false,
                'email_notifications' => false,
                'password' => $hash,
            ]);
            if ($roles) {
                $user->assignRole($roles);
            }

            return $user;
        };

        $ec = $make('DEMO-0001', 'Abdullahi Musa', Rank::ExecutiveChairman, 'Executive Chairman');
        $eds = ExecutiveDirectorate::orderBy('sort_order')->get()->keyBy('abbreviation');
        $edUsers = [];
        foreach ([['DEMO-0002', 'Hauwa Ibrahim', 'ROD'], ['DEMO-0003', 'Sani Bello', 'CSD'], ['DEMO-0004', 'Kabiru Sani', 'SCD'], ['DEMO-0005', 'Rabi Aliyu', 'DSD']] as [$id, $name, $code]) {
            $directorate = $eds[$code];
            $edUsers[$code] = $make($id, $name, Rank::ExecutiveDirector, 'Executive Director, '.str_replace(' Directorate', '', $directorate->name));
            $directorate->update(['ed_user_id' => $edUsers[$code]->id]);
        }
        [$ed1, $ed2] = [$edUsers['ROD'], $edUsers['CSD']];

        // Four Directors, each with two officers at headquarters
        $directorNames = ['FOD' => 'Aminu Lawal', 'PITD' => 'Fatima Yusuf', 'AGSD' => 'Usman Abubakar', 'FAD' => 'Zainab Garba'];
        $staffNames = [
            'FOD' => ['Bashir Kabir', 'Maryam Sulaiman'],
            'PITD' => ['Ibrahim Danjuma', 'Aisha Mohammed'],
            'AGSD' => ['Yusuf Aliyu', 'Khadija Haruna'],
            'FAD' => ['Mustapha Idris', 'Rakiya Shehu'],
        ];

        $n = 10;
        foreach ($directorNames as $abbr => $name) {
            $dir = $dirs[$abbr];
            $director = $make('DEMO-'.str_pad((string) $n++, 4, '0', STR_PAD_LEFT), $name, Rank::Director, 'Director, '.$dir->name, $dir);
            $dir->update(['head_user_id' => $director->id]);
            foreach ($staffNames[$abbr] as $i => $staffName) {
                $make('DEMO-'.str_pad((string) $n++, 4, '0', STR_PAD_LEFT), $staffName, Rank::Staff, $i === 0 ? 'Senior Revenue Officer' : 'Revenue Officer', $dir);
            }
        }

        $make('DEMO-0030', 'Halima Abdulkadir', Rank::Staff, 'HR Officer', $dirs['HCMD'], null, [Roles::HR]);
        $make('DEMO-0031', 'Nasiru Umar', Rank::Staff, 'Registry Officer', $dirs['AGSD'], null, [Roles::REGISTRY]);
        $secretary = $make('DEMO-0032', 'Binta Salisu', Rank::Staff, 'P.A. to the Executive Chairman', null, null, [Roles::SECRETARY]);
        // Each office has a P.A. for its letters, dispatches and files
        $secretary->update(['pa_to_id' => $ec->id]);
        $make('DEMO-0033', 'Hadiza Lawal', Rank::Staff, 'P.A. to the Executive Director, Revenue Operations')->update(['pa_to_id' => $ed1->id]);
        $make('DEMO-0034', 'Safiya Abdullahi', Rank::Staff, 'P.A. to the Executive Director, Corporate Service')->update(['pa_to_id' => $ed2->id]);
        $make('DEMO-0035', 'Musa Garba', Rank::Staff, 'Store Officer', $dirs['AGSD'], null, [Roles::STOREKEEPER]);
        $make('DEMO-0036', 'Jamilu Abdullahi', Rank::Staff, 'Revenue Accountant', $dirs['RAD'], null, [Roles::REVENUE_ACCOUNTING]);
        $make('DEMO-0037', 'Ladidi Usman', Rank::Staff, 'Accounts Officer', $dirs['FAD'], null, [Roles::ACCOUNTS]);
        // Tax Audit & Compliance: its Director and a tax auditor; Legal Services' Director takes the cases referred
        $tacd = $make('DEMO-0038', 'Nura Abubakar', Rank::Director, 'Director, '.$dirs['TACD']->name, $dirs['TACD']);
        $dirs['TACD']->update(['head_user_id' => $tacd->id]);
        $make('DEMO-0039', 'Amina Sule', Rank::Staff, 'Tax Auditor', $dirs['TACD'], null, [Roles::TAX_AUDITOR]);
        $legal = $make('DEMO-0042', 'Idris Yakubu', Rank::Director, 'Director, '.$dirs['LSD']->name, $dirs['LSD']);
        $dirs['LSD']->update(['head_user_id' => $legal->id]);
        $make('DEMO-0059', 'Zainab Usman', Rank::Staff, 'Legal Officer', $dirs['LSD'], null, [Roles::LEGAL_OFFICER]);
        $make('DEMO-0060', 'Bashir Lawal', Rank::Staff, 'Legal Officer', $dirs['LSD'], null, [Roles::LEGAL_OFFICER]);
        // Internal Audit (a unit of the Executive Chairman's office): its head and two internal auditors
        $iau = $make('DEMO-0061', 'Kabir Umar', Rank::Director, 'Head, '.$dirs['IAU']->name, $dirs['IAU']);
        $dirs['IAU']->update(['head_user_id' => $iau->id]);
        $make('DEMO-0062', 'Fatima Aminu', Rank::Staff, 'Internal Auditor', $dirs['IAU'], null, [Roles::AUDITOR]);
        $make('DEMO-0063', 'Yahaya Bello', Rank::Staff, 'Internal Auditor', $dirs['IAU'], null, [Roles::AUDITOR]);

        // Road Taxes: its Director and an officer at headquarters; an officer on Funtua's road taxes desk (below)
        $rtd = $make('DEMO-0043', 'Garba Shehu', Rank::Director, 'Director, '.$dirs['RTD']->name, $dirs['RTD']);
        $dirs['RTD']->update(['head_user_id' => $rtd->id]);
        $make('DEMO-0044', 'Zulaihat Musa', Rank::Staff, 'Road Tax Officer', $dirs['RTD'], null, [Roles::ROAD_TAX_OFFICER]);

        // An Area Revenue Office: its Controller and an officer on the collections desk
        $funtua = Department::where('abbreviation', 'ARO-FUN')->first();
        $controller = $make('DEMO-0040', 'Ahmed Tukur', Rank::HeadOfDepartment, 'Area Revenue Controller, Funtua', $dirs['FOD'], $funtua);
        $funtua->update(['head_user_id' => $controller->id]);
        $make('DEMO-0041', 'Sadiya Bala', Rank::Staff, 'Revenue Officer', $dirs['FOD'], Department::where('abbreviation', 'FUN-COL')->first());
        $make('DEMO-0045', 'Abubakar Idris', Rank::Staff, 'Road Tax Officer, Funtua', $dirs['FOD'], Department::where('abbreviation', 'FUN-RTX')->first(), [Roles::ROAD_TAX_OFFICER]);

        // Tax administration: a tax officer at Personal Income Tax (headquarters) and one on Funtua's assessment desk
        $make('DEMO-0046', 'Shamsuddeen Lawal', Rank::Staff, 'Tax Officer', $dirs['PITD'], null, [Roles::TAX_OFFICER]);
        $make('DEMO-0047', 'Rukayya Sani', Rank::Staff, 'Tax Officer, Funtua', $dirs['FOD'], Department::where('abbreviation', 'FUN-ASM')->first(), [Roles::TAX_OFFICER]);

        // Taxpayer Service: its Director and an officer at the desk at headquarters; a front desk officer at Funtua
        $tsd = $make('DEMO-0048', 'Salamatu Bello', Rank::Director, 'Director, '.$dirs['TSD']->name, $dirs['TSD']);
        $dirs['TSD']->update(['head_user_id' => $tsd->id]);
        $make('DEMO-0049', 'Umar Faruk', Rank::Staff, 'Taxpayer Service Officer', $dirs['TSD'], null, [Roles::TAXPAYER_SERVICE_OFFICER]);
        $make('DEMO-0050', 'Hafsat Ismail', Rank::Staff, 'Front Desk Officer, Funtua', $dirs['FOD'], Department::where('abbreviation', 'FUN-FDK')->first(), [Roles::TAXPAYER_SERVICE_OFFICER]);

        // ICT & Database Management: its Director (manager) and two ICT officers (technicians)
        $ict = $make('DEMO-0051', 'Aliyu Mohammed', Rank::Director, 'Director, '.$dirs['ICTD']->name, $dirs['ICTD']);
        $dirs['ICTD']->update(['head_user_id' => $ict->id]);
        $make('DEMO-0052', 'Yusuf Danjuma', Rank::Staff, 'ICT Officer (hardware and network)', $dirs['ICTD'], null, [Roles::ICT_OFFICER]);
        $make('DEMO-0053', 'Maryam Sabo', Rank::Staff, 'ICT Officer (applications and accounts)', $dirs['ICTD'], null, [Roles::ICT_OFFICER]);

        // Transport (a unit of Administration & General Services): its head (manager), a transport officer, and three drivers
        $trn = Department::where('abbreviation', config('eoffice.transport_unit', 'AGSD-TRN'))->first();
        $trnHead = $make('DEMO-0054', 'Lawal Musa', Rank::HeadOfDepartment, 'Head of Transport', $dirs['AGSD'], $trn);
        $trn?->update(['head_user_id' => $trnHead->id]);
        $make('DEMO-0055', 'Rabiu Sani', Rank::Staff, 'Transport Officer', $dirs['AGSD'], $trn, [Roles::TRANSPORT_OFFICER]);
        $make('DEMO-0056', 'Ibrahim Garba', Rank::Staff, 'Driver', $dirs['AGSD'], $trn);
        $make('DEMO-0057', 'Abdulrahman Bala', Rank::Staff, 'Driver', $dirs['AGSD'], $trn);
        $make('DEMO-0058', 'Sule Haruna', Rank::Staff, 'Driver', $dirs['AGSD'], $trn);

        // Procurement (a unit of Administration & General Services): its head (a manager as head of the unit) and a procurement officer
        $prc = Department::where('abbreviation', config('eoffice.procurement_unit', 'AGSD-PRC'))->first();
        $prcHead = $make('DEMO-0064', 'Aminu Danladi', Rank::HeadOfDepartment, 'Head of Procurement', $dirs['AGSD'], $prc, [Roles::PROCUREMENT_MANAGER]);
        $prc?->update(['head_user_id' => $prcHead->id]);
        $make('DEMO-0065', 'Halima Yusuf', Rank::Staff, 'Procurement Officer', $dirs['AGSD'], $prc, [Roles::PROCUREMENT_OFFICER]);

        // Human Capital Management: its Director (decides minor penalties, manages training) and a discipline officer
        $hcmHead = $make('DEMO-0066', 'Murtala Abdu', Rank::Director, 'Director, Human Capital Management', $dirs['HCMD']);
        $dirs['HCMD']->update(['head_user_id' => $hcmHead->id]);
        $make('DEMO-0067', 'Asmau Bello', Rank::Staff, 'Discipline Officer', $dirs['HCMD'], null, [Roles::DISCIPLINE_OFFICER]);

        // Public Relations and Security (units of the Executive Chairman's office): each head and their officers
        $pru = $make('DEMO-0068', 'Maimuna Bashir', Rank::Director, 'Head, '.$dirs['PRU']->name, $dirs['PRU']);
        $dirs['PRU']->update(['head_user_id' => $pru->id]);
        $make('DEMO-0069', 'Sadiq Abubakar', Rank::Staff, 'Public Relations Officer', $dirs['PRU'], null, [Roles::PR_OFFICER]);
        $seu = $make('DEMO-0070', 'Usman Lawal', Rank::Director, 'Head, '.$dirs['SEU']->name, $dirs['SEU']);
        $dirs['SEU']->update(['head_user_id' => $seu->id]);
        $make('DEMO-0071', 'Nasiru Haruna', Rank::Staff, 'Security Officer', $dirs['SEU'], null, [Roles::SECURITY_OFFICER]);
        $make('DEMO-0072', 'Rabi Sani', Rank::Staff, 'Security Officer', $dirs['SEU'], null, [Roles::SECURITY_OFFICER]);

        // Non-Tax Revenue and Planning, Research & Statistics: each Director and an officer
        $ntr = $make('DEMO-0073', 'Lawal Dikko', Rank::Director, 'Director, '.$dirs['NTRD']->name, $dirs['NTRD']);
        $dirs['NTRD']->update(['head_user_id' => $ntr->id]);
        $make('DEMO-0074', 'Amina Tukur', Rank::Staff, 'Non-Tax Revenue Officer', $dirs['NTRD'], null, [Roles::NTR_OFFICER]);
        $prs = $make('DEMO-0075', 'Ahmed Sulaiman', Rank::Director, 'Director, '.$dirs['PRSD']->name, $dirs['PRSD']);
        $dirs['PRSD']->update(['head_user_id' => $prs->id]);
        $make('DEMO-0076', 'Safiya Abdulrahman', Rank::Staff, 'Planning Officer', $dirs['PRSD'], null, [Roles::PLANNING_OFFICER]);

        // Revenue Accounting: its Director certifies the monthly schedule of payments into the State account
        $rad = $make('DEMO-0077', 'Kabir Mamman', Rank::Director, 'Director, '.$dirs['RAD']->name, $dirs['RAD']);
        $dirs['RAD']->update(['head_user_id' => $rad->id]);

        // Intelligence & Investigation (a unit of the Executive Chairman's office): its head and two intelligence officers
        if (isset($dirs['IIU'])) {
            $iiu = $make('DEMO-0078', 'Sani Abdullahi', Rank::Director, 'Head, '.$dirs['IIU']->name, $dirs['IIU']);
            $dirs['IIU']->update(['head_user_id' => $iiu->id]);
            $make('DEMO-0079', 'Hauwa Ibrahim', Rank::Staff, 'Intelligence Officer', $dirs['IIU'], null, [Roles::INTEL_OFFICER]);
            $make('DEMO-0080', 'Mustapha Aliyu', Rank::Staff, 'Intelligence Officer', $dirs['IIU'], null, [Roles::INTEL_OFFICER]);
        }

        Delegation::create([
            'principal_id' => $ec->id,
            'delegate_id' => $secretary->id,
            'starts_on' => now()->toDateString(),
            'ends_on' => null,
            'reason' => 'P.A. to the Executive Chairman (standing delegation)',
            'is_active' => true,
        ]);

        // Sample signatures so DEMO approvers can sign (real staff add their own)
        User::where('staff_id', 'like', 'DEMO-%')->get()->each(fn (User $u) => SignatureImage::storeFor(
            $u, SignatureImage::normalise(DemoSignature::png($u->name), removeWhite: false)
        ));

        $this->call([DemoDocumentsSeeder::class, DemoHrSeeder::class, DemoRegistrySeeder::class, DemoFilesSeeder::class, DemoCircularsSeeder::class, DemoStoresSeeder::class, DemoRevenueSeeder::class, DemoFinanceSeeder::class, DemoTaxAuditSeeder::class, DemoRoadTaxSeeder::class, DemoTaxAdminSeeder::class, DemoTaxpayerServiceSeeder::class, DemoIctSeeder::class, DemoTransportSeeder::class, DemoLegalSeeder::class, DemoMeetingsSeeder::class, DemoCorrespondenceSeeder::class, DemoDiarySeeder::class, DemoTravelSeeder::class, DemoInternalAuditSeeder::class, DemoProcurementSeeder::class, DemoHrCasesSeeder::class, DemoCareerSeeder::class, DemoRecordsSeeder::class, DemoPrSecuritySeeder::class, DemoNtrPlanningSeeder::class, DemoRemittanceSeeder::class, DemoAttendanceSeeder::class, DemoAttendanceDeviceSeeder::class, DemoWorkSeeder::class, DemoIntelSeeder::class, DemoRiskPapersSeeder::class, DemoConfirmationSeeder::class, DemoPerformanceSeeder::class]);

        // Two people who asked for text alerts, set after the sample data so seeding never sends a text
        $ec->update(['sms_alerts' => true]);
        $secretary->update(['sms_alerts' => true]);

        $this->command?->newLine();
        $this->command?->warn('  DEMO USERS (sample data, shown once)');
        $this->command?->line('  Sign in with a staff ID, e.g. DEMO-0001 (EC), DEMO-0010 (Director, Field Operations), DEMO-0011 (staff)');
        $this->command?->line("  Shared demo password: {$password}");
        $this->command?->line('  HR officer: DEMO-0030. Registry: DEMO-0031. P.A.s: DEMO-0032 (EC), DEMO-0033 (ED Revenue Operations), DEMO-0034 (ED Corporate Service). Storekeeper: DEMO-0035. Revenue Accountant: DEMO-0036. Accounts officer: DEMO-0037. Tax audit: DEMO-0038 (Director), DEMO-0039 (auditor); Legal Services: DEMO-0042 (Director), DEMO-0059 and DEMO-0060 (legal officers). Road taxes: DEMO-0043 (Director), DEMO-0044 (officer, headquarters), DEMO-0045 (officer, Funtua). Tax administration: DEMO-0013 (Director, Personal Income Tax), DEMO-0046 (tax officer, headquarters), DEMO-0047 (tax officer, Funtua). Taxpayer service: DEMO-0048 (Director), DEMO-0049 (officer, headquarters), DEMO-0050 (front desk, Funtua). ICT: DEMO-0051 (Director), DEMO-0052 and DEMO-0053 (ICT officers). Transport: DEMO-0054 (head), DEMO-0055 (transport officer), DEMO-0056 to DEMO-0058 (drivers); Director of Administration: DEMO-0016. Area Revenue Controller, Funtua: DEMO-0040 (officer DEMO-0041). Meetings: DEMO-0032 (secretary, Executive Management Committee), DEMO-0017 (secretary, AGSD management meeting), DEMO-0016 (chair, minutes to approve). Correspondence: DEMO-0032 (office of the EC), DEMO-0033 (office of the ED, Revenue Operations), DEMO-0010 (a reply overdue). Diary: DEMO-0032 (EC\'s office), DEMO-0033 (ED, Revenue Operations); DEMO-0013 (an appointment request waiting). Travel: DEMO-0010 and DEMO-0013 (requests to recommend), DEMO-0002 (to approve), DEMO-0037 (advances and retirements, Accounts), DEMO-0041 (a retirement overdue). Internal audit: DEMO-0061 (head), DEMO-0062 and DEMO-0063 (auditors); DEMO-0019 (findings to respond to and act on), DEMO-0040 (a query overdue). Procurement: DEMO-0064 (head), DEMO-0065 (procurement officer); DEMO-0003 (an award to approve), DEMO-0010 (a request to approve), DEMO-0054 (a request to recommend), DEMO-0035 (goods to receive), DEMO-0017 (a payment voucher to send). Discipline and training: DEMO-0066 (Director, Human Capital Management), DEMO-0067 (discipline officer), DEMO-0030 (HR, training); DEMO-0012 (a query overdue), DEMO-0056 (a query to answer), DEMO-0016 (a training request to recommend). Records: DEMO-0031 (Registry: letter templates, files due under the retention rules, disposals), DEMO-0001 (a disposal list to approve). Public Relations: DEMO-0068 (head), DEMO-0069 (PR officer); DEMO-0001 (a press release and a campaign to approve), DEMO-0013 (a request to PR). Security: DEMO-0070 (head), DEMO-0071 and DEMO-0072 (security officers); DEMO-0051 (a gate pass to approve), DEMO-0035 (property out past its return date). Non-Tax Revenue: DEMO-0073 (Director), DEMO-0074 (officer: returns, a queried return, reminder letters). Planning: DEMO-0075 (Director: data to approve for release), DEMO-0076 (planning officer); DEMO-0001 (next year\'s plan to approve, figures), DEMO-0013 (a request for data, plan progress to report). State account: DEMO-0036 (payments, schedules), DEMO-0077 (Director, Revenue Accounting: a schedule to certify). Text messages: DEMO-0001 and DEMO-0032 asked for SMS alerts. Attendance: DEMO-0030 (HR: exceptions to decide, registers, fingerprint clocks), DEMO-0052 (ICT: a clock to approve), DEMO-0011 (clock in, explain, outside duty), DEMO-0010 (outside duty to confirm). Directives and tasks: DEMO-0001 (directives given, a part to accept), DEMO-0010 (a part to report, a directive given, tasks to accept), DEMO-0011 (a task board), DEMO-0040 (a part passed on as a task to DEMO-0041), DEMO-0066 (a directive overdue). Intelligence: DEMO-0078 (head: information waiting, a case for review, a field report to review), DEMO-0079 and DEMO-0080 (intelligence officers), DEMO-0001 (an escalation to acknowledge, a secret case), DEMO-0011 (information given, name kept from the investigators). Risk register and working papers: DEMO-0061 (papers to review, a risk to close), DEMO-0062 and DEMO-0063 (risks to review, papers), DEMO-0038 (a tax working paper reviewed, one returned), DEMO-0039 (a paper to rework); department heads see their risks. Confirmation of appointment: DEMO-0030 (HR: the due list, a report to chase), DEMO-0001 (a confirmation to decide).');
        $this->command?->line('  Deactivate all DEMO- users and retire their HR records before go-live.');
        $this->command?->newLine();
    }
}
