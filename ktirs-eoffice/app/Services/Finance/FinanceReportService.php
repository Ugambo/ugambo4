<?php

namespace App\Services\Finance;

use App\Enums\BudgetCategory;
use App\Enums\DocumentType;
use App\Enums\PaymentStatus;
use App\Models\BudgetLine;
use App\Models\Directorate;
use App\Models\Document;
use App\Models\Payment;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Finance reports, each built as ['title', 'intro', 'tables' => [...]] for the screen and the
 * CSV and PDF exports. Filters: year; from and to (dates); department (id, or 'agency');
 * category; departments (ids in view, null = everything).
 */
class FinanceReportService
{
    public const REPORTS = [
        'budget' => ['Budget performance', 'For each budget line: the approved budget, changes during the year, what is committed and paid, and what is left.'],
        'departments' => ['Spending by department', 'Each department\'s revised budget, commitments, payments and balance, and the same by category.'],
        'payments' => ['Payments register', 'Every payment made in the period, with deductions at source and the net paid.'],
        'outstanding' => ['Vouchers waiting for payment', 'Approved payment vouchers not yet paid in full, oldest first.'],
        'deductions' => ['Deductions to remit', 'Withholding tax, VAT and stamp duty deducted from payments in the period, by month and by payment.'],
        'monthly' => ['Monthly spending', 'What was paid each month of the year by category, against the revised budget.'],
    ];

    public function __construct(private BudgetService $budget) {}

    public function build(string $report, array $f): array
    {
        [$title, $intro] = self::REPORTS[$report];

        return ['title' => $title, 'intro' => $intro] + match ($report) {
            'budget' => $this->budgetPerformance($f),
            'departments' => $this->departments($f),
            'payments' => $this->payments($f),
            'outstanding' => $this->outstanding($f),
            'deductions' => $this->deductions($f),
            'monthly' => $this->monthly($f),
        };
    }

    private function budgetPerformance(array $f): array
    {
        $lines = $this->lines($f);
        $fig = $this->budget->figures($lines->pluck('id'), $f['year']);
        $rows = $lines->map(fn (BudgetLine $l) => [
            ['text' => $l->code, 'url' => route('finance.budget.show', [$l, 'year' => $f['year']])], $l->name, $l->directorate?->abbreviation ?? 'Agency-wide', $l->category->label(),
            self::money($fig[$l->id]['allocation']), self::money($fig[$l->id]['adjustments']), self::money($fig[$l->id]['revised']),
            self::money($fig[$l->id]['committed']), self::money($fig[$l->id]['paid']), self::money($fig[$l->id]['available']),
            self::percent($fig[$l->id]['paid'], $fig[$l->id]['revised']),
        ])->all();
        $t = fn ($k) => collect($fig)->sum($k);

        return ['tables' => [[
            'title' => 'Budget lines, '.$f['year'], 'rows' => $rows,
            'columns' => [['Code', 'left'], ['Line', 'left'], ['Department', 'left'], ['Category', 'left'], ['Approved', 'right'], ['Changes', 'right'], ['Revised', 'right'],
                ['Committed', 'right'], ['Paid', 'right'], ['Available', 'right'], ['Used', 'right']],
            'foot' => $rows ? ['', 'Total', '', '', self::money($t('allocation')), self::money($t('adjustments')), self::money($t('revised')), self::money($t('committed')), self::money($t('paid')), self::money($t('available')), self::percent($t('paid'), $t('revised'))] : null,
            'note' => 'Committed: approved vouchers not yet paid. Available = revised − committed − paid. Used = paid ÷ revised.',
        ]]];
    }

    private function departments(array $f): array
    {
        $lines = $this->lines($f);
        $fig = $this->budget->figures($lines->pluck('id'), $f['year']);
        $group = fn (Collection $ls) => ['revised' => $ls->sum(fn ($l) => $fig[$l->id]['revised']), 'committed' => $ls->sum(fn ($l) => $fig[$l->id]['committed']),
            'paid' => $ls->sum(fn ($l) => $fig[$l->id]['paid']), 'available' => $ls->sum(fn ($l) => $fig[$l->id]['available'])];
        $row = fn (string $name, array $g) => [$name, self::money($g['revised']), self::money($g['committed']), self::money($g['paid']), self::money($g['available']), self::percent($g['paid'], $g['revised'])];

        $byDept = $lines->groupBy(fn ($l) => $l->directorate?->name ?? 'Agency-wide')->sortKeys()->map(fn ($ls, $name) => $row($name, $group($ls)))->values()->all();
        $byCat = collect(BudgetCategory::cases())->map(fn ($c) => $row($c->label(), $group($lines->filter(fn ($l) => $l->category === $c))))->all();
        $all = $group($lines);
        $cols = [['', 'left'], ['Revised budget', 'right'], ['Committed', 'right'], ['Paid', 'right'], ['Available', 'right'], ['Used', 'right']];

        return ['tables' => [
            ['title' => 'By department', 'columns' => array_replace($cols, [0 => ['Department', 'left']]), 'rows' => $byDept, 'foot' => $row('Total', $all)],
            ['title' => 'By category', 'columns' => array_replace($cols, [0 => ['Category', 'left']]), 'rows' => $byCat, 'foot' => $row('Total', $all)],
        ]];
    }

    private function payments(array $f): array
    {
        $payments = $this->paymentQuery($f)->with('voucher.directorate', 'line')->orderBy('paid_on')->orderBy('id')->get();
        $rows = $payments->map(fn (Payment $p) => [
            $p->paid_on->format('j M Y'), ['text' => $p->number, 'url' => route('finance.payments.show', $p)], $p->voucher->reference, $p->payee_name,
            $p->voucher->directorate?->abbreviation ?? '—', $p->line?->code ?? '—', $p->method->label(), $p->transaction_reference ?? '',
            self::money($p->gross_amount), self::money($p->deductions()), self::money($p->net_amount),
        ])->all();

        return ['tables' => [[
            'title' => 'Payments', 'rows' => $rows,
            'columns' => [['Date', 'left'], ['Payment', 'left'], ['Voucher', 'left'], ['Payee', 'left'], ['Department', 'left'], ['Line', 'left'], ['Method', 'left'], ['Reference', 'left'],
                ['Gross', 'right'], ['Deductions', 'right'], ['Net paid', 'right']],
            'foot' => $rows ? ['Total', count($rows).' payment(s)', '', '', '', '', '', '', self::money($payments->sum('gross_amount')), self::money($payments->sum(fn ($p) => $p->deductions())), self::money($payments->sum('net_amount'))] : null,
            'note' => 'Reversed payments are left out.',
        ]]];
    }

    private function outstanding(array $f): array
    {
        $vouchers = Document::where('type', DocumentType::Voucher->value)->whereIn('pay_status', [PaymentStatus::Awaiting->value, PaymentStatus::PartPaid->value])
            ->when($f['departments'] !== null, fn ($q) => $q->whereIn('directorate_id', $f['departments'] ?: [0]))
            ->when(ctype_digit((string) ($f['department'] ?? '')), fn ($q) => $q->where('directorate_id', (int) $f['department']))
            ->when(($f['department'] ?? '') === 'agency', fn ($q) => $q->whereHas('budgetLine', fn ($l) => $l->whereNull('directorate_id')))
            ->when($f['category'] ?? null, fn ($q, $c) => $q->whereHas('budgetLine', fn ($l) => $l->where('category', $c)))
            ->with('directorate', 'budgetLine')->withSum(['payments as paid_sum' => fn ($q) => $q->whereNull('reversed_at')], 'gross_amount')
            ->orderBy('approved_at')->get();
        $rows = $vouchers->map(fn (Document $v) => [
            ['text' => $v->reference, 'url' => route('documents.show', $v)], $v->approved_at?->format('j M Y') ?? '', (int) $v->approved_at?->startOfDay()->diffInDays(today()),
            $v->meta['payee_name'] ?? '', $v->directorate?->abbreviation ?? '—', $v->budgetLine?->code ?? '—',
            self::money($v->total_amount), self::money($v->paid_sum), self::money((float) $v->total_amount - (float) $v->paid_sum),
        ])->all();

        return ['tables' => [[
            'title' => 'As at '.now()->format('j M Y'), 'rows' => $rows,
            'columns' => [['Voucher', 'left'], ['Approved', 'left'], ['Days waiting', 'right'], ['Payee', 'left'], ['Department', 'left'], ['Line', 'left'],
                ['Amount', 'right'], ['Paid', 'right'], ['Still to pay', 'right']],
            'foot' => $rows ? ['Total', count($rows).' voucher(s)', '', '', '', '', self::money($vouchers->sum('total_amount')), self::money($vouchers->sum('paid_sum')),
                self::money($vouchers->sum('total_amount') - $vouchers->sum('paid_sum'))] : null,
        ]]];
    }

    private function deductions(array $f): array
    {
        $payments = $this->paymentQuery($f)->where(fn ($q) => $q->where('wht', '>', 0)->orWhere('vat', '>', 0)->orWhere('stamp_duty', '>', 0)->orWhere('other_deductions', '>', 0))
            ->orderBy('paid_on')->orderBy('id')->get();
        $sum = fn (Collection $ps) => [self::money($ps->sum('wht')), self::money($ps->sum('vat')), self::money($ps->sum('stamp_duty')), self::money($ps->sum('other_deductions')), self::money($ps->sum(fn ($p) => $p->deductions()))];
        $byMonth = $payments->groupBy(fn ($p) => $p->paid_on->format('Y-m'))->map(fn ($ps, $ym) => [CarbonImmutable::createFromFormat('Y-m-d', $ym.'-01')->format('F Y'), ...$sum($ps)])->values()->all();
        $detail = $payments->map(fn (Payment $p) => [$p->paid_on->format('j M Y'), ['text' => $p->number, 'url' => route('finance.payments.show', $p)], $p->payee_name,
            self::money($p->gross_amount), self::money($p->wht), self::money($p->vat), self::money($p->stamp_duty), self::money($p->other_deductions)])->all();

        return ['tables' => [
            ['title' => 'By month', 'rows' => $byMonth, 'columns' => [['Month', 'left'], ['WHT', 'right'], ['VAT', 'right'], ['Stamp duty', 'right'], ['Other', 'right'], ['Total', 'right']],
                'foot' => $byMonth ? ['Total', ...$sum($payments)] : null, 'note' => 'Remit WHT and stamp duty to the relevant tax authority and VAT to FIRS, as the law requires.'],
            ['title' => 'By payment', 'rows' => $detail, 'columns' => [['Date', 'left'], ['Payment', 'left'], ['Payee', 'left'], ['Gross', 'right'], ['WHT', 'right'], ['VAT', 'right'], ['Stamp duty', 'right'], ['Other', 'right']],
                'foot' => null],
        ]];
    }

    private function monthly(array $f): array
    {
        $lines = $this->lines($f);
        $fig = $this->budget->figures($lines->pluck('id'), $f['year']);
        $revised = collect($fig)->sum('revised');
        $catOf = $lines->mapWithKeys(fn ($l) => [$l->id => $l->category->value]);
        $payments = Payment::standing()->whereIn('budget_line_id', $lines->pluck('id')->all() ?: [0])
            ->whereBetween('paid_on', ["{$f['year']}-01-01", "{$f['year']}-12-31"])->get(['budget_line_id', 'paid_on', 'gross_amount']);
        $run = 0.0;
        $rows = [];
        foreach (range(1, 12) as $m) {
            $month = $payments->filter(fn ($p) => (int) $p->paid_on->format('n') === $m);
            $by = fn (BudgetCategory $c) => (float) $month->filter(fn ($p) => ($catOf[$p->budget_line_id] ?? null) === $c->value)->sum('gross_amount');
            $total = (float) $month->sum('gross_amount');
            $run += $total;
            $rows[] = [CarbonImmutable::create($f['year'], $m, 1)->format('F'), self::money($by(BudgetCategory::Personnel)), self::money($by(BudgetCategory::Overhead)),
                self::money($by(BudgetCategory::Capital)), self::money($total), self::money($run), self::percent($run, $revised)];
        }

        return ['tables' => [[
            'title' => $f['year'].': revised budget '.self::money($revised), 'rows' => $rows,
            'columns' => [['Month', 'left'], ['Personnel', 'right'], ['Overhead', 'right'], ['Capital', 'right'], ['Total paid', 'right'], ['Paid to date', 'right'], ['Of revised budget', 'right']],
            'foot' => ['Year', self::money($payments->filter(fn ($p) => ($catOf[$p->budget_line_id] ?? null) === 'personnel')->sum('gross_amount')),
                self::money($payments->filter(fn ($p) => ($catOf[$p->budget_line_id] ?? null) === 'overhead')->sum('gross_amount')),
                self::money($payments->filter(fn ($p) => ($catOf[$p->budget_line_id] ?? null) === 'capital')->sum('gross_amount')), self::money($run), '', self::percent($run, $revised)],
        ]]];
    }

    /** @return Collection<int, BudgetLine> */
    private function lines(array $f): Collection
    {
        return BudgetLine::with('directorate')
            ->when($f['departments'] !== null, fn ($q) => $q->whereIn('directorate_id', $f['departments'] ?: [0]))
            ->when(($f['department'] ?? '') === 'agency', fn ($q) => $q->whereNull('directorate_id'))
            ->when(ctype_digit((string) ($f['department'] ?? '')), fn ($q) => $q->where('directorate_id', (int) $f['department']))
            ->when($f['category'] ?? null, fn ($q, $c) => $q->where('category', $c))
            ->ordered()->get()
            ->sortBy(fn ($l) => [$l->directorate?->name ?? '', $l->category->value, $l->code])->values();
    }

    private function paymentQuery(array $f): Builder
    {
        return Payment::standing()->whereBetween('paid_on', [$f['from']->toDateString(), $f['to']->toDateString()])
            ->when($f['departments'] !== null, fn ($q) => $q->whereHas('voucher', fn ($v) => $v->whereIn('directorate_id', $f['departments'] ?: [0])))
            ->when(ctype_digit((string) ($f['department'] ?? '')), fn ($q) => $q->whereHas('voucher', fn ($v) => $v->where('directorate_id', (int) $f['department'])))
            ->when(($f['department'] ?? '') === 'agency', fn ($q) => $q->whereHas('line', fn ($l) => $l->whereNull('directorate_id')))
            ->when($f['category'] ?? null, fn ($q, $c) => $q->whereHas('line', fn ($l) => $l->where('category', $c)));
    }

    public static function departmentOptions(?array $ids): array
    {
        $opts = $ids === null ? ['agency' => 'Agency-wide lines'] : [];

        return $opts + Directorate::when($ids !== null, fn ($q) => $q->whereIn('id', $ids ?: [0]))->orderBy('name')->pluck('name', 'id')->all();
    }

    public static function money(float|string|null $amount): string
    {
        return number_format((float) $amount, 2);
    }

    public static function percent(float $actual, float $of): string
    {
        return $of > 0 ? number_format($actual / $of * 100, 1).'%' : '—';
    }
}
