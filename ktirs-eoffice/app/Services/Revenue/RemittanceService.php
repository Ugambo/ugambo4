<?php

namespace App\Services\Revenue;

use App\Enums\ReturnStatus;
use App\Models\RemittanceSchedule;
use App\Models\RevenueCentre;
use App\Models\RevenueReturn;
use App\Models\RevenueReturnLine;
use App\Models\StateRemittance;
use App\Models\TaxHead;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Support\ReferenceNumber;
use App\Support\RemittanceAccess;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Revenue Accounting's payments into the State account and the monthly schedule. Each payment is recorded
 * against the month it pays in (and, where it is one, the revenue head). The schedule compares what the
 * offices' accepted returns say was collected with what was paid in; the Director of Revenue Accounting
 * certifies it, it is sent to the Accountant-General and the acknowledgment is recorded. A month is closed
 * to new payments once its schedule is certified.
 */
class RemittanceService
{
    public function record(array $data, User $by): StateRemittance
    {
        $this->mustBeOfficer($by);
        [$year, $month] = [(int) $data['year'], (int) $data['month']];
        $this->mustBeOpen($year, $month, 'amount');
        $paid = CarbonImmutable::parse($data['paid_on']);
        if ($paid->isAfter(today())) {
            throw ValidationException::withMessages(['paid_on' => 'The date cannot be in the future.']);
        }
        if ($paid->isBefore(CarbonImmutable::create($year, $month, 1))) {
            throw ValidationException::withMessages(['paid_on' => 'A payment for '.RevenueReturn::monthLabel($year, $month).' cannot be dated before the month began.']);
        }
        if (StateRemittance::where('bank', $data['bank'])->where('transaction_reference', $data['transaction_reference'])->exists()) {
            throw ValidationException::withMessages(['transaction_reference' => 'This bank reference is already recorded.']);
        }

        $remittance = StateRemittance::create([
            'reference' => ReferenceNumber::remittance(), 'year' => $year, 'month' => $month, 'paid_on' => $paid,
            'bank' => $data['bank'], 'account' => $data['account'] ?? null, 'transaction_reference' => $data['transaction_reference'], 'amount' => $data['amount'],
            'tax_head_id' => $data['tax_head_id'] ?? null, 'source' => $data['source'] ?? null, 'note' => $data['note'] ?? null, 'recorded_by' => $by->id,
        ]);
        activity('revenue')->causedBy($by)->performedOn($remittance)->event('remittance_recorded')
            ->log('Recorded payment '.$remittance->reference.' into the State account: ₦'.number_format((float) $remittance->amount, 2).' for '.RevenueReturn::monthLabel($year, $month));

        return $remittance;
    }

    public function remove(StateRemittance $remittance, User $by): void
    {
        $this->mustBeOfficer($by);
        $this->mustBeOpen($remittance->year, $remittance->month, 'remittance');
        $remittance->delete();
        activity('revenue')->causedBy($by)->performedOn($remittance)->event('remittance_removed')->log('Removed payment '.$remittance->reference);
    }

    /**
     * The month's figures: collected (accepted returns), paid in, by revenue head, and how many offices' returns are in.
     *
     * @return array{collected: float, remitted: float, heads: array<int, array{name: string, collected: float, remitted: float}>, accepted: int, offices: int}
     */
    public function figures(int $year, int $month): array
    {
        $collectedByHead = RevenueReturnLine::query()
            ->join('revenue_returns', 'revenue_returns.id', '=', 'revenue_return_lines.revenue_return_id')
            ->where('revenue_returns.status', ReturnStatus::Accepted->value)->where('revenue_returns.year', $year)->where('revenue_returns.month', $month)
            ->groupBy('revenue_return_lines.tax_head_id')->selectRaw('revenue_return_lines.tax_head_id as head, sum(revenue_return_lines.collected) as total')
            ->pluck('total', 'head');
        $remittedByHead = StateRemittance::where('year', $year)->where('month', $month)
            ->groupBy('tax_head_id')->selectRaw('tax_head_id as head, sum(amount) as total')->pluck('total', 'head');

        $heads = [];
        foreach (TaxHead::orderBy('sort_order')->orderBy('name')->get() as $head) {
            $c = (float) ($collectedByHead[$head->id] ?? 0);
            $r = (float) ($remittedByHead[$head->id] ?? 0);
            if ($c || $r) {
                $heads[] = ['name' => $head->name, 'collected' => $c, 'remitted' => $r];
            }
        }
        $general = (float) ($remittedByHead[''] ?? $remittedByHead[null] ?? 0);
        if ($general) {
            $heads[] = ['name' => 'Paid in for all revenue heads', 'collected' => 0.0, 'remitted' => $general];
        }

        return [
            'collected' => round((float) $collectedByHead->sum(), 2),
            'remitted' => round((float) $remittedByHead->sum(), 2),
            'heads' => $heads,
            'accepted' => RevenueReturn::where('year', $year)->where('month', $month)->where('status', ReturnStatus::Accepted->value)->count(),
            'offices' => RevenueCentre::active()->count(),
        ];
    }

    /** Prepare (or bring up to date) the month's schedule; the certifier is told. */
    public function prepare(int $year, int $month, ?string $remarks, User $by): RemittanceSchedule
    {
        $this->mustBeOfficer($by);
        if (CarbonImmutable::create($year, $month, 1)->isAfter(today()->startOfMonth()->subMonthNoOverflow())) {
            throw ValidationException::withMessages(['month' => 'A schedule is prepared once the month has ended.']);
        }
        $schedule = RemittanceSchedule::firstWhere(['year' => $year, 'month' => $month]);
        if ($schedule?->isLocked()) {
            throw ValidationException::withMessages(['month' => 'The schedule for '.$schedule->periodLabel().' is already certified.']);
        }
        $f = $this->figures($year, $month);
        if ($f['collected'] == 0 && $f['remitted'] == 0) {
            throw ValidationException::withMessages(['month' => 'Nothing was collected or paid in for '.RevenueReturn::monthLabel($year, $month).' yet.']);
        }
        $new = ! $schedule;
        $schedule = DB::transaction(function () use ($schedule, $year, $month, $remarks, $by, $f) {
            $schedule ??= new RemittanceSchedule(['reference' => ReferenceNumber::remittanceSchedule(), 'year' => $year, 'month' => $month, 'status' => 'draft']);
            $schedule->fill(['collected' => $f['collected'], 'remitted' => $f['remitted'], 'remarks' => $remarks, 'prepared_by' => $by->id])->save();

            return $schedule;
        });
        activity('revenue')->causedBy($by)->performedOn($schedule)->event('remittance_schedule_prepared')->log('Prepared the remittance schedule for '.$schedule->periodLabel());

        $certifier = RemittanceAccess::certifier();
        if ($new && $certifier && ! $certifier->is($by)) {
            $certifier->notify(new OfficeNotice('Remittance schedule to certify: '.$schedule->periodLabel(),
                $by->name.' prepared the schedule of payments into the State account for '.$schedule->periodLabel().': collected ₦'.number_format((float) $schedule->collected, 2)
                .', paid in ₦'.number_format((float) $schedule->remitted, 2).'.',
                'revenue.remittances.index', ['month' => sprintf('%04d-%02d', $year, $month)], $schedule->reference));
        }

        return $schedule;
    }

    /** The Director certifies the figures as they stand now; the month closes to new payments. */
    public function certify(RemittanceSchedule $schedule, User $by): void
    {
        if (! RemittanceAccess::canCertify($by)) {
            throw new AuthorizationException('The Director of Revenue Accounting certifies the schedule.');
        }
        if ($schedule->status !== 'draft') {
            throw ValidationException::withMessages(['status' => 'It is already certified.']);
        }
        $f = $this->figures($schedule->year, $schedule->month);
        $schedule->forceFill(['collected' => $f['collected'], 'remitted' => $f['remitted'], 'status' => 'certified', 'certified_by' => $by->id, 'certified_at' => now()])->save();
        activity('revenue')->causedBy($by)->performedOn($schedule)->event('remittance_schedule_certified')->log('Certified the remittance schedule for '.$schedule->periodLabel());
        $this->tellOfficers($schedule, $by, 'Remittance schedule certified: '.$schedule->periodLabel(),
            $by->name.' certified the schedule for '.$schedule->periodLabel().'. Print it and send it to the Accountant-General.');
    }

    /** Before it is sent, the Director may open it again to correct it. */
    public function reopen(RemittanceSchedule $schedule, string $reason, User $by): void
    {
        if (! RemittanceAccess::canCertify($by)) {
            throw new AuthorizationException('The Director of Revenue Accounting certifies the schedule.');
        }
        if ($schedule->status !== 'certified') {
            throw ValidationException::withMessages(['status' => 'Only a certified schedule not yet sent can be opened again.']);
        }
        $schedule->forceFill(['status' => 'draft', 'certified_by' => null, 'certified_at' => null])->save();
        activity('revenue')->causedBy($by)->performedOn($schedule)->event('remittance_schedule_reopened')->log('Opened the remittance schedule for '.$schedule->periodLabel().' again: '.$reason);
        $this->tellOfficers($schedule, $by, 'Remittance schedule opened again: '.$schedule->periodLabel(), $by->name.': '.$reason);
    }

    public function markSent(RemittanceSchedule $schedule, string $on, User $by): void
    {
        $this->mustBeOfficer($by);
        if ($schedule->status !== 'certified') {
            throw ValidationException::withMessages(['sent_on' => $schedule->status === 'draft' ? 'It must be certified first.' : 'It is already sent.']);
        }
        $date = CarbonImmutable::parse($on);
        if ($date->isAfter(today()) || $date->isBefore($schedule->certified_at->toImmutable()->startOfDay())) {
            throw ValidationException::withMessages(['sent_on' => 'The date must be between the certification and today.']);
        }
        $schedule->forceFill(['status' => 'sent', 'sent_on' => $date, 'sent_by' => $by->id])->save();
        activity('revenue')->causedBy($by)->performedOn($schedule)->event('remittance_schedule_sent')->log('Sent the remittance schedule for '.$schedule->periodLabel().' to the Accountant-General');
    }

    public function acknowledge(RemittanceSchedule $schedule, string $on, ?string $reference, User $by): void
    {
        $this->mustBeOfficer($by);
        if ($schedule->status !== 'sent') {
            throw ValidationException::withMessages(['acknowledged_on' => $schedule->status === 'acknowledged' ? 'It is already acknowledged.' : 'It has not been sent yet.']);
        }
        $date = CarbonImmutable::parse($on);
        if ($date->isAfter(today()) || $date->isBefore($schedule->sent_on->toImmutable())) {
            throw ValidationException::withMessages(['acknowledged_on' => 'The date must be between sending it and today.']);
        }
        $schedule->forceFill(['status' => 'acknowledged', 'acknowledged_on' => $date, 'acknowledgment_reference' => $reference, 'acknowledged_by' => $by->id])->save();
        activity('revenue')->causedBy($by)->performedOn($schedule)->event('remittance_schedule_acknowledged')
            ->log('Recorded the Accountant-General\'s acknowledgment of the schedule for '.$schedule->periodLabel());
    }

    /**
     * Months that need Revenue Accounting: past the due day with collections not all paid in, or no schedule sent.
     *
     * @return array<int, array{year: int, month: int, label: string, collected: float, remitted: float, schedule: ?RemittanceSchedule}>
     */
    public function overdue(int $months = 3): array
    {
        $out = [];
        for ($i = 1; $i <= $months; $i++) {
            $m = today()->toImmutable()->startOfMonth()->subMonthsNoOverflow($i);
            if (today()->isBefore(RemittanceSchedule::dueDate($m->year, $m->month)->addDay())) {
                continue;
            }
            $schedule = RemittanceSchedule::firstWhere(['year' => $m->year, 'month' => $m->month]);
            if ($schedule && in_array($schedule->status, ['sent', 'acknowledged'], true)) {
                continue;
            }
            $f = $this->figures($m->year, $m->month);
            if ($f['collected'] == 0 && $f['remitted'] == 0) {
                continue;
            }
            $out[] = ['year' => $m->year, 'month' => $m->month, 'label' => $m->format('F Y'), 'collected' => $f['collected'], 'remitted' => $f['remitted'], 'schedule' => $schedule];
        }

        return $out;
    }

    private function tellOfficers(RemittanceSchedule $schedule, User $by, string $headline, string $detail): void
    {
        Notification::send(RemittanceAccess::officers()->reject(fn (User $u) => $u->is($by)), new OfficeNotice($headline, $detail,
            'revenue.remittances.index', ['month' => sprintf('%04d-%02d', $schedule->year, $schedule->month)], $schedule->reference));
    }

    private function mustBeOpen(int $year, int $month, string $field): void
    {
        $schedule = RemittanceSchedule::firstWhere(['year' => $year, 'month' => $month]);
        if ($schedule?->isLocked()) {
            throw ValidationException::withMessages([$field => 'The schedule for '.$schedule->periodLabel().' is certified: no payment can be added or removed. The Director can open it again.']);
        }
    }

    private function mustBeOfficer(User $by): void
    {
        if (! RemittanceAccess::isOfficer($by)) {
            throw new AuthorizationException('Revenue Accounting records payments into the State account.');
        }
    }
}
