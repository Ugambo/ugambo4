<?php

namespace App\Http\Controllers\Revenue;

use App\Http\Controllers\Controller;
use App\Models\RevenueCentre;
use App\Models\TaxCollection;
use App\Models\TaxHead;
use App\Services\TaxAdmin\ReconciliationService;
use App\Support\CsvReader;
use App\Support\RevenueAccess;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Collections: receipts imported from the payment platform, by tax, office and MDA. */
class CollectionController extends Controller
{
    public const MAX_ROWS = 5000;

    public function __construct(private ReconciliationService $service) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->canSeeRevenue(), 403);
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'], 'head' => ['nullable', 'integer'], 'office' => ['nullable', 'integer'], 'mda' => ['nullable', 'string', 'max:120'],
            'from' => ['nullable', 'date'], 'to' => ['nullable', 'date'], 'match' => ['nullable', 'in:matched,unmatched'],
        ]);
        $from = CarbonImmutable::parse($filters['from'] ?? today()->startOfMonth())->toDateString();
        $to = CarbonImmutable::parse($filters['to'] ?? today())->toDateString();
        $query = RevenueAccess::scope(TaxCollection::query(), $user)->whereBetween('paid_on', [$from, $to])
            ->when($filters['q'] ?? null, fn ($q, $t) => $q->where(fn ($w) => $w->where('receipt_number', 'like', "%{$t}%")->orWhere('payer_name', 'like', "%{$t}%")
                ->orWhere('tin', 'like', "%{$t}%")->orWhere('payment_reference', 'like', "%{$t}%")))
            ->when($filters['head'] ?? null, fn ($q, $h) => $q->where('tax_head_id', $h))
            ->when($filters['office'] ?? null, fn ($q, $o) => $q->where('revenue_centre_id', $o))
            ->when($filters['mda'] ?? null, fn ($q, $m) => $q->where('mda', $m))
            ->when(($filters['match'] ?? null) === 'matched', fn ($q) => $q->whereNotNull('bank_line_id'))
            ->when(($filters['match'] ?? null) === 'unmatched', fn ($q) => $q->whereNull('bank_line_id'));
        $total = (clone $query)->toBase()->selectRaw('count(*) as n, coalesce(sum(amount), 0) as total')->first();

        return view('revenue.collections.index', [
            'receipts' => $query->with('taxHead', 'office', 'assessment', 'bankLine')->orderByDesc('paid_on')->orderByDesc('id')->paginate(50)->withQueryString(),
            'total' => $total, 'filters' => ['from' => $from, 'to' => $to] + $filters,
            'heads' => TaxHead::ordered()->get(['id', 'name']), 'offices' => RevenueAccess::scope(RevenueCentre::query(), $user, 'id')->ordered()->get(['id', 'name']),
            'mdas' => TaxCollection::whereNotNull('mda')->distinct()->orderBy('mda')->pluck('mda'), 'canImport' => ReconciliationService::canManage($user),
        ]);
    }

    public function importForm(Request $request): View
    {
        abort_unless(ReconciliationService::canManage($request->user()), 403);

        return view('revenue.collections.import', [
            'columns' => ReconciliationService::RECEIPT_COLUMNS, 'heads' => TaxHead::active()->ordered()->get(['code', 'name']),
            'offices' => RevenueCentre::active()->ordered()->get(['code', 'name']),
        ]);
    }

    public function template(Request $request): StreamedResponse
    {
        abort_unless(ReconciliationService::canManage($request->user()), 403);

        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ReconciliationService::RECEIPT_COLUMNS);
            fputcsv($out, ['RCP-000001', today()->subDay()->toDateString(), 'Sample Payer Ltd', 'KT-0000000', 'DA', 'PITD', '', 'Sample Bank', 'TRF-000001', '250000.00', '']);
            fclose($out);
        }, 'receipts-template.csv', ['Content-Type' => 'text/csv']);
    }

    /** Every row is checked first: any problem and nothing is imported. Receipts already imported are skipped. */
    public function import(Request $request): RedirectResponse|View
    {
        abort_unless(ReconciliationService::canManage($request->user()), 403);
        $request->validate(['file' => ['required', 'file', 'max:8192', 'mimes:csv,txt', 'mimetypes:text/csv,text/plain,application/csv,application/vnd.ms-excel']]);
        [$rows, $headerError] = CsvReader::read($request->file('file')->getRealPath(), ['receipt_number', 'paid_on', 'payer_name', 'tax_head', 'office_code', 'bank', 'amount'], self::MAX_ROWS);
        if ($headerError) {
            return back()->withErrors(['file' => $headerError]);
        }
        if (! $rows || count($rows) > self::MAX_ROWS) {
            return back()->withErrors(['file' => $rows ? 'Import at most '.number_format(self::MAX_ROWS).' rows per file.' : 'The file has no data rows.']);
        }
        $result = $this->service->importReceipts($rows, $request->user());
        if ($result['errors']) {
            return view('hr.import.errors', ['errors_by_line' => $result['errors'], 'total' => count($rows), 'back' => route('revenue.collections.import')]);
        }

        return redirect()->route('revenue.collections.index')
            ->with('status', $result['created'].' receipt(s) imported.'.($result['skipped'] ? ' '.$result['skipped'].' were already imported and were skipped.' : ''));
    }
}
