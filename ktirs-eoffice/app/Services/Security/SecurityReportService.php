<?php

namespace App\Services\Security;

use App\Enums\GateEntryKind;
use App\Enums\GatePassStatus;
use App\Enums\IncidentKind;
use App\Enums\IncidentSeverity;
use App\Enums\IncidentStatus;
use App\Models\GateEntry;
use App\Models\GatePass;
use App\Models\KeyIssue;
use App\Models\SecurityIncident;
use Illuminate\Support\Str;

/** Security reports, built as ['title', 'intro', 'tables' => [...]] for the screen and the CSV and PDF exports. */
class SecurityReportService
{
    public const REPORTS = [
        'gate' => ['Gate traffic', 'People and vehicles in through each gate in the period, by kind, and entries never signed out.'],
        'passes' => ['Gate passes', 'Property taken out on gate passes in the period by department, and items still out past their return date.'],
        'incidents' => ['Incidents', 'Incidents in the period by kind and severity, how many the police were told of, and those still open.'],
        'keys' => ['Keys', 'Keys signed out in the period, how many came back late, and keys lost.'],
    ];

    public function build(string $report, array $f): array
    {
        [$title, $intro] = self::REPORTS[$report];
        $from = $f['from'].' 00:00:00';
        $to = $f['to'].' 23:59:59';

        return ['title' => $title, 'intro' => $intro] + match ($report) {
            'gate' => $this->gate($from, $to),
            'passes' => $this->passes($from, $to),
            'incidents' => $this->incidents($from, $to),
            'keys' => $this->keys($from, $to),
        };
    }

    private function gate(string $from, string $to): array
    {
        $entries = GateEntry::whereBetween('in_at', [$from, $to])->get();
        $kinds = GateEntryKind::cases();
        $rows = $entries->groupBy('gate')->sortKeys()->map(fn ($g, $gate) => [$gate, $g->count(), ...array_map(fn ($k) => $g->where('kind', $k)->count(), $kinds)])->values()->all();
        $open = GateEntry::with('host')->whereNull('out_at')->where('in_at', '<', today())->orderBy('in_at')->get()->map(fn ($e) => [
            $e->in_at->format('j M Y, H:i'), $e->gate, $e->kind->label(), $e->name, $e->plate_number ?: '—', $e->host?->name ?? '—',
        ])->all();

        return ['tables' => [
            ['title' => 'In through each gate', 'rows' => $rows, 'columns' => [['Gate', 'left'], ['Entries', 'right'], ...array_map(fn ($k) => [$k->label(), 'right'], $kinds)],
                'foot' => ['Total', $entries->count(), ...array_map(fn ($k) => $entries->where('kind', $k)->count(), $kinds)]],
            ['title' => 'Signed in before today and never signed out', 'rows' => $open,
                'columns' => [['In', 'left'], ['Gate', 'left'], ['Kind', 'left'], ['Name', 'left'], ['Plate', 'left'], ['To see', 'left']]],
        ]];
    }

    private function passes(string $from, string $to): array
    {
        $passes = GatePass::with('directorate')->whereBetween('created_at', [$from, $to])->get();
        $out = [GatePassStatus::Out, GatePassStatus::Returned, GatePassStatus::Closed];
        $rows = $passes->groupBy(fn ($p) => $p->directorate?->name ?? '—')->sortKeys()->map(fn ($g, $unit) => [
            $unit, $g->count(), $g->whereIn('status', $out)->count(), $g->where('status', GatePassStatus::Declined)->count(),
            $g->where('returnable', true)->whereIn('status', $out)->count(), $g->where('status', GatePassStatus::Returned)->count(),
        ])->values()->all();
        $overdue = GatePass::with('requester', 'directorate')->where('status', GatePassStatus::Out->value)->whereNotNull('expected_return_on')
            ->where('expected_return_on', '<', today()->toDateString())->orderBy('expected_return_on')->get()->map(fn ($p) => [
                ['text' => $p->number, 'url' => route('security.passes.show', $p)], $p->requester?->name, $p->directorate?->name ?? '—',
                Str::limit($p->items, 80), $p->out_at?->format('j M Y'), $p->expected_return_on->format('j M Y'),
            ])->all();

        return ['tables' => [
            ['title' => 'By department or unit', 'rows' => $rows,
                'columns' => [['Unit', 'left'], ['Asked for', 'right'], ['Went out', 'right'], ['Not approved', 'right'], ['To come back', 'right'], ['Came back', 'right']],
                'foot' => ['Total', $passes->count(), $passes->whereIn('status', $out)->count(), $passes->where('status', GatePassStatus::Declined)->count(),
                    $passes->where('returnable', true)->whereIn('status', $out)->count(), $passes->where('status', GatePassStatus::Returned)->count()]],
            ['title' => 'Out past the return date (now)', 'rows' => $overdue,
                'columns' => [['Pass', 'left'], ['Asked by', 'left'], ['Unit', 'left'], ['Items', 'left'], ['Out', 'left'], ['Due back', 'left']]],
        ]];
    }

    private function incidents(string $from, string $to): array
    {
        $incidents = SecurityIncident::whereBetween('occurred_at', [$from, $to])->get();
        $sev = IncidentSeverity::cases();
        $rows = collect(IncidentKind::cases())->map(fn ($k) => [$k->label(), $incidents->where('kind', $k)->count(),
            ...array_map(fn ($s) => $incidents->where('kind', $k)->where('severity', $s)->count(), $sev),
            $incidents->where('kind', $k)->where('police_informed', true)->count(), $incidents->where('kind', $k)->where('status', '!=', IncidentStatus::Closed)->count()])
            ->filter(fn ($r) => $r[1] > 0)->values()->all();
        $open = SecurityIncident::with('assignee')->where('status', '!=', IncidentStatus::Closed->value)->orderBy('occurred_at')->get()->map(fn ($i) => [
            ['text' => $i->number, 'url' => route('security.incidents.show', $i)], $i->kind->label(), $i->severity->label(), $i->occurred_at->format('j M Y'), $i->location, $i->assignee?->name ?? 'Not assigned',
        ])->all();

        return ['tables' => [
            ['title' => 'By kind and severity', 'rows' => $rows,
                'columns' => [['Kind', 'left'], ['Incidents', 'right'], ...array_map(fn ($s) => [$s->label(), 'right'], $sev), ['Police told', 'right'], ['Still open', 'right']],
                'foot' => ['Total', $incidents->count(), ...array_map(fn ($s) => $incidents->where('severity', $s)->count(), $sev), $incidents->where('police_informed', true)->count(), $incidents->where('status', '!=', IncidentStatus::Closed)->count()]],
            ['title' => 'Open now', 'rows' => $open, 'columns' => [['Incident', 'left'], ['Kind', 'left'], ['Severity', 'left'], ['When', 'left'], ['Where', 'left'], ['Investigated by', 'left']]],
        ]];
    }

    private function keys(string $from, string $to): array
    {
        $issues = KeyIssue::with('key', 'holder')->whereBetween('issued_at', [$from, $to])->get();
        $late = fn ($i) => $i->due_back_at && (($i->returned_at && $i->returned_at->gt($i->due_back_at)) || $i->isLate());
        $rows = $issues->groupBy(fn ($i) => $i->key?->tag.' '.$i->key?->label)->sortKeys()->map(fn ($g, $key) => [
            $key, $g->count(), $g->filter($late)->count(), $g->where('lost', true)->count(),
        ])->values()->all();
        $byHolder = $issues->filter($late)->groupBy(fn ($i) => $i->holder?->name ?? '—')->map(fn ($g, $name) => [$name, $g->count()])->sortByDesc(1)->values()->all();

        return ['tables' => [
            ['title' => 'By key', 'rows' => $rows, 'columns' => [['Key', 'left'], ['Times signed out', 'right'], ['Back late or still out late', 'right'], ['Lost', 'right']],
                'foot' => ['Total', $issues->count(), $issues->filter($late)->count(), $issues->where('lost', true)->count()]],
            ['title' => 'Late returns by holder', 'rows' => $byHolder, 'columns' => [['Holder', 'left'], ['Late', 'right']]],
        ]];
    }
}
