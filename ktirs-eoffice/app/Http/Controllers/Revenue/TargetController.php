<?php

namespace App\Http\Controllers\Revenue;

use App\Http\Controllers\Controller;
use App\Models\RevenueCentre;
use App\Models\RevenueTarget;
use App\Models\TaxHead;
use App\Support\CsvReader;
use App\Support\RevenueAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Revenue targets: for each office, tax head and month. Set by Revenue Accounting on screen or from Excel (CSV). */
class TargetController extends Controller
{
    private const MAX_ROWS = 5000;

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->canSeeRevenue(), 403);
        $filters = $request->validate(['year' => ['nullable', 'integer', 'min:2000', 'max:2100'], 'centre' => ['nullable', 'integer']]);
        $year = (int) ($filters['year'] ?? now()->year);
        $centres = RevenueAccess::scope(RevenueCentre::query(), $user, 'id')->active()->ordered()->get();
        $centre = $centres->firstWhere('id', (int) ($filters['centre'] ?? 0));

        $data = ['year' => $year, 'centres' => $centres, 'centre' => $centre, 'canEdit' => $user->canManageRevenue()];
        if ($centre) {
            $data['heads'] = TaxHead::active()->ordered()->get();
            $data['grid'] = RevenueTarget::where('revenue_centre_id', $centre->id)->where('year', $year)->get()
                ->groupBy('tax_head_id')->map(fn ($rows) => $rows->pluck('amount', 'month')->map(fn ($a) => (float) $a));
        } else {
            $data['annual'] = RevenueTarget::where('year', $year)->whereIn('revenue_centre_id', $centres->pluck('id'))
                ->selectRaw('revenue_centre_id, sum(amount) as total')->groupBy('revenue_centre_id')->pluck('total', 'revenue_centre_id')->map(fn ($a) => (float) $a);
        }

        return view('revenue.targets.index', $data);
    }

    public function update(Request $request): RedirectResponse
    {
        abort_unless($request->user()->canManageRevenue(), 403);
        $data = $request->validate([
            'centre' => ['required', 'integer', 'exists:revenue_centres,id'],
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'amounts' => ['array'],
            'amounts.*' => ['array'],
            'amounts.*.*' => ['nullable', 'numeric', 'min:0', 'max:99999999999999'],
        ], [], ['amounts.*.*' => 'target']);
        $heads = TaxHead::pluck('id')->all();

        DB::transaction(function () use ($data, $heads, $request) {
            foreach ($data['amounts'] ?? [] as $headId => $months) {
                if (! in_array((int) $headId, $heads, true)) {
                    continue;
                }
                foreach ($months as $month => $amount) {
                    if ((int) $month < 1 || (int) $month > 12) {
                        continue;
                    }
                    $this->put((int) $data['centre'], (int) $headId, (int) $data['year'], (int) $month, (float) $amount, $request->user()->id);
                }
            }
        });
        activity('revenue')->causedBy($request->user())->event('targets')
            ->withProperties(['centre' => (int) $data['centre'], 'year' => (int) $data['year']])
            ->log('Set revenue targets for '.RevenueCentre::find($data['centre'])->name.', '.$data['year']);

        return redirect()->route('revenue.targets.index', ['centre' => $data['centre'], 'year' => $data['year']])->with('status', 'Targets saved.');
    }

    public function importForm(Request $request): View
    {
        abort_unless($request->user()->canManageRevenue(), 403);

        return view('revenue.targets.import', ['centres' => RevenueCentre::active()->ordered()->get(), 'heads' => TaxHead::active()->ordered()->get()]);
    }

    /** A template listing every office and tax head for the year, with the current targets as annual amounts. */
    public function template(Request $request): StreamedResponse
    {
        abort_unless($request->user()->canManageRevenue(), 403);
        $year = (int) $request->integer('year', now()->year);

        return response()->streamDownload(function () use ($year) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['office_code', 'tax_head_code', 'year', 'month', 'amount']);
            $current = RevenueTarget::where('year', $year)->selectRaw('revenue_centre_id, tax_head_id, sum(amount) as total')
                ->groupBy('revenue_centre_id', 'tax_head_id')->get()->keyBy(fn ($t) => $t->revenue_centre_id.'-'.$t->tax_head_id);
            foreach (RevenueCentre::active()->ordered()->get() as $c) {
                foreach (TaxHead::active()->ordered()->get() as $h) {
                    $amount = $current[$c->id.'-'.$h->id]->total ?? null;
                    fputcsv($out, [$c->code, $h->code, $year, 'all', $amount !== null ? number_format((float) $amount, 2, '.', '') : '']);
                }
            }
            fclose($out);
        }, 'revenue-targets-'.$year.'.csv', ['Content-Type' => 'text/csv']);
    }

    public function import(Request $request): RedirectResponse|View
    {
        abort_unless($request->user()->canManageRevenue(), 403);
        $request->validate(['file' => ['required', 'file', 'max:4096', 'mimes:csv,txt', 'mimetypes:text/csv,text/plain,application/csv,application/vnd.ms-excel']]);
        [$rows, $headerError] = CsvReader::read($request->file('file')->getRealPath(), ['office_code', 'tax_head_code', 'year', 'amount'], self::MAX_ROWS);
        if ($headerError) {
            return back()->withErrors(['file' => $headerError]);
        }
        if (! $rows) {
            return back()->withErrors(['file' => 'The file has no data rows.']);
        }
        if (count($rows) > self::MAX_ROWS) {
            return back()->withErrors(['file' => 'Import at most '.self::MAX_ROWS.' rows per file.']);
        }

        $centres = RevenueCentre::pluck('id', 'code')->mapWithKeys(fn ($id, $code) => [strtoupper($code) => $id]);
        $heads = TaxHead::pluck('id', 'code')->mapWithKeys(fn ($id, $code) => [strtoupper($code) => $id]);
        $errors = [];
        $prepared = [];
        foreach ($rows as $i => $row) {
            $line = $i + 2;
            $problems = [];
            $centreId = $centres[strtoupper(trim($row['office_code'] ?? ''))] ?? null;
            $headId = $heads[strtoupper(trim($row['tax_head_code'] ?? ''))] ?? null;
            $year = (int) ($row['year'] ?? 0);
            $month = strtolower(trim($row['month'] ?? ''));
            $amountText = str_replace([',', '₦', ' '], '', (string) ($row['amount'] ?? ''));
            if ($amountText === '') {
                continue; // blank amount: leave that target as it is
            }
            if (! $centreId) {
                $problems[] = 'office_code "'.($row['office_code'] ?? '').'" is not a revenue office';
            }
            if (! $headId) {
                $problems[] = 'tax_head_code "'.($row['tax_head_code'] ?? '').'" is not a tax head';
            }
            if ($year < 2000 || $year > 2100) {
                $problems[] = 'year must be like '.now()->year;
            }
            if (! in_array($month, ['', 'all'], true) && ! (ctype_digit($month) && (int) $month >= 1 && (int) $month <= 12)) {
                $problems[] = 'month must be 1 to 12, or "all" (or blank) to spread an annual amount over the year';
            }
            if (! is_numeric($amountText) || (float) $amountText < 0) {
                $problems[] = 'amount must be a number';
            }
            $problems ? $errors[$line] = $problems : $prepared[] = [$centreId, $headId, $year, $month, round((float) $amountText, 2)];
        }
        if ($errors) {
            return view('hr.import.errors', ['errors_by_line' => $errors, 'total' => count($rows), 'back' => route('revenue.targets.import')]);
        }

        DB::transaction(function () use ($prepared, $request) {
            foreach ($prepared as [$centreId, $headId, $year, $month, $amount]) {
                if (in_array($month, ['', 'all'], true)) {
                    // Spread an annual amount over twelve months; any kobo left over goes to December
                    $each = floor($amount / 12 * 100) / 100;
                    for ($m = 1; $m <= 12; $m++) {
                        $this->put($centreId, $headId, $year, $m, $m === 12 ? round($amount - $each * 11, 2) : $each, $request->user()->id);
                    }
                } else {
                    $this->put($centreId, $headId, $year, (int) $month, $amount, $request->user()->id);
                }
            }
        });
        activity('revenue')->causedBy($request->user())->event('import')->withProperties(['rows' => count($prepared)])->log('Imported revenue targets from CSV');

        return redirect()->route('revenue.targets.index')->with('status', count($prepared).' target row(s) imported.');
    }

    private function put(int $centre, int $head, int $year, int $month, float $amount, int $by): void
    {
        $key = ['revenue_centre_id' => $centre, 'tax_head_id' => $head, 'year' => $year, 'month' => $month];
        if ($amount <= 0) {
            RevenueTarget::where($key)->delete();

            return;
        }
        RevenueTarget::updateOrCreate($key, ['amount' => $amount, 'set_by' => $by]);
    }
}
