<?php

namespace App\Services\Ict;

use App\Enums\AssetCategory;
use App\Enums\AssetStatus;
use App\Enums\TicketCategory;
use App\Enums\TicketPriority;
use App\Models\Directorate;
use App\Models\IctAsset;
use App\Models\IctLicence;
use App\Models\IctTicket;
use App\Models\Setting;
use App\Models\User;
use App\Support\IctAccess;
use Illuminate\Support\Collection;

/**
 * ICT reports, built as ['title', 'intro', 'tables' => [...]] for the screen and the CSV and PDF
 * exports. Filters: from, to (dates) and user (the reader: heads see their department or unit only).
 */
class IctReportService
{
    public const REPORTS = [
        'helpdesk' => ['Help desk performance', 'Requests raised in the period by what they were about, how urgent and where from: how many were fixed, how many on time, how long it took and how staff rated the help.'],
        'technicians' => ['Technicians', 'Requests each member of the ICT team was given in the period, fixed, on time, and the rating they got.'],
        'assets' => ['Asset register', 'ICT equipment on the register today by kind and where it stands, by department, equipment out of warranty or old, and equipment held by staff who have left.'],
        'licences' => ['Licences and renewals', 'Licences, subscriptions and support contracts, when each expires, and the renewals recorded in the period.'],
    ];

    public function build(string $report, array $f): array
    {
        [$title, $intro] = self::REPORTS[$report];

        return ['title' => $title, 'intro' => $intro] + match ($report) {
            'helpdesk' => $this->helpdesk($f),
            'technicians' => $this->technicians($f),
            'assets' => $this->assets($f),
            'licences' => $this->licences($f),
        };
    }

    private static function pct(int $part, int $whole): string
    {
        return $whole > 0 ? number_format($part / $whole * 100, 1).'%' : '—';
    }

    private static function money($n): string
    {
        return number_format((float) $n, 2);
    }

    private function tickets(array $f): Collection
    {
        return IctAccess::scopeTickets(IctTicket::query(), $f['user'])->whereBetween('created_at', [$f['from'].' 00:00:00', $f['to'].' 23:59:59'])->get();
    }

    private function line(string $label, Collection $set): array
    {
        $resolved = $set->filter(fn ($t) => $t->resolved_at);
        $rated = $set->filter(fn ($t) => $t->rating);

        return [
            $label, $set->count(), $resolved->count(), self::pct($resolved->filter(fn ($t) => $t->resolvedOnTime())->count(), $resolved->count()),
            $resolved->isEmpty() ? '—' : number_format($resolved->avg(fn ($t) => $t->daysToResolve()), 1),
            $set->filter(fn ($t) => $t->status->isOpen())->count(), $set->filter(fn ($t) => $t->isOverdue())->count(),
            $rated->isEmpty() ? '—' : number_format($rated->avg('rating'), 1).' ('.$rated->count().')',
        ];
    }

    private function helpdesk(array $f): array
    {
        $tickets = $this->tickets($f);
        $columns = [['', 'left'], ['Raised', 'right'], ['Fixed', 'right'], ['On time', 'right'], ['Average working days', 'right'], ['Still open', 'right'], ['Overdue', 'right'], ['Rating out of 5 (rated)', 'right']];
        $byCategory = collect(TicketCategory::cases())->map(fn ($c) => $this->line($c->label(), $tickets->where('category', $c)))->filter(fn ($r) => $r[1] > 0)->values()->all();
        $byPriority = collect(TicketPriority::cases())->map(fn ($p) => $this->line($p->short(), $tickets->where('priority', $p)))->filter(fn ($r) => $r[1] > 0)->values()->all();
        $names = Directorate::pluck('name', 'id');
        $byDept = $tickets->groupBy(fn ($t) => (int) $t->directorate_id)->map(fn ($set, $id) => $this->line($names[$id] ?? '—', $set))->sortBy(0)->values()->all();

        return ['tables' => [
            ['title' => 'By what the request was about', 'rows' => $byCategory, 'columns' => array_replace($columns, [0 => ['Category', 'left']]),
                'foot' => $byCategory ? $this->line('Total', $tickets) : null,
                'note' => 'On time: fixed by the due date (critical the same working day, high '.(int) Setting::get('ict_days_high', 1).', normal '.(int) Setting::get('ict_days_normal', 3)
                    .', low '.(int) Setting::get('ict_days_low', 5).' working days). Average working days: from the request to the fix.'],
            ['title' => 'By priority', 'rows' => $byPriority, 'columns' => array_replace($columns, [0 => ['Priority', 'left']]), 'foot' => null, 'note' => null],
            ['title' => 'By department of the person asking', 'rows' => $byDept, 'columns' => array_replace($columns, [0 => ['Department', 'left']]), 'foot' => null, 'note' => null],
        ]];
    }

    private function technicians(array $f): array
    {
        $tickets = $this->tickets($f)->filter(fn ($t) => $t->assigned_to);
        $names = User::whereIn('id', $tickets->pluck('assigned_to')->unique())->pluck('name', 'id');
        $rows = $tickets->groupBy('assigned_to')->map(fn ($set, $id) => $this->line($names[$id] ?? '—', $set))->sortBy(0)->values()->all();
        $waiting = IctAccess::scopeTickets(IctTicket::open(), $f['user'])->whereNull('assigned_to')->count();

        return ['tables' => [[
            'title' => 'Requests given to each technician', 'rows' => $rows,
            'columns' => [['Technician', 'left'], ['Given', 'right'], ['Fixed', 'right'], ['On time', 'right'], ['Average working days', 'right'], ['Still open', 'right'], ['Overdue', 'right'], ['Rating out of 5 (rated)', 'right']],
            'foot' => $rows ? $this->line('Total', $tickets) : null,
            'note' => $waiting ? $waiting.' open request(s) are not yet assigned to anyone.' : null,
        ]]];
    }

    private function assets(array $f): array
    {
        $assets = IctAccess::scopeAssets(IctAsset::query(), $f['user'])->with('holder', 'directorate', 'department')->get();
        $active = $assets->filter(fn ($a) => $a->status->isActive());
        $statuses = array_values(array_filter(AssetStatus::cases(), fn ($s) => $s->isActive()));
        $byCategory = collect(AssetCategory::cases())->map(function ($c) use ($active, $statuses) {
            $set = $active->where('category', $c);

            return [$c->label(), ...array_map(fn ($s) => $set->where('status', $s)->count(), $statuses), $set->count(), self::money($set->sum('cost'))];
        })->filter(fn ($r) => $r[count($r) - 2] > 0)->values()->all();
        $foot = ['Total', ...array_map(fn ($s) => $active->where('status', $s)->count(), $statuses), $active->count(), self::money($active->sum('cost'))];
        $byDept = $active->filter(fn ($a) => $a->directorate_id)->groupBy('directorate_id')
            ->map(fn ($set) => [$set->first()->directorate->name, $set->count(), $set->whereNotNull('assigned_to')->count(), $set->where('status', AssetStatus::UnderRepair)->count() + $set->where('status', AssetStatus::Faulty)->count()])
            ->sortBy(0)->values()->all();
        $old = $active->filter(fn ($a) => ($a->age() ?? 0) >= 5 || ($a->warranty_until && $a->warranty_until->lt(today())))->sortBy('acquired_on')
            ->map(fn ($a) => [['text' => $a->tag, 'url' => route('ict.assets.show', $a)], $a->category->label(), trim($a->make.' '.$a->model), $a->acquired_on?->format('M Y') ?? '—',
                $a->age() !== null ? number_format($a->age(), 1) : '—', $a->warranty_until?->format('j M Y') ?? '—', $a->holder?->name ?? $a->whereabouts()])->values()->all();
        $left = $active->filter(fn ($a) => $a->holder && ! $a->holder->is_active)
            ->map(fn ($a) => [['text' => $a->tag, 'url' => route('ict.assets.show', $a)], trim($a->make.' '.$a->model), $a->holder->name, $a->holder->staff_id, $a->whereabouts()])->values()->all();

        return ['tables' => [
            ['title' => 'By kind and where it stands', 'rows' => $byCategory,
                'columns' => [['Kind', 'left'], ...array_map(fn ($s) => [$s->label(), 'right'], $statuses), ['Total', 'right'], ['Cost (₦)', 'right']],
                'foot' => $byCategory ? $foot : null,
                'note' => $assets->count() - $active->count() ? ($assets->count() - $active->count()).' item(s) disposed of are not counted.' : null],
            ['title' => 'By department', 'rows' => $byDept, 'columns' => [['Department', 'left'], ['Items', 'right'], ['Issued to staff', 'right'], ['Faulty or under repair', 'right']], 'foot' => null,
                'note' => 'Items in the ICT store are not counted here.'],
            ['title' => 'Five years old or more, or out of warranty', 'rows' => $old,
                'columns' => [['Tag', 'left'], ['Kind', 'left'], ['Item', 'left'], ['Acquired', 'left'], ['Years', 'right'], ['Warranty until', 'left'], ['With', 'left']], 'foot' => null,
                'note' => 'Candidates for replacement in the next budget.'],
            ['title' => 'Held by staff who have left', 'rows' => $left, 'columns' => [['Tag', 'left'], ['Item', 'left'], ['Held by', 'left'], ['Staff ID', 'left'], ['Where', 'left']], 'foot' => null,
                'note' => $left ? 'Recover these and return them to the store.' : null],
        ]];
    }

    private function licences(array $f): array
    {
        $licences = IctLicence::with('responsible')->orderBy('expires_on')->get();
        $rows = $licences->map(fn ($l) => [
            ['text' => $l->name, 'url' => route('ict.licences.show', $l)], $l->kind->label(), $l->vendor ?? '—', $l->seats ?? '—', $l->expires_on->format('j M Y'), $l->stateLabel(),
            $l->cost !== null ? self::money($l->cost) : '—', $l->responsible?->name ?? '—',
        ])->all();
        $renewals = $licences->flatMap(fn ($l) => $l->renewals()->with('user')->whereBetween('created_at', [$f['from'].' 00:00:00', $f['to'].' 23:59:59'])->get()->map(fn ($r) => [$l, $r]))
            ->sortBy(fn ($p) => $p[1]->created_at)->values();
        $current = $licences->where('is_active', true);

        return ['tables' => [
            ['title' => 'Licences, subscriptions and contracts', 'rows' => $rows,
                'columns' => [['Name', 'left'], ['Kind', 'left'], ['Vendor', 'left'], ['Seats', 'right'], ['Expires', 'left'], ['State', 'left'], ['Cost (₦)', 'right'], ['Responsible', 'left']],
                'foot' => null,
                'note' => $current->count().' in use: '.$current->filter(fn ($l) => $l->state() === 'expired')->count().' expired, '
                    .$current->filter(fn ($l) => $l->state() === 'expiring')->count().' expiring within '.(int) Setting::get('ict_licence_notice_days', 30).' days. Yearly cost of those in use: ₦'.self::money($current->sum('cost')).'.'],
            ['title' => 'Renewals recorded in the period', 'rows' => $renewals->map(fn ($p) => [
                $p[1]->created_at->format('j M Y'), $p[0]->name, $p[1]->previous_expiry->format('j M Y'), $p[1]->expires_on->format('j M Y'), $p[1]->cost !== null ? self::money($p[1]->cost) : '—',
                $p[1]->reference ?? '—', $p[1]->user->name,
            ])->all(), 'columns' => [['Recorded', 'left'], ['Licence', 'left'], ['Was to expire', 'left'], ['Now expires', 'left'], ['Cost (₦)', 'right'], ['Order or receipt', 'left'], ['By', 'left']],
                'foot' => $renewals->isNotEmpty() ? ['Total', '', '', '', self::money($renewals->sum(fn ($p) => (float) $p[1]->cost)), '', ''] : null, 'note' => null],
        ]];
    }
}
