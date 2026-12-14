<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Concerns\ExportsReports;
use App\Http\Controllers\Controller;
use App\Models\AppraisalCycle;
use App\Models\PromotionExercise;
use App\Models\User;
use App\Services\Hr\HrCareerReportService;
use App\Support\AppraisalAccess;
use App\Support\IdCardAccess;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Appraisal and promotion reports (HR, the head of Human Capital Management, the EC) and the ID card report (also those who read the roll). */
class HrCareerReportController extends Controller
{
    use ExportsReports;

    public function show(Request $request, HrCareerReportService $reports, ?string $report = null): View|Response
    {
        $user = $request->user();
        $allowed = self::allowed($user);
        abort_if($allowed === [], 403);
        $report ??= $allowed[0];
        abort_unless(isset(HrCareerReportService::REPORTS[$report]), 404);
        abort_unless(in_array($report, $allowed, true), 403);
        $filters = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date'], 'year' => ['nullable', 'integer', 'min:2020', 'max:2100'], 'export' => ['nullable', 'in:csv,pdf']]);
        $from = CarbonImmutable::parse($filters['from'] ?? today()->startOfYear())->startOfDay();
        $to = CarbonImmutable::parse($filters['to'] ?? today())->startOfDay();
        if ($to->lt($from)) {
            [$from, $to] = [$to, $from];
        }
        $year = (int) ($filters['year'] ?? ($report === 'promotions' ? (PromotionExercise::max('year') ?? today()->year) : (AppraisalCycle::max('year') ?? today()->year)));
        $result = $reports->build($report, ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'year' => $year, 'user' => $user]);
        $byYear = in_array($report, HrCareerReportService::BY_YEAR, true);
        $subtitle = $byYear ? 'Year '.$year : 'As at '.today()->format('j M Y');
        $log = HrCareerReportService::REPORTS[$report][2];

        if ($export = $filters['export'] ?? null) {
            activity($log)->causedBy($user)->event('export')
                ->withProperties(['report' => $report, 'format' => $export, 'filters' => array_filter(collect($filters)->except('export')->all()), 'ip' => $request->ip()])
                ->log('Exported '.$log.' report: '.$result['title']);

            return $export === 'csv' ? $this->reportCsv('hr-'.$report, $result, $subtitle) : $this->reportPdf('hr-'.$report, $result, $subtitle, $user);
        }

        return view('hr.career-reports', [
            'key' => $report, 'result' => $result, 'subtitle' => $subtitle, 'byYear' => $byYear,
            'reports' => collect(HrCareerReportService::REPORTS)->only($allowed)->all(),
            'filters' => ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'year' => $year],
        ]);
    }

    /** @return string[] */
    public static function allowed(User $user): array
    {
        return array_keys(array_filter(HrCareerReportService::REPORTS, fn ($r) => $r[2] === 'id_cards'
            ? IdCardAccess::seesRegister($user) : AppraisalAccess::seesAll($user)));
    }
}
