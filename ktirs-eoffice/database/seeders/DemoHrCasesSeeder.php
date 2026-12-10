<?php

namespace Database\Seeders;

use App\Models\DisciplinaryCase;
use App\Models\StaffRecord;
use App\Models\TrainingPlan;
use App\Models\User;
use App\Services\Hr\DisciplineService;
use App\Services\Hr\TrainingService;
use App\Support\WorkingDays;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Sample discipline and training records for the DEMO users. Discipline: queries at every stage — one
 * waiting for the reply, one overdue, a reply to consider, a panel with a hearing coming up, cases waiting
 * for the decision of the Director of Human Capital Management and of the EC, a decision open to appeal,
 * an appeal with the EC, and closed and withdrawn cases. Training: this year's approved plan with
 * programmes held (reports back accepted, one with HR, one overdue), one past with attendance not yet
 * recorded, one cancelled, and two coming up with requests and nominations at every stage; next year's
 * plan with the EC for approval. Every name, fact and figure is fictitious.
 */
class DemoHrCasesSeeder extends Seeder
{
    private CarbonImmutable $now;

    private mixed $previousTestNow = null;

    /** @var array<string, User> */
    private array $u = [];

    public function run(DisciplineService $discipline, TrainingService $training): void
    {
        if (DisciplinaryCase::exists() || TrainingPlan::exists()) {
            return;
        }
        $ids = ['0001', '0003', '0010', '0011', '0012', '0013', '0014', '0016', '0017', '0018', '0019', '0020', '0021', '0030', '0031', '0032', '0035', '0036',
            '0038', '0039', '0040', '0041', '0046', '0047', '0054', '0055', '0056', '0057', '0058', '0064', '0066', '0067'];
        $this->u = User::whereIn('staff_id', array_map(fn ($i) => 'DEMO-'.$i, $ids))->get()->keyBy(fn ($u) => substr($u->staff_id, 5))->all();
        if (count($this->u) < count($ids) || ! StaffRecord::where('file_number', 'DEMO-0011')->exists()) {
            return;
        }
        config(['queue.default' => 'sync', 'mail.default' => 'log']);
        $this->now = CarbonImmutable::now();
        $this->previousTestNow = Carbon::getTestNow();

        $this->discipline($discipline);
        $this->training($training);
    }

    private function discipline(DisciplineService $s): void
    {
        $u = $this->u;
        $staff = fn (string $id) => StaffRecord::where('file_number', 'DEMO-'.$id)->firstOrFail();
        $issue = fn (string $by, string $to, string $category, string $subject, string $allegation, int $daysAgo, int $replyDays = 3) => $this->at($daysAgo, fn () => $s->issue($staff($to), ['category' => $category, 'subject' => $subject, 'allegation' => $allegation, 'reply_days' => $replyDays], $u[$by]));
        $reply = fn (DisciplinaryCase $c, string $text, int $daysAgo) => $this->at($daysAgo, fn () => $s->reply($c->fresh(), $text, $c->officer));

        // 1. A query just issued: the driver's reply is awaited
        $issue('0016', '0056', 'absence', 'Absence from duty without permission',
            'You were rostered to drive the official vehicle for the revenue monitoring team on the date in question but did not report for duty, and no permission was sought or given. The team could not go out and the exercise was postponed.', 1, 5);

        // 2. A query with the reply overdue
        $issue('0010', '0012', 'lateness', 'Persistent late coming',
            'The attendance register shows that you reported after 9.00 a.m. on eleven working days in the last month, after an oral warning from your Director. This is contrary to the Public Service Rules on hours of work.', 9);

        // 3. A reply in, for the discipline officer to consider
        $c3 = $issue('0067', '0057', 'property', 'Use of an official vehicle for private purposes',
            'The official vehicle assigned to you was seen at a private event outside the city on a Saturday, without a trip authorised by the Transport unit. The fuel used was charged to the office.', 7);
        $reply($c3, 'I regret the incident. The vehicle was parked at my house over the weekend because it had a fault, and I took it to a mechanic near the event venue. I did not use office fuel for any private trip and I attach the mechanic\'s receipt.', 4);

        // 4. Referred to a panel; the hearing is coming up
        $c4 = $issue('0019', '0021', 'financial', 'Retirement of an imprest not supported by receipts',
            'The imprest of the sum stated in the voucher, given to you for the unit\'s office running costs, was retired with receipts for only part of it. No explanation for the balance has been given.', 14);
        $reply($c4, 'The balance was spent on urgent items for which the vendors did not issue receipts. I can bring the vendors to confirm the purchases.', 11);
        $this->at(10, fn () => $s->consider($c4->fresh(), 'panel', 'The reply does not account for the balance. A panel should hear the officer and the vendors named.', null, $u['0067']));
        $this->at(8, fn () => $s->setPanel($c4->fresh(), $u['0013']->id, [$u['0067']->id, $u['0016']->id], WorkingDays::add($this->now, 3)->toDateString(), '10:00', 'HCMD Conference Room', $u['0067']));

        // 5. No reply to a minor query: with the Director of Human Capital Management to decide
        $c5 = $issue('0040', '0041', 'lateness', 'Lateness to the area office',
            'You reported late on six days in the last two weeks without an explanation, leaving the front desk unattended at opening time.', 12);
        $this->at(5, fn () => $s->consider($c5->fresh(), 'decide', 'No reply by the date given. A written warning is proposed.', 'warning', $u['0067']));

        // 6. A panel recommends suspension: with the EC to decide
        $c6 = $issue('0067', '0058', 'misconduct', 'Fighting in the office premises',
            'You were involved in a physical fight with a member of the public at the main gate, as reported by the security unit and two witnesses.', 30);
        $reply($c6, 'The man insulted me and pushed me first; I only defended myself.', 27);
        $this->at(26, fn () => $s->consider($c6->fresh(), 'panel', 'Serious allegation with witnesses; refer to a panel.', null, $u['0067']));
        $this->at(25, fn () => $s->setPanel($c6->fresh(), $u['0016']->id, [$u['0067']->id, $u['0054']->id], WorkingDays::add($this->now->subDays(22), 1)->toDateString(), '11:00', 'HCMD Conference Room', $u['0067']));
        $this->at(16, fn () => $s->panelReport($c6->fresh(), 'The panel heard the officer, the security unit and two witnesses. It found that the officer struck the visitor after an exchange of words, and that the visitor did not strike first. The officer showed remorse.', 'suspension', $u['0016']));

        // 7. Decided by the Director of Human Capital Management; open to appeal
        $c7 = $issue('0016', '0018', 'negligence', 'Loss of a file in your custody',
            'The personal file of a retired officer, signed out to you from the Registry, cannot be found. You did not report the loss until it was asked for.', 20);
        $reply($c7, 'The file was on my table when the office was rearranged; I have searched for it since then.', 17);
        $this->at(15, fn () => $s->consider($c7->fresh(), 'decide', 'The officer did not take care of the file or report its loss. A caution is proposed.', 'caution', $u['0067']));
        $this->at(2, fn () => $s->decide($c7->fresh(), 'caution', 'You are cautioned to take proper care of official records in your custody and to report any loss at once.', $u['0066']));

        // 8. An appeal with the EC
        $c8 = $issue('0013', '0014', 'confidentiality', 'Disclosure of taxpayer information',
            'A taxpayer\'s assessment figures were shared on a social media group of which you are a member, from your telephone number.', 35);
        $reply($c8, 'My phone was used by a relation; I did not post the figures myself.', 32);
        $this->at(30, fn () => $s->consider($c8->fresh(), 'decide', 'The officer is responsible for information on their device. A reprimand is proposed.', 'reprimand', $u['0067']));
        $this->at(12, fn () => $s->decide($c8->fresh(), 'reprimand', 'You are reprimanded for failing to protect taxpayer information in your care.', $u['0066']));
        $this->at(8, fn () => $s->appeal($c8->fresh(), 'I ask the Executive Chairman to set the reprimand aside. I did not post the figures and I have since reported the matter to the police. A copy of the police report is with HR.', $u['0014']));

        // 9. Reply accepted: closed with no further action
        $c9 = $issue('0016', '0017', 'absence', 'Absence from the AGSD management meeting',
            'You were absent from the monthly management meeting without an apology.', 60);
        $reply($c9, 'I was at the hospital with my child on the day; the hospital card is attached to this reply in the file.', 58);
        $this->at(56, fn () => $s->consider($c9->fresh(), 'close', 'The reason is accepted.', null, $u['0016']));

        // 10. An appeal decided: the penalty varied
        $c10 = $issue('0019', '0020', 'insubordination', 'Refusal to carry out an instruction',
            'You declined to prepare the monthly bank reconciliation when instructed by your Director, saying it was not your schedule.', 70);
        $reply($c10, 'I had been told by my former supervisor that reconciliations were not my schedule. I have since done it.', 67);
        $this->at(65, fn () => $s->consider($c10->fresh(), 'decide', 'A reprimand is proposed.', 'reprimand', $u['0067']));
        $this->at(60, fn () => $s->decide($c10->fresh(), 'reprimand', 'You are reprimanded for refusing a lawful instruction.', $u['0066']));
        $this->at(57, fn () => $s->appeal($c10->fresh(), 'I was following what I understood my schedule to be and I complied once it was made clear.', $u['0020']));
        $this->at(50, fn () => $s->decideAppeal($c10->fresh(), 'varied', 'warning', 'The officer acted on a mistaken understanding and has since complied. The penalty is reduced to a warning.', $u['0001']));

        // 11. A query withdrawn
        $c11 = $issue('0067', '0055', 'other', 'Trip log not kept up to date',
            'The trip log for the pool vehicles was not filled in for the past two weeks.', 22);
        $this->at(21, fn () => $s->withdraw($c11->fresh(), 'The log was kept by the driver on leave; the query was sent to the wrong officer.', $u['0067']));

        // 12. Decided, no appeal: closed once the time to appeal ran out
        $c12 = $issue('0040', '0047', 'lateness', 'Late submission of the weekly collection report',
            'The weekly collection report of the area office was submitted three days late on two occasions.', 45);
        $reply($c12, 'The network at the area office was down on those days.', 43);
        $this->at(41, fn () => $s->consider($c12->fresh(), 'decide', 'The network problem does not explain both delays. A warning is proposed.', 'warning', $u['0067']));
        $this->at(38, fn () => $s->decide($c12->fresh(), 'warning', 'You are warned to submit the weekly report on time, by e-mail or by hand if the network fails.', $u['0066']));
        $s->closeUnappealed($c12->fresh());
    }

    private function training(TrainingService $s): void
    {
        $u = $this->u;
        [$hr, $ec, $hcm] = [$u['0030'], $u['0001'], $u['0066']];
        $staff = fn (string $id) => StaffRecord::where('file_number', 'DEMO-'.$id)->firstOrFail();
        $day = fn (int $offset) => $this->now->addDays($offset)->toDateString();
        $add = fn (array $d, int $daysAgo) => $this->at($daysAgo, fn () => $s->saveProgramme(null, $s->plan((int) substr($d['starts_on'], 0, 4), $hr), $d, $hr));

        // This year's plan (or the plans the dates fall in), approved months ago
        $p1 = $add(['title' => 'Revenue law and practice refresher', 'kind' => 'in_house', 'venue' => 'KTIRS Training Room', 'starts_on' => $day(-300), 'ends_on' => $day(-298),
            'places' => 30, 'cost_per_head' => 15000, 'target' => 'Revenue officers', 'objectives' => 'The revenue laws in force, recent amendments, and the officer\'s powers and duties in assessment and collection.', 'coordinator_id' => $hr->id], 330);
        $p2 = $add(['title' => 'Tax audit techniques', 'kind' => 'local', 'provider' => 'Sample Institute of Taxation', 'venue' => 'Kaduna', 'starts_on' => $day(-170), 'ends_on' => $day(-166),
            'places' => 10, 'cost_per_head' => 250000, 'target' => 'Tax auditors and tax officers', 'objectives' => 'Planning an audit, sampling, working papers, and the audit report.', 'coordinator_id' => $hr->id], 330);
        $p5 = $add(['title' => 'Spreadsheets for revenue analysis', 'kind' => 'online', 'provider' => 'Example Online Academy', 'starts_on' => $day(-60), 'ends_on' => $day(-56),
            'places' => 20, 'cost_per_head' => 20000, 'target' => 'Officers who prepare revenue returns'], 330);
        $p4 = $add(['title' => 'Leadership for heads of units', 'kind' => 'conference', 'provider' => 'Demo Management Centre', 'venue' => 'Abuja', 'starts_on' => $day(-14), 'ends_on' => $day(-12),
            'places' => 6, 'cost_per_head' => 180000, 'target' => 'Heads of units', 'coordinator_id' => $hr->id], 330);
        $p3 = $add(['title' => 'Records management and the e-Office', 'kind' => 'in_house', 'venue' => 'KTIRS Training Room', 'starts_on' => $day(5), 'ends_on' => $day(6),
            'places' => 12, 'cost_per_head' => 5000, 'target' => 'Registry staff, P.A.s and action officers', 'objectives' => 'Opening and keeping files, minuting, filing, and doing all of it in the e-Office.', 'coordinator_id' => $hr->id], 330);
        foreach (TrainingPlan::where('status', 'draft')->get() as $plan) {
            $this->at(325, fn () => $s->submitPlan($plan, $hr));
            $this->at(320, fn () => $s->approvePlan($plan->fresh(), 'HR to keep within the training vote.', $ec));
        }
        $p6 = $add(['title' => 'First aid and fire safety', 'kind' => 'in_house', 'provider' => 'State Fire Service (sample)', 'venue' => 'KTIRS car park and hall',
            'starts_on' => $day(8), 'ends_on' => $day(8), 'places' => 25, 'cost_per_head' => 0, 'target' => 'Wardens, drivers and store staff'], 3);

        // Held long ago: everyone reported back except one absent
        foreach (['0011', '0012', '0017', '0020', '0041', '0046'] as $id) {
            $this->at(310, fn () => $s->nominate($p1->fresh(), $staff($id), null, $hr));
        }
        $this->at(297, fn () => $s->attendance($p1->fresh(), $p1->nominations()->get()->mapWithKeys(fn ($n) => [$n->id => $n->staff->file_number === 'DEMO-0046' ? 'absent' : 'attended'])->all(), $hr));
        foreach ($p1->nominations()->where('status', 'attended')->get() as $n) {
            $this->at(290, fn () => $s->report($n->fresh(), 'The course covered the revenue laws and the recent amendments. I will apply the sections on assessment and objections in my daily work.', $n->user));
            $this->at(285, fn () => $s->reviewReport($n->fresh(), true, null, $hr));
        }

        // Held months ago: one report accepted, one with HR, one overdue
        $this->at(200, fn () => $s->nominate($p2->fresh(), $staff('0014'), 'Works on PAYE audits.', $u['0013']));
        $this->at(198, fn () => $s->decide($p2->nominations()->first()->fresh(), true, null, $hr));
        $this->at(198, fn () => $s->nominate($p2->fresh(), $staff('0039'), 'Tax auditor.', $hr));
        $this->at(198, fn () => $s->nominate($p2->fresh(), $staff('0047'), null, $hr));
        $this->at(165, fn () => $s->attendance($p2->fresh(), $p2->nominations()->pluck('id')->mapWithKeys(fn ($id) => [$id => 'attended'])->all(), $hr));
        $by = fn (string $id) => $p2->nominations()->where('user_id', $u[$id]->id)->first();
        $this->at(160, fn () => $s->report($by('0014')->fresh(), 'Covered audit planning, sampling and working papers. I have drawn up a checklist for our PAYE audits from it.', $u['0014']));
        $this->at(155, fn () => $s->reviewReport($by('0014')->fresh(), true, 'Good report; share the checklist with the unit.', $hr));
        $this->at(3, fn () => $s->report($by('0039')->fresh(), 'The training was on audit techniques. The certificate is to follow from the institute.', $u['0039']));

        // Cancelled before it started
        $this->at(100, fn () => $s->nominate($p5->fresh(), $staff('0036'), null, $hr));
        $this->at(75, fn () => $s->cancelProgramme($p5->fresh(), 'The provider withdrew the course; it will be offered again next year.', $hr));

        // Held two weeks ago; attendance not yet recorded
        foreach (['0054', '0064'] as $id) {
            $this->at(40, fn () => $s->nominate($p4->fresh(), $staff($id), null, $hr));
        }

        // Coming up: requests and nominations at every stage
        $this->at(4, fn () => $s->request($p3->fresh(), 'I keep the registry\'s files and would like to learn to do it in the e-Office.', $u['0031']));
        $this->at(3, fn () => $s->nominate($p3->fresh(), $staff('0017'), 'Acts as the directorate\'s file officer.', $u['0016']));
        $asked = $this->at(6, fn () => $s->request($p3->fresh(), null, $u['0012']));
        $this->at(5, fn () => $s->recommend($asked->fresh(), true, null, $u['0010']));
        $this->at(4, fn () => $s->decide($asked->fresh(), true, null, $hr));
        $declined = $this->at(6, fn () => $s->request($p3->fresh(), 'To learn the e-Office.', $u['0021']));
        $this->at(5, fn () => $s->recommend($declined->fresh(), false, 'Needed in the unit for the month-end accounts that week; please ask for the next one.', $u['0019']));
        $this->at(4, fn () => $s->nominate($p3->fresh(), $staff('0032'), null, $hr));
        $left = $this->at(4, fn () => $s->nominate($p3->fresh(), $staff('0018'), null, $hr));
        $this->at(2, fn () => $s->withdraw($left->fresh(), 'Travelling for the annual leave that week.', $u['0018']));
        foreach (['0035', '0055'] as $id) {
            $this->at(2, fn () => $s->nominate($p6->fresh(), $staff($id), null, $hr));
        }

        // Next year's plan, with the EC for approval
        $next = (int) $this->now->format('Y') + 1;
        foreach ([
            ['title' => 'Induction for new officers', 'kind' => 'in_house', 'venue' => 'KTIRS Training Room', 'starts_on' => $next.'-03-09', 'ends_on' => $next.'-03-13', 'places' => 40, 'cost_per_head' => 10000, 'target' => 'Officers employed in the last year'],
            ['title' => 'Tax audit techniques (advanced)', 'kind' => 'local', 'provider' => 'Sample Institute of Taxation', 'venue' => 'Kaduna', 'starts_on' => $next.'-05-11', 'ends_on' => $next.'-05-15', 'places' => 8, 'cost_per_head' => 300000, 'target' => 'Senior tax auditors'],
            ['title' => 'Customer service at the front desk', 'kind' => 'in_house', 'venue' => 'Funtua area office', 'starts_on' => $next.'-07-14', 'ends_on' => $next.'-07-15', 'places' => 20, 'cost_per_head' => 8000, 'target' => 'Front desk staff'],
        ] as $d) {
            $add($d, 6);
        }
        $plan = TrainingPlan::where('year', $next)->first();
        if ($plan?->status->value === 'draft') {
            $this->at(2, fn () => $s->submitPlan($plan, $hcm));
        }
    }

    private function at(int $daysAgo, callable $fn): mixed
    {
        Carbon::setTestNow($this->now->subDays($daysAgo)->setTime(10, 0));
        try {
            return $fn();
        } finally {
            Carbon::setTestNow($this->previousTestNow);
        }
    }
}
