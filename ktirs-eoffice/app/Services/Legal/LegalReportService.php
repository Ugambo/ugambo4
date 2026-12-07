<?php

namespace App\Services\Legal;

use App\Enums\AdviceKind;
use App\Enums\AgreementKind;
use App\Enums\LegalMatterKind;
use App\Enums\MatterOutcome;
use App\Enums\MatterStatus;
use App\Models\AuditCase;
use App\Models\Directorate;
use App\Models\EnforcementCase;
use App\Models\LegalAdviceRequest;
use App\Models\LegalAgreement;
use App\Models\LegalHearing;
use App\Models\LegalMatter;
use App\Support\LegalAccess;
use Illuminate\Support\Collection;

/**
 * Legal reports, built as ['title', 'intro', 'tables' => [...]] for the screen and the CSV and
 * PDF exports. Filters: from, to (dates) and user (the reader; heads of department see their own
 * department's requests for advice only).
 */
class LegalReportService
{
    public const REPORTS = [
        'diary' => ['Court diary', 'Every sitting in the period, matter by matter: what is set down, and for past sittings what happened.'],
        'matters' => ['Matters', 'Matters open today by kind and where they stand, matters opened and closed in the period, and how the closed ones ended.'],
        'recovery' => ['Recovery of tax', 'What KTIRS claimed in its matters, what judgment gave it and what has been recovered, and the cases Tax Audit referred.'],
        'advice' => ['Legal advice', 'Requests for advice made in the period by kind and by department: how many were answered, how many on time and how long it took.'],
        'agreements' => ['Agreements', 'Agreements on the register by kind, those ending soon or ended, and their value.'],
    ];

    /** Reports a head of department (not Legal) may run, on their own department. */
    public const FOR_HEADS = ['advice'];

    public function build(string $report, array $f): array
    {
        [$title, $intro] = self::REPORTS[$report];

        return ['title' => $title, 'intro' => $intro] + match ($report) {
            'diary' => $this->diary($f),
            'matters' => $this->matters($f),
            'recovery' => $this->recovery($f),
            'advice' => $this->advice($f),
            'agreements' => $this->agreements($f),
        };
    }

    private static function money($n): string
    {
        return $n === null ? '—' : number_format((float) $n, 2);
    }

    private static function pct(int $part, int $whole): string
    {
        return $whole > 0 ? number_format($part / $whole * 100, 1).'%' : '—';
    }

    private function link(LegalMatter $m): array
    {
        return ['text' => $m->number, 'url' => route('legal.matters.show', $m)];
    }

    private function diary(array $f): array
    {
        $hearings = LegalHearing::with('matter.counsel', 'attendee')
            ->whereHas('matter', fn ($q) => LegalAccess::scopeMatters($q, $f['user']))
            ->whereBetween('sits_on', [$f['from'], $f['to']])->orderBy('sits_on')->orderBy('id')->get();
        $rows = $hearings->map(fn ($h) => [
            $h->sits_on->format('D j M Y'), $this->link($h->matter), $h->matter->title, $h->matter->court.($h->matter->suit_number ? ' · '.$h->matter->suit_number : ''),
            $h->business, $h->matter->counsel?->name ?? '—',
            $h->isRecorded() ? $h->outcome.($h->adjourned_to ? ' Next: '.$h->adjourned_to->format('j M Y').'.' : '') : ($h->isPastUnrecorded() ? 'Not yet recorded' : 'Set down'),
        ])->all();
        $unrecorded = $hearings->filter(fn ($h) => $h->isPastUnrecorded())->count();

        return ['tables' => [[
            'title' => 'Sittings', 'rows' => $rows,
            'columns' => [['Date', 'left'], ['Matter', 'left'], ['Title', 'left'], ['Court and suit number', 'left'], ['Business', 'left'], ['Counsel', 'left'], ['What happened', 'left']],
            'foot' => null,
            'note' => $hearings->count().' sitting(s)'.($unrecorded ? ', '.$unrecorded.' past sitting(s) not yet recorded.' : '.')
                .' Matters in court with no date: '.LegalAccess::scopeMatters(LegalMatter::withoutDate(), $f['user'])->count().'.',
        ]]];
    }

    private function matters(array $f): array
    {
        $all = LegalAccess::scopeMatters(LegalMatter::query(), $f['user'])->with('counsel', 'directorate', 'auditCase.collections', 'enforcementCase')->get();
        $open = $all->filter(fn ($m) => $m->status->isOpen());
        $statuses = array_values(array_filter(MatterStatus::cases(), fn ($s) => $s->isOpen()));
        $byKind = collect(LegalMatterKind::cases())->map(function ($k) use ($open, $statuses) {
            $set = $open->where('kind', $k);

            return [$k->short(), ...array_map(fn ($s) => $set->where('status', $s)->count(), $statuses), $set->count(), self::money($set->sum(fn ($m) => (float) $m->amount_claimed))];
        })->filter(fn ($r) => $r[count($r) - 2] > 0)->values()->all();
        $foot = ['Total', ...array_map(fn ($s) => $open->where('status', $s)->count(), $statuses), $open->count(), self::money($open->sum(fn ($m) => (float) $m->amount_claimed))];

        $from = $f['from'];
        $to = $f['to'];
        $opened = $all->filter(fn ($m) => $m->created_at->toDateString() >= $from && $m->created_at->toDateString() <= $to);
        $closed = $all->filter(fn ($m) => $m->closed_on && $m->closed_on->toDateString() >= $from && $m->closed_on->toDateString() <= $to);
        $outcomes = collect(MatterOutcome::cases())->map(fn ($o) => [$o->label(), $closed->where('outcome', $o)->count()])->filter(fn ($r) => $r[1] > 0)->values()->all();
        $byCounsel = $open->groupBy(fn ($m) => $m->counsel?->name ?? 'Not assigned')
            ->map(fn ($set, $name) => [$name, $set->count(), $set->filter(fn ($m) => $m->next_hearing_on && $m->next_hearing_on->lte(today()->addDays(30)))->count(),
                $set->filter(fn ($m) => in_array($m->status, [MatterStatus::InCourt, MatterStatus::Appeal], true) && ! $m->next_hearing_on)->count()])
            ->sortBy(0)->values()->all();
        $external = $all->filter(fn ($m) => $m->external_counsel)->map(fn ($m) => [$this->link($m), $m->title, $m->external_counsel, $m->status->label(), self::money($m->fee_agreed)])->values()->all();

        return ['tables' => [
            ['title' => 'Open matters by kind and where they stand', 'rows' => $byKind,
                'columns' => [['Kind', 'left'], ...array_map(fn ($s) => [$s->label(), 'right'], $statuses), ['Total', 'right'], ['Claimed (₦)', 'right']],
                'foot' => $byKind ? $foot : null, 'note' => null],
            ['title' => 'In the period', 'rows' => [['Matters opened', $opened->count()], ['Matters closed', $closed->count()], ...$outcomes],
                'columns' => [['', 'left'], ['Matters', 'right']], 'foot' => null, 'note' => 'The rows after "Matters closed" show how the closed matters ended.'],
            ['title' => 'Open matters by counsel', 'rows' => $byCounsel,
                'columns' => [['Counsel', 'left'], ['Open matters', 'right'], ['In court in the next 30 days', 'right'], ['In court with no date', 'right']], 'foot' => null, 'note' => null],
            ['title' => 'Matters with external counsel', 'rows' => $external,
                'columns' => [['Matter', 'left'], ['Title', 'left'], ['External counsel', 'left'], ['Where it stands', 'left'], ['Fee agreed (₦)', 'right']],
                'foot' => $external ? ['Total', '', '', '', self::money($all->sum(fn ($m) => $m->external_counsel ? (float) $m->fee_agreed : 0))] : null, 'note' => null],
        ]];
    }

    private function recovery(array $f): array
    {
        $claims = LegalAccess::scopeMatters(LegalMatter::where('our_side', 'claimant'), $f['user'])
            ->with('auditCase.collections', 'enforcementCase')->orderBy('created_at')->get()
            ->filter(fn ($m) => $m->amount_claimed !== null || $m->judgment_amount !== null);
        $rows = $claims->map(fn ($m) => [
            $this->link($m), $m->other_party, $m->kind->short(), $m->status->label().($m->outcome ? ' ('.mb_strtolower($m->outcome->label()).')' : ''),
            self::money($m->amount_claimed), self::money($m->judgment_amount), self::money($m->recovered()), self::money($m->outstanding()),
        ])->values()->all();
        $referred = $this->referrals();

        return ['tables' => [
            ['title' => 'Claims by KTIRS', 'rows' => $rows,
                'columns' => [['Matter', 'left'], ['Against', 'left'], ['Kind', 'left'], ['Where it stands', 'left'], ['Claimed (₦)', 'right'], ['Judgment (₦)', 'right'], ['Recovered (₦)', 'right'], ['Outstanding (₦)', 'right']],
                'foot' => $rows ? ['Total', '', '', '', self::money($claims->sum(fn ($m) => (float) $m->amount_claimed)), self::money($claims->sum(fn ($m) => (float) $m->judgment_amount)),
                    self::money($claims->sum(fn ($m) => $m->recovered())), self::money($claims->sum(fn ($m) => (float) $m->outstanding()))] : null,
                'note' => 'Outstanding: the judgment sum if there is one, else the claim, less what has been recovered. On cases referred by Tax Audit, what was paid on the case since it was referred.'],
            ['title' => 'Cases referred by Tax Audit', 'rows' => $referred,
                'columns' => [['Case', 'left'], ['Taxpayer or business', 'left'], ['Referred on', 'left'], ['Matter', 'left'], ['Where it stands', 'left']],
                'foot' => null, 'note' => null],
        ]];
    }

    /** @return array<int, array> */
    private function referrals(): array
    {
        $matters = LegalMatter::where(fn ($q) => $q->whereNotNull('audit_case_id')->orWhereNotNull('enforcement_case_id'))->get();
        $rows = [];
        foreach (AuditCase::whereNotNull('referred_on')->orderBy('referred_on')->get() as $c) {
            $m = $matters->firstWhere('audit_case_id', $c->id);
            $rows[] = [$c->number, $c->taxpayer_name, $c->referred_on->format('j M Y'), $m ? $this->link($m) : 'None yet', $m ? $m->status->label() : 'Waiting for a matter'];
        }
        foreach (LegalAccess::enforcementReferrals()->get()->merge(EnforcementCase::whereIn('id', $matters->pluck('enforcement_case_id')->filter())->get()) as $c) {
            $m = $matters->firstWhere('enforcement_case_id', $c->id);
            $rows[] = [$c->number, $c->business_name, '—', $m ? $this->link($m) : 'None yet', $m ? $m->status->label() : 'Waiting for a matter'];
        }

        return $rows;
    }

    private function adviceLine(string $label, Collection $set): array
    {
        $answered = $set->filter(fn ($a) => $a->answered_at);

        return [
            $label, $set->count(), $answered->count(), self::pct($answered->filter(fn ($a) => $a->answeredOnTime())->count(), $answered->count()),
            $answered->isEmpty() ? '—' : number_format($answered->avg(fn ($a) => $a->daysToAnswer()), 1),
            $set->filter(fn ($a) => $a->status->isOpen())->count(), $set->filter(fn ($a) => $a->isOverdue())->count(),
        ];
    }

    private function advice(array $f): array
    {
        $requests = LegalAccess::scopeAdvice(LegalAdviceRequest::query(), $f['user'])->with('officer')
            ->whereBetween('created_at', [$f['from'].' 00:00:00', $f['to'].' 23:59:59'])->get();
        $columns = [['', 'left'], ['Asked', 'right'], ['Answered', 'right'], ['On time', 'right'], ['Average working days', 'right'], ['Still open', 'right'], ['Overdue', 'right']];
        $byKind = collect(AdviceKind::cases())->map(fn ($k) => $this->adviceLine($k->label(), $requests->where('kind', $k)))->filter(fn ($r) => $r[1] > 0)->values()->all();
        $names = Directorate::pluck('name', 'id');
        $byDept = $requests->groupBy(fn ($a) => (int) $a->directorate_id)->map(fn ($set, $id) => $this->adviceLine($names[$id] ?? '—', $set))->sortBy(0)->values()->all();
        $tables = [
            ['title' => 'By what was asked', 'rows' => $byKind, 'columns' => array_replace($columns, [0 => ['Kind', 'left']]),
                'foot' => $byKind ? $this->adviceLine('Total', $requests) : null,
                'note' => 'On time: answered by the due date. Average working days: from the request to the advice. Withdrawn requests are counted as asked only.'],
            ['title' => 'By department asking', 'rows' => $byDept, 'columns' => array_replace($columns, [0 => ['Department', 'left']]), 'foot' => null, 'note' => null],
        ];
        if (LegalAccess::seesAll($f['user'])) {
            $byOfficer = $requests->filter(fn ($a) => $a->assigned_to)->groupBy(fn ($a) => $a->officer?->name ?? '—')
                ->map(fn ($set, $name) => $this->adviceLine($name, $set))->sortBy(0)->values()->all();
            $tables[] = ['title' => 'By legal officer', 'rows' => $byOfficer, 'columns' => array_replace($columns, [0 => ['Legal officer', 'left'], 1 => ['Given', 'right']]), 'foot' => null, 'note' => null];
        }

        return ['tables' => $tables];
    }

    private function agreements(array $f): array
    {
        $all = LegalAccess::scopeAgreements(LegalAgreement::query(), $f['user'])->with('directorate')->orderBy('ends_on')->get();
        $active = $all->reject(fn ($a) => $a->isTerminated());
        $byKind = collect(AgreementKind::cases())->map(function ($k) use ($active) {
            $set = $active->where('kind', $k);

            return [$k->label(), $set->count(), $set->filter(fn ($a) => in_array($a->state(), ['current', 'open'], true))->count(),
                $set->filter(fn ($a) => $a->state() === 'expiring')->count(), $set->filter(fn ($a) => $a->state() === 'expired')->count(), self::money($set->sum(fn ($a) => (float) $a->value))];
        })->filter(fn ($r) => $r[1] > 0)->values()->all();
        $soon = $active->filter(fn ($a) => in_array($a->state(), ['expiring', 'expired'], true))->map(fn ($a) => [
            ['text' => $a->number, 'url' => route('legal.agreements.show', $a)], $a->title, $a->counterparty, $a->directorate?->name ?? '—', $a->ends_on->format('j M Y'), $a->stateLabel(), self::money($a->value),
        ])->values()->all();

        return ['tables' => [
            ['title' => 'By kind', 'rows' => $byKind,
                'columns' => [['Kind', 'left'], ['On the register', 'right'], ['In force', 'right'], ['Ending within '.LegalAgreement::noticeDays().' days', 'right'], ['Ended', 'right'], ['Value (₦)', 'right']],
                'foot' => $byKind ? ['Total', $active->count(), $active->filter(fn ($a) => in_array($a->state(), ['current', 'open'], true))->count(),
                    $active->filter(fn ($a) => $a->state() === 'expiring')->count(), $active->filter(fn ($a) => $a->state() === 'expired')->count(), self::money($active->sum(fn ($a) => (float) $a->value))] : null,
                'note' => ($t = $all->count() - $active->count()) ? $t.' terminated agreement(s) are not counted.' : null],
            ['title' => 'Ending soon or ended', 'rows' => $soon,
                'columns' => [['Agreement', 'left'], ['Title', 'left'], ['With', 'left'], ['Department', 'left'], ['Ends', 'left'], ['State', 'left'], ['Value (₦)', 'right']],
                'foot' => null, 'note' => $soon ? 'Renew, extend or let each one end, and record it on the agreement.' : null],
        ]];
    }
}
