<?php

namespace Database\Seeders;

use App\Models\AnnualPlan;
use App\Models\Directorate;
use App\Models\NtrMda;
use App\Models\User;
use App\Services\NonTaxRevenue\NtrService;
use App\Services\Planning\PlanningService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Sample Non-Tax Revenue and Planning records for the DEMO users.
 *
 * Non-Tax Revenue (Director DEMO-0073, officer DEMO-0074): six MDAs that collect fees for the State. Their monthly
 * (one quarterly) returns since June, checked by the Director; the latest return of one MDA waiting to be checked and
 * another queried; one MDA two months behind, with a reminder letter whose reply date has passed; one MDA no longer
 * collecting; calls and a visit in the follow-up log.
 *
 * Planning (Director DEMO-0075, officer DEMO-0076): this year's plan, approved by the EC, with activities of several
 * units and their quarterly reports (one at risk, one behind, one done); next year's plan sent to the EC; requests for
 * data from units and from outside the Service, one waiting for the Director's approval to release.
 * Names and figures are fictitious.
 */
class DemoNtrPlanningSeeder extends Seeder
{
    private CarbonImmutable $now;

    private mixed $previousTestNow = null;

    public function run(NtrService $ntr, PlanningService $planning): void
    {
        if (NtrMda::exists() || AnnualPlan::exists()) {
            return;
        }
        $ids = ['DEMO-0001', 'DEMO-0013', 'DEMO-0036', 'DEMO-0043', 'DEMO-0051', 'DEMO-0066', 'DEMO-0073', 'DEMO-0074', 'DEMO-0075', 'DEMO-0076'];
        $p = User::whereIn('staff_id', $ids)->get()->keyBy('staff_id');
        if ($p->count() < count($ids)) {
            return;
        }
        config(['queue.default' => 'sync', 'mail.default' => 'log']);
        $this->now = CarbonImmutable::now();
        $this->previousTestNow = Carbon::getTestNow();

        $this->nonTaxRevenue($ntr, $p);
        $this->planning($planning, $p);
    }

    private function nonTaxRevenue(NtrService $ntr, $p): void
    {
        [$head, $officer] = [$p['DEMO-0073'], $p['DEMO-0074']];
        $from = $this->now->subMonths(6)->startOfMonth();
        $start = $this->now->subMonths(7);

        $mdas = [
            ['Ministry of Lands and Physical Planning', 'MLPP', 'ministry', "Land registration fees\nCertificate of occupancy fees\nBuilding plan approval fees", 'Permanent Secretary', 48_500_000, 'monthly'],
            ['Ministry of Commerce, Trade and Investment', 'MCTI', 'ministry', "Business premises registration\nMarket stall fees", 'Director, Finance and Accounts', 12_300_000, 'monthly'],
            ['Ministry of Health', 'MOH', 'ministry', "Hospital registration fees\nPatent medicine vendors' licences", 'Director, Finance and Accounts', 9_800_000, 'monthly'],
            ['Ministry of Education', 'MOE', 'ministry', "Private school registration and renewal\nExamination fees", 'Director, Finance and Accounts', 15_200_000, 'monthly'],
            ['State Water Board', 'SWB', 'board', "Water rates (commercial)\nConnection fees", 'General Manager', 31_000_000, 'quarterly'],
            ['State Signage and Advertisement Agency', 'SSAA', 'agency', "Signage permits\nBillboard fees", 'Managing Director', 7_400_000, 'monthly'],
        ];
        $made = $monthly = [];
        foreach ($mdas as $i => [$name, $abbr, $kind, $items, $title, $perMonth, $frequency]) {
            $made[$abbr] = $this->atTime($start, fn () => $ntr->saveMda(null, [
                'name' => $name, 'abbreviation' => $abbr, 'kind' => $kind, 'parent' => ['SWB' => 'Ministry of Water Resources', 'SSAA' => 'Ministry of Commerce, Trade and Investment'][$abbr] ?? null,
                'revenue_items' => $items, 'address' => 'State Secretariat, Katsina', 'contact_name' => ['Bello Ahmed', 'Rukayya Sule', 'Tijjani Abdu', 'Hajara Umar', 'Shehu Musa', 'Idris Lawal'][$i],
                'contact_title' => $title, 'phone' => '0803'.str_pad((string) (4102000 + $i * 731), 7, '0', STR_PAD_LEFT), 'email' => null,
                'frequency' => $frequency, 'returns_from' => $from->toDateString(), 'desk_officer_id' => $officer->id, 'is_active' => true,
                'notes' => $abbr === 'SWB' ? 'Sends one return each quarter, by agreement with the Board.' : null,
            ], $head));
            $monthly[$abbr] = $perMonth;
        }

        // Returns for every period due, apart from those the story leaves out
        $skip = ['MCTI' => 2, 'SWB' => 1];
        foreach ($made as $abbr => $mda) {
            if ($abbr === 'SSAA') {
                continue;
            }
            $periods = $mda->expectedPeriods($this->now);
            $periods = array_slice($periods, 0, count($periods) - ($skip[$abbr] ?? 0));
            foreach ($periods as $k => [$y, $m]) {
                $received = NtrMda::dueDate($y, $m)->subDays(($k * 3 + strlen($abbr)) % 9);
                $collected = round($monthly[$abbr] * ($mda->isQuarterly() ? 3 : 1) * (0.86 + (($k * 7 + strlen($abbr) * 3) % 25) / 100), -3);
                $remitted = $abbr === 'MOH' && $k === count($periods) - 1 ? $collected - 1_250_000 : $collected;
                $r = $this->atTime($received->setTime(11, 0), fn () => $ntr->recordReturn($mda, [
                    'year' => $y, 'month' => $m, 'received_on' => $received->toDateString(), 'collected' => $collected, 'remitted' => $remitted,
                    'receipt_details' => 'Treasury receipts TR/'.$y.'/'.str_pad((string) ($m * 37 + $k), 4, '0', STR_PAD_LEFT).' and bank tellers attached',
                ], null, $officer));
                $last = $k === count($periods) - 1;
                if ($last && $abbr === 'MOH') {
                    $this->atTime($received->addDays(2)->setTime(10, 0), fn () => $ntr->queryReturn($r, 'The sum remitted is ₦1,250,000 less than the sum collected. Send the missing teller or explain the difference.', $head));
                } elseif ($last && $abbr === 'MLPP') {
                    // the latest return waits to be checked
                } else {
                    $this->atTime($received->addDays(3)->setTime(14, 0), fn () => $ntr->acceptReturn($r, $head));
                }
            }
        }

        // Commerce is behind: a call, then a reminder letter whose reply date has passed
        $mcti = $made['MCTI'];
        $this->at(30, fn () => $ntr->logFollowUp($mcti, ['kind' => 'call', 'happened_on' => $this->now->subDays(30)->toDateString(),
            'subject' => 'Return not received', 'note' => 'Spoke with the Director of Finance; the return was said to be with the Permanent Secretary for signature.',
            'follow_up_on' => $this->now->subDays(23)->toDateString()], null, $officer))->forceFill(['done_at' => $this->now->subDays(21), 'done_note' => 'No return yet; letter to follow.'])->save();
        $this->at(21, fn () => $ntr->reminder($mcti, null, $officer));

        // A visit to Lands about the new rates, and a call to the Water Board to follow up
        $this->at(12, fn () => $ntr->logFollowUp($made['MLPP'], ['kind' => 'visit', 'happened_on' => $this->now->subDays(12)->toDateString(),
            'subject' => 'Revenue items for next year', 'note' => 'Met the Permanent Secretary and the revenue desk. They are to send the approved rates for building plan fees.',
            'follow_up_on' => $this->now->addDays(5)->toDateString()], null, $officer));
        $this->at(4, fn () => $ntr->logFollowUp($made['SWB'], ['kind' => 'call', 'happened_on' => $this->now->subDays(4)->toDateString(),
            'subject' => 'Quarterly return', 'note' => 'The General Manager\'s office says the return is being prepared.',
            'follow_up_on' => $this->now->toDateString()], null, $officer));

        // The Signage Agency was taken into Commerce: no longer sends its own returns
        $this->at(40, fn () => $ntr->saveMda($made['SSAA'], ['is_active' => false,
            'notes' => 'Merged into the Ministry of Commerce, Trade and Investment; its fees come in Commerce\'s return.'], $head));
    }

    private function planning(PlanningService $planning, $p): void
    {
        [$ec, $head, $officer] = [$p['DEMO-0001'], $p['DEMO-0075'], $p['DEMO-0076']];
        $year = $this->now->year;
        $dirs = Directorate::whereIn('abbreviation', ['PITD', 'NTRD', 'RTD', 'ICTD', 'HCMD', 'PRSD'])->get()->keyBy('abbreviation');

        // This year's plan: prepared and approved before the year began
        $plan = $this->atTime(CarbonImmutable::create($year - 1, 11, 10, 10), fn () => $planning->savePlan(null, ['year' => $year, 'title' => 'Annual plan '.$year,
            'summary' => "Raise internally generated revenue by 15 per cent on last year.\nBring every MDA that collects fees onto monthly returns.\nMove more of the Service's work onto the e-Office."], $officer));
        $activities = [
            ['PITD', 'Widen the tax net', 'Register employers not yet filing PAYE returns', 'Employers registered', '400 new employers', 1, 4, 6_500_000],
            ['NTRD', 'Non-tax revenue', 'Monthly returns from every MDA that collects fees', 'MDAs sending monthly returns', 'All 25 MDAs', 1, 4, 2_000_000],
            ['RTD', 'Road taxes', 'Enforcement drive on vehicle papers in the three senatorial zones', 'Vehicles checked', '30,000 vehicles', 2, 3, 9_000_000],
            ['ICTD', 'Digital service', 'Put the e-Office in every area office', 'Area offices using the e-Office', '21 offices', 1, 3, 14_000_000],
            ['HCMD', 'People', 'Train revenue officers on the tax laws as amended', 'Officers trained', '250 officers', 2, 4, 11_500_000],
            ['PRSD', 'Information', 'Publish the quarterly revenue bulletin', 'Bulletins published', '4 bulletins', 1, 4, 1_200_000],
        ];
        $made = [];
        foreach ($activities as [$code, $objective, $title, $indicator, $target, $q1, $q2, $budget]) {
            $made[$code] = $this->atTime(CarbonImmutable::create($year - 1, 11, 12, 10), fn () => $planning->saveActivity($plan, null, [
                'directorate_id' => $dirs[$code]->id, 'objective' => $objective, 'title' => $title, 'indicator' => $indicator, 'target' => $target,
                'starts_quarter' => $q1, 'ends_quarter' => $q2, 'budget' => $budget,
            ], $officer));
        }
        $this->atTime(CarbonImmutable::create($year - 1, 11, 20, 10), fn () => $planning->submitPlan($plan, $officer));
        $this->atTime(CarbonImmutable::create($year - 1, 12, 4, 12), fn () => $planning->decidePlan($plan, true, 'Approved. Report progress to the management meeting each quarter.', $ec));

        // Quarterly reports, for the quarters that have ended
        $story = [
            'PITD' => [[1, 20, 'on_track', '82 employers registered, mostly in Katsina and Funtua.'], [2, 45, 'on_track', '181 employers registered.'], [3, 68, 'on_track', '272 employers registered; drive in Daura next.']],
            'NTRD' => [[1, 30, 'on_track', '12 of 25 MDAs send monthly returns.'], [2, 45, 'at_risk', '15 of 25; three ministries still send nothing.'], [3, 52, 'at_risk', '16 of 25. Reminder letters sent; the EC\'s help may be needed with two ministries.']],
            'RTD' => [[2, 25, 'behind', 'Drive started late; vehicles for the teams came in June.'], [3, 40, 'behind', '12,100 vehicles checked.']],
            'ICTD' => [[1, 30, 'on_track', 'Headquarters and 5 area offices.'], [2, 70, 'on_track', '15 offices.'], [3, 100, 'done', 'All 21 area offices use the e-Office.']],
            'HCMD' => [[2, 20, 'on_track', '50 officers trained (two sessions).'], [3, 55, 'on_track', '138 officers trained.']],
            'PRSD' => [[1, 25, 'on_track', 'First quarter bulletin out.'], [2, 50, 'on_track', 'Second quarter bulletin out.'], [3, 75, 'on_track', 'Third quarter bulletin out.']],
        ];
        $heads = Directorate::whereIn('id', $dirs->pluck('id'))->with('head')->get()->keyBy('abbreviation');
        foreach ($story as $code => $updates) {
            foreach ($updates as [$q, $progress, $status, $note]) {
                $when = CarbonImmutable::create($year, $q * 3, 1)->endOfMonth()->addDays(6)->setTime(11, 0);
                if ($when->gte($this->now)) {
                    continue;
                }
                $by = $heads[$code]->head ?? $officer;
                $this->atTime($when, fn () => $planning->postUpdate($made[$code]->fresh(), ['quarter' => $q, 'progress' => $progress, 'status' => $status, 'note' => $note], null, $by));
            }
        }

        // Next year's plan, sent to the EC
        $next = $this->at(9, fn () => $planning->savePlan(null, ['year' => $year + 1, 'title' => 'Annual plan '.($year + 1),
            'summary' => "Raise internally generated revenue by 12 per cent.\nAll returns of MDAs received and checked within the month.\nA revenue bulletin each quarter, on time."], $officer));
        foreach ([
            ['PITD', 'Widen the tax net', 'Bring the informal sector into presumptive tax in ten markets', 'Markets covered', '10 markets', 1, 4, 8_000_000],
            ['NTRD', 'Non-tax revenue', 'Agree revenue items and rates with every MDA', 'MDAs with agreed schedules', '25 MDAs', 1, 2, 1_500_000],
            ['ICTD', 'Digital service', 'Text-message alerts for officers in the area offices', 'Offices with alerts', '21 offices', 2, 3, 4_500_000],
            ['PRSD', 'Information', 'Survey of taxpayers\' satisfaction', 'Survey report', 'One report', 3, 4, 3_000_000],
        ] as [$code, $objective, $title, $indicator, $target, $q1, $q2, $budget]) {
            $this->at(9, fn () => $planning->saveActivity($next, null, ['directorate_id' => $dirs[$code]->id, 'objective' => $objective, 'title' => $title,
                'indicator' => $indicator, 'target' => $target, 'starts_quarter' => $q1, 'ends_quarter' => $q2, 'budget' => $budget], $officer));
        }
        $this->at(3, fn () => $planning->submitPlan($next, $officer));

        // Requests for data
        $sent = $this->at(20, fn () => $planning->request(['source' => 'internal', 'subject' => 'Revenue by MDA for the budget defence',
            'details' => 'Non-tax revenue collected by each MDA, January to date, against the same months last year.', 'purpose' => 'Budget defence at the House of Assembly'], null, $p['DEMO-0036']));
        $this->at(19, fn () => $planning->assign($sent, $officer, $head));
        $this->at(17, fn () => $planning->send($sent, 'Table attached: non-tax revenue by MDA, January to October, with last year\'s figures.', null, $officer));

        $this->at(1, fn () => $planning->request(['source' => 'internal', 'subject' => 'PAYE by employer sector, last three years',
            'details' => 'PAYE collected from public, private and informal employers by year.', 'purpose' => 'Planning the registration drive in the new year'], null, $p['DEMO-0013']));

        $ministry = $this->at(8, fn () => $planning->request(['source' => 'external', 'requester_name' => 'The Permanent Secretary', 'organisation' => 'Ministry of Budget and Economic Planning',
            'contact' => 'Letter MBEP/DS/112 of last week', 'subject' => 'Internally generated revenue by month, for the State\'s statistical yearbook',
            'details' => 'IGR by month and by revenue head, this year and last year.', 'purpose' => 'State statistical yearbook'], null, $officer));
        $this->at(7, fn () => $planning->assign($ministry, $officer, $officer));
        $this->at(2, fn () => $planning->submitForApproval($ministry, 'Tables prepared from the monthly returns; figures by taxpayer are left out.', $officer));

        $study = $this->at(40, fn () => $planning->request(['source' => 'external', 'requester_name' => 'Dr. Musa Abdullahi', 'organisation' => 'Department of Economics, a State university',
            'contact' => 'Letter of 2 October', 'subject' => 'Number of registered taxpayers by area office', 'details' => 'Counts only, for a study of tax compliance.', 'purpose' => 'Academic research'], null, $officer));
        $this->at(38, fn () => $planning->assign($study, $officer, $officer));
        $this->at(36, fn () => $planning->submitForApproval($study, null, $officer));
        $this->at(35, fn () => $planning->decide($study, true, 'Counts only; no names.', $head));
        $this->at(34, fn () => $planning->send($study, 'Counts of registered taxpayers by area office sent by letter.', null, $officer));

        $press = $this->at(15, fn () => $planning->request(['source' => 'external', 'requester_name' => 'The Editor', 'organisation' => 'A weekly newspaper',
            'contact' => 'Email to the Service', 'subject' => 'Tax paid by named businesses', 'details' => 'Sums of tax paid last year by the ten largest businesses in the State.', 'purpose' => 'Article'], null, $officer));
        $this->at(14, fn () => $planning->decline($press, 'What a named taxpayer pays is confidential under the tax laws. Referred to Public Relations for a general statement.', $officer));
    }

    private function at(int $daysAgo, callable $fn): mixed
    {
        return $this->atTime($this->now->subDays($daysAgo)->setTime(10, 0), $fn);
    }

    private function atTime(CarbonImmutable $when, callable $fn): mixed
    {
        Carbon::setTestNow($when);
        try {
            return $fn();
        } finally {
            Carbon::setTestNow($this->previousTestNow);
        }
    }
}
