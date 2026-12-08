<?php

namespace App\Http\Controllers\RoadTax;

use App\Enums\RoadPaperKind;
use App\Enums\VehicleType;
use App\Http\Controllers\Controller;
use App\Models\RevenueCentre;
use App\Models\RoadAgent;
use App\Models\RoadListItem;
use App\Models\RoadPaper;
use App\Models\Vehicle;
use App\Services\RoadTax\RoadTaxService;
use App\Support\CsvReader;
use App\Support\RoadTaxAccess;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The register of papers issued (and their fees), drivers' licences and learners' permits, and the import from the licensing platform. */
class RoadPaperController extends Controller
{
    private const MAX_ROWS = 5000;

    private const COLUMNS = ['number', 'kind', 'plate_number', 'holder_name', 'holder_phone', 'issued_on', 'expires_on', 'amount', 'receipt_reference', 'office_code', 'agent_code', 'vehicle_type', 'make', 'model'];

    public function __construct(private RoadTaxService $roadTax) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->canSeeRoadTaxes(), 403);
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'], 'kind' => ['nullable', Rule::in(RoadListItem::codes(RoadListItem::PAPER))], 'office' => ['nullable', 'integer'],
            'agent' => ['nullable', 'integer'], 'from' => ['nullable', 'date'], 'to' => ['nullable', 'date'], 'cancelled' => ['nullable', 'boolean'],
        ]);
        $from = $filters['from'] ?? today()->startOfMonth()->toDateString();
        $to = $filters['to'] ?? today()->toDateString();
        $query = RoadTaxAccess::scope(RoadPaper::query(), $user)
            ->when($filters['q'] ?? null, fn ($q, $t) => $q->where(fn ($w) => $w->where('number', 'like', "%{$t}%")->orWhere('holder_name', 'like', "%{$t}%")->orWhere('receipt_reference', 'like', "%{$t}%")
                ->orWhereHas('vehicle', fn ($v) => $v->where('plate_number', 'like', '%'.RoadTaxService::formatPlate($t).'%'))))
            ->when($filters['kind'] ?? null, fn ($q, $k) => $q->where('kind', $k))
            ->when($filters['office'] ?? null, fn ($q, $id) => $q->where('revenue_centre_id', $id))
            ->when($filters['agent'] ?? null, fn ($q, $id) => $q->where('road_agent_id', $id))
            ->whereBetween('issued_on', [$from, $to])
            ->when($filters['cancelled'] ?? false, fn ($q) => $q->whereNotNull('cancelled_at'));
        $total = (float) (clone $query)->whereNull('cancelled_at')->sum('amount');

        return view('road-taxes.papers.index', [
            'papers' => (clone $query)->with('vehicle', 'office', 'agent')->orderByDesc('issued_on')->latest('id')->paginate(50)->withQueryString(),
            'total' => $total, 'filters' => ['from' => $from, 'to' => $to] + $filters, 'kinds' => RoadListItem::entries(RoadListItem::PAPER)->map->label()->all(),
            'offices' => RoadTaxAccess::scope(RevenueCentre::query(), $user, 'id')->ordered()->get(['id', 'name']),
            'agents' => RoadAgent::orderBy('code')->get(), 'canRecord' => RoadTaxAccess::workOffices($user)->isNotEmpty(), 'isManager' => RoadTaxAccess::isManager($user),
        ]);
    }

    public function createPerson(Request $request): View
    {
        $offices = RoadTaxAccess::workOffices($request->user());
        abort_if($offices->isEmpty(), 403);
        $fees = collect(RoadPaperKind::forPersonOptions())->map(fn ($label, $code) => RoadTaxService::feeFor((string) $code, null, CarbonImmutable::today()));

        return view('road-taxes.papers.person', ['offices' => $offices, 'kinds' => RoadPaperKind::forPersonOptions(), 'agents' => RoadAgent::active()->orderBy('code')->get(), 'fees' => $fees]);
    }

    public function storePerson(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(array_keys(RoadPaperKind::forPersonOptions()))], 'revenue_centre_id' => ['required', 'integer', 'exists:revenue_centres,id'],
            'holder_name' => ['required', 'string', 'max:200'], 'holder_phone' => ['nullable', 'string', 'max:30'],
            'issued_on' => ['required', 'date'], 'expires_on' => ['nullable', 'date'], 'amount' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'receipt_reference' => ['required', 'string', 'max:100'], 'road_agent_id' => ['nullable', 'integer', 'exists:road_agents,id'], 'number' => ['nullable', 'string', 'max:60'],
            'note' => ['nullable', 'string', 'max:250'],
        ], ['receipt_reference.required' => 'Give the receipt or payment reference of the fee.']);
        $paper = $this->roadTax->issuePaper(null, RoadListItem::paper($data['kind']), $data, $request->user());

        return redirect()->route('road-taxes.papers.index', ['q' => $paper->number])->with('status', $paper->kind->label().' '.$paper->number.' recorded for '.$paper->holder_name.'.');
    }

    public function cancel(Request $request, RoadPaper $paper): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:250']], ['reason.required' => 'Say why the paper is cancelled.']);
        $this->roadTax->cancelPaper($paper, $data['reason'], $request->user());

        return back()->with('status', $paper->number.' cancelled.');
    }

    public function importForm(Request $request): View
    {
        abort_unless(RoadTaxAccess::workOffices($request->user())->isNotEmpty(), 403);

        return view('road-taxes.papers.import', [
            'columns' => self::COLUMNS, 'kinds' => RoadPaperKind::options(), 'types' => VehicleType::options(),
            'offices' => RoadTaxAccess::workOffices($request->user()), 'agents' => RoadAgent::orderBy('code')->limit(5)->pluck('code'),
        ]);
    }

    public function template(Request $request): StreamedResponse
    {
        abort_unless(RoadTaxAccess::workOffices($request->user())->isNotEmpty(), 403);

        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, self::COLUMNS);
            fputcsv($out, ['', 'vehicle_licence', 'KTN 123 AA', 'Sample Owner', '08000000000', today()->toDateString(), '', '', 'RRR-000000', 'ARO-FUN', '', 'private_car', 'Toyota', 'Corolla']);
            fclose($out);
        }, 'road-tax-papers-template.csv', ['Content-Type' => 'text/csv']);
    }

    /**
     * Papers issued on the licensing platform, as exported from it. Each row is checked first; if any has a problem,
     * nothing is imported. A vehicle not yet on the register is added from the row.
     */
    public function import(Request $request): RedirectResponse|View
    {
        $user = $request->user();
        $request->validate(['file' => ['required', 'file', 'max:4096', 'mimes:csv,txt', 'mimetypes:text/csv,text/plain,application/csv,application/vnd.ms-excel']]);
        [$rows, $headerError] = CsvReader::read($request->file('file')->getRealPath(), ['kind', 'holder_name', 'issued_on', 'office_code'], self::MAX_ROWS);
        if ($headerError) {
            return back()->withErrors(['file' => $headerError]);
        }
        if (! $rows || count($rows) > self::MAX_ROWS) {
            return back()->withErrors(['file' => $rows ? 'Import at most '.self::MAX_ROWS.' rows per file.' : 'The file has no data rows.']);
        }
        $offices = RevenueCentre::pluck('id', 'code')->mapWithKeys(fn ($id, $code) => [strtoupper($code) => $id]);
        $agents = RoadAgent::pluck('id', 'code')->mapWithKeys(fn ($id, $code) => [strtoupper($code) => $id]);
        $vehicles = Vehicle::pluck('vehicle_type', 'plate_number');
        $numbers = RoadPaper::pluck('id', 'number');
        $kinds = RoadListItem::entries(RoadListItem::PAPER)->filter->is_active;
        $types = RoadListItem::entries(RoadListItem::VEHICLE_TYPE)->filter->is_active;
        $errors = [];
        $prepared = [];
        $seenNumbers = [];
        foreach ($rows as $i => $row) {
            $line = $i + 2;
            $p = [];
            $kind = $kinds->get(trim($row['kind'] ?? ''));
            $office = $offices[strtoupper(trim($row['office_code'] ?? ''))] ?? null;
            $plate = RoadTaxService::formatPlate((string) ($row['plate_number'] ?? ''));
            $issued = CsvReader::date(trim($row['issued_on'] ?? ''));
            $expires = trim($row['expires_on'] ?? '') === '' ? null : CsvReader::date(trim($row['expires_on']));
            $amount = str_replace([',', '₦', ' '], '', (string) ($row['amount'] ?? ''));
            $number = trim($row['number'] ?? '');
            $agentCode = strtoupper(trim($row['agent_code'] ?? ''));
            $type = trim($row['vehicle_type'] ?? '') === '' ? null : $types->get(trim($row['vehicle_type']));
            if (! $kind) {
                $p[] = 'kind must be one of: '.implode(', ', array_keys(RoadPaperKind::options()));
            }
            if (! $office) {
                $p[] = 'office_code "'.($row['office_code'] ?? '').'" is not a revenue office';
            } elseif (! RoadTaxAccess::canWorkAt($user, $office)) {
                $p[] = 'you do not work on road taxes at office '.($row['office_code'] ?? '');
            }
            if (trim($row['holder_name'] ?? '') === '') {
                $p[] = 'holder_name is required';
            }
            if (! $issued || $issued->isAfter(today())) {
                $p[] = 'issued_on must be a date, not in the future (YYYY-MM-DD or DD/MM/YYYY)';
            }
            if (trim($row['expires_on'] ?? '') !== '' && ! $expires) {
                $p[] = 'expires_on must be a date';
            }
            if ($amount !== '' && (! is_numeric($amount) || (float) $amount < 0)) {
                $p[] = 'amount must be a number';
            }
            if ($number !== '' && (isset($numbers[$number]) || isset($seenNumbers[$number]))) {
                $p[] = 'paper number '.$number.' is already recorded';
            }
            if ($agentCode !== '' && ! isset($agents[$agentCode])) {
                $p[] = 'agent_code "'.$agentCode.'" is not an agent';
            }
            if ($kind && ! $kind->forPerson()) {
                if ($plate === '') {
                    $p[] = 'plate_number is required for '.$kind->label();
                } elseif (! isset($vehicles[$plate]) && ! $type) {
                    $p[] = $plate.' is not on the register: give its vehicle_type ('.implode(', ', array_keys(VehicleType::options())).')';
                }
            }
            if ($number !== '') {
                $seenNumbers[$number] = true;
            }
            if ($p) {
                $errors[$line] = $p;

                continue;
            }
            $prepared[] = compact('kind', 'office', 'plate', 'issued', 'expires', 'number', 'type') + [
                'row' => $row, 'amount' => $amount === '' ? null : (float) $amount, 'agent' => $agentCode !== '' ? $agents[$agentCode] : null,
            ];
        }
        if ($errors) {
            return view('hr.import.errors', ['errors_by_line' => $errors, 'total' => count($rows), 'back' => route('road-taxes.papers.import')]);
        }

        $added = 0;
        try {
            DB::transaction(function () use ($prepared, $user, &$added) {
                foreach ($prepared as $p) {
                    $vehicle = null;
                    if (! $p['kind']->forPerson()) {
                        $vehicle = Vehicle::where('plate_number', $p['plate'])->first();
                        if (! $vehicle) {
                            $vehicle = $this->roadTax->addExistingVehicle([
                                'plate_number' => $p['plate'], 'vehicle_type' => $p['type']->value, 'owner_name' => trim($p['row']['holder_name']), 'owner_phone' => trim($p['row']['holder_phone'] ?? '') ?: null,
                                'make' => trim($p['row']['make'] ?? '') ?: null, 'model' => trim($p['row']['model'] ?? '') ?: null, 'revenue_centre_id' => $p['office'],
                                'registered_on' => $p['kind']->is(RoadPaperKind::Registration) ? $p['issued']->toDateString() : null, 'note' => 'Added from the licensing platform import.',
                            ], $user);
                            $added++;
                        }
                    }
                    $data = [
                        'revenue_centre_id' => $p['office'], 'issued_on' => $p['issued']->toDateString(), 'expires_on' => $p['expires']?->toDateString(), 'amount' => $p['amount'],
                        'receipt_reference' => trim($p['row']['receipt_reference'] ?? '') ?: null, 'road_agent_id' => $p['agent'], 'number' => $p['number'] ?: null,
                        'holder_name' => trim($p['row']['holder_name']), 'holder_phone' => trim($p['row']['holder_phone'] ?? '') ?: null, 'source' => 'import',
                    ];
                    if ($p['kind']->is(RoadPaperKind::Registration) || $p['kind']->is(RoadPaperKind::ChangeOfOwnership)) {
                        $this->roadTax->recordImported($vehicle, $p['kind'], $data, $user);
                    } else {
                        $this->roadTax->issuePaper($vehicle, $p['kind'], $data, $user);
                    }
                }
            });
        } catch (ValidationException|AuthorizationException $e) {
            return back()->withErrors(['file' => 'Nothing was imported: '.($e instanceof ValidationException ? collect($e->errors())->flatten()->first() : $e->getMessage())]);
        }
        activity('road_taxes')->causedBy($user)->event('import')->withProperties(['rows' => count($prepared), 'vehicles_added' => $added])->log('Imported '.count($prepared).' road tax papers from the licensing platform');

        return redirect()->route('road-taxes.papers.index')->with('status', count($prepared).' paper(s) imported; '.$added.' vehicle(s) added to the register.');
    }
}
