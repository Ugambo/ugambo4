<?php

namespace App\Services\RoadTax;

use App\Enums\CommissionStatus;
use App\Enums\OffenceStatus;
use App\Models\AgentCommission;
use App\Models\OffenceTicket;
use App\Models\RoadAgent;
use App\Models\RoadLodgement;
use App\Models\RoadPaper;
use App\Models\RoadTaxDay;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Support\RoadTaxAccess;
use App\Support\Roles;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Each office's daily road tax collections (papers issued and fines paid, as recorded)
 * against what was banked for that day; explanations of the days that do not match;
 * agents' monthly commission.
 */
class CollectionService
{
    /**
     * One row per office and day with collections or lodgements in the period.
     *
     * @param  int[]|null  $officeIds
     * @return Collection<int, array{office: int, day: string, papers: float, fines: float, collected: float, banked: float, variance: float, explained: ?RoadTaxDay}>
     */
    public function days(?array $officeIds, string $from, string $to, ?int $agentId = null): Collection
    {
        $scope = fn ($q, string $col = 'revenue_centre_id') => $q->when($officeIds !== null, fn ($w) => $w->whereIn($col, $officeIds ?: [0]));
        $papers = $scope(RoadPaper::standing())->whereBetween('issued_on', [$from, $to])->when($agentId, fn ($q) => $q->where('road_agent_id', $agentId))
            ->selectRaw('revenue_centre_id as office, issued_on as day, sum(amount) as total')->groupBy('office', 'day')->get();
        $fines = $agentId ? collect() : $scope(OffenceTicket::query())->where('status', OffenceStatus::Paid->value)->whereBetween('paid_on', [$from, $to])
            ->selectRaw('revenue_centre_id as office, paid_on as day, sum(fine) as total')->groupBy('office', 'day')->get();
        $banked = $scope(RoadLodgement::query())->whereBetween('collection_date', [$from, $to])->when($agentId, fn ($q) => $q->where('road_agent_id', $agentId))
            ->selectRaw('revenue_centre_id as office, collection_date as day, sum(amount) as total')->groupBy('office', 'day')->get();
        $explained = $agentId ? collect() : $scope(RoadTaxDay::with('explainer'))->whereBetween('day', [$from, $to])->get()->keyBy(fn ($d) => $d->revenue_centre_id.'|'.$d->day->toDateString());

        $rows = [];
        foreach (['papers' => $papers, 'fines' => $fines, 'banked' => $banked] as $key => $set) {
            foreach ($set as $r) {
                $k = $r->office.'|'.substr((string) $r->day, 0, 10);
                $rows[$k] ??= ['office' => (int) $r->office, 'day' => substr((string) $r->day, 0, 10), 'papers' => 0.0, 'fines' => 0.0, 'banked' => 0.0];
                $rows[$k][$key] += (float) $r->total;
            }
        }

        return collect($rows)->map(function ($r, $k) use ($explained) {
            $r['collected'] = round($r['papers'] + $r['fines'], 2);
            $r['banked'] = round($r['banked'], 2);
            $r['variance'] = round($r['banked'] - $r['collected'], 2);
            $r['explained'] = $explained->get($k);

            return $r;
        })->sortByDesc('day')->values();
    }

    /** Days at least $graceDays old whose banking does not match and has no explanation. */
    public function unexplained(?array $officeIds = null, ?int $graceDays = null): Collection
    {
        $grace = $graceDays ?? (int) Setting::get('roadtax_banking_days', 2);
        $to = today()->subDays($grace)->toDateString();

        return $this->days($officeIds, today()->subDays(90)->toDateString(), $to)
            ->filter(fn ($d) => abs($d['variance']) > 0.004 && ! $d['explained'])->values();
    }

    public function recordLodgement(array $data, User $by, string $source = 'manual'): RoadLodgement
    {
        $office = (int) $data['revenue_centre_id'];
        if (! RoadTaxAccess::canWorkAt($by, $office)) {
            throw new AuthorizationException('You do not work on road taxes at this office.');
        }
        $day = CarbonImmutable::parse($data['collection_date']);
        $banked = CarbonImmutable::parse($data['banked_on']);
        if ($banked->isAfter(today())) {
            throw ValidationException::withMessages(['banked_on' => 'The date cannot be in the future.']);
        }
        if ($banked->lt($day)) {
            throw ValidationException::withMessages(['banked_on' => 'A day\'s collections cannot be banked before that day.']);
        }
        if (RoadLodgement::where('bank', $data['bank'])->where('reference', $data['reference'])->exists()) {
            throw ValidationException::withMessages(['reference' => 'This bank reference is already recorded.']);
        }
        $lodgement = RoadLodgement::create([
            'revenue_centre_id' => $office, 'road_agent_id' => $data['road_agent_id'] ?? null, 'collection_date' => $day, 'banked_on' => $banked,
            'bank' => $data['bank'], 'reference' => $data['reference'], 'amount' => round((float) $data['amount'], 2), 'source' => $source, 'recorded_by' => $by->id,
        ]);
        if ($source === 'manual') {
            activity('road_taxes')->causedBy($by)->performedOn($lodgement)->event('lodgement')
                ->log('Recorded ₦'.number_format((float) $lodgement->amount, 2).' banked for '.$day->format('j M Y').' ('.$lodgement->bank.' '.$lodgement->reference.')');
        }

        return $lodgement;
    }

    public function deleteLodgement(RoadLodgement $lodgement, User $by): void
    {
        $own = $lodgement->recorded_by === $by->id && $lodgement->created_at->isToday();
        if (! RoadTaxAccess::isManager($by) && ! $own) {
            throw new AuthorizationException('Only a road taxes manager removes a lodgement after the day it was recorded.');
        }
        activity('road_taxes')->causedBy($by)->event('lodgement_removed')
            ->withProperties($lodgement->only(['revenue_centre_id', 'collection_date', 'bank', 'reference', 'amount']))
            ->log('Removed the lodgement '.$lodgement->bank.' '.$lodgement->reference.' (₦'.number_format((float) $lodgement->amount, 2).')');
        $lodgement->delete();
    }

    /** A manager or a head over the office explains why a day's banking does not match its collections. */
    public function explain(int $office, string $day, string $note, User $by): RoadTaxDay
    {
        if (! RoadTaxAccess::canExplain($by, $office)) {
            throw new AuthorizationException('Only a road taxes manager or a head over the office explains a banking difference.');
        }
        $row = $this->days([$office], $day, $day)->first();
        if (! $row || abs($row['variance']) < 0.005) {
            throw ValidationException::withMessages(['note' => 'The banking for that day matches its collections.']);
        }
        $record = RoadTaxDay::updateOrCreate(['revenue_centre_id' => $office, 'day' => $day], ['collected' => $row['collected'], 'banked' => $row['banked'], 'note' => $note, 'explained_by' => $by->id]);
        activity('road_taxes')->causedBy($by)->performedOn($record)->event('banking_explained')
            ->withProperties(['collected' => $row['collected'], 'banked' => $row['banked']])->log('Explained the banking difference of '.$day.': '.$note);

        return $record;
    }

    // ---- Agents' commission ---------------------------------------------------------------

    /** Works out each agent's commission for a month (draft statements; approved ones are left alone). @return int statements */
    public function generateCommission(string $month, User $by): int
    {
        $this->mustManage($by);
        $start = CarbonImmutable::createFromFormat('Y-m-d', $month.'-01')->startOfMonth();
        if ($start->isAfter(today()->startOfMonth())) {
            throw ValidationException::withMessages(['month' => 'That month has not started.']);
        }
        $sums = RoadPaper::standing()->whereNotNull('road_agent_id')->whereBetween('issued_on', [$start->toDateString(), $start->endOfMonth()->toDateString()])
            ->selectRaw('road_agent_id, sum(amount) as total')->groupBy('road_agent_id')->pluck('total', 'road_agent_id');
        $count = 0;
        foreach (RoadAgent::whereIn('id', $sums->keys())->get() as $agent) {
            $existing = AgentCommission::where('road_agent_id', $agent->id)->where('month', $month)->first();
            if ($existing && $existing->status !== CommissionStatus::Draft) {
                continue;
            }
            $collections = round((float) $sums[$agent->id], 2);
            AgentCommission::updateOrCreate(['road_agent_id' => $agent->id, 'month' => $month], [
                'collections' => $collections, 'rate' => $agent->commission_rate, 'amount' => round($collections * (float) $agent->commission_rate / 100, 2), 'status' => CommissionStatus::Draft,
            ]);
            $count++;
        }
        activity('road_taxes')->causedBy($by)->event('commission_worked_out')->withProperties(['month' => $month, 'statements' => $count])->log('Worked out agents\' commission for '.$start->format('F Y'));

        return $count;
    }

    public function approveCommission(AgentCommission $statement, User $by): void
    {
        $this->mustManage($by);
        if ($statement->status !== CommissionStatus::Draft) {
            throw ValidationException::withMessages(['status' => 'This statement is already '.mb_strtolower($statement->status->label()).'.']);
        }
        $statement->forceFill(['status' => CommissionStatus::Approved, 'approved_by' => $by->id, 'approved_at' => now()])->save();
        $statement->loadMissing('agent');
        activity('road_taxes')->causedBy($by)->performedOn($statement)->event('commission_approved')
            ->log('Approved commission of ₦'.number_format((float) $statement->amount, 2).' to '.$statement->agent->name.' for '.$statement->monthLabel());
        Notification::send(User::active()->permission(Roles::MANAGE_FINANCE)->get(), new OfficeNotice(
            'Agent commission to pay: '.$statement->agent->name, '₦'.number_format((float) $statement->amount, 2).' for '.$statement->monthLabel().'.',
            'road-taxes.agents.show', [$statement->road_agent_id], 'Road Taxes',
        ));
    }

    public function markCommissionPaid(AgentCommission $statement, array $data, User $by): void
    {
        if (! $by->canManageFinance()) {
            throw new AuthorizationException('Finance & Accounts records the payment of commission.');
        }
        if ($statement->status !== CommissionStatus::Approved) {
            throw ValidationException::withMessages(['paid_on' => 'Only approved commission is paid.']);
        }
        $on = CarbonImmutable::parse($data['paid_on']);
        if ($on->isAfter(today())) {
            throw ValidationException::withMessages(['paid_on' => 'The date cannot be in the future.']);
        }
        $statement->forceFill(['status' => CommissionStatus::Paid, 'paid_on' => $on, 'payment_reference' => $data['payment_reference'], 'paid_recorded_by' => $by->id])->save();
        activity('road_taxes')->causedBy($by)->performedOn($statement)->event('commission_paid')
            ->log('Recorded commission paid to '.$statement->agent->name.' for '.$statement->monthLabel().' ('.$data['payment_reference'].')');
    }

    private function mustManage(User $by): void
    {
        if (! RoadTaxAccess::isManager($by)) {
            throw new AuthorizationException('Only a road taxes manager does this.');
        }
    }
}
