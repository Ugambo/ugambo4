<?php

namespace App\Services\Finance;

use App\Enums\BudgetAdjustmentKind;
use App\Enums\PaymentStatus;
use App\Models\BudgetAdjustment;
use App\Models\BudgetAllocation;
use App\Models\BudgetLine;
use App\Models\Document;
use App\Models\Payment;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The budget for a year: each line's appropriation, its supplementary budgets,
 * reductions and virements (the revised budget), what approved vouchers have
 * committed and not yet paid, what has been paid, and what is left.
 */
class BudgetService
{
    /**
     * @param  iterable<int>|Collection  $lineIds
     * @return array<int, array{allocation: float, adjustments: float, revised: float, committed: float, paid: float, available: float}>
     */
    public function figures(iterable $lineIds, int $year): array
    {
        $ids = collect($lineIds)->map(fn ($id) => (int) $id)->values()->all();
        if (! $ids) {
            return [];
        }
        $allocation = BudgetAllocation::where('year', $year)->whereIn('budget_line_id', $ids)->pluck('amount', 'budget_line_id');
        $adjustments = BudgetAdjustment::where('year', $year)->whereIn('budget_line_id', $ids)
            ->selectRaw('budget_line_id, sum(amount) as total')->groupBy('budget_line_id')->pluck('total', 'budget_line_id');
        $paid = Payment::standing()->whereIn('budget_line_id', $ids)->whereBetween('paid_on', ["{$year}-01-01", "{$year}-12-31"])
            ->selectRaw('budget_line_id, sum(gross_amount) as total')->groupBy('budget_line_id')->pluck('total', 'budget_line_id');

        // Committed: approved vouchers of the year still to be paid, less what has been paid on them
        $open = Document::whereIn('budget_line_id', $ids)->whereIn('pay_status', [PaymentStatus::Awaiting->value, PaymentStatus::PartPaid->value])
            ->whereBetween('approved_at', ["{$year}-01-01 00:00:00", "{$year}-12-31 23:59:59"]);
        $voucherTotals = (clone $open)->selectRaw('budget_line_id, sum(total_amount) as total')->groupBy('budget_line_id')->pluck('total', 'budget_line_id');
        $paidOnOpen = Payment::standing()->whereIn('document_id', (clone $open)->select('id'))
            ->selectRaw('budget_line_id, sum(gross_amount) as total')->groupBy('budget_line_id')->pluck('total', 'budget_line_id');

        $out = [];
        foreach ($ids as $id) {
            $alloc = (float) ($allocation[$id] ?? 0);
            $adj = (float) ($adjustments[$id] ?? 0);
            $committed = max(0.0, (float) ($voucherTotals[$id] ?? 0) - (float) ($paidOnOpen[$id] ?? 0));
            $p = (float) ($paid[$id] ?? 0);
            $out[$id] = [
                'allocation' => $alloc, 'adjustments' => $adj, 'revised' => $alloc + $adj,
                'committed' => $committed, 'paid' => $p, 'available' => round($alloc + $adj - $p - $committed, 2),
            ];
        }

        return $out;
    }

    public function line(BudgetLine $line, int $year): array
    {
        return $this->figures([$line->id], $year)[$line->id];
    }

    /**
     * How a voucher stands against its budget line this year (before it is approved).
     *
     * @return array{line: BudgetLine, available: float, amount: float, exceeds: bool}|null
     */
    public function check(Document $voucher): ?array
    {
        $line = $voucher->budgetLine;
        if (! $line) {
            return null;
        }
        $year = (int) ($voucher->approved_at ?? now())->format('Y');
        $available = $this->line($line, $year)['available'];
        // Once approved, the voucher is already counted as committed: add it back to compare like with like
        if ($voucher->pay_status?->isOpen()) {
            $available += max(0, (float) $voucher->total_amount - (float) $voucher->payments()->standing()->sum('gross_amount'));
        }

        return ['line' => $line, 'available' => round($available, 2), 'amount' => (float) $voucher->total_amount, 'exceeds' => (float) $voucher->total_amount > $available + 0.004];
    }

    /** With "block" in Settings, a final approval that would overspend the line is refused. */
    public function assertWithinBudget(Document $voucher): void
    {
        if (Setting::get('budget_control', 'warn') !== 'block' || ! ($check = $this->check($voucher)) || ! $check['exceeds']) {
            return;
        }
        throw ValidationException::withMessages(['action' => 'This voucher ('.self::naira($check['amount']).') is more than is left on budget line '
            .$check['line']->label().' ('.self::naira($check['available']).'). Ask Finance for a supplementary budget or a virement first.']);
    }

    public function setAllocation(BudgetLine $line, int $year, float $amount, User $by): void
    {
        $f = $this->line($line, $year);
        $spent = $f['paid'] + $f['committed'];
        if ($amount + $f['adjustments'] < $spent - 0.004) {
            throw ValidationException::withMessages(['amount' => 'This line has already paid and committed '.self::naira($spent).' in '.$year.'; the budget cannot be set below that.']);
        }
        if ($amount <= 0) {
            BudgetAllocation::where(['budget_line_id' => $line->id, 'year' => $year])->get()->each->delete();

            return;
        }
        BudgetAllocation::updateOrCreate(['budget_line_id' => $line->id, 'year' => $year], ['amount' => round($amount, 2), 'set_by' => $by->id]);
    }

    /** A supplementary budget (adds) or a reduction (takes away; never below what is paid and committed). */
    public function adjust(BudgetLine $line, int $year, BudgetAdjustmentKind $kind, float $amount, ?string $reference, ?string $note, User $by): BudgetAdjustment
    {
        if (! in_array($kind, [BudgetAdjustmentKind::Supplementary, BudgetAdjustmentKind::Reduction], true) || $amount <= 0) {
            throw ValidationException::withMessages(['amount' => 'Enter an amount above zero.']);
        }
        if ($kind === BudgetAdjustmentKind::Reduction && $amount > $this->line($line, $year)['available'] + 0.004) {
            throw ValidationException::withMessages(['amount' => 'Only '.self::naira($this->line($line, $year)['available']).' is left on this line to take away.']);
        }
        $adjustment = $line->adjustments()->create([
            'year' => $year, 'kind' => $kind, 'amount' => $kind->adds() ? $amount : -$amount,
            'reference' => $reference, 'note' => $note, 'recorded_by' => $by->id,
        ]);
        $this->log($by, $line, $kind->label().' of '.self::naira($amount).' on '.$line->label().', '.$year, ['reference' => $reference]);

        return $adjustment;
    }

    /** Moves budget from one line to another within the year. */
    public function virement(BudgetLine $from, BudgetLine $to, int $year, float $amount, ?string $reference, ?string $note, User $by): void
    {
        if ($from->is($to)) {
            throw ValidationException::withMessages(['to_line_id' => 'Choose a different line to move the budget to.']);
        }
        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => 'Enter an amount above zero.']);
        }
        $left = $this->line($from, $year)['available'];
        if ($amount > $left + 0.004) {
            throw ValidationException::withMessages(['amount' => 'Only '.self::naira($left).' is left on '.$from->label().' to move.']);
        }
        DB::transaction(function () use ($from, $to, $year, $amount, $reference, $note, $by) {
            $group = (string) Str::uuid();
            $from->adjustments()->create(['year' => $year, 'kind' => BudgetAdjustmentKind::VirementOut, 'amount' => -$amount, 'reference' => $reference, 'note' => $note, 'group' => $group, 'recorded_by' => $by->id]);
            $to->adjustments()->create(['year' => $year, 'kind' => BudgetAdjustmentKind::VirementIn, 'amount' => $amount, 'reference' => $reference, 'note' => $note, 'group' => $group, 'recorded_by' => $by->id]);
        });
        $this->log($by, $from, 'Virement of '.self::naira($amount).' from '.$from->label().' to '.$to->label().', '.$year, ['reference' => $reference, 'to' => $to->id]);
    }

    /** Lines a voucher written by $user may be charged to, with what is left on each this year. */
    public function optionsFor(User $user, int $year): Collection
    {
        $lines = BudgetLine::active()->forDirectorate($user->directorate_id)->with('directorate')->ordered()->get();
        $figures = $this->figures($lines->pluck('id'), $year);

        return $lines->map(fn (BudgetLine $l) => ['id' => $l->id, 'label' => $l->label(), 'available' => $figures[$l->id]['available'] ?? 0.0]);
    }

    private function log(User $by, BudgetLine $line, string $text, array $props = []): void
    {
        activity('finance')->causedBy($by)->performedOn($line)->event('budget')->withProperties(array_filter($props))->log($text);
    }

    public static function naira(float|string|null $amount): string
    {
        return '₦'.number_format((float) $amount, 2);
    }
}
