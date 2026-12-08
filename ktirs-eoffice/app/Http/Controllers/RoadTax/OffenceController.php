<?php

namespace App\Http\Controllers\RoadTax;

use App\Enums\OffenceStatus;
use App\Enums\RoadOffence;
use App\Http\Controllers\Controller;
use App\Models\OffenceTicket;
use App\Models\RevenueCentre;
use App\Models\RoadFee;
use App\Models\RoadListItem;
use App\Models\Vehicle;
use App\Services\RoadTax\RoadTaxService;
use App\Support\RoadTaxAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Spatie\Activitylog\Models\Activity;

/** Enforcement: offences booked on the road, fines, vehicles held and released. */
class OffenceController extends Controller
{
    public function __construct(private RoadTaxService $roadTax) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->canSeeRoadTaxes(), 403);
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'], 'status' => ['nullable', Rule::enum(OffenceStatus::class)], 'offence' => ['nullable', Rule::in(RoadListItem::codes(RoadListItem::OFFENCE))],
            'office' => ['nullable', 'integer'], 'from' => ['nullable', 'date'], 'to' => ['nullable', 'date'], 'held' => ['nullable', 'boolean'],
        ]);
        $query = RoadTaxAccess::scope(OffenceTicket::query(), $user)
            ->when($filters['q'] ?? null, fn ($q, $t) => $q->where(fn ($w) => $w->where('number', 'like', "%{$t}%")->orWhere('offender_name', 'like', "%{$t}%")
                ->orWhere('plate_number', 'like', '%'.RoadTaxService::formatPlate($t).'%')))
            ->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($filters['offence'] ?? null, fn ($q, $o) => $q->where('offence', $o))
            ->when($filters['office'] ?? null, fn ($q, $id) => $q->where('revenue_centre_id', $id))
            ->when($filters['from'] ?? null, fn ($q, $d) => $q->where('offence_on', '>=', $d))
            ->when($filters['to'] ?? null, fn ($q, $d) => $q->where('offence_on', '<=', $d))
            ->when($filters['held'] ?? false, fn ($q) => $q->where('impounded', true)->whereNull('released_on'));
        $totals = (clone $query)->selectRaw('status, count(*) as n, sum(fine) as total')->groupBy('status')->get()->keyBy(fn ($r) => $r->status instanceof OffenceStatus ? $r->status->value : $r->status);

        return view('road-taxes.offences.index', [
            'tickets' => (clone $query)->with('office')->orderByDesc('offence_on')->latest('id')->paginate(50)->withQueryString(),
            'totals' => $totals, 'filters' => $filters, 'statuses' => OffenceStatus::options(), 'offences' => RoadListItem::entries(RoadListItem::OFFENCE)->map->label()->all(),
            'offices' => RoadTaxAccess::scope(RevenueCentre::query(), $user, 'id')->ordered()->get(['id', 'name']),
            'canBook' => RoadTaxAccess::workOffices($user)->isNotEmpty(),
        ]);
    }

    public function create(Request $request): View
    {
        $offices = RoadTaxAccess::workOffices($request->user());
        abort_if($offices->isEmpty(), 403);
        $plate = filled($request->query('plate')) ? RoadTaxService::formatPlate((string) $request->query('plate')) : null;

        return view('road-taxes.offences.create', [
            'offices' => $offices, 'offences' => RoadOffence::options(), 'plate' => $plate,
            'vehicle' => $plate ? Vehicle::where('plate_number', $plate)->first() : null,
            'fines' => RoadListItem::entries(RoadListItem::OFFENCE)->map(fn (RoadListItem $o) => RoadFee::lookup($o->feeItem())?->amount)->all(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'revenue_centre_id' => ['required', 'integer', 'exists:revenue_centres,id'], 'offence_on' => ['required', 'date'], 'location' => ['required', 'string', 'max:200'],
            'offence' => ['required', Rule::in(array_keys(RoadOffence::options()))], 'plate_number' => ['nullable', 'string', 'max:20'],
            'offender_name' => ['required', 'string', 'max:200'], 'offender_phone' => ['nullable', 'string', 'max:30'],
            'fine' => ['nullable', 'numeric', 'min:0.01', 'max:99999999'], 'impounded' => ['nullable', 'boolean'], 'number' => ['nullable', 'string', 'max:60'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $ticket = $this->roadTax->book($data, $request->user());

        return redirect()->route('road-taxes.offences.show', $ticket)->with('status', 'Offence booked: '.$ticket->number.'.');
    }

    public function show(Request $request, OffenceTicket $ticket): View
    {
        $user = $request->user();
        abort_unless(RoadTaxAccess::canSeeOffice($user, $ticket->revenue_centre_id), 403);
        $ticket->load('office', 'vehicle', 'officer', 'resolver');

        return view('road-taxes.offences.show', [
            'ticket' => $ticket, 'canWork' => RoadTaxAccess::canWorkAt($user, $ticket->revenue_centre_id),
            'canWaive' => RoadTaxAccess::isManager($user), 'canCourt' => RoadTaxAccess::canExplain($user, $ticket->revenue_centre_id),
            'history' => Activity::forSubject($ticket)->with('causer')->latest('id')->get(),
        ]);
    }

    public function pay(Request $request, OffenceTicket $ticket): RedirectResponse
    {
        $data = $request->validate(['paid_on' => ['required', 'date'], 'receipt_reference' => ['required', 'string', 'max:100']],
            ['receipt_reference.required' => 'Give the receipt or payment reference of the fine.']);
        $this->roadTax->payFine($ticket, $data, $request->user());

        return back()->with('status', 'Fine recorded as paid.');
    }

    public function resolve(Request $request, OffenceTicket $ticket): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in([OffenceStatus::Waived->value, OffenceStatus::Court->value])], 'note' => ['required', 'string', 'max:500'],
        ], ['note.required' => 'Give the reason.']);
        $this->roadTax->resolveOffence($ticket, OffenceStatus::from($data['status']), $data['note'], $request->user());

        return back()->with('status', $ticket->number.': '.OffenceStatus::from($data['status'])->label().'.');
    }

    public function release(Request $request, OffenceTicket $ticket): RedirectResponse
    {
        $data = $request->validate(['released_on' => ['required', 'date']]);
        $this->roadTax->release($ticket, $data['released_on'], $request->user());

        return back()->with('status', 'Vehicle released.');
    }
}
