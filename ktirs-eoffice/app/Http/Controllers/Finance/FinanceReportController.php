<?php

namespace App\Http\Controllers\Finance;

use App\Enums\BudgetCategory;
use App\Http\Controllers\Concerns\ExportsReports;
use App\Http\Controllers\Controller;
use App\Services\Finance\FinanceReportService;
use App\Support\FinanceAccess;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Finance reports, on screen or exported to Excel (CSV) or PDF, over the budget the person sees. */
class FinanceReportController extends Controller
{
    use ExportsReports;

    public function show(Request $request, FinanceReportService $reports, string $report = 'budget'): View|Response
    {
        $user = $request->user();
        abort_unless($user->canSeeFinance(), 403);
        abort_unless(isset(FinanceReportService::REPORTS[$report]), 404);
        $filters = $request->validate([
            'year' => ['nullable', 'integer', 'min:2000', 'max:2100'],
            'from' => ['nullable', 'date'], 'to' => ['nullable', 'date'],
            'department' => ['nullable', 'string', 'max:10'], 'category' => ['nullable', Rule::enum(BudgetCategory::class)],
            'export' => ['nullable', 'in:csv,pdf'],
        ]);
        $ids = FinanceAccess::directorateIds($user);
        $year = (int) ($filters['year'] ?? now()->year);
        $from = CarbonImmutable::parse($filters['from'] ?? now()->startOfYear())->startOfDay();
        $to = CarbonImmutable::parse($filters['to'] ?? now())->endOfDay();
        if ($to->lt($from)) {
            [$from, $to] = [$to->startOfDay(), $from->endOfDay()];
        }
        $department = $filters['department'] ?? null;
        if ($department !== null && ! array_key_exists($department, FinanceReportService::departmentOptions($ids))) {
            $department = null;
        }
        $f = ['year' => $year, 'from' => $from, 'to' => $to, 'department' => $department, 'category' => $filters['category'] ?? null, 'departments' => $ids];
        $result = $reports->build($report, $f);

        $options = FinanceReportService::departmentOptions($ids);
        $subtitle = (in_array($report, ['payments', 'deductions'], true) ? $from->format('j M Y').' to '.$to->format('j M Y') : ($report === 'outstanding' ? 'As at '.now()->format('j M Y') : (string) $year))
            .' · '.($department ? $options[$department] : ($ids === null ? 'All departments' : 'Your departments'))
            .(($f['category'] ?? null) ? ' · '.BudgetCategory::from($f['category'])->label() : '').' · amounts in naira';

        if ($export = $filters['export'] ?? null) {
            activity('finance')->causedBy($user)->event('export')
                ->withProperties(['report' => $report, 'format' => $export, 'filters' => array_filter(collect($filters)->except('export')->all()), 'ip' => $request->ip()])
                ->log('Exported finance report: '.$result['title']);

            return $export === 'csv' ? $this->reportCsv('finance-'.$report, $result, $subtitle) : $this->reportPdf('finance-'.$report, $result, $subtitle, $user);
        }

        return view('finance.reports', [
            'key' => $report, 'result' => $result, 'subtitle' => $subtitle, 'reports' => FinanceReportService::REPORTS,
            'filters' => ['year' => $year, 'from' => $from->toDateString(), 'to' => $to->toDateString(), 'department' => $department, 'category' => $f['category']],
            'departments' => $options, 'categories' => BudgetCategory::options(),
        ]);
    }
}
