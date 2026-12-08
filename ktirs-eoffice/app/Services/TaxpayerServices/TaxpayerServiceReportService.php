<?php

namespace App\Services\TaxpayerServices;

use App\Enums\OutreachKind;
use App\Enums\RegistrationStatus;
use App\Enums\ServiceCategory;
use App\Enums\ServiceChannel;
use App\Enums\TaxpayerType;
use App\Models\OutreachEvent;
use App\Models\RevenueCentre;
use App\Models\ServiceCase;
use App\Models\Setting;
use App\Models\TinRegistration;
use App\Support\WorkingDays;
use Illuminate\Support\Collection;

/**
 * Taxpayer Service reports, built as ['title', 'intro', 'tables' => [...]] for the screen and the CSV
 * and PDF exports. Filters: from, to (dates), ids (offices in view, null = all, headquarters included)
 * and office ('hq', an office id, or null for every office in view).
 */
class TaxpayerServiceReportService
{
    public const REPORTS = [
        'cases' => ['Service desk performance', 'Cases received in the period by what they were about, how they came in and where: how many were resolved, how many on time, how long it took and how taxpayers rated the service.'],
        'complaints' => ['Complaints', 'Every complaint received in the period, where it stands and whether it was resolved in time.'],
        'registrations' => ['Taxpayer registration (TMS)', 'Registrations received in the period by kind of taxpayer and office, how long the registration on TMS took, and the taxpayers registered with their TINs.'],
        'outreach' => ['Taxpayer education and outreach', 'Workshops, broadcasts, visits and campaigns held in the period, and how many people they reached.'],
    ];

    public function build(string $report, array $f): array
    {
        [$title, $intro] = self::REPORTS[$report];

        return ['title' => $title, 'intro' => $intro] + match ($report) {
            'cases' => $this->cases($f),
            'complaints' => $this->complaints($f),
            'registrations' => $this->registrations($f),
            'outreach' => $this->outreach($f),
        };
    }

    private function scope($query, array $f, string $col = 'revenue_centre_id')
    {
        return $query->when(($f['office'] ?? null) === 'hq', fn ($q) => $q->whereNull($col))
            ->when(is_int($f['office'] ?? null), fn ($q) => $q->where($col, $f['office']))
            ->when(($f['office'] ?? null) === null && $f['ids'] !== null, fn ($q) => $q->whereIn($col, $f['ids'] ?: [0]));
    }

    private static function pct(int $part, int $whole): string
    {
        return $whole > 0 ? number_format($part / $whole * 100, 1).'%' : '—';
    }

    private static function officeName(?int $id, Collection $names): string
    {
        return $id ? ($names[$id] ?? '—') : 'Taxpayer Service (HQ)';
    }

    private function cases(array $f): array
    {
        $cases = $this->scope(ServiceCase::query(), $f)->whereBetween('received_at', [$f['from'].' 00:00:00', $f['to'].' 23:59:59'])->get();
        $line = function (string $label, Collection $set) {
            $resolved = $set->filter(fn ($c) => $c->resolved_at);
            $onTime = $resolved->filter(fn ($c) => $c->resolvedOnTime())->count();
            $rated = $set->filter(fn ($c) => $c->satisfaction);

            return [
                $label, $set->count(), $resolved->count(), self::pct($onTime, $resolved->count()),
                $resolved->isEmpty() ? '—' : number_format($resolved->avg(fn ($c) => $c->daysToResolve()), 1),
                $set->filter(fn ($c) => $c->status->isOpen())->count(), $set->filter(fn ($c) => $c->isOverdue())->count(),
                $rated->isEmpty() ? '—' : number_format($rated->avg('satisfaction'), 1).' ('.$rated->count().')',
            ];
        };
        $columns = [['', 'left'], ['Received', 'right'], ['Resolved', 'right'], ['On time', 'right'], ['Average working days', 'right'], ['Still open', 'right'], ['Overdue', 'right'], ['Rating out of 5 (rated)', 'right']];
        $byCategory = collect(ServiceCategory::cases())->map(fn ($c) => $line($c->label(), $cases->where('category', $c)))->filter(fn ($r) => $r[1] > 0)->values()->all();
        $names = RevenueCentre::pluck('name', 'id');
        $byOffice = $cases->groupBy(fn ($c) => (int) $c->revenue_centre_id)->sortKeys()->map(fn ($set, $id) => $line(self::officeName($id ?: null, $names), $set))->values()->all();
        $total = $cases->count();
        $byChannel = collect(ServiceChannel::cases())->map(fn ($ch) => [$ch->label(), $n = $cases->where('channel', $ch)->count(), self::pct($n, $total)])->filter(fn ($r) => $r[1] > 0)->values()->all();

        return ['tables' => [
            ['title' => 'By what the case was about', 'rows' => $byCategory, 'columns' => array_replace($columns, [0 => ['Category', 'left']]),
                'foot' => $byCategory ? $line('Total', $cases) : null,
                'note' => 'On time: resolved by the due date ('.(int) Setting::get('service_case_days', 5).' working days, complaints '.(int) Setting::get('complaint_days', 3).', urgent cases the next working day). Average working days: from receipt to resolution.'],
            ['title' => 'By office', 'rows' => $byOffice, 'columns' => array_replace($columns, [0 => ['Office', 'left']]), 'foot' => null, 'note' => null],
            ['title' => 'How taxpayers came to us', 'rows' => $byChannel, 'columns' => [['Channel', 'left'], ['Cases', 'right'], ['Share', 'right']],
                'foot' => $byChannel ? ['Total', $total, '100%'] : null, 'note' => null],
        ]];
    }

    private function complaints(array $f): array
    {
        $cases = $this->scope(ServiceCase::query(), $f)->where('category', ServiceCategory::Complaint->value)
            ->whereBetween('received_at', [$f['from'].' 00:00:00', $f['to'].' 23:59:59'])->with('office', 'assignee')->orderBy('received_at')->get();
        $rows = $cases->map(fn ($c) => [
            ['text' => $c->number, 'url' => route('taxpayer-service.cases.show', $c)], $c->received_at->format('j M Y'), $c->contact_name, $c->officeName(), $c->subject,
            $c->assignee?->name ?? '—', $c->status->label().($c->isOverdue() ? ' (overdue)' : ''),
            $c->resolved_at ? number_format($c->daysToResolve(), 1).($c->resolvedOnTime() ? ' · on time' : ' · late') : '—', $c->satisfaction ? $c->satisfaction.'/5' : '—',
        ])->all();
        $resolved = $cases->filter(fn ($c) => $c->resolved_at);

        return ['tables' => [[
            'title' => 'Complaints received', 'rows' => $rows,
            'columns' => [['Case', 'left'], ['Received', 'left'], ['From', 'left'], ['Office', 'left'], ['About', 'left'], ['With', 'left'], ['Status', 'left'], ['Working days', 'right'], ['Rating', 'right']],
            'foot' => null,
            'note' => $cases->isEmpty() ? null : $cases->count().' complaint(s): '.$resolved->count().' resolved, '.self::pct($resolved->filter(fn ($c) => $c->resolvedOnTime())->count(), $resolved->count()).' of them on time; '
                .$cases->filter(fn ($c) => $c->isOverdue())->count().' open past the due date.',
        ]]];
    }

    private function registrations(array $f): array
    {
        $regs = $this->scope(TinRegistration::query(), $f)->whereBetween('received_on', [$f['from'], $f['to']])->get();
        $line = function (string $label, Collection $set) {
            $issued = $set->where('status', RegistrationStatus::Issued);

            return [
                $label, $set->count(), $issued->count(), $set->where('status', RegistrationStatus::Rejected)->count(), $set->filter(fn ($r) => $r->status->isOpen())->count(),
                $set->filter(fn ($r) => $r->isOverdue())->count(), $issued->isEmpty() ? '—' : number_format($issued->avg(fn ($r) => WorkingDays::between($r->received_on, $r->issued_on)), 1),
            ];
        };
        $columns = [['', 'left'], ['Received', 'right'], ['Registered on TMS', 'right'], ['Closed', 'right'], ['Being processed', 'right'], ['Overdue', 'right'], ['Average working days to register', 'right']];
        $byType = collect(TaxpayerType::cases())->map(fn ($t) => $line($t->label(), $regs->where('type', $t)))->filter(fn ($r) => $r[1] > 0)->values()->all();
        $names = RevenueCentre::pluck('name', 'id');
        $byOffice = $regs->groupBy(fn ($r) => (int) $r->revenue_centre_id)->sortKeys()->map(fn ($set, $id) => $line(self::officeName($id ?: null, $names), $set))->values()->all();
        $issued = $this->scope(TinRegistration::query(), $f)->where('status', RegistrationStatus::Issued->value)->whereBetween('issued_on', [$f['from'], $f['to']])
            ->with('taxOffice')->orderBy('issued_on')->get();

        return ['tables' => [
            ['title' => 'By kind of taxpayer', 'rows' => $byType, 'columns' => array_replace($columns, [0 => ['Kind', 'left']]), 'foot' => $byType ? $line('Total', $regs) : null,
                'note' => 'Overdue: still open '.(int) Setting::get('registration_days', 3).' working days after receipt.'],
            ['title' => 'By office where received', 'rows' => $byOffice, 'columns' => array_replace($columns, [0 => ['Office', 'left']]), 'foot' => null, 'note' => null],
            ['title' => 'Registered on TMS in the period', 'rows' => $issued->map(fn ($r) => [
                ['text' => $r->number, 'url' => route('taxpayer-service.registrations.show', $r)], $r->name, $r->type->label(), $r->tin, $r->issued_on->format('j M Y'), $r->taxOffice->name,
            ])->all(), 'columns' => [['Request', 'left'], ['Taxpayer', 'left'], ['Kind', 'left'], ['TIN', 'left'], ['Issued', 'left'], ['Tax office', 'left']], 'foot' => null, 'note' => null],
        ]];
    }

    private function outreach(array $f): array
    {
        $events = $this->scope(OutreachEvent::query(), $f)->whereBetween('held_on', [$f['from'], $f['to']])->with('office')->orderBy('held_on')->get();
        $byKind = collect(OutreachKind::cases())->map(fn ($k) => [$k->label(), ($set = $events->where('kind', $k))->count(), number_format((int) $set->sum('attendance'))])
            ->filter(fn ($r) => $r[1] > 0)->values()->all();

        return ['tables' => [
            ['title' => 'By kind', 'rows' => $byKind, 'columns' => [['Kind', 'left'], ['Activities', 'right'], ['People reached', 'right']],
                'foot' => $byKind ? ['Total', $events->count(), number_format((int) $events->sum('attendance'))] : null,
                'note' => 'People reached: attendance as recorded (for broadcasts and campaigns, the estimate given).'],
            ['title' => 'Activities', 'rows' => $events->map(fn ($e) => [
                $e->held_on->format('j M Y'), $e->title, $e->kind->label(), $e->place, $e->audience ?? '—', $e->attendance !== null ? number_format($e->attendance) : '—', $e->officeName(),
            ])->all(), 'columns' => [['Date', 'left'], ['Activity', 'left'], ['Kind', 'left'], ['Place or medium', 'left'], ['Audience', 'left'], ['Reached', 'right'], ['Office', 'left']], 'foot' => null, 'note' => null],
        ]];
    }
}
