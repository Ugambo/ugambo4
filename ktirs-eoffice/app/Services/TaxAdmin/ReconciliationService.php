<?php

namespace App\Services\TaxAdmin;

use App\Enums\BankLineStatus;
use App\Models\Assessment;
use App\Models\BankLine;
use App\Models\BankStatement;
use App\Models\RevenueCentre;
use App\Models\TaxCollection;
use App\Models\TaxHead;
use App\Models\Taxpayer;
use App\Models\User;
use App\Support\CsvReader;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Collections: receipts from the payment platform, imported as CSV, and the collecting banks'
 * statements, imported as CSV. Each bank credit is matched to the receipt(s) it pays, by
 * reference and amount, or by bank, amount and date; what does not match is matched by hand
 * or marked as not revenue. Revenue Accounting does this.
 */
class ReconciliationService
{
    public const RECEIPT_COLUMNS = ['receipt_number', 'paid_on', 'payer_name', 'tin', 'tax_head', 'office_code', 'mda', 'bank', 'payment_reference', 'amount', 'assessment_number'];

    public const STATEMENT_COLUMNS = ['value_date', 'reference', 'narration', 'amount'];

    /** Days either side of the bank's value date a receipt may fall on to match by amount. */
    public const DATE_WINDOW = 3;

    /**
     * Checks every row first: any problem and nothing is imported. Receipts already imported are skipped.
     *
     * @return array{created: int, skipped: int, errors: array<int, string[]>}
     */
    public function importReceipts(array $rows, User $by): array
    {
        $this->mustManage($by);
        $heads = TaxHead::pluck('id', 'code')->mapWithKeys(fn ($id, $code) => [strtoupper($code) => $id]);
        $offices = RevenueCentre::pluck('id', 'code')->mapWithKeys(fn ($id, $code) => [strtoupper($code) => $id]);
        $numbers = array_filter(array_map(fn ($r) => trim($r['receipt_number'] ?? ''), $rows));
        $existing = TaxCollection::whereIn('receipt_number', $numbers ?: [''])->pluck('receipt_number')->flip();
        $tins = array_filter(array_map(fn ($r) => strtoupper(trim($r['tin'] ?? '')), $rows));
        $taxpayers = Taxpayer::whereIn('tin', $tins ?: [''])->pluck('id', 'tin');
        $asmNumbers = array_filter(array_map(fn ($r) => trim($r['assessment_number'] ?? ''), $rows));
        $assessments = Assessment::standing()->whereIn('number', $asmNumbers ?: [''])->get(['id', 'number', 'tax_head_id', 'taxpayer_id'])->keyBy('number');

        $errors = [];
        $prepared = [];
        $seen = [];
        $skipped = 0;
        foreach ($rows as $i => $row) {
            $p = [];
            $number = trim($row['receipt_number'] ?? '');
            $paid = CsvReader::date(trim($row['paid_on'] ?? ''));
            $head = $heads[strtoupper(trim($row['tax_head'] ?? ''))] ?? null;
            $office = $offices[strtoupper(trim($row['office_code'] ?? ''))] ?? null;
            $amount = str_replace([',', '₦', ' '], '', (string) ($row['amount'] ?? ''));
            $asmNo = trim($row['assessment_number'] ?? '');
            $tin = strtoupper(trim($row['tin'] ?? ''));
            if ($number === '') {
                $p[] = 'receipt_number is required';
            } elseif (isset($seen[$number])) {
                $p[] = 'receipt '.$number.' appears twice in the file';
            }
            $seen[$number] = true;
            if (! $paid || $paid->isAfter(today())) {
                $p[] = 'paid_on must be a date (YYYY-MM-DD or DD/MM/YYYY), not in the future';
            }
            if (trim($row['payer_name'] ?? '') === '') {
                $p[] = 'payer_name is required';
            }
            if (! $head) {
                $p[] = 'tax_head "'.($row['tax_head'] ?? '').'" is not a tax head code';
            }
            if (! $office) {
                $p[] = 'office_code "'.($row['office_code'] ?? '').'" is not a revenue office';
            }
            if (trim($row['bank'] ?? '') === '') {
                $p[] = 'bank is required';
            }
            if (! is_numeric($amount) || (float) $amount <= 0) {
                $p[] = 'amount must be a number above zero';
            }
            $asm = $asmNo !== '' ? ($assessments[$asmNo] ?? null) : null;
            if ($asmNo !== '' && ! $asm) {
                $p[] = 'assessment_number '.$asmNo.' is not an issued assessment';
            } elseif ($asm && $head && $asm->tax_head_id !== $head) {
                $p[] = 'assessment '.$asmNo.' is for another tax';
            }
            if ($p) {
                $errors[$i + 2] = $p;

                continue;
            }
            if (isset($existing[$number])) {
                $skipped++;

                continue;
            }
            $prepared[] = [
                'receipt_number' => $number, 'paid_on' => $paid->toDateString(), 'payer_name' => mb_substr(trim($row['payer_name']), 0, 255),
                'tin' => $tin !== '' ? $tin : null, 'taxpayer_id' => $asm?->taxpayer_id ?? ($tin !== '' ? ($taxpayers[$tin] ?? null) : null),
                'tax_head_id' => $head, 'revenue_centre_id' => $office, 'mda' => trim($row['mda'] ?? '') ?: null, 'bank' => trim($row['bank']),
                'payment_reference' => trim($row['payment_reference'] ?? '') ?: null, 'amount' => round((float) $amount, 2), 'assessment_id' => $asm?->id,
                'source' => 'import', 'created_by' => $by->id, 'created_at' => now(), 'updated_at' => now(),
            ];
        }
        if ($errors) {
            return ['created' => 0, 'skipped' => 0, 'errors' => $errors];
        }
        DB::transaction(function () use ($prepared) {
            foreach (array_chunk($prepared, 300) as $chunk) {
                TaxCollection::insert($chunk);
            }
        });
        activity('revenue')->causedBy($by)->event('receipts_imported')->withProperties(['created' => count($prepared), 'skipped' => $skipped])
            ->log('Imported '.count($prepared).' receipt(s) from the payment platform'.($skipped ? ' ('.$skipped.' already imported)' : ''));

        return ['created' => count($prepared), 'skipped' => $skipped, 'errors' => []];
    }

    /**
     * One bank account's statement. Credits only (debits and zero lines are left out); lines
     * already imported (same date, reference, narration and amount) are skipped.
     *
     * @return array{statement: ?BankStatement, created: int, skipped: int, debits: int, errors: array<int, string[]>}
     */
    public function importStatement(string $bank, string $account, array $rows, ?string $fileName, User $by): array
    {
        $this->mustManage($by);
        $bank = trim($bank);
        $account = trim($account);
        $errors = [];
        $lines = [];
        $occurrence = [];
        $debits = 0;
        foreach ($rows as $i => $row) {
            $date = CsvReader::date(trim($row['value_date'] ?? ''));
            $amount = str_replace([',', '₦', ' '], '', (string) ($row['amount'] ?? ''));
            $p = [];
            if (! $date || $date->isAfter(today())) {
                $p[] = 'value_date must be a date (YYYY-MM-DD or DD/MM/YYYY), not in the future';
            }
            if (! is_numeric($amount)) {
                $p[] = 'amount must be a number (credits above zero)';
            }
            if ($p) {
                $errors[$i + 2] = $p;

                continue;
            }
            if ((float) $amount <= 0) {
                $debits++;

                continue;
            }
            $ref = trim($row['reference'] ?? '');
            $narr = mb_substr(trim($row['narration'] ?? ''), 0, 255);
            $base = mb_strtolower(implode('|', [$bank, $account, $date->toDateString(), $ref, $narr, number_format((float) $amount, 2, '.', '')]));
            $occurrence[$base] = ($occurrence[$base] ?? 0) + 1;
            $lines[] = [
                'bank' => $bank, 'account' => $account, 'value_date' => $date->toDateString(), 'reference' => $ref ?: null, 'narration' => $narr ?: null,
                'amount' => round((float) $amount, 2), 'status' => BankLineStatus::Unmatched->value, 'line_key' => hash('sha256', $base.'|'.$occurrence[$base]),
            ];
        }
        if ($errors) {
            return ['statement' => null, 'created' => 0, 'skipped' => 0, 'debits' => 0, 'errors' => $errors];
        }
        $taken = BankLine::whereIn('line_key', array_column($lines, 'line_key') ?: [''])->pluck('line_key')->flip();
        $new = array_values(array_filter($lines, fn ($l) => ! isset($taken[$l['line_key']])));
        if (! $new) {
            return ['statement' => null, 'created' => 0, 'skipped' => count($lines), 'debits' => $debits, 'errors' => []];
        }

        $statement = DB::transaction(function () use ($bank, $account, $new, $fileName, $by) {
            $dates = array_column($new, 'value_date');
            $statement = BankStatement::create([
                'bank' => $bank, 'account' => $account, 'period_from' => min($dates), 'period_to' => max($dates), 'file_name' => $fileName ? mb_substr($fileName, 0, 255) : null,
                'lines' => count($new), 'total' => round(array_sum(array_column($new, 'amount')), 2), 'imported_by' => $by->id,
            ]);
            $now = now();
            foreach (array_chunk($new, 300) as $chunk) {
                BankLine::insert(array_map(fn ($l) => $l + ['bank_statement_id' => $statement->id, 'created_at' => $now, 'updated_at' => $now], $chunk));
            }

            return $statement;
        });
        activity('revenue')->causedBy($by)->performedOn($statement)->event('statement_imported')
            ->log('Imported '.count($new).' credit(s) from '.$bank.' '.$account.' ('.$statement->period_from->format('j M').' to '.$statement->period_to->format('j M Y').')');

        return ['statement' => $statement, 'created' => count($new), 'skipped' => count($lines) - count($new), 'debits' => $debits, 'errors' => []];
    }

    /**
     * Matches unmatched credits to unmatched receipts: first by bank and reference (one receipt
     * of the same amount, or all the receipts carrying that reference if they add up), then by
     * bank, amount and a date within the window, where exactly one receipt and one credit fit.
     *
     * @return int credits matched
     */
    public function autoMatch(User $by): int
    {
        $this->mustManage($by);
        $lines = BankLine::where('status', BankLineStatus::Unmatched->value)->orderBy('value_date')->get();
        if ($lines->isEmpty()) {
            return 0;
        }
        $from = $lines->min(fn ($l) => $l->value_date)->copy()->subDays(self::DATE_WINDOW + 30)->toDateString();
        $to = $lines->max(fn ($l) => $l->value_date)->copy()->addDays(self::DATE_WINDOW)->toDateString();
        $pool = TaxCollection::unmatched()->whereBetween('paid_on', [$from, $to])->get(['id', 'bank', 'payment_reference', 'amount', 'paid_on'])->keyBy('id');
        $key = fn (string $bank, ?string $ref) => mb_strtolower(trim($bank)).'|'.mb_strtolower(trim((string) $ref));
        $matches = [];

        // 1. By reference
        $byRef = $pool->filter(fn ($c) => $c->payment_reference)->groupBy(fn ($c) => $key($c->bank, $c->payment_reference));
        foreach ($lines as $line) {
            if (! $line->reference || ! isset($byRef[$key($line->bank, $line->reference)])) {
                continue;
            }
            $cands = $byRef[$key($line->bank, $line->reference)]->filter(fn ($c) => $pool->has($c->id));
            $same = $cands->filter(fn ($c) => abs((float) $c->amount - (float) $line->amount) < 0.005);
            $ids = $same->count() >= 1 ? [$same->first()->id] : (abs($cands->sum('amount') - (float) $line->amount) < 0.005 && $cands->isNotEmpty() ? $cands->pluck('id')->all() : []);
            if ($ids) {
                $matches[$line->id] = $ids;
                $pool->forget($ids);
            }
        }

        // 2. By bank, amount and date, where only one receipt and one credit fit each other
        $rest = $lines->reject(fn ($l) => isset($matches[$l->id]));
        $fits = fn ($line, $c) => mb_strtolower(trim($c->bank)) === mb_strtolower(trim($line->bank)) && abs((float) $c->amount - (float) $line->amount) < 0.005
            && abs($c->paid_on->diffInDays($line->value_date, false)) <= self::DATE_WINDOW;
        foreach ($rest as $line) {
            $cands = $pool->filter(fn ($c) => $fits($line, $c));
            if ($cands->count() !== 1) {
                continue;
            }
            $c = $cands->first();
            if ($rest->filter(fn ($l) => ! isset($matches[$l->id]) && $fits($l, $c))->count() !== 1) {
                continue;
            }
            $matches[$line->id] = [$c->id];
            $pool->forget($c->id);
        }

        DB::transaction(function () use ($matches, $by) {
            foreach ($matches as $lineId => $ids) {
                TaxCollection::whereIn('id', $ids)->update(['bank_line_id' => $lineId, 'updated_at' => now()]);
                BankLine::whereKey($lineId)->update(['status' => BankLineStatus::Matched->value, 'matched_by' => $by->id, 'matched_at' => now(), 'updated_at' => now()]);
            }
        });
        if ($matches) {
            activity('revenue')->causedBy($by)->event('auto_matched')->withProperties(['credits' => count($matches)])->log('Matched '.count($matches).' bank credit(s) to receipts automatically');
        }

        return count($matches);
    }

    /** Matches a credit by hand to the receipts it pays: their total must equal the credit. @param int[] $ids */
    public function match(BankLine $line, array $ids, User $by): void
    {
        $this->mustManage($by);
        if ($line->status !== BankLineStatus::Unmatched) {
            throw ValidationException::withMessages(['receipts' => 'This credit is already '.mb_strtolower($line->status->label()).'.']);
        }
        $receipts = TaxCollection::unmatched()->whereIn('id', $ids)->get();
        if ($receipts->isEmpty() || $receipts->count() !== count(array_unique($ids))) {
            throw ValidationException::withMessages(['receipts' => 'Choose receipts that are not matched to another credit.']);
        }
        $total = round((float) $receipts->sum('amount'), 2);
        if (abs($total - (float) $line->amount) >= 0.005) {
            throw ValidationException::withMessages(['receipts' => 'The receipts chosen total ₦'.number_format($total, 2).'; the credit is ₦'.number_format((float) $line->amount, 2).'.']);
        }
        DB::transaction(function () use ($line, $receipts, $by) {
            TaxCollection::whereIn('id', $receipts->pluck('id'))->update(['bank_line_id' => $line->id, 'updated_at' => now()]);
            $line->forceFill(['status' => BankLineStatus::Matched, 'matched_by' => $by->id, 'matched_at' => now()])->save();
        });
        activity('revenue')->causedBy($by)->performedOn($line)->event('matched')->withProperties(['receipts' => $receipts->pluck('receipt_number')])
            ->log('Matched the credit of ₦'.number_format((float) $line->amount, 2).' ('.$line->bank.' '.$line->value_date->format('j M Y').') to '.$receipts->count().' receipt(s)');
    }

    /** Undoes a match or an exclusion. */
    public function unmatch(BankLine $line, User $by): void
    {
        $this->mustManage($by);
        DB::transaction(function () use ($line) {
            TaxCollection::where('bank_line_id', $line->id)->update(['bank_line_id' => null, 'updated_at' => now()]);
            $line->forceFill(['status' => BankLineStatus::Unmatched, 'excluded_reason' => null, 'matched_by' => null, 'matched_at' => null])->save();
        });
        activity('revenue')->causedBy($by)->performedOn($line)->event('unmatched')
            ->log('Unmatched the credit of ₦'.number_format((float) $line->amount, 2).' ('.$line->bank.' '.$line->value_date->format('j M Y').')');
    }

    /** A credit that is not revenue (a transfer, a reversal…). */
    public function exclude(BankLine $line, string $reason, User $by): void
    {
        $this->mustManage($by);
        if ($line->status !== BankLineStatus::Unmatched) {
            throw ValidationException::withMessages(['reason' => 'Only an unmatched credit is marked as not revenue.']);
        }
        $line->forceFill(['status' => BankLineStatus::Excluded, 'excluded_reason' => $reason, 'matched_by' => $by->id, 'matched_at' => now()])->save();
        activity('revenue')->causedBy($by)->performedOn($line)->event('excluded')->withProperties(['reason' => $reason])
            ->log('Marked the credit of ₦'.number_format((float) $line->amount, 2).' ('.$line->bank.' '.$line->value_date->format('j M Y').') as not revenue: '.$reason);
    }

    /**
     * Totals for a period: receipts (matched, unmatched) and bank credits (matched, unmatched, not revenue).
     *
     * @param  int[]|null  $officeIds  receipts only; bank credits are not by office
     */
    public function summary(string $from, string $to, ?array $officeIds = null): array
    {
        $r = TaxCollection::query()->toBase()->whereBetween('paid_on', [$from, $to])
            ->when($officeIds !== null, fn ($q) => $q->whereIn('revenue_centre_id', $officeIds ?: [0]))
            ->selectRaw('count(*) as n, coalesce(sum(amount),0) as total, coalesce(sum(case when bank_line_id is null then amount else 0 end),0) as unmatched, sum(case when bank_line_id is null then 1 else 0 end) as n_unmatched')
            ->first();
        $b = BankLine::query()->toBase()->whereBetween('value_date', [$from, $to])->selectRaw('status, count(*) as n, coalesce(sum(amount),0) as total')->groupBy('status')->get()->keyBy('status');

        return [
            'receipts' => (int) $r->n, 'receipts_total' => round((float) $r->total, 2), 'receipts_unmatched' => (int) $r->n_unmatched, 'receipts_unmatched_total' => round((float) $r->unmatched, 2),
            'credits' => (int) $b->sum('n'), 'credits_total' => round((float) $b->sum('total'), 2),
            'credits_unmatched' => (int) ($b['unmatched']->n ?? 0), 'credits_unmatched_total' => round((float) ($b['unmatched']->total ?? 0), 2),
            'credits_excluded_total' => round((float) ($b['excluded']->total ?? 0), 2),
        ];
    }

    /** Credits and receipts still unmatched after the grace days (for reminders). @return array{credits: int, credits_total: float, receipts: int, receipts_total: float} */
    public function stale(int $days): array
    {
        $before = today()->subDays($days)->toDateString();
        $c = BankLine::where('status', BankLineStatus::Unmatched->value)->where('value_date', '<', $before)->selectRaw('count(*) as n, coalesce(sum(amount),0) as t')->toBase()->first();
        $r = TaxCollection::unmatched()->where('paid_on', '<', $before)->selectRaw('count(*) as n, coalesce(sum(amount),0) as t')->toBase()->first();

        return ['credits' => (int) $c->n, 'credits_total' => round((float) $c->t, 2), 'receipts' => (int) $r->n, 'receipts_total' => round((float) $r->t, 2)];
    }

    public static function canManage(User $user): bool
    {
        return $user->isEc() || $user->canManageRevenue();
    }

    private function mustManage(User $by): void
    {
        if (! self::canManage($by)) {
            throw new AuthorizationException('Revenue Accounting imports and matches collections.');
        }
    }
}
