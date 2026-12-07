<?php

namespace App\Http\Controllers\RoadTax;

use App\Http\Controllers\Controller;
use App\Models\RevenueCentre;
use App\Models\RoadAgent;
use App\Models\RoadLodgement;
use App\Models\Setting;
use App\Services\RoadTax\CollectionService;
use App\Support\CsvReader;
use App\Support\RoadTaxAccess;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Each office's daily collections against what was banked for the day, the lodgements, and explanations of differences. */
class RoadCollectionController extends Controller
{
    private const MAX_ROWS = 5000;

    private const COLUMNS = ['office_code', 'collection_date', 'banked_on', 'bank', 'reference', 'amount', 'agent_code'];

    public function __construct(private CollectionService $collections) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->canSeeRoadTaxes(), 403);
        $filters = $request->validate([
            'office' => ['nullable', 'integer'], 'from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from'], 'unexplained' => ['nullable', 'boolean'],
        ]);
        $from = $filters['from'] ?? today()->subDays(13)->toDateString();
        $to = $filters['to'] ?? today()->toDateString();
        $ids = RoadTaxAccess::officeIds($user);
        if (filled($filters['office'] ?? null)) {
            $ids = $ids === null || in_array((int) $filters['office'], $ids, true) ? [(int) $filters['office']] : [];
        }
        $grace = (int) Setting::get('roadtax_banking_days', 2);
        $cutoff = today()->subDays($grace)->toDateString();
        $days = $this->collections->days($ids, $from, $to)
            ->when($filters['unexplained'] ?? false, fn ($c) => $c->filter(fn ($d) => abs($d['variance']) > 0.004 && ! $d['explained'] && $d['day'] <= $cutoff)->values());
        $lodgements = RoadLodgement::with('office', 'agent', 'recorder')
            ->when($ids !== null, fn ($q) => $q->whereIn('revenue_centre_id', $ids ?: [0]))
            ->whereBetween('collection_date', [$from, $to])->latest('collection_date')->latest('id')->limit(100)->get();

        return view('road-taxes.collections.index', [
            'days' => $days, 'lodgements' => $lodgements, 'filters' => ['from' => $from, 'to' => $to] + $filters, 'cutoff' => $cutoff, 'grace' => $grace,
            'offices' => RevenueCentre::ordered()->get(['id', 'name', 'code'])->keyBy('id'),
            'officeChoices' => RoadTaxAccess::scope(RevenueCentre::query(), $user, 'id')->ordered()->get(['id', 'name']),
            'workOffices' => RoadTaxAccess::workOffices($user), 'agents' => RoadAgent::active()->orderBy('code')->get(),
            'totals' => ['collected' => $days->sum('collected'), 'banked' => $days->sum('banked'), 'variance' => round($days->sum('variance'), 2)],
            'canExplain' => fn (int $office) => RoadTaxAccess::canExplain($user, $office),
            'canRemove' => fn (RoadLodgement $l) => RoadTaxAccess::isManager($user) || ($l->recorded_by === $user->id && $l->created_at->isToday()),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'revenue_centre_id' => ['required', 'integer', 'exists:revenue_centres,id'], 'collection_date' => ['required', 'date'], 'banked_on' => ['required', 'date'],
            'bank' => ['required', 'string', 'max:100'], 'reference' => ['required', 'string', 'max:100'], 'amount' => ['required', 'numeric', 'min:0.01', 'max:999999999'],
            'road_agent_id' => ['nullable', 'integer', 'exists:road_agents,id'],
        ], ['reference.required' => 'Give the teller or bank reference.']);
        $this->collections->recordLodgement($data, $request->user());

        return back()->with('status', 'Lodgement recorded.');
    }

    public function destroy(Request $request, RoadLodgement $lodgement): RedirectResponse
    {
        $this->collections->deleteLodgement($lodgement, $request->user());

        return back()->with('status', 'Lodgement removed.');
    }

    public function explain(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'revenue_centre_id' => ['required', 'integer', 'exists:revenue_centres,id'], 'day' => ['required', 'date_format:Y-m-d'], 'note' => ['required', 'string', 'max:500'],
        ], ['note.required' => 'Explain the difference.']);
        $this->collections->explain((int) $data['revenue_centre_id'], $data['day'], $data['note'], $request->user());

        return back()->with('status', 'Explanation recorded for '.CarbonImmutable::parse($data['day'])->format('j M Y').'.');
    }

    public function importForm(Request $request): View
    {
        abort_unless(RoadTaxAccess::workOffices($request->user())->isNotEmpty(), 403);

        return view('road-taxes.collections.import', ['columns' => self::COLUMNS, 'offices' => RoadTaxAccess::workOffices($request->user())]);
    }

    public function template(Request $request): StreamedResponse
    {
        abort_unless(RoadTaxAccess::workOffices($request->user())->isNotEmpty(), 403);

        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, self::COLUMNS);
            fputcsv($out, ['ARO-FUN', today()->subDay()->toDateString(), today()->toDateString(), 'Sample Bank', 'TLR-000000', '125000.00', '']);
            fclose($out);
        }, 'road-tax-lodgements-template.csv', ['Content-Type' => 'text/csv']);
    }

    /** Lodgements from the bank's statement or the platform's settlement report. All rows are checked first: any problem and nothing is imported. */
    public function import(Request $request): RedirectResponse|View
    {
        $user = $request->user();
        $request->validate(['file' => ['required', 'file', 'max:4096', 'mimes:csv,txt', 'mimetypes:text/csv,text/plain,application/csv,application/vnd.ms-excel']]);
        [$rows, $headerError] = CsvReader::read($request->file('file')->getRealPath(), ['office_code', 'collection_date', 'banked_on', 'bank', 'reference', 'amount'], self::MAX_ROWS);
        if ($headerError) {
            return back()->withErrors(['file' => $headerError]);
        }
        if (! $rows || count($rows) > self::MAX_ROWS) {
            return back()->withErrors(['file' => $rows ? 'Import at most '.self::MAX_ROWS.' rows per file.' : 'The file has no data rows.']);
        }
        $offices = RevenueCentre::pluck('id', 'code')->mapWithKeys(fn ($id, $code) => [strtoupper($code) => $id]);
        $agents = RoadAgent::pluck('id', 'code')->mapWithKeys(fn ($id, $code) => [strtoupper($code) => $id]);
        $existing = RoadLodgement::get(['bank', 'reference'])->mapWithKeys(fn ($l) => [mb_strtolower($l->bank.'|'.$l->reference) => true]);
        $errors = [];
        $prepared = [];
        $seen = [];
        foreach ($rows as $i => $row) {
            $p = [];
            $office = $offices[strtoupper(trim($row['office_code'] ?? ''))] ?? null;
            $day = CsvReader::date(trim($row['collection_date'] ?? ''));
            $banked = CsvReader::date(trim($row['banked_on'] ?? ''));
            $bank = trim($row['bank'] ?? '');
            $ref = trim($row['reference'] ?? '');
            $amount = str_replace([',', '₦', ' '], '', (string) ($row['amount'] ?? ''));
            $agentCode = strtoupper(trim($row['agent_code'] ?? ''));
            if (! $office) {
                $p[] = 'office_code "'.($row['office_code'] ?? '').'" is not a revenue office';
            } elseif (! RoadTaxAccess::canWorkAt($user, $office)) {
                $p[] = 'you do not work on road taxes at office '.($row['office_code'] ?? '');
            }
            if (! $day) {
                $p[] = 'collection_date must be a date (YYYY-MM-DD or DD/MM/YYYY)';
            }
            if (! $banked || $banked->isAfter(today())) {
                $p[] = 'banked_on must be a date, not in the future';
            } elseif ($day && $banked->lt($day)) {
                $p[] = 'banked_on is before collection_date';
            }
            if ($bank === '' || $ref === '') {
                $p[] = 'bank and reference are required';
            } else {
                $key = mb_strtolower($bank.'|'.$ref);
                if (isset($existing[$key]) || isset($seen[$key])) {
                    $p[] = 'reference '.$ref.' at '.$bank.' is already recorded';
                }
                $seen[$key] = true;
            }
            if (! is_numeric($amount) || (float) $amount <= 0) {
                $p[] = 'amount must be a number above zero';
            }
            if ($agentCode !== '' && ! isset($agents[$agentCode])) {
                $p[] = 'agent_code "'.$agentCode.'" is not an agent';
            }
            if ($p) {
                $errors[$i + 2] = $p;

                continue;
            }
            $prepared[] = [
                'revenue_centre_id' => $office, 'collection_date' => $day->toDateString(), 'banked_on' => $banked->toDateString(), 'bank' => $bank,
                'reference' => $ref, 'amount' => (float) $amount, 'road_agent_id' => $agentCode !== '' ? $agents[$agentCode] : null,
            ];
        }
        if ($errors) {
            return view('hr.import.errors', ['errors_by_line' => $errors, 'total' => count($rows), 'back' => route('road-taxes.collections.import')]);
        }
        try {
            DB::transaction(fn () => collect($prepared)->each(fn ($data) => $this->collections->recordLodgement($data, $user, 'import')));
        } catch (ValidationException|AuthorizationException $e) {
            return back()->withErrors(['file' => 'Nothing was imported: '.($e instanceof ValidationException ? collect($e->errors())->flatten()->first() : $e->getMessage())]);
        }
        activity('road_taxes')->causedBy($user)->event('import')->withProperties(['lodgements' => count($prepared), 'total' => array_sum(array_column($prepared, 'amount'))])
            ->log('Imported '.count($prepared).' road tax lodgements');

        return redirect()->route('road-taxes.collections.index')->with('status', count($prepared).' lodgement(s) imported (₦'.number_format(array_sum(array_column($prepared, 'amount')), 2).').');
    }
}
