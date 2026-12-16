<?php

namespace Database\Seeders;

use App\Models\IntelCase;
use App\Models\User;
use App\Services\Intel\IntelService;
use App\Support\IntelAccess;
use App\Support\WorkingDays;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Sample intelligence work (head DEMO-0078, officers DEMO-0079 and DEMO-0080): information from DEMO-0011 waiting
 * for the head, with the name kept from investigators; a confidential tax evasion case under investigation, opened
 * from information, with evidence handed over and examined, a field report waiting for review and a finding; a
 * restricted fraud case sent for review; a closed case referred to Tax Audit; and a secret case the EC opened, with
 * an escalation to the EC waiting. Every name, business and TIN is fictitious.
 */
class DemoIntelSeeder extends Seeder
{
    public function run(IntelService $intel): void
    {
        $u = User::where('staff_id', 'like', 'DEMO-%')->get()->keyBy('staff_id');
        [$ec, $head, $hauwa, $mustapha] = [$u['DEMO-0001'] ?? null, $u['DEMO-0078'] ?? null, $u['DEMO-0079'] ?? null, $u['DEMO-0080'] ?? null];
        if (IntelCase::exists() || ! $ec || ! $head || ! $hauwa || ! $mustapha || ! IntelAccess::isHead($head)) {
            return;
        }
        config(['queue.default' => 'sync', 'mail.default' => 'log']);
        $previous = Carbon::getTestNow();
        $today = today();
        $at = function (int $workingDaysAgo, int $hour = 10) use ($today) {
            $d = $today->copy();
            for ($i = 0; $i < $workingDaysAgo; $i++) {
                do {
                    $d = $d->copy()->subDay();
                } while (! WorkingDays::isWorkingDay($d));
            }
            Carbon::setTestNow($d->copy()->setTime($hour, 0));
        };
        $date = fn () => now()->toDateString();

        try {
            // 1. A confidential tax evasion case, from information given by a revenue officer at Funtua
            $giver = $u['DEMO-0041'] ?? $u['DEMO-0011'];
            $at(30, 9);
            $tip = $intel->giveTip($giver, [
                'subject' => 'Filling station selling far more than it declares',
                'about' => 'Danmarke Petroleum Ltd, Funtua road',
                'details' => "The station on the Funtua road sells from six pumps day and night, and tankers deliver about three times a week.\nIts monthly returns show the sales of a small station. Staff there are paid in cash and are not on any PAYE schedule.",
            ]);
            $at(29, 11);
            $evasion = $intel->open([
                'kind' => 'tax_evasion', 'title' => 'Under-declared sales and staff not on PAYE: filling station, Funtua road',
                'summary' => "Information received says the station's sales are far above what it declares, and its staff are paid in cash outside PAYE.\nTo find out: the true volume of sales, the number of staff and their pay, and whether the owners run other businesses.",
                'classification' => 'confidential', 'subject_name' => 'Ibrahim Danmarke', 'subject_org' => 'Danmarke Petroleum Ltd', 'subject_tin' => 'DEMO-TIN-48113',
                'source' => 'Information '.$tip->number, 'risk' => 'high', 'urgency' => 'normal', 'lead_id' => $hauwa->id,
                'target_on' => WorkingDays::add(today(), 40)->toDateString(),
            ], $head, [], $tip);
            $at(28, 9);
            $intel->start($evasion, $hauwa);
            $intel->grant($evasion, $mustapha, 'contribute', 'Helps with the watch on the station', $head);
            $at(24, 14);
            $ev1 = $intel->addEvidence($evasion, ['kind' => 'document', 'title' => 'Copies of twelve months of monthly returns', 'source' => 'Tax administration records', 'collected_on' => $date()], $hauwa);
            $at(20, 16);
            $ev2 = $intel->addEvidence($evasion, ['kind' => 'physical', 'title' => 'Delivery notebook handed in by a former attendant', 'description' => 'A hard-cover notebook of tanker deliveries, March to August.', 'source' => 'A former pump attendant', 'location' => 'IIU strong cabinet, drawer 2', 'collected_on' => $date()], $mustapha);
            $at(19, 10);
            $intel->recordCustody($ev2, ['action' => 'transferred', 'to_user_id' => $hauwa->id, 'note' => 'For comparison with the returns'], $mustapha);
            $at(15, 12);
            $intel->recordCustody($ev2->fresh(), ['action' => 'examined', 'note' => 'Deliveries counted: 61 tankers in six months.'], $hauwa);
            $at(14, 10);
            $intel->addEvidence($evasion, ['kind' => 'photograph', 'title' => 'Photographs of tanker deliveries over two weeks', 'collected_on' => $date()], $mustapha);
            $at(8, 15);
            $intel->addReport($evasion, [
                'title' => 'Two weeks watching the station', 'report_on' => $date(), 'location' => 'Funtua road',
                'activity' => 'Watched the station from 6 a.m. to 10 p.m. on ten days; counted tanker deliveries and customers.',
                'observations' => "Seven tanker deliveries in two weeks (about 231,000 litres). Fourteen attendants on shift.\nThe returns for the same months declare sales of about 40,000 litres a month.",
                'recommendation' => 'Refer to Tax Audit for a full audit, and to PAYE for the staff.',
            ], $mustapha);
            $at(6, 11);
            $intel->addFinding($evasion, [
                'title' => 'Sales under-declared by about four fifths', 'severity' => 'high',
                'description' => 'Deliveries counted in the notebook and on the watch show sales near five times the declared figure.',
                'recommendation' => 'Full audit of the last three years.', 'evidence_ids' => [$ev1->id, $ev2->id],
            ], $hauwa);
            $at(3, 10);
            $intel->note($evasion, 'Spoke to the area revenue controller: no assessment has been raised on the station since it opened.', $hauwa);

            // 2. A restricted fraud case, sent for review
            $at(22, 10);
            $fraud = $intel->open([
                'kind' => 'fraud', 'title' => 'Forged tax clearance certificates offered to contractors',
                'summary' => 'Contractors at the Ministry of Works were shown certificates that look like ours but carry numbers we never issued.',
                'classification' => 'restricted', 'subject_name' => 'Unknown agent', 'subject_org' => 'Contractors at the Ministry of Works',
                'risk' => 'critical', 'urgency' => 'urgent', 'lead_id' => $mustapha->id, 'target_on' => WorkingDays::add(today(), 5)->toDateString(),
            ], $head);
            $intel->start($fraud, $mustapha);
            $at(18, 12);
            $fe = $intel->addEvidence($fraud, ['kind' => 'document', 'title' => 'Three certificates handed in by the Ministry', 'source' => 'Ministry of Works, procurement unit', 'collected_on' => $date()], $mustapha);
            $at(12, 15);
            $fr = $intel->addReport($fraud, [
                'title' => 'Checking the three certificates', 'report_on' => $date(),
                'activity' => 'Checked the certificate numbers against the TCC register and spoke to the contractors.',
                'observations' => 'None of the three numbers was issued by the Service. The contractors paid an agent who met them outside the Ministry.',
                'recommendation' => 'Warn MDAs through a circular to check every certificate on the e-Office verify page; report the agent to the police.',
            ], $mustapha);
            $at(11, 10);
            $intel->reviewReport($fr, true, 'Clear. Go ahead with the warning.', $head);
            $intel->addFinding($fraud, ['title' => 'Certificates forged', 'severity' => 'critical', 'description' => 'The numbers and the signatures do not match any certificate issued.', 'evidence_ids' => [$fe->id]], $mustapha);
            $at(2, 16);
            $intel->sendForReview($fraud, 'The forgery is established. The agent has not been found. I recommend a warning to MDAs and a report to the police.', $mustapha);

            // 3. A case closed: substantiated and referred to Tax Audit
            $at(60, 10);
            $closed = $intel->open([
                'kind' => 'tax_evasion', 'title' => 'Hotel declaring half its rooms',
                'summary' => 'A hotel in the city was said to declare forty rooms when it has eighty.',
                'classification' => 'confidential', 'subject_org' => 'Kofar Guga Suites', 'subject_tin' => 'DEMO-TIN-30277',
                'risk' => 'medium', 'urgency' => 'normal', 'lead_id' => $hauwa->id,
            ], $head);
            $intel->start($closed, $hauwa);
            $at(50, 11);
            $intel->addReport($closed, ['title' => 'Visit as a guest', 'report_on' => $date(), 'activity' => 'Stayed one night and walked every floor.', 'observations' => 'Eighty-two rooms on four floors, all in use.'], $hauwa);
            if ($taxAudit = $u['DEMO-0038'] ?? null) {
                $at(45, 10);
                $esc = $intel->escalate($closed, ['to_user_id' => $taxAudit->id, 'reason' => 'Please include the hotel in this year\'s audit plan: it declares half its rooms.'], $head);
                $at(44, 9);
                $intel->acknowledge($esc, $taxAudit);
                $at(40, 14);
                $intel->recordAction($esc->fresh(), 'Added to the audit plan; the audit has started.', $taxAudit);
            }
            $at(39, 10);
            $intel->sendForReview($closed, 'Established. Tax Audit has taken it on.', $hauwa);
            $at(38, 12);
            $intel->close($closed, 'referred', 'Referred to Tax Audit, which has started a full audit.', $head);

            // 4. A secret case the EC opened: only the EC and its lead see it
            $subject = $u['DEMO-0045'] ?? null;
            $at(10, 9);
            $secret = $intel->open([
                'kind' => 'staff_misconduct', 'title' => 'Road tax papers sold without payment',
                'summary' => 'Vehicle papers are said to be issued at an area office without the money reaching the Service.',
                'classification' => 'secret', 'subject_user_id' => $subject?->id, 'subject_name' => $subject?->name,
                'risk' => 'high', 'urgency' => 'urgent', 'lead_id' => $mustapha->id, 'target_on' => WorkingDays::add(today(), 15)->toDateString(),
            ], $ec);
            $at(9, 10);
            $intel->start($secret, $mustapha);
            $at(4, 15);
            $intel->addReport($secret, ['title' => 'Comparing papers issued with payments', 'report_on' => $date(), 'activity' => 'Compared the papers register with bank payments for three months.', 'observations' => 'Twenty-three sets of papers have no payment behind them.'], $mustapha);
            $at(1, 11);
            $intel->escalate($secret, ['to_user_id' => $ec->id, 'reason' => 'The officer may be warned soon. I ask for your direction on whether to bring in the police now.'], $mustapha);

            // 5. Information waiting for the head, the giver's name kept from investigators
            $at(3, 14);
            $intel->giveTip($u['DEMO-0011'], [
                'subject' => 'Agent collecting cash from traders in the market',
                'about' => 'A man who says he works for the Service, Central Market',
                'details' => 'A man in a brown kaftan collects money from traders in the Central Market and gives them handwritten receipts. He says he is from the Service. Traders asked me if this is normal.',
                'hide_name' => true,
            ]);
        } finally {
            Carbon::setTestNow($previous);
        }
    }
}
