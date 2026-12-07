<?php

namespace Database\Seeders;

use App\Enums\AuditStatus;
use App\Enums\EnforcementStatus;
use App\Enums\MatterOutcome;
use App\Models\AuditCase;
use App\Models\Directorate;
use App\Models\EnforcementCase;
use App\Models\LegalAdviceRequest;
use App\Models\LegalAgreement;
use App\Models\LegalMatter;
use App\Models\User;
use App\Services\Legal\AdviceService;
use App\Services\Legal\AgreementService;
use App\Services\Legal\MatterService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Sample Legal Services records for the DEMO users: matters at each stage (the two cases Tax Audit
 * referred, a suit to recover tax in court with a date next week, an appeal at the Tax Appeal
 * Tribunal decided for KTIRS and taken further by the taxpayer, a staff suit with a past sitting
 * not recorded, a contractor's claim with a date in two days, a prosecution and a settlement
 * closed), requests for advice (answered, in progress, overdue, not yet assigned, withdrawn) and
 * the agreements register (in force, ending soon, ended, open-ended, renewed, terminated).
 * Director, Legal Services (manager): DEMO-0042; legal officers: DEMO-0059 and DEMO-0060.
 * Parties, suit numbers and amounts are fictitious.
 */
class DemoLegalSeeder extends Seeder
{
    private CarbonImmutable $now;

    private mixed $previousTestNow = null;

    public function run(MatterService $matters, AdviceService $advice, AgreementService $agreements): void
    {
        if (LegalMatter::exists() || LegalAdviceRequest::exists() || LegalAgreement::exists()) {
            return;
        }
        config(['queue.default' => 'sync', 'mail.default' => 'log']);
        $this->now = CarbonImmutable::now();
        $this->previousTestNow = Carbon::getTestNow();

        $ids = ['DEMO-0013', 'DEMO-0016', 'DEMO-0030', 'DEMO-0038', 'DEMO-0040', 'DEMO-0042', 'DEMO-0051', 'DEMO-0059', 'DEMO-0060'];
        $p = User::whereIn('staff_id', $ids)->get()->keyBy('staff_id');
        if ($p->count() < count($ids)) {
            return;
        }
        [$director, $zainab, $bashir] = [$p['DEMO-0042'], $p['DEMO-0059'], $p['DEMO-0060']];
        $dir = fn (string $code) => Directorate::where('abbreviation', $code)->value('id');
        $d = fn (int $days) => $this->now->addDays($days)->toDateString();
        // A court sits on weekdays: a later date moves on to the Monday, an earlier one back to the Friday.
        $c = function (int $days) {
            $on = $this->now->addDays($days);
            while ($on->isWeekend()) {
                $on = $days >= 0 ? $on->addDay() : $on->subDay();
            }

            return $on->toDateString();
        };

        // ---- The two cases Tax Audit referred ----
        if ($audit = AuditCase::where('status', AuditStatus::Legal->value)->first()) {
            $m = $this->at(125, fn () => $matters->open([
                'kind' => 'tax_recovery', 'our_side' => 'claimant', 'title' => 'KTIRS v. '.$audit->taxpayer_name, 'other_party' => $audit->taxpayer_name, 'tin' => $audit->tin,
                'court' => 'High Court of Katsina State', 'amount_claimed' => $audit->load('findings', 'collections')->balance(), 'audit_case_id' => $audit->id, 'counsel_id' => $zainab->id,
                'summary' => 'PAYE deducted from staff and not remitted, found on audit '.$audit->number.'. Findings issued and not answered after two reminders. Claim for the tax, penalty and interest.',
            ], $director));
            $this->at(100, fn () => $matters->file($m, ['filed_on' => $d(-100), 'suit_number' => 'KTH/FT/41/2026 (sample)'], $zainab));
            $this->at(95, fn () => $matters->schedule($m, $c(-80), 'Mention', $zainab));
            $this->at(80, fn () => $matters->recordHearing($m->hearings()->first(), ['outcome' => 'Defendant served; no appearance. Court ordered fresh hearing notice.', 'adjourned_to' => $c(-50), 'next_business' => 'Hearing'], $zainab));
            $this->at(50, fn () => $matters->recordHearing($m->hearings()->whereNull('recorded_at')->first(), ['outcome' => 'Defendant represented; asked for time to file a defence. Granted, with costs of ₦20,000.', 'adjourned_to' => $c(-20), 'next_business' => 'Hearing'], $zainab));
            $this->at(20, fn () => $matters->recordHearing($m->hearings()->whereNull('recorded_at')->first(), ['outcome' => 'Our witness (the audit team lead) testified and tendered the findings. Defence counsel absent; cross-examination adjourned.', 'adjourned_to' => $c(5), 'next_business' => 'Continuation of hearing'], $zainab));
        }
        if ($enf = EnforcementCase::where('status', EnforcementStatus::Legal->value)->first()) {
            $m = $this->at(70, fn () => $matters->open([
                'kind' => 'tax_recovery', 'our_side' => 'claimant', 'title' => 'KTIRS v. '.$enf->business_name, 'other_party' => $enf->business_name,
                'court' => 'Out of court (demand and negotiation)', 'amount_claimed' => $enf->outstanding(), 'enforcement_case_id' => $enf->id,
                'summary' => 'Additional tax demanded on enforcement case '.$enf->number.'; premises unsealed on an undertaking to pay, not honoured. Pre-action demand first, then suit.',
            ], $bashir));
            $this->at(68, fn () => $matters->addNote($m, 'Pre-action demand letter served by hand; 14 days to pay.', null, $bashir));
            $this->at(40, fn () => $matters->addNote($m, 'Owner came in and offered to pay in three monthly instalments. Asked for the offer in writing.', null, $bashir));
        }

        // ---- A taxpayer's appeal at the Tax Appeal Tribunal: decided for KTIRS, then appealed further ----
        $tat = $this->at(150, fn () => $matters->open([
            'kind' => 'tat_appeal', 'our_side' => 'defendant', 'title' => 'Malumfashi Agro Allied Ltd v. KTIRS', 'other_party' => 'Malumfashi Agro Allied Ltd (sample)',
            'other_party_counsel' => 'Y. Ibrahim & Associates', 'court' => 'Tax Appeal Tribunal (North-West Zone)', 'amount_claimed' => 8_400_000, 'directorate_id' => $dir('PITD'),
            'counsel_id' => $zainab->id, 'filed_on' => $d(-150), 'suit_number' => 'TAT/NWZ/KT/017/2026 (sample)',
            'summary' => 'Appeal against the direct assessment of ₦8,400,000 for 2024, raised after the objection was refused. KTIRS defends the assessment.',
        ], $director));
        $this->at(145, fn () => $matters->schedule($tat, $c(-120), 'Mention', $zainab));
        $this->at(120, fn () => $matters->recordHearing($tat->hearings()->first(), ['outcome' => 'Parties to file written addresses within 21 days each.', 'adjourned_to' => $c(-60), 'next_business' => 'Adoption of written addresses'], $zainab));
        $this->at(60, fn () => $matters->recordHearing($tat->hearings()->whereNull('recorded_at')->first(), ['outcome' => 'Written addresses adopted.', 'adjourned_to' => $c(-30), 'next_business' => 'Judgment'], $zainab));
        $this->at(30, function () use ($matters, $tat, $zainab, $c) {
            $matters->recordHearing($tat->hearings()->whereNull('recorded_at')->first(), ['outcome' => 'Judgment delivered.'], $zainab);
            $matters->judgment($tat->fresh(), ['judgment_on' => $c(-30), 'result' => 'for', 'amount' => 8_400_000,
                'summary' => 'Appeal dismissed; the assessment is confirmed with interest at the rate in the law until paid.'], $zainab);
        });
        $this->at(15, fn () => $matters->appeal($tat->fresh(), ['by' => 'them', 'court' => 'Federal High Court', 'suit_number' => 'FHC/KT/TA/4/2026 (sample)', 'filed_on' => $d(-15),
            'note' => 'Notice of appeal served on us; record of appeal being compiled.'], $zainab));

        // ---- A former officer's suit against the Service, with external counsel; a sitting not recorded ----
        $staff = $this->at(200, fn () => $matters->open([
            'kind' => 'employment', 'our_side' => 'defendant', 'title' => 'Abdullahi Musa v. KTIRS (sample)', 'other_party' => 'Abdullahi Musa (former Revenue Officer)',
            'court' => 'National Industrial Court', 'directorate_id' => $dir('HCMD'), 'counsel_id' => $bashir->id, 'external_counsel' => 'A. B. Sani & Co. (sample chambers)', 'fee_agreed' => 2_500_000,
            'filed_on' => $d(-200), 'suit_number' => 'NICN/KT/12/2026 (sample)',
            'summary' => 'Claims reinstatement and arrears of salary after dismissal for falsifying collection records. KTIRS defends the dismissal.',
        ], $director));
        $this->at(190, fn () => $matters->schedule($staff, $c(-150), 'Pre-trial conference', $bashir));
        $this->at(150, fn () => $matters->recordHearing($staff->hearings()->first(), ['outcome' => 'Pre-trial concluded; issues settled.', 'adjourned_to' => $c(-2), 'next_business' => 'Hearing'], $bashir));
        $this->at(10, fn () => $matters->addNote($staff->fresh(), 'Claimant\'s counsel wrote asking to settle; told them the Service will defend the dismissal.', null, $bashir));

        // ---- A contractor's claim against the Service: in court in two days ----
        $this->at(40, fn () => $matters->open([
            'kind' => 'contract', 'our_side' => 'defendant', 'title' => 'Tsakuwa Contractors Ltd v. KTIRS (sample)', 'other_party' => 'Tsakuwa Contractors Ltd (sample)',
            'court' => 'High Court of Katsina State', 'amount_claimed' => 12_500_000, 'directorate_id' => $dir('AGSD'), 'counsel_id' => $bashir->id,
            'filed_on' => $d(-40), 'suit_number' => 'KTH/312/2026 (sample)', 'first_hearing_on' => $c(2), 'first_business' => 'Mention',
            'summary' => 'Claims ₦12,500,000 for extra works on the Funtua office renovation. The works were not ordered in writing as the contract requires.',
        ], $director));

        // ---- A prosecution, closed: plea of guilty and fine paid ----
        $pros = $this->at(240, fn () => $matters->open([
            'kind' => 'prosecution', 'our_side' => 'claimant', 'title' => 'KTIRS v. Danjuma Kabir, trading as DK Stores (sample)', 'other_party' => 'Danjuma Kabir (sample)',
            'court' => 'Mobile court (tax offences)', 'amount_claimed' => 150_000, 'directorate_id' => $dir('FOD'), 'counsel_id' => $zainab->id,
            'filed_on' => $d(-240), 'suit_number' => 'MC/KT/77/2026 (sample)',
            'summary' => 'Failure to register for tax and to keep records, after three written notices.',
        ], $director));
        $this->at(229, fn () => $matters->schedule($pros, $c(-220), 'Hearing', $zainab));
        $this->at(220, function () use ($matters, $pros, $zainab, $c) {
            $matters->recordHearing($pros->hearings()->first(), ['outcome' => 'Accused pleaded guilty; fined ₦150,000 and ordered to register within 14 days.'], $zainab);
            $matters->judgment($pros->fresh(), ['judgment_on' => $c(-220), 'result' => 'for', 'amount' => 150_000, 'summary' => 'Convicted on his plea; fine of ₦150,000.'], $zainab);
        });
        $this->at(215, fn () => $matters->recordRecovery($pros->fresh(), ['amount' => 150_000, 'received_on' => $d(-215), 'reference' => 'Court receipt MC-0441 (sample)'], $zainab));
        $this->at(210, fn () => $matters->close($pros->fresh(), MatterOutcome::Paid, 'Fine paid and the business registered.', $director));

        // ---- A recovery suit settled ----
        $hotel = $this->at(300, fn () => $matters->open([
            'kind' => 'tax_recovery', 'our_side' => 'claimant', 'title' => 'KTIRS v. Gidan Kwano Hotels Ltd (sample)', 'other_party' => 'Gidan Kwano Hotels Ltd (sample)',
            'court' => 'High Court of Katsina State', 'amount_claimed' => 4_200_000, 'directorate_id' => $dir('PITD'), 'counsel_id' => $bashir->id,
            'filed_on' => $d(-300), 'suit_number' => 'KTH/88/2026 (sample)', 'summary' => 'Unpaid PAYE and withholding tax for 2023 and 2024.',
        ], $director));
        $this->at(299, fn () => $matters->schedule($hotel, $c(-280), 'Report of settlement', $bashir));
        $this->at(280, fn () => $matters->recordHearing($hotel->hearings()->first(), ['outcome' => 'Terms of settlement filed and adopted as the judgment of the court.'], $bashir));
        $this->at(275, fn () => $matters->recordRecovery($hotel->fresh(), ['amount' => 4_000_000, 'received_on' => $d(-275), 'reference' => 'RRR-118203-554 (sample)', 'note' => 'Settlement sum; interest waived under the terms.'], $bashir));
        $this->at(270, fn () => $matters->close($hotel->fresh(), MatterOutcome::Settled, 'Settled for ₦4,000,000 under the terms filed in court.', $director));

        // ---- Requests for advice ----
        $computers = $this->at(60, fn () => $advice->ask(['kind' => 'contract', 'subject' => 'Draft agreement for the supply of 40 desktop computers',
            'details' => 'Attached is the supplier\'s draft. Please review it before signing, in particular the warranty, delivery and payment terms.'], $p['DEMO-0016']));
        $this->at(59, fn () => $advice->assign($computers, $zainab, null, $director));
        $this->at(55, fn () => $advice->answer($computers->fresh(), "The draft may be signed with three changes:\n1. Payment of 30% on delivery and 70% after installation and acceptance, not 100% in advance.\n2. A 12-month on-site warranty, with replacement within 7 days.\n3. Liquidated damages of 0.5% a week for late delivery, up to 10%.\nA marked-up copy is attached for the supplier.", null, $zainab));

        $paye = $this->at(5, fn () => $advice->ask(['kind' => 'opinion', 'subject' => 'PAYE of staff paid by a parent company outside the State',
            'details' => 'A company in Katsina has staff working here whose salaries are paid by its parent company in Lagos. May we assess the local company for their PAYE?'], $p['DEMO-0013']));
        $this->at(4, fn () => $advice->assign($paye, $bashir, 'Please look at the residence rules.', $director));
        $this->at(2, fn () => $advice->addComment($paye->fresh(), 'Please send a copy of the employment letters and where the staff live.', false, $bashir));

        $demand = $this->at(25, fn () => $advice->ask(['kind' => 'document', 'subject' => 'Wording of the demand notice template', 'urgent' => true,
            'details' => 'A taxpayer\'s counsel says our demand notice does not state the right to object. Please review the template before we issue the next batch.'], $p['DEMO-0038']));
        $this->at(24, fn () => $advice->assign($demand, $zainab, null, $director));
        $this->at(20, fn () => $advice->answer($demand->fresh(), 'Add a paragraph stating the right to object within 30 days of service, and where to send the objection. The rest of the template is in order.', null, $zainab));

        $landlord = $this->at(16, fn () => $advice->ask(['kind' => 'dispute', 'subject' => 'Landlord threatens to sue over the Funtua office rent',
            'details' => 'The landlord of the Funtua office says rent arrears are owed and threatens to sue. Our records show the lease ended and we were offered a renewal at a much higher rent.'], $p['DEMO-0040']));
        $this->at(15, fn () => $advice->assign($landlord, $zainab, null, $director));

        $this->at(1, fn () => $advice->ask(['kind' => 'opinion', 'subject' => 'Steps before dismissing an officer for absence',
            'details' => 'An officer has been absent without leave for six weeks. What must we do before dismissal so that it stands if challenged?'], $p['DEMO-0030']));

        $licence = $this->at(45, fn () => $advice->ask(['kind' => 'contract', 'subject' => 'Terms of the office software licence renewal',
            'details' => 'The vendor sent new licence terms with the renewal invoice.'], $p['DEMO-0051']));
        $this->at(43, fn () => $advice->withdraw($licence, 'The vendor withdrew the new terms; renewing on the old ones.', $p['DEMO-0051']));

        // ---- Agreements ----
        $this->at(35, fn () => $agreements->register(['title' => 'Supply and installation of 40 desktop computers', 'kind' => 'supply', 'counterparty' => 'Sahel Computers Ltd (sample)',
            'directorate_id' => $dir('ICTD'), 'value' => 28_000_000, 'signed_on' => $d(-35), 'starts_on' => $d(-35), 'ends_on' => $d(330),
            'legal_advice_request_id' => $computers->id, 'notes' => 'Signed with the three changes Legal advised. Warranty to the end date.'], null, $zainab));
        $this->at(400, fn () => $agreements->register(['title' => 'Collection of revenue through bank branches', 'kind' => 'bank', 'counterparty' => 'Katsina Commercial Bank Ltd (sample)',
            'directorate_id' => $dir('RAD'), 'signed_on' => $d(-400), 'starts_on' => $d(-400),
            'notes' => 'Collections credited to the State revenue account within 24 hours; daily schedules by e-mail.'], null, $bashir));
        $this->at(300, fn () => $agreements->register(['title' => 'Road taxes collection consultancy', 'kind' => 'collection', 'counterparty' => 'Danmarna Consulting Ltd (sample)',
            'directorate_id' => $dir('RTD'), 'signed_on' => $d(-340), 'starts_on' => $d(-335), 'ends_on' => $d(25),
            'notes' => 'Commission of 5% on collections above the agreed base; no fixed value.'], null, $bashir));
        $this->at(740, fn () => $agreements->register(['title' => 'Lease of the Funtua area office building', 'kind' => 'lease', 'counterparty' => 'Garba Properties Ltd (sample)',
            'directorate_id' => $dir('FOD'), 'value' => 3_600_000, 'signed_on' => $d(-740), 'starts_on' => $d(-740), 'ends_on' => $d(-10),
            'notes' => 'Two years at ₦1,800,000 a year. Renewal offered at ₦3,000,000 a year; under discussion.'], null, $zainab));
        $mou = $this->at(500, fn () => $agreements->register(['title' => 'Sharing of land and property records', 'kind' => 'mou', 'counterparty' => 'Katsina State Ministry of Lands (sample)',
            'directorate_id' => $dir('PITD'), 'signed_on' => $d(-500), 'starts_on' => $d(-500), 'ends_on' => $d(-135)], null, $zainab));
        $this->at(140, fn () => $agreements->renew($mou, $d(400), null, 'Extended for a further year by letter from the Permanent Secretary.', null, $zainab));
        $cleaning = $this->at(250, fn () => $agreements->register(['title' => 'Cleaning of the headquarters', 'kind' => 'services', 'counterparty' => 'Clean Sweep Services (sample)',
            'directorate_id' => $dir('AGSD'), 'value' => 4_800_000, 'signed_on' => $d(-250), 'starts_on' => $d(-245), 'ends_on' => $d(120)], null, $bashir));
        $this->at(60, fn () => $agreements->terminate($cleaning, $d(-60), 'Poor performance after two written warnings; one month\'s notice given under clause 12.', $director));
    }

    /** Runs $fn as if it were $daysAgo days ago (10 a.m.), so dates and the history read true. */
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
