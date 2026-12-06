<?php

namespace App\Http\Controllers\Finance;

use App\Enums\BudgetAdjustmentKind;
use App\Enums\BudgetCategory;
use App\Enums\DocumentType;
use App\Http\Controllers\Controller;
use App\Models\BudgetLine;
use App\Models\Directorate;
use App\Models\Document;
use App\Models\Payment;
use App\Services\Finance\BudgetService;
use App\Support\CsvReader;
use App\Support\FinanceAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The budget: lines, appropriations, supplementary budgets, reductions, virements, and import from Excel (CSV). */
class BudgetController extends Controller
{
    private const MAX_ROWS = 3000;

    public function __construct(private BudgetService $budget) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->canSeeFinance(), 403);
        $filters = $request->validate([
            'year' => ['nullable', 'integer', 'min:2000', 'max:2100'], 'department' => ['nullable', 'string', 'max:10'],
            'category' => ['nullable', Rule::enum(BudgetCategory::class)],
        ]);
        $year = (int) ($filters['year'] ?? now()->year);
        $ids = FinanceAccess::directorateIds($user);

        $lines = BudgetLine::with('directorate')
            ->when($ids !== null, fn ($q) => $q->whereIn('directorate_id', $ids ?: [0]))
            ->when(($filters['department'] ?? '') === 'agency', fn ($q) => $q->whereNull('directorate_id'))
            ->when(ctype_digit((string) ($filters['department'] ?? '')), fn ($q) => $q->where('directorate_id', (int) $filters['department']))
            ->when($filters['category'] ?? null, fn ($q, $c) => $q->where('category', $c))
            ->ordered()->get();
        $figures = $this->budget->figures($lines->pluck('id'), $year);
        $sum = fn (string $k) => collect($figures)->sum($k);

        return view('finance.budget.index', [
            'year' => $year, 'filters' => $filters, 'lines' => $lines, 'figures' => $figures,
            'totals' => ['allocation' => $sum('allocation'), 'revised' => $sum('revised'), 'committed' => $sum('committed'), 'paid' => $sum('paid'), 'available' => $sum('available')],
            'departments' => Directorate::when($ids !== null, fn ($q) => $q->whereIn('id', $ids ?: [0]))->orderBy('name')->get(['id', 'name', 'abbreviation']),
            'categories' => BudgetCategory::options(),
            'canEdit' => $user->canManageFinance(),
        ]);
    }

    public function show(Request $request, BudgetLine $line): View
    {
        $user = $request->user();
        $this->authorizeLine($request, $line);
        $year = (int) ($request->validate(['year' => ['nullable', 'integer', 'min:2000', 'max:2100']])['year'] ?? now()->year);
        $line->load('directorate');

        return view('finance.budget.show', [
            'line' => $line, 'year' => $year, 'f' => $this->budget->line($line, $year),
            'adjustments' => $line->adjustments()->where('year', $year)->with('recorder')->get(),
            'vouchers' => Document::where('type', DocumentType::Voucher->value)->where('budget_line_id', $line->id)
                ->whereNotNull('approved_at')->whereBetween('approved_at', ["{$year}-01-01 00:00:00", "{$year}-12-31 23:59:59"])
                ->withSum(['payments as paid_sum' => fn ($q) => $q->whereNull('reversed_at')], 'gross_amount')->orderByDesc('approved_at')->get(),
            'payments' => Payment::where('budget_line_id', $line->id)->whereBetween('paid_on', ["{$year}-01-01", "{$year}-12-31"])->with('voucher')->orderByDesc('paid_on')->get(),
            'otherLines' => $user->canManageFinance() ? BudgetLine::active()->whereKeyNot($line->id)->with('directorate')->ordered()->get() : collect(),
            'canEdit' => $user->canManageFinance(),
        ]);
    }

    public function storeLine(Request $request): RedirectResponse
    {
        abort_unless($request->user()->canManageFinance(), 403);
        $data = $this->lineData($request);
        $line = BudgetLine::create($data);
        if ($request->filled('amount')) {
            $this->budget->setAllocation($line, (int) $request->integer('year', now()->year), (float) $request->input('amount'), $request->user());
        }

        return redirect()->route('finance.budget.show', $line)->with('status', 'Budget line added.');
    }

    public function updateLine(Request $request, BudgetLine $line): RedirectResponse
    {
        abort_unless($request->user()->canManageFinance(), 403);
        $line->update($this->lineData($request, $line));

        return back()->with('status', 'Budget line saved.');
    }

    public function allocate(Request $request, BudgetLine $line): RedirectResponse
    {
        abort_unless($request->user()->canManageFinance(), 403);
        $data = $request->validate(['year' => ['required', 'integer', 'min:2000', 'max:2100'], 'amount' => ['required', 'numeric', 'min:0', 'max:99999999999999']]);
        $this->budget->setAllocation($line, (int) $data['year'], (float) $data['amount'], $request->user());
        activity('finance')->causedBy($request->user())->performedOn($line)->event('budget')
            ->log('Set the '.$data['year'].' budget of '.$line->label().' to '.BudgetService::naira($data['amount']));

        return back()->with('status', 'Budget for '.$data['year'].' saved.');
    }

    public function adjust(Request $request, BudgetLine $line): RedirectResponse
    {
        abort_unless($request->user()->canManageFinance(), 403);
        $data = $request->validate([
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'kind' => ['required', 'in:supplementary,reduction,virement'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:99999999999999'],
            'to_line_id' => ['required_if:kind,virement', 'nullable', 'integer', 'exists:budget_lines,id'],
            'reference' => ['required', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:500'],
        ], ['reference.required' => 'Give the approval reference (the EC\'s approval or the memo number).', 'to_line_id.required_if' => 'Choose the line to move the budget to.']);

        if ($data['kind'] === 'virement') {
            $this->budget->virement($line, BudgetLine::findOrFail($data['to_line_id']), (int) $data['year'], (float) $data['amount'], $data['reference'], $data['note'] ?? null, $request->user());
        } else {
            $this->budget->adjust($line, (int) $data['year'], BudgetAdjustmentKind::from($data['kind']), (float) $data['amount'], $data['reference'], $data['note'] ?? null, $request->user());
        }

        return back()->with('status', 'Budget changed.');
    }

    public function importForm(Request $request): View
    {
        abort_unless($request->user()->canManageFinance(), 403);

        return view('finance.budget.import', ['categories' => BudgetCategory::options()]);
    }

    /** Every line, with this year's appropriation, ready to change in Excel and import again. */
    public function template(Request $request): StreamedResponse
    {
        abort_unless($request->user()->canManageFinance(), 403);
        $year = (int) $request->integer('year', now()->year);

        return response()->streamDownload(function () use ($year) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['code', 'name', 'category', 'department_code', 'year', 'amount']);
            $lines = BudgetLine::active()->with(['directorate', 'allocations' => fn ($q) => $q->where('year', $year)])->ordered()->get();
            foreach ($lines as $l) {
                $a = $l->allocations->first();
                fputcsv($out, [$l->code, CsvReader::safe($l->name), $l->category->value, $l->directorate?->abbreviation ?? '', $year, $a ? number_format((float) $a->amount, 2, '.', '') : '']);
            }
            fclose($out);
        }, 'budget-'.$year.'.csv', ['Content-Type' => 'text/csv']);
    }

    public function import(Request $request): RedirectResponse|View
    {
        $user = $request->user();
        abort_unless($user->canManageFinance(), 403);
        $request->validate(['file' => ['required', 'file', 'max:4096', 'mimes:csv,txt', 'mimetypes:text/csv,text/plain,application/csv,application/vnd.ms-excel']]);
        [$rows, $headerError] = CsvReader::read($request->file('file')->getRealPath(), ['code', 'name', 'category', 'year', 'amount'], self::MAX_ROWS);
        if ($headerError) {
            return back()->withErrors(['file' => $headerError]);
        }
        if (! $rows) {
            return back()->withErrors(['file' => 'The file has no data rows.']);
        }
        if (count($rows) > self::MAX_ROWS) {
            return back()->withErrors(['file' => 'Import at most '.self::MAX_ROWS.' rows per file.']);
        }

        $departments = Directorate::pluck('id', 'abbreviation')->mapWithKeys(fn ($id, $code) => [strtoupper($code) => $id]);
        $errors = [];
        $prepared = [];
        foreach ($rows as $i => $row) {
            $problems = [];
            $code = trim($row['code'] ?? '');
            $category = strtolower(trim($row['category'] ?? ''));
            $deptCode = strtoupper(trim($row['department_code'] ?? ''));
            $year = (int) ($row['year'] ?? 0);
            $amountText = str_replace([',', '₦', ' '], '', (string) ($row['amount'] ?? ''));
            if ($code === '' || strlen($code) > 30) {
                $problems[] = 'code is required (at most 30 characters)';
            }
            if (trim($row['name'] ?? '') === '') {
                $problems[] = 'name is required';
            }
            if (! BudgetCategory::tryFrom($category)) {
                $problems[] = 'category must be one of: '.implode(', ', array_keys(BudgetCategory::options()));
            }
            if ($deptCode !== '' && ! isset($departments[$deptCode])) {
                $problems[] = 'department_code "'.$deptCode.'" is not a department (leave it blank for an agency-wide line)';
            }
            if ($year < 2000 || $year > 2100) {
                $problems[] = 'year must be like '.now()->year;
            }
            if ($amountText !== '' && (! is_numeric($amountText) || (float) $amountText < 0)) {
                $problems[] = 'amount must be a number';
            }
            $problems ? $errors[$i + 2] = $problems : $prepared[$i + 2] = [$code, trim($row['name']), $category, $departments[$deptCode] ?? null, $year, $amountText === '' ? null : (float) $amountText];
        }
        if ($errors) {
            return view('hr.import.errors', ['errors_by_line' => $errors, 'total' => count($rows), 'back' => route('finance.budget.import')]);
        }

        $added = 0;
        try {
            DB::transaction(function () use ($prepared, $user, &$added) {
                foreach ($prepared as $lineNo => [$code, $name, $category, $deptId, $year, $amount]) {
                    $line = BudgetLine::where('code', $code)->where('directorate_id', $deptId)->first();
                    if (! $line) {
                        $line = BudgetLine::create(['code' => $code, 'name' => $name, 'category' => $category, 'directorate_id' => $deptId, 'is_active' => true]);
                        $added++;
                    } else {
                        $line->update(['name' => $name, 'category' => $category]);
                    }
                    if ($amount !== null) {
                        try {
                            $this->budget->setAllocation($line, $year, $amount, $user);
                        } catch (ValidationException $e) {
                            throw ValidationException::withMessages(['file' => 'Line '.$lineNo.' ('.$code.'): '.collect($e->errors())->flatten()->first()]);
                        }
                    }
                }
            });
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }
        activity('finance')->causedBy($user)->event('import')->withProperties(['rows' => count($prepared), 'added' => $added])->log('Imported the budget from CSV');

        return redirect()->route('finance.budget.index')->with('status', count($prepared).' budget row(s) imported, '.$added.' new line(s).');
    }

    private function authorizeLine(Request $request, BudgetLine $line): void
    {
        $ids = FinanceAccess::directorateIds($request->user());
        abort_unless($ids === null || in_array((int) $line->directorate_id, $ids, true), 403);
    }

    private function lineData(Request $request, ?BudgetLine $line = null): array
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:30', Rule::unique('budget_lines', 'code')->where('directorate_id', $request->input('directorate_id') ?: null)->ignore($line)],
            'name' => ['required', 'string', 'max:150'],
            'category' => ['required', Rule::enum(BudgetCategory::class)],
            'directorate_id' => ['nullable', 'integer', 'exists:directorates,id'],
            'year' => ['nullable', 'integer', 'min:2000', 'max:2100'],
            'amount' => ['nullable', 'numeric', 'min:0', 'max:99999999999999'],
        ], ['code.unique' => 'This department already has a line with that code.']);

        return ['code' => trim($data['code']), 'name' => $data['name'], 'category' => $data['category'], 'directorate_id' => $data['directorate_id'] ?? null,
            'is_active' => $line ? $request->boolean('is_active') : true];
    }
}
