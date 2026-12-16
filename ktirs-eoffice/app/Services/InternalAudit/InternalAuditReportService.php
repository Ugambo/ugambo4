<?php

namespace App\Services\InternalAudit;

use App\Enums\EngagementStatus;
use App\Enums\FindingRisk;
use App\Enums\FindingStatus;
use App\Enums\RiskLevel;
use App\Enums\RiskStatus;
use App\Models\AuditEngagement;
use App\Models\AuditQuery;
use App\Models\AuditRisk;
use App\Models\InternalAuditFinding;
use App\Models\VoucherAuditCheck;
use App\Support\InternalAuditAccess;

/**
 * Internal audit reports, built as ['title', 'intro', 'tables' => [...]] for the screen and the CSV
 * and PDF exports. Filters: from, to (dates), year (the programme's) and user (the reader; heads of
 * department see their own units only).
 */
class InternalAuditReportService
{
    public const REPORTS = [
        'coverage' => ['Programme coverage', "The year's audits unit by unit: planned, in fieldwork, reported and closed, and audits running late."],
        'queries' => ['Audit queries', 'Queries issued in the period by unit: how many were answered, how many on time, how many are still waiting, and how they ended.'],
        'findings' => ['Findings and follow-up', 'Findings by unit and risk: open, overdue, implemented and closed, and the amounts involved.'],
        'risks' => ['Risk register', 'Open risks today by department and level, with the reviews that are due and the most serious risks.'],
        'vouchers' => ['Voucher checks', 'Payment vouchers checked by Internal Audit in the period: passed, queried, and how long they waited.'],
    ];

    /** Reports a head of department may run, on their own units. */
    public const FOR_HEADS = ['queries', 'findings', 'risks'];

    public function build(string $report, array $f): array
    {
        [$title, $intro] = self::REPORTS[$report];

        return ['title' => $title, 'intro' => $intro] + match ($report) {
            'coverage' => $this->coverage($f),
            'queries' => $this->queries($f),
            'findings' => $this->findings($f),
            'risks' => $this->risks($f),
            'vouchers' => $this->vouchers($f),
        };
    }

    private static function pct(int $part, int $whole): string
    {
        return $whole > 0 ? number_format($part / $whole * 100, 1).'%' : '—';
    }

    private function coverage(array $f): array
    {
        $year = (int) $f['year'];
        $engagements = InternalAuditAccess::scopeEngagements(AuditEngagement::query(), $f['user'])->with('directorate', 'lead')
            ->where(fn ($q) => $q->whereHas('programme', fn ($p) => $p->where('year', $year))
                ->orWhere(fn ($q) => $q->whereNull('audit_programme_id')->whereYear('created_at', $year)))->get();
        $rows = $engagements->groupBy(fn ($e) => $e->directorate?->name ?? '—')->sortKeys()->map(fn ($g, $unit) => [
            $unit, $g->count(),
            $g->where('status', EngagementStatus::Planned)->count(), $g->where('status', EngagementStatus::Fieldwork)->count(),
            $g->where('status', EngagementStatus::Reported)->count(), $g->where('status', EngagementStatus::Closed)->count(),
            $g->where('status', EngagementStatus::Cancelled)->count(), $g->filter->isLate()->count(),
        ])->values()->all();
        $live = $engagements->where('status', '!=', EngagementStatus::Cancelled);
        $done = $live->whereIn('status', [EngagementStatus::Reported, EngagementStatus::Closed])->count();
        $late = $engagements->filter->isLate()->sortBy('ends_on')->map(fn ($e) => [
            ['text' => $e->number, 'url' => route('internal-audit.engagements.show', $e)], $e->title, $e->directorate?->name, $e->periodLabel(), $e->status->label(), $e->lead?->name ?? '—',
        ])->values()->all();

        return ['tables' => [
            [
                'title' => 'Audits in '.$year.' by unit', 'rows' => $rows,
                'columns' => [['Unit', 'left'], ['Audits', 'right'], ['Planned', 'right'], ['Fieldwork', 'right'], ['Reported', 'right'], ['Closed', 'right'], ['Cancelled', 'right'], ['Late', 'right']],
                'foot' => ['Total', $engagements->count(), ...array_map(fn ($s) => $engagements->where('status', $s)->count(), [EngagementStatus::Planned, EngagementStatus::Fieldwork, EngagementStatus::Reported, EngagementStatus::Closed, EngagementStatus::Cancelled]), $engagements->filter->isLate()->count()],
                'note' => 'Coverage: '.$done.' of '.$live->count().' audits reported or closed ('.self::pct($done, $live->count()).').',
            ],
            ['title' => 'Running late (not started by the planned start, or past the planned end of fieldwork)', 'rows' => $late, 'columns' => [['Audit', 'left'], ['Title', 'left'], ['Unit', 'left'], ['Planned', 'left'], ['Status', 'left'], ['Lead', 'left']]],
        ]];
    }

    private function queries(array $f): array
    {
        $queries = InternalAuditAccess::scopeQueries(AuditQuery::query(), $f['user'])->with('directorate')
            ->whereBetween('created_at', [$f['from'].' 00:00:00', $f['to'].' 23:59:59'])->get();
        $row = fn ($g) => [
            $g->count(), $g->whereNotNull('replied_at')->count(), $g->filter(fn ($q) => $q->repliedOnTime() === true)->count(),
            self::pct($g->filter(fn ($q) => $q->repliedOnTime() === true)->count(), $g->whereNotNull('replied_at')->count()),
            $g->filter->isOverdue()->count(), $g->where('outcome', 'satisfactory')->count(), $g->where('outcome', 'unsatisfactory')->count(),
            $g->filter(fn ($q) => $q->status->isOpen())->count(),
        ];
        $rows = $queries->groupBy(fn ($q) => $q->directorate?->name ?? '—')->sortKeys()->map(fn ($g, $unit) => [$unit, ...$row($g)])->values()->all();
        $overdue = $queries->filter->isOverdue()->sortBy('due_on')->map(fn ($q) => [
            ['text' => $q->number, 'url' => route('internal-audit.queries.show', $q)], $q->subject, $q->directorate?->name, $q->due_on->format('j M Y'), today()->diffInDays($q->due_on, true).' days',
        ])->values()->all();

        return ['tables' => [
            [
                'title' => 'Queries by unit', 'rows' => $rows, 'foot' => ['Total', ...$row($queries)],
                'columns' => [['Unit', 'left'], ['Issued', 'right'], ['Answered', 'right'], ['On time', 'right'], ['% on time', 'right'], ['Overdue', 'right'], ['Satisfactory', 'right'], ['Unsatisfactory', 'right'], ['Still open', 'right']],
            ],
            ['title' => 'Waiting for a reply past the date', 'rows' => $overdue, 'columns' => [['Query', 'left'], ['Subject', 'left'], ['Unit', 'left'], ['Reply due', 'left'], ['Overdue by', 'right']]],
        ]];
    }

    private function findings(array $f): array
    {
        $findings = InternalAuditAccess::scopeFindings(InternalAuditFinding::query(), $f['user'])->with('directorate', 'owner')
            ->whereBetween('created_at', [$f['from'].' 00:00:00', $f['to'].' 23:59:59'])->get();
        $row = fn ($g) => [
            $g->count(), $g->where('risk', FindingRisk::High)->count(), $g->filter(fn ($x) => $x->status->isOpen())->count(), $g->filter->isOverdue()->count(),
            $g->where('status', FindingStatus::Closed)->count(), $g->where('status', FindingStatus::RiskAccepted)->count(),
            self::pct($g->where('status', FindingStatus::Closed)->count(), $g->count()), number_format((float) $g->sum('amount_involved'), 2),
        ];
        $rows = $findings->groupBy(fn ($x) => $x->directorate?->name ?? '—')->sortKeys()->map(fn ($g, $unit) => [$unit, ...$row($g)])->values()->all();
        $open = $findings->filter(fn ($x) => $x->status->isOpen())->sortBy(fn ($x) => [$x->risk->sortOrder(), ($x->target_on ?? $x->response_due_on)?->timestamp])->map(fn ($x) => [
            ['text' => $x->number, 'url' => route('internal-audit.findings.show', $x)], $x->title, $x->directorate?->name, $x->risk->label(), $x->status->label(),
            $x->owner?->name ?? '—', ($x->target_on ?? $x->response_due_on)?->format('j M Y'), $x->isOverdue() ? 'Overdue' : '',
        ])->values()->all();

        return ['tables' => [
            [
                'title' => 'Findings by unit', 'rows' => $rows, 'foot' => ['Total', ...$row($findings)],
                'columns' => [['Unit', 'left'], ['Findings', 'right'], ['High risk', 'right'], ['Open', 'right'], ['Overdue', 'right'], ['Closed', 'right'], ['Risk accepted', 'right'], ['% closed', 'right'], ['Amount involved (₦)', 'right']],
            ],
            ['title' => 'Still open', 'rows' => $open, 'columns' => [['Finding', 'left'], ['Title', 'left'], ['Unit', 'left'], ['Risk', 'left'], ['Status', 'left'], ['Owner', 'left'], ['Due', 'left'], ['', 'left']]],
        ]];
    }

    /** A snapshot of the register as it stands today (the dates do not apply). */
    private function risks(array $f): array
    {
        $risks = InternalAuditAccess::scopeRisks(AuditRisk::query(), $f['user'])->open()->with('directorate', 'owner')->get();
        $levels = RiskLevel::cases();
        $row = fn ($g) => [
            $g->count(), ...array_map(fn ($lv) => $g->filter(fn ($r) => $r->level() === $lv)->count(), $levels),
            $g->where('status', RiskStatus::Treating)->count(), $g->filter->isReviewDue()->count(),
            $g->count() ? number_format($g->avg('score'), 1) : '—',
        ];
        $rows = $risks->groupBy(fn ($r) => $r->directorate?->name ?? '—')->sortKeys()->map(fn ($g, $unit) => [$unit, ...$row($g)])->values()->all();
        $link = fn ($r) => ['text' => $r->number, 'url' => route('internal-audit.risks.show', $r)];
        $top = $risks->sortByDesc('score')->take(20)->map(fn ($r) => [
            $link($r), $r->title, $r->directorate?->name, $r->category->label(), $r->level()->label().' ('.$r->score.')',
            $r->residualScore() ? $r->residualLevel()->label().' ('.$r->residualScore().')' : '—', $r->owner?->name ?? '—', $r->status->label(),
        ])->values()->all();
        $due = $risks->filter->isReviewDue()->sortBy('review_on')->map(fn ($r) => [
            $link($r), $r->title, $r->directorate?->name, $r->level()->label(), $r->review_on->format('j M Y'), $r->last_reviewed_at?->format('j M Y') ?? '—',
        ])->values()->all();

        return ['tables' => [
            [
                'title' => 'Open risks by department', 'rows' => $rows, 'foot' => ['Total', ...$row($risks)],
                'columns' => [['Department or unit', 'left'], ['Open risks', 'right'], ...array_map(fn ($lv) => [$lv->label(), 'right'], $levels), ['Being treated', 'right'], ['Review due', 'right'], ['Average score', 'right']],
            ],
            ['title' => 'Most serious open risks', 'rows' => $top, 'columns' => [['Risk', 'left'], ['Title', 'left'], ['Department', 'left'], ['Kind', 'left'], ['Level (score)', 'left'], ['Residual', 'left'], ['Owner', 'left'], ['Status', 'left']]],
            ['title' => 'Reviews due', 'rows' => $due, 'columns' => [['Risk', 'left'], ['Title', 'left'], ['Department', 'left'], ['Level', 'left'], ['Review due', 'left'], ['Last reviewed', 'left']]],
        ]];
    }

    private function vouchers(array $f): array
    {
        $checks = VoucherAuditCheck::with('voucher.directorate', 'checker')->whereBetween('created_at', [$f['from'].' 00:00:00', $f['to'].' 23:59:59'])->latest('id')->get();
        $checked = $checks->whereNotNull('checked_at');
        $hours = $checked->avg(fn ($c) => $c->created_at->diffInMinutes($c->checked_at) / 60);
        $rows = $checks->map(fn ($c) => [
            $c->created_at->format('j M Y'), ['text' => $c->voucher->reference, 'url' => route('documents.show', $c->voucher)], $c->voucher->subject, $c->voucher->directorate?->name ?? '—',
            $c->label(), $c->checker?->name ?? '—', $c->checked_at?->format('j M Y H:i') ?? '—',
        ])->all();

        return ['tables' => [[
            'title' => 'Vouchers', 'rows' => $rows,
            'columns' => [['Approved', 'left'], ['Voucher', 'left'], ['Subject', 'left'], ['Unit', 'left'], ['Check', 'left'], ['Checked by', 'left'], ['Checked', 'left']],
            'note' => $checks->count().' vouchers: '.$checks->where('status', 'passed')->count().' passed, '.$checks->where('status', 'queried')->count().' queried, '.$checks->where('status', 'pending')->count()
                .' waiting.'.($hours !== null ? ' Average wait before the check: '.number_format($hours, 1).' hours.' : ''),
        ]]];
    }
}
