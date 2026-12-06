<?php

namespace App\Services\Reports;

use App\Enums\DeliveryMethod;
use App\Enums\DispatchStatus;
use App\Enums\DocumentStatus;
use App\Enums\DocumentType;
use App\Enums\MovementAction;
use App\Models\Circular;
use App\Models\Directorate;
use App\Models\Dispatch;
use App\Models\Document;
use App\Models\DocumentMovement;
use App\Models\Setting;
use App\Models\User;
use App\Support\ReportScope;
use App\Support\Roles;
use App\Support\WorkingDays;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Management reports. Each returns the same shape so the page, the CSV and the
 * PDF are built from one result:
 *   ['title' => …, 'intro' => …, 'tables' => [['title', 'columns' => [[label, align]], 'rows' => [[cell…]], 'foot' => [cell…]|null, 'note' => …]]]
 * A cell is a scalar, or ['text' => …, 'url' => …] for a link on the page.
 */
class ReportService
{
    public const REPORTS = [
        'status' => ['Documents by directorate and status', 'How many documents each directorate sent in the period, and where they stand now.'],
        'turnaround' => ['Turnaround time', 'How long documents take from sending to completion, per directorate, and how long each officer takes to act on what reaches them.'],
        'overdue' => ['Overdue items', 'Everything open that has been with the same person longer than the service standard.'],
        'volumes' => ['Correspondence volumes', 'Documents, letters and circulars per month, how letters arrived, who wrote most, and dispatch outcomes.'],
    ];

    private const MAX_ROWS = 1000;

    public function build(string $report, ReportScope $scope, array $f, User $viewer): array
    {
        $sla = (int) Setting::get('sla_working_days', 3);

        return match ($report) {
            'status' => $this->status($scope, $f, $sla),
            'turnaround' => $this->turnaround($scope, $f, $sla),
            'overdue' => $this->overdue($scope, $f, $sla, $viewer),
            'volumes' => $this->volumes($scope, $f),
        } + ['title' => self::REPORTS[$report][0], 'intro' => self::REPORTS[$report][1]];
    }

    // ------------------------------------------------------------------ reports

    private function status(ReportScope $scope, array $f, int $sla): array
    {
        $base = $this->documents($scope, $f)->whereBetween(DB::raw('COALESCE(sent_at, created_at)'), [$f['from'], $f['to']]);
        $statuses = [DocumentStatus::InProgress, DocumentStatus::Approved, DocumentStatus::Closed, DocumentStatus::Rejected];
        $columns = array_merge([['Directorate', 'left']], array_map(fn ($s) => [$s->label(), 'right'], $statuses), [['Total', 'right'], ['Overdue now', 'right']]);

        $grid = function (string $key, callable $label) use ($base, $statuses, $sla, $columns) {
            $counts = (clone $base)->selectRaw("{$key} as k, status, count(*) as n")->groupBy($key, 'status')->get();
            $overdue = (clone $base)->overdue($sla)->selectRaw("{$key} as k, count(*) as n")->groupBy($key)->pluck('n', 'k');
            $rows = [];
            $foot = array_fill(0, count($statuses) + 2, 0);
            foreach ($counts->groupBy('k') as $k => $group) {
                $row = [];
                foreach ($statuses as $i => $s) {
                    $n = (int) $group->firstWhere('status', $s)?->n;
                    $row[] = $n;
                    $foot[$i] += $n;
                }
                $total = array_sum($row);
                $od = (int) ($overdue[$k] ?? 0);
                $foot[count($statuses)] += $total;
                $foot[count($statuses) + 1] += $od;
                $rows[] = array_merge([$label($k === '' ? null : $k)], $row, [$total, $od]);
            }
            usort($rows, fn ($a, $b) => strcmp((string) $a[0], (string) $b[0]));

            return ['columns' => $columns, 'rows' => $rows, 'foot' => $rows ? array_merge(['Total'], $foot) : null];
        };

        $names = $this->directorateNames();
        $byDir = $grid('directorate_id', fn ($id) => $id === null ? 'Office of the EC' : ($names[$id] ?? '#'.$id));
        $byType = $grid('type', fn ($t) => DocumentType::tryFrom((string) ($t instanceof DocumentType ? $t->value : $t))?->label() ?? (string) $t);
        $byType['columns'][0] = ['Kind of document', 'left'];

        return ['tables' => [
            ['title' => 'By directorate'] + $byDir,
            ['title' => 'By kind of document'] + $byType,
        ]];
    }

    private function turnaround(ReportScope $scope, array $f, int $sla): array
    {
        $names = $this->directorateNames();

        // A. From sending to completion, per directorate
        $completed = $this->documents($scope, $f)->whereNotNull('sent_at')->whereNotNull('closed_at')
            ->whereBetween('closed_at', [$f['from'], $f['to']])->limit(20000)->get(['id', 'directorate_id', 'sent_at', 'closed_at']);
        $open = $this->documents($scope, $f)->open()->whereNotNull('sent_at')->get(['id', 'directorate_id', 'sent_at']);

        $rowsA = [];
        $keys = $completed->pluck('directorate_id')->merge($open->pluck('directorate_id'))->unique();
        foreach ($keys as $dir) {
            $durations = $completed->where('directorate_id', $dir)->map(fn ($d) => WorkingDays::elapsed($d->sent_at, $d->closed_at))->sort()->values();
            $ages = $open->where('directorate_id', $dir)->map(fn ($d) => WorkingDays::elapsed($d->sent_at, now()));
            $rowsA[] = [
                $dir === null ? 'Office of the EC' : ($names[$dir] ?? '#'.$dir),
                $durations->count(),
                $this->avg($durations), $this->median($durations), $durations->isEmpty() ? '—' : $this->days($durations->last()),
                $ages->count(), $this->avg($ages),
            ];
        }
        usort($rowsA, fn ($a, $b) => strcmp($a[0], $b[0]));
        $all = $completed->map(fn ($d) => WorkingDays::elapsed($d->sent_at, $d->closed_at))->sort()->values();
        $allAges = $open->map(fn ($d) => WorkingDays::elapsed($d->sent_at, now()));

        // B. How long each officer takes to act on what reaches them
        $officers = $this->officerIds($scope);
        $transfers = DocumentMovement::query()
            ->whereIn('action', array_map(fn ($a) => $a->value, array_filter(MovementAction::cases(), fn ($a) => $a->transfersHolder())))
            ->whereNotNull('to_user_id')->whereIn('to_user_id', $officers)
            ->whereBetween('created_at', [$f['from'], $f['to']])
            ->when($f['type'] ?? null, fn ($q, $t) => $q->whereHas('document', fn ($d) => $d->where('type', $t)))
            ->orderBy('id')->limit(20000)->get(['id', 'document_id', 'to_user_id', 'created_at']);
        $later = $transfers->isEmpty() ? collect() : DocumentMovement::whereIn('document_id', $transfers->pluck('document_id')->unique())
            ->where('id', '>', $transfers->min('id'))->orderBy('id')->get(['id', 'document_id', 'from_user_id', 'acted_by_id', 'created_at'])->groupBy('document_id');

        $perOfficer = [];
        foreach ($transfers as $t) {
            $next = ($later[$t->document_id] ?? collect())->first(fn ($m) => $m->id > $t->id && ($m->from_user_id === $t->to_user_id || $m->acted_by_id === $t->to_user_id));
            $perOfficer[$t->to_user_id]['received'] = ($perOfficer[$t->to_user_id]['received'] ?? 0) + 1;
            if ($next) {
                $perOfficer[$t->to_user_id]['times'][] = WorkingDays::elapsed($t->created_at, $next->created_at);
            }
        }
        $holding = Document::open()->whereIn('current_holder_id', array_keys($perOfficer))->selectRaw('current_holder_id as k, count(*) as n')->groupBy('current_holder_id')->pluck('n', 'k');
        $overdue = Document::overdue($sla)->whereIn('current_holder_id', array_keys($perOfficer))->selectRaw('current_holder_id as k, count(*) as n')->groupBy('current_holder_id')->pluck('n', 'k');
        $people = User::with('directorate')->whereIn('id', array_keys($perOfficer))->get()->keyBy('id');

        $rowsB = [];
        foreach ($perOfficer as $id => $stats) {
            $times = collect($stats['times'] ?? [])->sort()->values();
            $u = $people[$id] ?? null;
            $rowsB[] = [
                $u?->name ?? '#'.$id, $u?->directorate?->abbreviation ?? ($u?->isExecutive() ? 'Executive' : 'EC office'),
                $stats['received'], $times->count(), $this->avg($times), $times->isEmpty() ? '—' : $this->days($times->last()),
                (int) ($holding[$id] ?? 0), (int) ($overdue[$id] ?? 0), $times->isEmpty() ? -1 : $times->avg(),
            ];
        }
        usort($rowsB, fn ($a, $b) => $b[8] <=> $a[8] ?: strcmp($a[0], $b[0]));
        $rowsB = array_map(fn ($r) => array_slice($r, 0, 8), array_slice($rowsB, 0, self::MAX_ROWS));

        return ['tables' => [
            [
                'title' => 'From sending to completion, by directorate',
                'columns' => [['Directorate', 'left'], ['Completed', 'right'], ['Average', 'right'], ['Median', 'right'], ['Longest', 'right'], ['Still open', 'right'], ['Average age of open', 'right']],
                'rows' => $rowsA,
                'foot' => $rowsA ? ['All', $all->count(), $this->avg($all), $this->median($all), $all->isEmpty() ? '—' : $this->days($all->last()), $allAges->count(), $this->avg($allAges)] : null,
                'note' => 'Working days (weekends and public holidays not counted). Completed = closed, rejected or dispatched in the period.',
            ],
            [
                'title' => 'Time each officer takes to act',
                'columns' => [['Officer', 'left'], ['Unit', 'left'], ['Received', 'right'], ['Acted on', 'right'], ['Average time to act', 'right'], ['Longest', 'right'], ['With them now', 'right'], ['Overdue now', 'right']],
                'rows' => $rowsB,
                'foot' => null,
                'note' => 'From the moment a document reached the officer to their next action on it (forward, approve, return, note, close…). Slowest first.',
            ],
        ]];
    }

    private function overdue(ReportScope $scope, array $f, int $sla, User $viewer): array
    {
        $seeConfidential = $viewer->isEc() || $viewer->can(Roles::AUDIT_CONFIDENTIAL);
        $docs = $this->documents($scope, $f)->overdue($sla)->with('holder.directorate', 'directorate')
            ->orderBy('held_since')->limit(self::MAX_ROWS)->get();
        $names = $this->directorateNames();

        $rows = $docs->map(fn (Document $d) => [
            ['text' => $d->reference, 'url' => route('documents.show', $d)],
            $d->is_confidential && ! $seeConfidential ? 'Confidential' : $d->subject,
            $d->type->label(),
            $d->directorate_id ? ($names[$d->directorate_id] ?? '') : 'Office of the EC',
            $d->holder?->name,
            $d->held_since?->format('Y-m-d'),
            $d->daysPending(),
        ])->all();

        $byHolder = $docs->groupBy('current_holder_id')->map(fn (Collection $g) => [
            $g->first()->holder?->name, $g->first()->holder?->directorate?->abbreviation ?? 'Executive / EC office', $g->count(), $g->max(fn ($d) => $d->daysPending()),
        ])->sortByDesc(2)->values()->all();

        return ['tables' => [
            [
                'title' => 'Overdue now, by person holding them',
                'columns' => [['With', 'left'], ['Unit', 'left'], ['Overdue items', 'right'], ['Oldest (working days)', 'right']],
                'rows' => $byHolder, 'foot' => $byHolder ? ['Total', '', $docs->count(), ''] : null,
            ],
            [
                'title' => 'The items, oldest first',
                'columns' => [['Reference', 'left'], ['Subject', 'left'], ['Kind', 'left'], ['Directorate', 'left'], ['With', 'left'], ['Since', 'left'], ['Working days', 'right']],
                'rows' => $rows, 'foot' => null,
                'note' => "Service standard: {$sla} working days with one person. The period does not apply: this is the position today.",
            ],
        ]];
    }

    private function volumes(ReportScope $scope, array $f): array
    {
        $types = DocumentType::cases();
        $docs = $this->documents($scope, $f)
            ->where(fn ($q) => $q->whereBetween('received_at', [$f['from'], $f['to']])
                ->orWhere(fn ($s) => $s->whereNull('received_at')->whereBetween('sent_at', [$f['from'], $f['to']])))
            ->get(['type', 'sent_at', 'received_at', 'received_via', 'external_party']);

        $months = [];
        for ($m = $f['from']->copy()->startOfMonth(); $m->lte($f['to']); $m->addMonth()) {
            $months[$m->format('Y-m')] = array_fill_keys(array_map(fn ($t) => $t->value, $types), 0);
        }
        foreach ($docs as $d) {
            $key = ($d->received_at ?? $d->sent_at)?->format('Y-m');
            if ($key && isset($months[$key])) {
                $months[$key][$d->type->value]++;
            }
        }
        $used = array_values(array_filter($types, fn ($t) => $docs->contains(fn ($d) => $d->type === $t)));
        $used = $used ?: [DocumentType::Memo, DocumentType::Incoming, DocumentType::Outgoing];
        $rows = [];
        foreach ($months as $key => $counts) {
            $row = [Carbon::createFromFormat('Y-m', $key)->format('M Y')];
            foreach ($used as $t) {
                $row[] = $counts[$t->value];
            }
            $row[] = array_sum($counts);
            $rows[] = $row;
        }
        $foot = ['Total'];
        foreach ($used as $t) {
            $foot[] = $docs->where('type', $t)->count();
        }
        $foot[] = $docs->count();

        // Circulars published in the period (not a document type, so in their own column)
        if (! ($f['type'] ?? null)) {
            $circulars = $scope->apply(Circular::query()->whereNotNull('published_at'))
                ->whereBetween('published_at', [$f['from'], $f['to']])->pluck('published_at');
            foreach ($rows as $i => $row) {
                $key = array_keys($months)[$i];
                $n = $circulars->filter(fn ($d) => $d->format('Y-m') === $key)->count();
                array_splice($rows[$i], count($row) - 1, 0, [$n]);
                $rows[$i][count($rows[$i]) - 1] += $n;
            }
            array_splice($foot, count($foot) - 1, 0, [$circulars->count()]);
            $foot[count($foot) - 1] += $circulars->count();
            $circularColumn = [['Circulars', 'right']];
        }

        $incoming = $docs->where('type', DocumentType::Incoming);
        $via = $incoming->groupBy(fn ($d) => $d->received_via?->value ?? '')->map->count()->sortDesc();
        $senders = $incoming->groupBy(fn ($d) => trim((string) $d->external_party))->map->count()->sortDesc()->take(10);

        $dispatch = $scope->apply(Dispatch::query())->whereBetween('created_at', [$f['from'], $f['to']])
            ->selectRaw('status, method, count(*) as n')->groupBy('status', 'method')->get();

        return ['tables' => [
            [
                'title' => 'Per month',
                'columns' => array_merge([['Month', 'left']], array_map(fn ($t) => [$t->label(), 'right'], $used), $circularColumn ?? [], [['Total', 'right']]),
                'rows' => $rows, 'foot' => $foot,
                'note' => 'Incoming letters by date received; circulars by date published; everything else by date sent.',
            ],
            [
                'title' => 'Incoming letters by how they arrived',
                'columns' => [['How received', 'left'], ['Letters', 'right']],
                'rows' => $via->map(fn ($n, $v) => [DeliveryMethod::tryFrom((string) $v)?->label() ?? 'Not recorded', $n])->values()->all(),
                'foot' => $incoming->isNotEmpty() ? ['Total', $incoming->count()] : null,
            ],
            [
                'title' => 'Who wrote to us most',
                'columns' => [['Sender', 'left'], ['Letters', 'right']],
                'rows' => $senders->map(fn ($n, $s) => [$s ?: 'Not recorded', $n])->values()->all(), 'foot' => null,
            ],
            [
                'title' => 'Outgoing letters entered for dispatch',
                'columns' => [['Status', 'left'], ['Method', 'left'], ['Letters', 'right']],
                'rows' => $dispatch->map(fn ($r) => [
                    $r->status instanceof DispatchStatus ? $r->status->label() : (DispatchStatus::tryFrom((string) $r->status)?->label() ?? $r->status),
                    $r->method instanceof DeliveryMethod ? $r->method->label() : (DeliveryMethod::tryFrom((string) $r->method)?->label() ?? '—'),
                    (int) $r->n,
                ])->all(),
                'foot' => $dispatch->isNotEmpty() ? ['Total', '', (int) $dispatch->sum('n')] : null,
            ],
        ]];
    }

    // ------------------------------------------------------------------ helpers

    private function documents(ReportScope $scope, array $f): Builder
    {
        return $scope->apply(Document::query()->where('status', '!=', DocumentStatus::Draft->value))
            ->when($f['type'] ?? null, fn ($q, $t) => $q->where('type', $t));
    }

    /** People whose work falls in the scope (EDs and the EC count as the EC office). @return int[] */
    private function officerIds(ReportScope $scope): array
    {
        if ($scope->all) {
            return User::pluck('id')->all();
        }

        return User::query()->where(fn ($q) => $q->whereIn('directorate_id', $scope->directorates ?: [0])
            ->when($scope->ecOffice, fn ($w) => $w->orWhereNull('directorate_id')))->pluck('id')->all();
    }

    /** @return array<int, string> */
    private function directorateNames(): array
    {
        return Directorate::pluck('abbreviation', 'id')->all();
    }

    private function avg(Collection $values): string
    {
        return $values->isEmpty() ? '—' : $this->days($values->avg());
    }

    private function median(Collection $sorted): string
    {
        $n = $sorted->count();
        if ($n === 0) {
            return '—';
        }
        $mid = intdiv($n, 2);

        return $this->days($n % 2 ? $sorted[$mid] : ($sorted[$mid - 1] + $sorted[$mid]) / 2);
    }

    private function days(float $d): string
    {
        return number_format($d, 1).' d';
    }

    public static function period(?string $from, ?string $to): array
    {
        $toDate = $to ? Carbon::parse($to)->endOfDay() : now()->endOfDay();
        $fromDate = $from ? Carbon::parse($from)->startOfDay() : $toDate->copy()->subDays(89)->startOfDay();

        return [$fromDate, $toDate];
    }

    public static function periodLabel(CarbonInterface $from, CarbonInterface $to): string
    {
        return $from->format('j M Y').' to '.$to->format('j M Y');
    }
}
