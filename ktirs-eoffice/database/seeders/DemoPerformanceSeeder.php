<?php

namespace Database\Seeders;

use App\Enums\DocumentType;
use App\Enums\ReturnStatus;
use App\Enums\Urgency;
use App\Models\Directorate;
use App\Models\Document;
use App\Models\FixedAsset;
use App\Models\IctAsset;
use App\Models\PlanningKpi;
use App\Models\RevenueForecast;
use App\Models\RevenueReturn;
use App\Models\User;
use App\Services\Assets\MaintenanceService;
use App\Services\DocumentVersions;
use App\Services\DocumentWorkflow;
use App\Services\Planning\ForecastService;
use App\Services\Planning\KpiService;
use App\Services\Planning\ResearchService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Phase 28 samples.
 * Planning (Director DEMO-0075, officer DEMO-0076): six indicators with readings since January, some short of target
 * and some not yet in (DEMO-0013 has one to record); five research projects at each stage (a proposal and a report
 * waiting for the Director, one past its end date); this year's revenue forecast approved by the EC and next year's
 * in draft. Asset maintenance: the 100 kVA generator serviced every three months and now overdue, the 60 kVA due
 * within the fortnight, the server-room UPS with a service and an inspection (Procurement DEMO-0065, ICT DEMO-0052).
 * Document versions: a memo of DEMO-0011 returned by DEMO-0010, revised and sent again.
 */
class DemoPerformanceSeeder extends Seeder
{
    private CarbonImmutable $now;

    private mixed $previousTestNow = null;

    public function run(KpiService $kpis, ResearchService $research, ForecastService $forecasts, MaintenanceService $maintenance, DocumentWorkflow $flow, DocumentVersions $versions): void
    {
        if (PlanningKpi::exists()) {
            return;
        }
        $p = User::whereIn('staff_id', ['DEMO-0001', 'DEMO-0010', 'DEMO-0011', 'DEMO-0013', 'DEMO-0014', 'DEMO-0052', 'DEMO-0065', 'DEMO-0075', 'DEMO-0076'])->get()->keyBy('staff_id');
        if ($p->count() < 9) {
            return;
        }
        config(['queue.default' => 'sync', 'mail.default' => 'log']);
        $this->now = CarbonImmutable::now();
        $this->previousTestNow = Carbon::getTestNow();

        $this->indicators($kpis, $p);
        $this->research($research, $p);
        $this->forecasts($forecasts, $p);
        $this->maintenance($maintenance, $p);
        $this->versions($flow, $versions, $p);
    }

    private function indicators(KpiService $kpis, $p): void
    {
        $officer = $p['DEMO-0076'];
        $dirs = Directorate::whereIn('abbreviation', ['PITD', 'ICTD', 'HCMD', 'RTD', 'PRSD'])->get()->keyBy('abbreviation');
        $jan = $this->now->startOfYear();
        $made = fn (array $d) => $this->atTime($jan->subDays(20)->setTime(10, 0), fn () => $kpis->save(null, $d + ['starts_on' => $jan->toDateString(), 'higher_is_better' => true], $officer));

        // [indicator, readings in order from January (null = not in)]
        $list = [
            [$made(['name' => 'Collections against the monthly target', 'category' => 'revenue', 'measure' => 'percent', 'baseline' => 85, 'target' => 100, 'frequency' => 'monthly',
                'description' => 'Collections in accepted office returns over the month\'s target in the revenue targets.']), [92, 97, 104, 99, 88, 95, 101, 106, 98, 94, 103], null],
            [$made(['name' => 'Monthly returns accepted by the 10th', 'category' => 'compliance', 'measure' => 'percent', 'baseline' => 70, 'target' => 90, 'frequency' => 'monthly',
                'directorate_id' => $dirs['PITD']?->id, 'reporter_id' => $p['DEMO-0013']->id]), [78, 81, 85, 88, 90, 86, 91, 93, 89, 92], $p['DEMO-0013']],
            [$made(['name' => 'ICT tickets resolved within three days', 'category' => 'ict', 'measure' => 'percent', 'baseline' => 60, 'target' => 85, 'frequency' => 'monthly',
                'directorate_id' => $dirs['ICTD']?->id]), [70, 74, 80, 83, 86, 88, 84, 90, 87, 91, 89], null],
            [$made(['name' => 'Staff trained', 'category' => 'people', 'measure' => 'number', 'baseline' => 120, 'target' => 60, 'frequency' => 'quarterly',
                'directorate_id' => $dirs['HCMD']?->id, 'description' => 'Officers who completed a course or workshop in the quarter.']), [41, 55, 72], null],
            [$made(['name' => 'Road tax papers renewed on time', 'category' => 'compliance', 'measure' => 'percent', 'baseline' => 55, 'target' => 80, 'frequency' => 'quarterly',
                'directorate_id' => $dirs['RTD']?->id]), [62, 68], null],
            [$made(['name' => 'Days to answer a request for data', 'category' => 'service', 'measure' => 'days', 'baseline' => 9, 'target' => 5, 'frequency' => 'quarterly',
                'higher_is_better' => false, 'directorate_id' => $dirs['PRSD']?->id, 'reporter_id' => $officer->id]), [7, 5, 4], null],
        ];
        $notes = [1 => [5 => 'Network failure at two area offices delayed returns.'], 3 => [0 => 'Training budget released late.'], 5 => [0 => 'Two officers on leave.']];
        foreach ($list as $i => [$kpi, $values, $by]) {
            $periods = array_reverse($kpi->endedPeriods());
            foreach ($values as $n => $value) {
                if (! isset($periods[$n])) {
                    break;
                }
                [$key, $end] = $periods[$n];
                $this->atTime($end->addDays(4)->setTime(11, 0), fn () => $kpis->record($kpi->fresh(), $key, $value, $notes[$i][$n] ?? null, $by ?? $officer));
            }
        }
    }

    private function research(ResearchService $research, $p): void
    {
        [$head, $officer, $ec] = [$p['DEMO-0075'], $p['DEMO-0076'], $p['DEMO-0001']];
        $dirs = Directorate::whereIn('abbreviation', ['PITD', 'TSD', 'RTD', 'TACD'])->get()->keyBy('abbreviation');
        $d = fn (int $days) => $this->now->addDays($days)->toDateString();
        $propose = fn (int $ago, array $data) => $this->at($ago, fn () => $research->propose($data + ['lead_id' => $officer->id], null, $officer));

        // Completed: a survey of taxpayers, accepted, findings sent to management
        $done = $propose(150, ['title' => 'Survey of taxpayers\' satisfaction with our offices', 'kind' => 'taxpayer_survey', 'directorate_id' => $dirs['TSD']?->id,
            'objectives' => 'Measure how satisfied taxpayers are with service at headquarters and the area offices, and what they would change.',
            'methodology' => 'Questionnaire of 600 taxpayers at eight offices; focus groups with market associations.', 'scope' => 'Headquarters and seven area offices.',
            'team_ids' => [$p['DEMO-0014']->id], 'starts_on' => $d(-140), 'ends_on' => $d(-40), 'budget' => 2_400_000]);
        $this->at(147, fn () => $research->decide($done->fresh(), true, 'Approved. Share the questionnaire with Taxpayer Service before it goes out.', $head));
        $this->at(140, fn () => $research->start($done->fresh(), $officer));
        $this->at(60, fn () => $research->comment($done->fresh(), 'Field work finished at all eight offices; 574 questionnaires returned.', null, $officer));
        $this->at(38, fn () => $research->submitReport($done->fresh(), [
            'findings' => "71% of taxpayers were satisfied overall. Waiting time was the main complaint (average 48 minutes at headquarters).\nMost did not know they can file online.",
            'recommendations' => "Open a second front desk at headquarters on Mondays and at month-end.\nRun a radio campaign on filing online.\nRepeat the survey every two years.",
        ], [$this->pdf('Survey of taxpayers\' satisfaction — report (sample)')], $officer));
        $this->at(33, fn () => $research->review($done->fresh(), true, 'Accepted. Taxpayer Service to act on the recommendations.', $head));

        // Under way, on time, with a team
        $running = $propose(60, ['title' => 'Why market traders do not file returns', 'kind' => 'compliance_study', 'directorate_id' => $dirs['PITD']?->id,
            'objectives' => 'Find why traders in the main markets stay out of the tax net, and what would bring them in.',
            'methodology' => 'Interviews with 120 traders and 10 market leaders; analysis of the register of businesses.',
            'team_ids' => [$p['DEMO-0014']->id, $p['DEMO-0011']->id], 'starts_on' => $d(-50), 'ends_on' => $d(40), 'budget' => 1_500_000]);
        $this->at(57, fn () => $research->decide($running->fresh(), true, null, $head));
        $this->at(50, fn () => $research->start($running->fresh(), $officer));

        // Under way and past its end date
        $late = $propose(120, ['title' => 'Compliance of hotels with consumption tax', 'kind' => 'revenue_study', 'directorate_id' => $dirs['TACD']?->id,
            'objectives' => 'Estimate the consumption tax gap in hotels and short-let apartments.', 'starts_on' => $d(-110), 'ends_on' => $d(-12)]);
        $this->at(118, fn () => $research->decide($late->fresh(), true, null, $head));
        $this->at(110, fn () => $research->start($late->fresh(), $officer));

        // Report waiting for the Director
        $waiting = $propose(100, ['title' => 'Effect of the road tax penalty waiver', 'kind' => 'impact_assessment', 'directorate_id' => $dirs['RTD']?->id,
            'objectives' => 'Assess whether the three-month penalty waiver brought vehicle owners back.', 'starts_on' => $d(-95), 'ends_on' => $d(-5)]);
        $this->at(98, fn () => $research->decide($waiting->fresh(), true, null, $head));
        $this->at(95, fn () => $research->start($waiting->fresh(), $officer));
        $this->at(3, fn () => $research->submitReport($waiting->fresh(), [
            'findings' => 'Renewals rose by 34% during the waiver and stayed 12% higher in the three months after.',
            'recommendations' => 'Repeat the waiver once every three years, announced with the annual renewal drive.',
        ], [$this->pdf('Effect of the road tax penalty waiver — report (sample)')], $officer));

        // A new proposal waiting for approval
        $propose(2, ['title' => 'Forecasting PAYE from the State payroll', 'kind' => 'statistical_survey',
            'objectives' => 'Test whether the State and local government payroll can predict PAYE collections a quarter ahead.', 'starts_on' => $d(14), 'ends_on' => $d(120)]);
    }

    private function forecasts(ForecastService $forecasts, $p): void
    {
        [$officer, $ec] = [$p['DEMO-0076'], $p['DEMO-0001']];
        $year = $this->now->year;
        $current = $this->atTime(CarbonImmutable::create($year, 1, 8, 10), fn () => $forecasts->create(['year' => $year, 'title' => 'Revenue forecast '.$year, 'method' => 'growth', 'growth' => 15,
            'assumptions' => "Steady growth in the State economy.\nThe new employers registered last year file all year.\nNo change in tax rates."], $officer));
        $this->fill($current, $year, 1.15);
        $this->atTime(CarbonImmutable::create($year, 1, 12, 10), fn () => $forecasts->submit($current->fresh(), $officer));
        $this->atTime(CarbonImmutable::create($year, 1, 20, 12), fn () => $forecasts->decide($current->fresh(), true, 'Approved. Report against it to the management meeting each quarter.', $ec));

        $next = $this->at(6, fn () => $forecasts->create(['year' => $year + 1, 'title' => 'Revenue forecast '.($year + 1), 'method' => 'trend', 'growth' => 12,
            'assumptions' => "Trend of the last three years.\nThe market traders' study may add to direct assessment."], $officer));
        $this->fill($next, $year, 1.12);
    }

    /** Where the returns do not cover last year, starts each head from this year's collections, run to a full year. */
    private function fill(RevenueForecast $forecast, int $year, float $growth): void
    {
        $months = max(1, (int) RevenueReturn::where('year', $year)->where('status', ReturnStatus::Accepted->value)->max('month'));
        $now = RevenueForecast::collected($year);
        foreach ($forecast->lines as $n => $line) {
            if ((float) $line->expected > 0) {
                continue;
            }
            $base = round(($line->tax_head_id ? ($now[$line->tax_head_id] ?? 0) : $now->sum()) / $months * 12, -3) ?: (5_000_000 + 2_500_000 * $n);
            $expected = round($base * $growth, -3);
            $line->update(['base_amount' => $base, 'low' => round($expected * 0.9, -3), 'expected' => $expected, 'high' => round($expected * 1.1, -3)]);
        }
    }

    private function maintenance(MaintenanceService $service, $p): void
    {
        [$proc, $ict] = [$p['DEMO-0065'], $p['DEMO-0052']];
        $day = fn (int $ago) => $this->now->subDays($ago)->toDateString();
        if ($gen = FixedAsset::where('serial_number', 'SP100-0001')->first()) {
            $this->at(200, fn () => $service->schedule($gen, 3, null, $proc));
            $this->at(190, fn () => $service->record($gen, ['kind' => 'service', 'done_on' => $day(190), 'description' => '250-hour service: oil, oil and fuel filters.', 'cost' => 95_000, 'done_by' => 'Sample Power Services'], null, $proc));
            $this->at(100, fn () => $service->record($gen->fresh(), ['kind' => 'service', 'done_on' => $day(100), 'description' => '500-hour service: oil, all filters, belts and a load test.', 'cost' => 180_000, 'done_by' => 'Sample Power Services'], null, $proc));
            $this->at(40, fn () => $service->record($gen->fresh(), ['kind' => 'repair', 'done_on' => $day(41), 'description' => 'Starter battery replaced after the generator failed to start.', 'cost' => 65_000, 'done_by' => 'Headquarters maintenance unit'], null, $proc));
        }
        if ($gen60 = FixedAsset::where('serial_number', 'SP60-0042')->first()) {
            $this->at(180, fn () => $service->schedule($gen60, 6, null, $proc));
            $this->at(172, fn () => $service->record($gen60->fresh(), ['kind' => 'service', 'done_on' => $day(172), 'description' => 'Six-monthly service and coolant change.', 'cost' => 120_000, 'done_by' => 'Sample Power Services'], null, $proc));
        }
        if ($ups = IctAsset::where('serial_number', 'SPW-3K-019')->first()) {
            $this->at(160, fn () => $service->schedule($ups, 6, null, $ict));
            $this->at(150, fn () => $service->record($ups->fresh(), ['kind' => 'service', 'done_on' => $day(150), 'description' => 'Batteries tested; firmware updated; dust cleaned.', 'done_by' => 'Sample Power Services'], null, $ict));
            $this->at(30, fn () => $service->record($ups->fresh(), ['kind' => 'inspection', 'done_on' => $day(30), 'description' => 'Monthly check: load 42%, runtime 18 minutes, no alarms.'], null, $ict));
        }
    }

    private function versions(DocumentWorkflow $flow, DocumentVersions $versions, $p): void
    {
        [$author, $dir] = [$p['DEMO-0011'], $p['DEMO-0010']];
        $doc = new Document([
            'type' => DocumentType::Memo, 'subject' => 'Request for funds to repair the Funtua office roof',
            'body' => '<div>The roof of the Funtua area office leaks in three rooms. We request ₦850,000 to repair it before the rains.</div>',
            'urgency' => Urgency::Normal, 'is_confidential' => false, 'addressed_to_id' => $dir->id,
        ]);
        $doc->created_by = $author->id;
        $doc->composed_by = $author->id;
        $doc->directorate_id = $author->directorate_id;
        $doc->department_id = $author->department_id;
        $this->at(6, function () use ($doc, $versions, $author) {
            $doc->save();
            $versions->snapshot($doc, $author, 'draft');
        });
        $this->at(5, function () use ($doc, $versions, $flow, $author, $dir) {
            $versions->snapshot($doc->fresh(), $author, 'sent');
            $flow->send($doc->fresh(), $author, $author, $dir, 'For your approval.');
        });
        $this->at(4, fn () => $flow->returnTo($doc->fresh(), $dir, $dir, $author, 'Attach the contractor\'s quotation and say which rooms are affected.'));
        $this->at(3, function () use ($doc, $versions, $author) {
            $versions->revise($doc->fresh(), $author, $author, [
                'subject' => 'Request for funds to repair the Funtua office roof',
                'body' => '<div>The roof of the Funtua area office leaks in three rooms: the records room, the cashier\'s office and the front desk. We request ₦920,000 to repair it before the rains, as quoted by the contractor (quotation attached).</div><div>Files in the records room have been moved to the store meanwhile.</div>',
                'note' => 'Named the rooms; amount changed to the contractor\'s quotation; quotation attached.',
            ], [$this->pdf('Contractor\'s quotation (sample)')]);
        });
        $this->at(3, fn () => $flow->forward($doc->fresh(), $author, $author, $dir, 'Revised as you asked. Quotation attached.'));
    }

    private function pdf(string $title): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'demo');
        file_put_contents($path, Pdf::loadHTML('<div style="font-family: DejaVu Sans; padding: 30mm 20mm;"><h2 style="color:#888">SAMPLE</h2><p>'.e($title).'</p></div>')->output());

        return new UploadedFile($path, Str::slug($title).'.pdf', 'application/pdf', null, true);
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
