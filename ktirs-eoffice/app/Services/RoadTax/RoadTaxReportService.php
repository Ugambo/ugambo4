<?php

namespace App\Services\RoadTax;

use App\Enums\CommissionStatus;
use App\Enums\OffenceStatus;
use App\Enums\PlateCategory;
use App\Enums\PlateStatus;
use App\Models\AgentCommission;
use App\Models\OffenceTicket;
use App\Models\Plate;
use App\Models\RevenueCentre;
use App\Models\RoadAgent;
use App\Models\RoadListItem;
use App\Models\RoadPaper;
use App\Models\Setting;
use App\Models\Vehicle;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Road taxes reports, each built as ['title', 'intro', 'tables' => [...]] for the screen and the CSV and PDF
 * exports. Filters: from and to (date strings); ids (office ids the reader may see, null = all).
 */
class RoadTaxReportService
{
    public const REPORTS = [
        'collections' => ['Collections', 'Fees for papers issued and fines paid in the period, by office, by kind of paper and by day.'],
        'banking' => ['Banking reconciliation', 'What each office collected against what it banked for the same days, and the days that do not match.'],
        'plates' => ['Number plates', 'Plates in stock, issued and written off at headquarters and each office, and plates issued in the period.'],
        'expiring' => ['Expiring papers', 'Vehicle papers that run out (vehicle licences, roadworthiness certificates, hackney permits…) and expire in the period, and those already expired, with the owner\'s phone.'],
        'offences' => ['Offences and fines', 'Offences booked in the period by kind and by office, the fines and how they stand, and vehicles still held.'],
        'agents' => ['Agents and commission', 'What each agent collected in the period, and the commission statements of the months in it.'],
    ];

    /** Vehicle papers that run out (vehicle licence, roadworthiness, hackney permit and any added to the list). @return Collection<string, RoadListItem> */
    public static function expiringKinds(): Collection
    {
        return RoadListItem::entries(RoadListItem::PAPER)->filter(fn (RoadListItem $k) => $k->is_active && $k->expires() && ! $k->forPerson());
    }

    public function __construct(private CollectionService $collections) {}

    public function build(string $report, array $f): array
    {
        [$title, $intro] = self::REPORTS[$report];

        return ['title' => $title, 'intro' => $intro] + match ($report) {
            'collections' => $this->collectionsReport($f),
            'banking' => $this->banking($f),
            'plates' => $this->plates($f),
            'expiring' => $this->expiring($f),
            'offences' => $this->offences($f),
            'agents' => $this->agents($f),
        };
    }

    private function scoped($query, array $f, string $column = 'revenue_centre_id')
    {
        return $query->when($f['ids'] !== null, fn ($q) => $q->whereIn($column, $f['ids'] ?: [0]));
    }

    private function officeNames(): Collection
    {
        return RevenueCentre::pluck('name', 'id');
    }

    private function collectionsReport(array $f): array
    {
        $names = $this->officeNames();
        $papers = $this->scoped(RoadPaper::standing(), $f)->whereBetween('issued_on', [$f['from'], $f['to']])
            ->selectRaw('revenue_centre_id, kind, count(*) as n, sum(amount) as total')->groupBy('revenue_centre_id', 'kind')->get();
        $fines = $this->scoped(OffenceTicket::query(), $f)->where('status', OffenceStatus::Paid->value)->whereBetween('paid_on', [$f['from'], $f['to']])
            ->selectRaw('revenue_centre_id, count(*) as n, sum(fine) as total')->groupBy('revenue_centre_id')->get()->keyBy('revenue_centre_id');

        $offices = $papers->pluck('revenue_centre_id')->merge($fines->keys())->unique()->sortBy(fn ($id) => $names[$id] ?? '');
        $byOffice = $offices->map(function ($id) use ($papers, $fines, $names) {
            $p = $papers->where('revenue_centre_id', $id);

            return [$names[$id] ?? '—', $p->sum('n'), self::money($p->sum('total')), (int) ($fines[$id]->n ?? 0), self::money($fines[$id]->total ?? 0), self::money($p->sum('total') + ($fines[$id]->total ?? 0))];
        })->values()->all();
        $byKind = RoadListItem::entries(RoadListItem::PAPER)->map(function (RoadListItem $k) use ($papers) {
            $p = $papers->filter(fn ($r) => RoadListItem::paper($r->kind)->is($k));

            return $p->isEmpty() ? null : [$k->label(), $p->sum('n'), self::money($p->sum('total'))];
        })->filter()->values()->all();
        $days = $this->collections->days($f['ids'], $f['from'], $f['to'])->groupBy('day')->sortKeys()
            ->map(fn (Collection $d, $day) => [CarbonImmutable::parse($day)->format('D j M Y'), self::money($d->sum('papers')), self::money($d->sum('fines')), self::money($d->sum('collected'))])->values()->all();
        $totalPapers = $papers->sum('total');
        $totalFines = $fines->sum('total');

        return ['tables' => [
            ['title' => 'By office', 'rows' => $byOffice,
                'columns' => [['Office', 'left'], ['Papers', 'right'], ['Fees', 'right'], ['Fines paid', 'right'], ['Fines', 'right'], ['Total', 'right']],
                'foot' => $byOffice ? ['Total', $papers->sum('n'), self::money($totalPapers), $fines->sum('n'), self::money($totalFines), self::money($totalPapers + $totalFines)] : null],
            ['title' => 'Fees by kind of paper', 'rows' => $byKind, 'columns' => [['Paper', 'left'], ['Issued', 'right'], ['Fees', 'right']],
                'foot' => $byKind ? ['Total', $papers->sum('n'), self::money($totalPapers)] : null],
            ['title' => 'By day', 'rows' => $days, 'columns' => [['Day', 'left'], ['Fees', 'right'], ['Fines', 'right'], ['Total', 'right']]],
        ]];
    }

    private function banking(array $f): array
    {
        $names = $this->officeNames();
        $grace = (int) Setting::get('roadtax_banking_days', 2);
        $cutoff = today()->subDays($grace)->toDateString();
        $days = $this->collections->days($f['ids'], $f['from'], $f['to']);
        $byOffice = $days->groupBy('office')->sortBy(fn ($d, $id) => $names[$id] ?? '')->map(fn (Collection $d, $id) => [
            $names[$id] ?? '—', self::money($d->sum('collected')), self::money($d->sum('banked')), self::money($d->sum('variance')),
            $d->filter(fn ($x) => abs($x['variance']) > 0.004)->count(), $d->filter(fn ($x) => abs($x['variance']) > 0.004 && ! $x['explained'] && $x['day'] <= $cutoff)->count(),
        ])->values()->all();
        $unmatched = $days->filter(fn ($x) => abs($x['variance']) > 0.004)->sortBy([['day', 'asc']])->map(fn ($x) => [
            CarbonImmutable::parse($x['day'])->format('j M Y'), $names[$x['office']] ?? '—', self::money($x['collected']), self::money($x['banked']), self::money($x['variance']),
            $x['explained'] ? $x['explained']->note : ($x['day'] > $cutoff ? 'Within the '.$grace.' banking days' : 'Not explained'),
        ])->values()->all();

        return ['tables' => [
            ['title' => 'By office', 'rows' => $byOffice,
                'columns' => [['Office', 'left'], ['Collected', 'right'], ['Banked', 'right'], ['Difference', 'right'], ['Days not matching', 'right'], ['Not explained', 'right']],
                'foot' => $byOffice ? ['Total', self::money($days->sum('collected')), self::money($days->sum('banked')), self::money($days->sum('variance')), array_sum(array_column($byOffice, 4)), array_sum(array_column($byOffice, 5))] : null,
                'note' => 'Difference = banked less collected: a negative figure is money collected but not banked.'],
            ['title' => 'Days that do not match', 'rows' => $unmatched,
                'columns' => [['Day', 'left'], ['Office', 'left'], ['Collected', 'right'], ['Banked', 'right'], ['Difference', 'right'], ['Explanation', 'left']]],
        ]];
    }

    private function plates(array $f): array
    {
        $names = $this->officeNames();
        $summary = PlateService::summary($f['ids']);
        $low = (int) Setting::get('roadtax_low_plate_stock', 20);
        $places = collect($summary)->keys()->sortBy(fn ($id) => $id === 0 ? '' : ($names[$id] ?? ''));
        $stock = [];
        foreach ($places as $place) {
            foreach (PlateCategory::cases() as $cat) {
                $s = $summary[$place][$cat->value] ?? null;
                if (! $s) {
                    continue;
                }
                $in = $s[PlateStatus::InStock->value] ?? 0;
                $stock[] = [$place === 0 ? 'Headquarters' : ($names[$place] ?? '—'), $cat->label(), $in, $s[PlateStatus::Issued->value] ?? 0,
                    ($s[PlateStatus::Damaged->value] ?? 0) + ($s[PlateStatus::Lost->value] ?? 0), $place !== 0 && $in < $low ? 'Low' : ''];
            }
        }
        $issued = $this->scoped(Plate::query(), $f)->where('status', PlateStatus::Issued->value)->whereBetween('issued_on', [$f['from'], $f['to']])
            ->toBase()->selectRaw('coalesce(revenue_centre_id, 0) as place, category, count(*) as n')->groupBy('place', 'category')->get()
            ->map(fn ($r) => [(int) $r->place === 0 ? 'Headquarters' : ($names[$r->place] ?? '—'), PlateCategory::from($r->category)->label(), (int) $r->n])->sortBy(0)->values()->all();

        return ['tables' => [
            ['title' => 'Stock as at '.today()->format('j M Y'), 'rows' => $stock,
                'columns' => [['Where', 'left'], ['Category', 'left'], ['In stock', 'right'], ['Issued', 'right'], ['Damaged or lost', 'right'], ['', 'left']],
                'foot' => $stock ? ['Total', '', array_sum(array_column($stock, 2)), array_sum(array_column($stock, 3)), array_sum(array_column($stock, 4)), ''] : null,
                'note' => 'An office is low when it has fewer than '.$low.' plates of a category in stock.'],
            ['title' => 'Plates issued in the period', 'rows' => $issued, 'columns' => [['Where', 'left'], ['Category', 'left'], ['Issued', 'right']],
                'foot' => $issued ? ['Total', '', array_sum(array_column($issued, 2))] : null],
        ]];
    }

    /** The newest standing paper of each kind for each vehicle, with its expiry. */
    private function latestExpiries(array $f): Collection
    {
        return RoadPaper::standing()->whereNotNull('vehicle_id')->whereIn('kind', self::expiringKinds()->keys()->all() ?: [''])
            ->whereHas('vehicle', fn ($v) => $this->scoped($v, $f)->where('status', 'active'))
            ->selectRaw('vehicle_id, kind, max(expires_on) as expires')->groupBy('vehicle_id', 'kind')->get()
            ->map(fn ($r) => ['vehicle_id' => (int) $r->vehicle_id, 'kind' => RoadListItem::paper($r->kind), 'expires' => substr((string) $r->expires, 0, 10)]);
    }

    private function expiring(array $f): array
    {
        $names = $this->officeNames();
        $all = $this->latestExpiries($f);
        $today = today()->toDateString();
        $due = $all->filter(fn ($x) => $x['expires'] >= $f['from'] && $x['expires'] <= $f['to'])->sortBy('expires');
        $expired = $all->filter(fn ($x) => $x['expires'] < $today && $x['expires'] < $f['from']);
        $vehicles = Vehicle::whereIn('id', $due->pluck('vehicle_id')->merge($expired->pluck('vehicle_id'))->unique()->all() ?: [0])->get()->keyBy('id');
        $byOffice = $vehicles->groupBy('revenue_centre_id')->sortBy(fn ($v, $id) => $names[$id] ?? '')->map(function (Collection $v, $id) use ($due, $expired) {
            $ids = $v->pluck('id')->all();
            $row = [$names[$id] ?? '—'];
            foreach (self::expiringKinds() as $k) {
                $row[] = $due->filter(fn ($x) => $x['kind']->is($k))->whereIn('vehicle_id', $ids)->count();
                $row[] = $expired->filter(fn ($x) => $x['kind']->is($k))->whereIn('vehicle_id', $ids)->count();
            }

            return $row;
        })->values()->all();
        $list = $due->take(500)->map(fn ($x) => [
            ['text' => $vehicles[$x['vehicle_id']]->plate_number, 'url' => route('road-taxes.vehicles.show', $x['vehicle_id'])], $x['kind']->label(),
            CarbonImmutable::parse($x['expires'])->format('j M Y'), $vehicles[$x['vehicle_id']]->owner_name, $vehicles[$x['vehicle_id']]->owner_phone ?? '—', $names[$vehicles[$x['vehicle_id']]->revenue_centre_id] ?? '—',
        ])->values()->all();
        $columns = [['Office', 'left']];
        foreach (self::expiringKinds() as $k) {
            $columns[] = [$k->label().': expiring', 'right'];
            $columns[] = [$k->label().': expired', 'right'];
        }

        return ['tables' => [
            ['title' => 'By office', 'rows' => $byOffice, 'columns' => $columns, 'note' => 'Expiring = expires in the period. Expired = expired before the period (and before today), not yet renewed.'],
            ['title' => 'Expiring in the period', 'rows' => $list, 'columns' => [['Plate', 'left'], ['Paper', 'left'], ['Expires', 'left'], ['Owner', 'left'], ['Phone', 'left'], ['Office', 'left']],
                'note' => $due->count() > 500 ? 'The first 500 of '.$due->count().' are listed.' : null],
        ]];
    }

    private function offences(array $f): array
    {
        $names = $this->officeNames();
        $tickets = $this->scoped(OffenceTicket::query(), $f)->whereBetween('offence_on', [$f['from'], $f['to']])->get();
        $sum = fn (Collection $t) => [$t->count(), self::money($t->sum('fine')), self::money($t->where('status', OffenceStatus::Paid)->sum('fine')),
            self::money($t->where('status', OffenceStatus::Unpaid)->sum('fine')), $t->where('status', OffenceStatus::Waived)->count(), $t->where('status', OffenceStatus::Court)->count()];
        $byOffence = RoadListItem::entries(RoadListItem::OFFENCE)->map(fn (RoadListItem $o) => ($t = $tickets->filter(fn (OffenceTicket $x) => $x->offence?->is($o)))->isEmpty() ? null : [$o->label(), ...$sum($t)])->filter()->values()->all();
        $byOffice = $tickets->groupBy('revenue_centre_id')->sortBy(fn ($t, $id) => $names[$id] ?? '')->map(fn (Collection $t, $id) => [$names[$id] ?? '—', ...$sum($t)])->values()->all();
        $held = $this->scoped(OffenceTicket::query(), $f)->where('impounded', true)->whereNull('released_on')->orderBy('offence_on')->get()->map(fn (OffenceTicket $t) => [
            ['text' => $t->number, 'url' => route('road-taxes.offences.show', $t)], $t->offence_on->format('j M Y'), $t->plate_number ?? '—', $t->offender_name, $names[$t->revenue_centre_id] ?? '—', $t->status->label(),
        ])->all();
        $columns = [['Offences', 'right'], ['Fines', 'right'], ['Paid', 'right'], ['Unpaid', 'right'], ['Waived', 'right'], ['To court', 'right']];

        return ['tables' => [
            ['title' => 'By offence', 'rows' => $byOffence, 'columns' => [['Offence', 'left'], ...$columns], 'foot' => $byOffence ? ['Total', ...$sum($tickets)] : null],
            ['title' => 'By office', 'rows' => $byOffice, 'columns' => [['Office', 'left'], ...$columns], 'foot' => $byOffice ? ['Total', ...$sum($tickets)] : null],
            ['title' => 'Vehicles held now', 'rows' => $held, 'columns' => [['Ticket', 'left'], ['Booked', 'left'], ['Plate', 'left'], ['Offender', 'left'], ['Office', 'left'], ['Fine status', 'left']]],
        ]];
    }

    private function agents(array $f): array
    {
        $agents = $this->scoped(RoadAgent::with('office'), $f)->orderBy('code')->get();
        $sums = RoadPaper::standing()->whereIn('road_agent_id', $agents->pluck('id')->all() ?: [0])->whereBetween('issued_on', [$f['from'], $f['to']])
            ->selectRaw('road_agent_id, count(*) as n, sum(amount) as total')->groupBy('road_agent_id')->get()->keyBy('road_agent_id');
        $rows = $agents->map(fn (RoadAgent $a) => [['text' => $a->code, 'url' => route('road-taxes.agents.show', $a)], $a->name, $a->office?->name ?? '—',
            (int) ($sums[$a->id]->n ?? 0), self::money($sums[$a->id]->total ?? 0), number_format((float) $a->commission_rate, 2).'%', self::money(($sums[$a->id]->total ?? 0) * (float) $a->commission_rate / 100)])->all();
        $months = [substr($f['from'], 0, 7), substr($f['to'], 0, 7)];
        $statements = AgentCommission::with('agent')->whereIn('road_agent_id', $agents->pluck('id')->all() ?: [0])->whereBetween('month', $months)->orderBy('month')->get();
        $stRows = $statements->map(fn (AgentCommission $s) => [$s->monthLabel(), $s->agent->label(), self::money($s->collections), number_format((float) $s->rate, 2).'%', self::money($s->amount), $s->status->label(),
            $s->status === CommissionStatus::Paid ? ($s->paid_on?->format('j M Y').' · '.$s->payment_reference) : '—'])->all();

        return ['tables' => [
            ['title' => 'Collections by agent', 'rows' => $rows,
                'columns' => [['Code', 'left'], ['Agent', 'left'], ['Office', 'left'], ['Papers', 'right'], ['Collected', 'right'], ['Rate', 'right'], ['Commission at rate', 'right']],
                'foot' => $rows ? ['Total', '', '', $sums->sum('n'), self::money($sums->sum('total')), '', self::money($agents->sum(fn ($a) => ($sums[$a->id]->total ?? 0) * (float) $a->commission_rate / 100))] : null],
            ['title' => 'Commission statements', 'rows' => $stRows,
                'columns' => [['Month', 'left'], ['Agent', 'left'], ['Collections', 'right'], ['Rate', 'right'], ['Commission', 'right'], ['Status', 'left'], ['Paid', 'left']],
                'foot' => $stRows ? ['Total', '', self::money($statements->sum('collections')), '', self::money($statements->sum('amount')), '', ''] : null],
        ]];
    }

    public static function money(float|string|null $amount): string
    {
        return number_format((float) $amount, 2);
    }
}
