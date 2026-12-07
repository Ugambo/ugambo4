<?php

namespace App\Services\TaxAudit;

use App\Enums\AuditStatus;
use App\Enums\EnforcementAction;
use App\Enums\EnforcementFinding;
use App\Enums\EnforcementStatus;
use App\Models\AuditCase;
use App\Models\AuditFinding;
use App\Models\EmployerReturn;
use App\Models\EnforcementCase;
use App\Models\EnforcementStep;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Tax audit reports, each built as ['title', 'intro', 'tables' => [...]] for the screen and
 * the CSV and PDF exports. Filters: year; from and to (dates, for enforcement); office
 * (revenue_centre_id or null).
 */
class TaxAuditReportService
{
    public const REPORTS = [
        'cases' => ['Audit cases', 'How many audits are at each stage, and every case opened in the year with what was assessed and collected.'],
        'assessed' => ['Assessed and collected', 'Additional tax assessed by audits whose findings were issued in the year, and what has been collected, by tax head, by office and by case.'],
        'ageing' => ['Ageing of open audits', 'Open audits by how long since they were opened, and issued assessments still unpaid by how long since the findings.'],
        'defaulters' => ['Defaulters', 'Employers whose annual return is outstanding, taxpayers who owe assessed tax, and businesses with demand notices unpaid.'],
        'enforcement' => ['Compliance visits and enforcement', 'Visits in the period by what was found, the actions taken, and how the cases stand, by office.'],
        'workload' => ['Auditors\' workload', 'For each team lead: open cases by stage, cases closed in the year, and what was assessed and collected.'],
    ];

    public function build(string $report, array $f): array
    {
        [$title, $intro] = self::REPORTS[$report];

        return ['title' => $title, 'intro' => $intro] + match ($report) {
            'cases' => $this->cases($f),
            'assessed' => $this->assessed($f),
            'ageing' => $this->ageing($f),
            'defaulters' => $this->defaulters($f),
            'enforcement' => $this->enforcement($f),
            'workload' => $this->workload($f),
        };
    }

    private function caseQuery(array $f)
    {
        return AuditCase::query()->withTotals()->with('office', 'lead')->when($f['office'] ?? null, fn ($q, $id) => $q->where('revenue_centre_id', $id));
    }

    private function cases(array $f): array
    {
        $all = $this->caseQuery($f)->get();
        $byStatus = collect(AuditStatus::cases())->map(fn (AuditStatus $s) => [$s->label(), $all->where('status', $s)->count(),
            self::money($all->where('status', $s)->sum('assessed_total')), self::money($all->where('status', $s)->sum('collected_total'))])->all();
        $year = $all->filter(fn ($c) => (int) $c->created_at->format('Y') === $f['year'])->sortBy('number');
        $rows = $year->map(fn (AuditCase $c) => [['text' => $c->number, 'url' => route('tax-audit.cases.show', $c)], $c->taxpayer_name, $c->tin ?? '—',
            $c->audit_type->label(), $c->office?->name ?? '—', $c->lead?->name ?? '—', $c->status->label(), self::money($c->assessed_total), self::money($c->collected_total)])->values()->all();

        return ['tables' => [
            ['title' => 'All cases by stage', 'rows' => $byStatus, 'columns' => [['Stage', 'left'], ['Cases', 'right'], ['Assessed', 'right'], ['Collected', 'right']],
                'foot' => ['Total', $all->count(), self::money($all->sum('assessed_total')), self::money($all->sum('collected_total'))]],
            ['title' => 'Cases opened in '.$f['year'], 'rows' => $rows,
                'columns' => [['Case', 'left'], ['Taxpayer', 'left'], ['TIN', 'left'], ['Type', 'left'], ['Office', 'left'], ['Lead', 'left'], ['Stage', 'left'], ['Assessed', 'right'], ['Collected', 'right']],
                'foot' => $rows ? ['Total', count($rows).' case(s)', '', '', '', '', '', self::money($year->sum('assessed_total')), self::money($year->sum('collected_total'))] : null],
        ]];
    }

    private function assessed(array $f): array
    {
        $cases = $this->caseQuery($f)->whereNotNull('findings_issued_on')->whereYear('findings_issued_on', $f['year'])->get();
        $ids = $cases->pluck('id');
        $findings = AuditFinding::whereIn('audit_case_id', $ids->all() ?: [0])->with('taxHead')->get();
        $byHead = $findings->groupBy(fn ($x) => $x->taxHead?->name ?? 'Other')->map(fn (Collection $g, $name) => [$name, $g->count(),
            self::money($g->sum(fn ($x) => $x->difference())), self::money($g->sum('penalty')), self::money($g->sum('interest')), self::money($g->sum(fn ($x) => $x->additional()))])->sortKeys()->values()->all();
        $byOffice = $cases->groupBy(fn ($c) => $c->office?->name ?? 'No office')->map(fn (Collection $g, $name) => [$name, $g->count(), self::money($g->sum('assessed_total')),
            self::money($g->sum('collected_total')), self::money($g->sum('assessed_total') - $g->sum('collected_total')), self::percent($g->sum('collected_total'), $g->sum('assessed_total'))])->sortKeys()->values()->all();
        $detail = $cases->sortBy('findings_issued_on')->map(fn (AuditCase $c) => [['text' => $c->number, 'url' => route('tax-audit.cases.show', $c)], $c->taxpayer_name,
            $c->findings_issued_on->format('j M Y'), $c->status->label(), self::money($c->assessed_total), self::money($c->collected_total),
            self::money(max(0, $c->assessed_total - $c->collected_total)), self::percent($c->collected_total, $c->assessed_total)])->values()->all();
        $tA = $cases->sum('assessed_total');
        $tC = $cases->sum('collected_total');

        return ['tables' => [
            ['title' => 'By tax head', 'rows' => $byHead, 'columns' => [['Tax head', 'left'], ['Findings', 'right'], ['Tax underpaid', 'right'], ['Penalty', 'right'], ['Interest', 'right'], ['Assessed', 'right']],
                'foot' => $byHead ? ['Total', $findings->count(), self::money($findings->sum(fn ($x) => $x->difference())), self::money($findings->sum('penalty')), self::money($findings->sum('interest')), self::money($tA)] : null],
            ['title' => 'By office', 'rows' => $byOffice, 'columns' => [['Office', 'left'], ['Cases', 'right'], ['Assessed', 'right'], ['Collected', 'right'], ['Outstanding', 'right'], ['Collected %', 'right']],
                'foot' => $byOffice ? ['Total', $cases->count(), self::money($tA), self::money($tC), self::money($tA - $tC), self::percent($tC, $tA)] : null],
            ['title' => 'By case', 'rows' => $detail, 'columns' => [['Case', 'left'], ['Taxpayer', 'left'], ['Findings issued', 'left'], ['Stage', 'left'], ['Assessed', 'right'], ['Collected', 'right'], ['Outstanding', 'right'], ['Collected %', 'right']],
                'foot' => null, 'note' => 'Collections are payments of the additional assessment seen on bank statements or receipts and recorded on the case.'],
        ]];
    }

    private function ageing(array $f): array
    {
        $open = $this->caseQuery($f)->open()->get();
        $buckets = ['0–30 days' => [0, 30], '31–90 days' => [31, 90], '91–180 days' => [91, 180], '181–365 days' => [181, 365], 'Over a year' => [366, PHP_INT_MAX]];
        $age = fn ($date) => (int) CarbonImmutable::parse($date)->startOfDay()->diffInDays(today());
        $opened = collect($buckets)->map(fn ($r, $label) => [$label, $open->filter(fn ($c) => $age($c->created_at) >= $r[0] && $age($c->created_at) <= $r[1])->count()])->values()->all();
        $owing = $open->filter(fn ($c) => $c->findings_issued_on && $c->assessed_total - $c->collected_total > 0);
        $unpaid = collect($buckets)->map(function ($r, $label) use ($owing, $age) {
            $g = $owing->filter(fn ($c) => $age($c->findings_issued_on) >= $r[0] && $age($c->findings_issued_on) <= $r[1]);

            return [$label, $g->count(), self::money($g->sum(fn ($c) => $c->assessed_total - $c->collected_total))];
        })->values()->all();
        $list = $open->sortBy('created_at')->map(fn (AuditCase $c) => [['text' => $c->number, 'url' => route('tax-audit.cases.show', $c)], $c->taxpayer_name,
            $c->status->label(), $c->lead?->name ?? '—', $c->created_at->format('j M Y'), $age($c->created_at),
            $c->findings_issued_on ? $age($c->findings_issued_on) : '—', self::money(max(0, $c->assessed_total - $c->collected_total))])->values()->all();

        return ['tables' => [
            ['title' => 'Open audits by age', 'rows' => $opened, 'columns' => [['Since opened', 'left'], ['Cases', 'right']], 'foot' => ['Total', $open->count()]],
            ['title' => 'Unpaid assessments by age of the findings', 'rows' => $unpaid, 'columns' => [['Since findings issued', 'left'], ['Cases', 'right'], ['Outstanding', 'right']],
                'foot' => ['Total', $owing->count(), self::money($owing->sum(fn ($c) => $c->assessed_total - $c->collected_total))]],
            ['title' => 'Every open audit, oldest first', 'rows' => $list, 'columns' => [['Case', 'left'], ['Taxpayer', 'left'], ['Stage', 'left'], ['Lead', 'left'], ['Opened', 'left'], ['Days open', 'right'], ['Days since findings', 'right'], ['Outstanding', 'right']], 'foot' => null],
        ]];
    }

    private function defaulters(array $f): array
    {
        $returnYear = $f['year'];
        $employers = EmployerReturn::where('year', $returnYear)->whereNull('received_on')->when($f['office'] ?? null, fn ($q, $id) => $q->where('revenue_centre_id', $id))
            ->with('office')->orderBy('employer_name')->get();
        $due = EmployerReturn::dueDate($returnYear);
        $emp = $employers->map(fn ($r) => [$r->employer_name, $r->tin ?? '—', $r->office?->name ?? '—', now()->gt($due) ? (int) $due->startOfDay()->diffInDays(today()) : 'not yet due',
            $r->reminders, $r->reminded_on?->format('j M Y') ?? '—'])->all();
        $debtors = $this->caseQuery($f)->whereIn('status', [AuditStatus::FindingsIssued->value, AuditStatus::Agreed->value, AuditStatus::Instalments->value, AuditStatus::Legal->value, AuditStatus::Objected->value])->get()
            ->filter(fn ($c) => $c->assessed_total - $c->collected_total > 0)->sortByDesc(fn ($c) => $c->assessed_total - $c->collected_total);
        $debt = $debtors->map(fn (AuditCase $c) => [['text' => $c->number, 'url' => route('tax-audit.cases.show', $c)], $c->taxpayer_name, $c->tin ?? '—', $c->status->label(),
            $c->response_due_on?->format('j M Y') ?? '—', self::money($c->assessed_total), self::money($c->collected_total), self::money($c->assessed_total - $c->collected_total)])->values()->all();
        $demands = EnforcementCase::open()->where('amount_demanded', '>', 0)->when($f['office'] ?? null, fn ($q, $id) => $q->where('revenue_centre_id', $id))->with('office')->get()
            ->filter(fn ($c) => $c->outstanding() > 0)->sortByDesc(fn ($c) => $c->outstanding());
        $dem = $demands->map(fn (EnforcementCase $c) => [['text' => $c->number, 'url' => route('tax-audit.enforcement.show', $c)], $c->business_name, $c->finding->label(),
            $c->status->label(), self::money($c->amount_demanded), self::money($c->amount_paid), self::money($c->outstanding())])->values()->all();

        return ['tables' => [
            ['title' => 'Employers whose '.$returnYear.' annual return is outstanding (due '.$due->format('j M Y').')', 'rows' => $emp,
                'columns' => [['Employer', 'left'], ['TIN', 'left'], ['Office', 'left'], ['Days overdue', 'right'], ['Reminders', 'right'], ['Last reminded', 'left']], 'foot' => $emp ? ['Total', count($emp).' employer(s)', '', '', '', ''] : null],
            ['title' => 'Taxpayers owing assessed tax', 'rows' => $debt,
                'columns' => [['Case', 'left'], ['Taxpayer', 'left'], ['TIN', 'left'], ['Stage', 'left'], ['Response due', 'left'], ['Assessed', 'right'], ['Paid', 'right'], ['Owing', 'right']],
                'foot' => $debt ? ['Total', count($debt).' taxpayer(s)', '', '', '', self::money($debtors->sum('assessed_total')), self::money($debtors->sum('collected_total')), self::money($debtors->sum(fn ($c) => $c->assessed_total - $c->collected_total))] : null],
            ['title' => 'Demand notices unpaid', 'rows' => $dem, 'columns' => [['Case', 'left'], ['Business', 'left'], ['Found', 'left'], ['Stage', 'left'], ['Demanded', 'right'], ['Paid', 'right'], ['Owing', 'right']],
                'foot' => $dem ? ['Total', count($dem).' business(es)', '', '', self::money($demands->sum('amount_demanded')), self::money($demands->sum('amount_paid')), self::money($demands->sum(fn ($c) => $c->outstanding()))] : null],
        ]];
    }

    private function enforcement(array $f): array
    {
        $cases = EnforcementCase::whereBetween('visited_on', [$f['from']->toDateString(), $f['to']->toDateString().' 23:59:59'])
            ->when($f['office'] ?? null, fn ($q, $id) => $q->where('revenue_centre_id', $id))->with('office')->get();
        $statusCols = collect(EnforcementStatus::cases());
        $byFinding = collect(EnforcementFinding::cases())->map(fn ($x) => [$x->label(), ...$statusCols->map(fn ($s) => $cases->where('finding', $x)->where('status', $s)->count())->all(),
            $cases->where('finding', $x)->count()])->all();
        $steps = EnforcementStep::whereIn('enforcement_case_id', $cases->pluck('id')->all() ?: [0])->get();
        $byAction = collect(EnforcementAction::cases())->map(fn ($a) => [$a->label(), $steps->where('action', $a)->count(), self::money($steps->where('action', $a)->sum('amount'))])->all();
        $byOffice = $cases->groupBy(fn ($c) => $c->office?->name ?? 'No office')->map(fn ($g, $name) => [$name, $g->count(), $g->where('status', EnforcementStatus::Complied)->count(),
            self::percent($g->where('status', EnforcementStatus::Complied)->count(), $g->count()), self::money($g->sum('amount_demanded')), self::money($g->sum('amount_paid'))])->sortKeys()->values()->all();

        return ['tables' => [
            ['title' => 'Visits by what was found', 'rows' => $byFinding, 'columns' => [['Found', 'left'], ...$statusCols->map(fn ($s) => [$s->label(), 'right'])->all(), ['Visits', 'right']],
                'foot' => ['Total', ...$statusCols->map(fn ($s) => $cases->where('status', $s)->count())->all(), $cases->count()]],
            ['title' => 'Actions taken on those cases', 'rows' => $byAction, 'columns' => [['Action', 'left'], ['Times', 'right'], ['Amount', 'right']], 'foot' => null,
                'note' => 'Amounts: demand notices show the sum demanded; payments show what was paid.'],
            ['title' => 'By office', 'rows' => $byOffice, 'columns' => [['Office', 'left'], ['Visits', 'right'], ['Complied', 'right'], ['Compliance', 'right'], ['Demanded', 'right'], ['Paid', 'right']],
                'foot' => $byOffice ? ['Total', $cases->count(), $cases->where('status', EnforcementStatus::Complied)->count(), self::percent($cases->where('status', EnforcementStatus::Complied)->count(), $cases->count()),
                    self::money($cases->sum('amount_demanded')), self::money($cases->sum('amount_paid'))] : null],
        ]];
    }

    private function workload(array $f): array
    {
        $cases = $this->caseQuery($f)->whereNotNull('lead_id')->get();
        $open = [AuditStatus::Planned, AuditStatus::Notified, AuditStatus::InProgress, AuditStatus::FindingsIssued, AuditStatus::Objected, AuditStatus::Agreed, AuditStatus::Instalments, AuditStatus::Legal];
        $rows = $cases->groupBy('lead_id')->map(function (Collection $g) use ($open, $f) {
            $closed = $g->filter(fn ($c) => $c->status === AuditStatus::Closed && $c->closed_on && (int) $c->closed_on->format('Y') === $f['year']);

            return [$g->first()->lead->name, ...collect([[AuditStatus::Planned, AuditStatus::Notified], [AuditStatus::InProgress], [AuditStatus::FindingsIssued, AuditStatus::Objected], [AuditStatus::Agreed, AuditStatus::Instalments, AuditStatus::Legal]])
                ->map(fn ($ss) => $g->filter(fn ($c) => in_array($c->status, $ss, true))->count())->all(),
                $g->filter(fn ($c) => in_array($c->status, $open, true))->count(), $closed->count(), self::money($g->sum('assessed_total')), self::money($g->sum('collected_total'))];
        })->sortBy(fn ($r) => $r[0])->values()->all();

        return ['tables' => [[
            'title' => 'By team lead', 'rows' => $rows,
            'columns' => [['Lead', 'left'], ['Not started', 'right'], ['In progress', 'right'], ['Awaiting response', 'right'], ['Collecting', 'right'], ['Open', 'right'], ['Closed in '.$f['year'], 'right'], ['Assessed', 'right'], ['Collected', 'right']],
            'foot' => null, 'note' => 'Assessed and collected cover all the lead\'s cases, open and closed.',
        ]]];
    }

    public static function money(float|string|null $amount): string
    {
        return number_format((float) $amount, 2);
    }

    public static function percent(float $actual, float $of): string
    {
        return $of > 0 ? number_format($actual / $of * 100, 1).'%' : '—';
    }
}
