<?php

namespace App\Http\Controllers\Revenue;

use App\Enums\BankLineStatus;
use App\Http\Controllers\Controller;
use App\Models\BankLine;
use App\Models\BankStatement;
use App\Models\TaxCollection;
use App\Services\TaxAdmin\ReconciliationService;
use App\Support\CsvReader;
use App\Support\RevenueAccess;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Bank reconciliation: collecting banks' statements against the platform's receipts. */
class BankController extends Controller
{
    public const MAX_ROWS = 5000;

    public function __construct(private ReconciliationService $service) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless($this->seesAll($user), 403);
        $filters = $request->validate([
            'status' => ['nullable', Rule::enum(BankLineStatus::class)], 'bank' => ['nullable', 'string', 'max:60'], 'q' => ['nullable', 'string', 'max:100'],
            'from' => ['nullable', 'date'], 'to' => ['nullable', 'date'],
        ]);
        $from = CarbonImmutable::parse($filters['from'] ?? today()->startOfMonth())->toDateString();
        $to = CarbonImmutable::parse($filters['to'] ?? today())->toDateString();
        $lines = BankLine::withCount('collections')->whereBetween('value_date', [$from, $to])
            ->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($filters['bank'] ?? null, fn ($q, $b) => $q->where('bank', $b))
            ->when($filters['q'] ?? null, fn ($q, $t) => $q->where(fn ($w) => $w->where('reference', 'like', "%{$t}%")->orWhere('narration', 'like', "%{$t}%")))
            ->orderByDesc('value_date')->orderBy('id')->paginate(50)->withQueryString();

        return view('revenue.bank.index', [
            'lines' => $lines, 'filters' => ['from' => $from, 'to' => $to] + $filters, 'statuses' => BankLineStatus::options(),
            'banks' => BankLine::distinct()->orderBy('bank')->pluck('bank'), 'summary' => $this->service->summary($from, $to),
            'statements' => BankStatement::with('importer')->latest('id')->limit(8)->get(), 'canManage' => ReconciliationService::canManage($user),
        ]);
    }

    public function show(Request $request, BankLine $line): View
    {
        $user = $request->user();
        abort_unless($this->seesAll($user), 403);
        $line->load('statement', 'collections.taxHead', 'collections.office', 'matcher');
        $candidates = collect();
        if ($line->status === BankLineStatus::Unmatched) {
            $window = ReconciliationService::DATE_WINDOW + 7;
            $candidates = TaxCollection::unmatched()->with('taxHead', 'office')
                ->whereBetween('paid_on', [$line->value_date->copy()->subDays($window + 23)->toDateString(), $line->value_date->copy()->addDays($window)->toDateString()])
                ->where(fn ($q) => $q->where('bank', $line->bank)->when($line->reference, fn ($w, $r) => $w->orWhere('payment_reference', $r)))
                ->orderByRaw('abs(amount - ?)', [(float) $line->amount])->limit(60)->get();
        }

        return view('revenue.bank.show', ['line' => $line, 'candidates' => $candidates, 'canManage' => ReconciliationService::canManage($user)]);
    }

    public function match(Request $request, BankLine $line): RedirectResponse
    {
        $data = $request->validate(['receipts' => ['required', 'array', 'min:1'], 'receipts.*' => ['integer']], ['receipts.required' => 'Tick the receipts this credit pays.']);
        $this->service->match($line, $data['receipts'], $request->user());

        return redirect()->route('revenue.bank.index', ['status' => 'unmatched'])->with('status', 'Credit matched.');
    }

    public function unmatch(Request $request, BankLine $line): RedirectResponse
    {
        $this->service->unmatch($line, $request->user());

        return back()->with('status', 'The credit is unmatched again.');
    }

    public function exclude(Request $request, BankLine $line): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $this->service->exclude($line, $data['reason'], $request->user());

        return redirect()->route('revenue.bank.index', ['status' => 'unmatched'])->with('status', 'Marked as not revenue.');
    }

    public function autoMatch(Request $request): RedirectResponse
    {
        $n = $this->service->autoMatch($request->user());

        return back()->with('status', $n ? $n.' credit(s) matched to receipts.' : 'No more credits could be matched automatically. Match the rest by hand.');
    }

    public function importForm(Request $request): View
    {
        abort_unless(ReconciliationService::canManage($request->user()), 403);

        return view('revenue.bank.import', ['columns' => ReconciliationService::STATEMENT_COLUMNS, 'banks' => BankStatement::distinct()->orderBy('bank')->get(['bank', 'account'])]);
    }

    public function template(Request $request): StreamedResponse
    {
        abort_unless(ReconciliationService::canManage($request->user()), 403);

        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ReconciliationService::STATEMENT_COLUMNS);
            fputcsv($out, [today()->subDay()->toDateString(), 'TRF-000001', 'Sample Payer Ltd DA 2026', '250000.00']);
            fclose($out);
        }, 'bank-statement-template.csv', ['Content-Type' => 'text/csv']);
    }

    public function import(Request $request): RedirectResponse|View
    {
        abort_unless(ReconciliationService::canManage($request->user()), 403);
        $data = $request->validate([
            'bank' => ['required', 'string', 'max:60'], 'account' => ['required', 'string', 'max:30'],
            'file' => ['required', 'file', 'max:8192', 'mimes:csv,txt', 'mimetypes:text/csv,text/plain,application/csv,application/vnd.ms-excel'],
        ]);
        [$rows, $headerError] = CsvReader::read($request->file('file')->getRealPath(), ['value_date', 'amount'], self::MAX_ROWS);
        if ($headerError) {
            return back()->withInput()->withErrors(['file' => $headerError]);
        }
        if (! $rows || count($rows) > self::MAX_ROWS) {
            return back()->withInput()->withErrors(['file' => $rows ? 'Import at most '.number_format(self::MAX_ROWS).' lines per file.' : 'The file has no data rows.']);
        }
        $r = $this->service->importStatement($data['bank'], $data['account'], $rows, $request->file('file')->getClientOriginalName(), $request->user());
        if ($r['errors']) {
            return view('hr.import.errors', ['errors_by_line' => $r['errors'], 'total' => count($rows), 'back' => route('revenue.bank.import')]);
        }
        $matched = $r['created'] ? $this->service->autoMatch($request->user()) : 0;

        return redirect()->route('revenue.bank.index', $r['statement'] ? ['from' => $r['statement']->period_from->toDateString(), 'to' => $r['statement']->period_to->toDateString()] : [])
            ->with('status', $r['created'].' credit(s) imported'.($r['skipped'] ? ', '.$r['skipped'].' already imported' : '').($r['debits'] ? ', '.$r['debits'].' debit(s) left out' : '').'. '.$matched.' matched automatically.');
    }

    private function seesAll($user): bool
    {
        return RevenueAccess::centreIds($user) === null;
    }
}
