<?php

namespace App\Http\Controllers\RoadTax;

use App\Enums\PlateCategory;
use App\Enums\PlateStatus;
use App\Http\Controllers\Controller;
use App\Models\Plate;
use App\Models\PlateBatch;
use App\Models\RevenueCentre;
use App\Models\Setting;
use App\Services\RoadTax\PlateService;
use App\Services\RoadTax\RoadTaxService;
use App\Support\RoadTaxAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** The plate number stock register: received from the Store at headquarters, sent to offices, issued, in stock. */
class PlateController extends Controller
{
    public function __construct(private PlateService $plates) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->canSeeRoadTaxes(), 403);
        $filters = $request->validate(['q' => ['nullable', 'string', 'max:40'], 'status' => ['nullable', Rule::enum(PlateStatus::class)]]);
        $ids = RoadTaxAccess::officeIds($user);
        $summary = PlateService::summary($ids);
        $offices = RevenueCentre::ordered()->get(['id', 'name', 'code'])->keyBy('id');
        $found = null;
        if (filled($filters['q'] ?? null) || filled($filters['status'] ?? null)) {
            $found = Plate::with('office', 'vehicle')
                ->when($ids !== null, fn ($q) => $q->whereIn('revenue_centre_id', $ids ?: [0]))
                ->when($filters['q'] ?? null, fn ($q, $t) => $q->where('number', 'like', '%'.RoadTaxService::formatPlate($t).'%'))
                ->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
                ->orderBy('number')->paginate(50)->withQueryString();
        }

        return view('road-taxes.plates.index', [
            'summary' => $summary, 'offices' => $offices, 'categories' => PlateCategory::cases(), 'filters' => $filters, 'found' => $found,
            'batches' => $ids === null ? PlateBatch::with('receiver')->latest('received_on')->latest('id')->limit(10)->get() : collect(),
            'low' => (int) Setting::get('roadtax_low_plate_stock', 20), 'isManager' => RoadTaxAccess::isManager($user),
            'statuses' => PlateStatus::options(), 'sendTo' => RevenueCentre::active()->ordered()->get(['id', 'name']),
            'canWriteOff' => fn (Plate $p) => $p->status === PlateStatus::InStock && (RoadTaxAccess::isManager($user) || RoadTaxAccess::canWorkAt($user, $p->revenue_centre_id)),
        ]);
    }

    public function receive(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'reference' => ['required', 'string', 'max:100'], 'received_on' => ['required', 'date'], 'category' => ['required', Rule::enum(PlateCategory::class)],
            'prefix' => ['required', 'string', 'max:10', 'regex:/^[A-Za-z0-9 ]+$/'], 'suffix' => ['nullable', 'string', 'max:10', 'regex:/^[A-Za-z0-9 ]+$/'],
            'from' => ['required', 'integer', 'min:0', 'max:9999999'], 'to' => ['required', 'integer', 'min:0', 'max:9999999'], 'note' => ['nullable', 'string', 'max:250'],
        ], ['reference.required' => 'Give the Store issue voucher or delivery reference.']);
        $batch = $this->plates->receiveBatch($data, $request->user());

        return back()->with('status', number_format($batch->quantity).' plates received: '.$batch->description.'.');
    }

    public function send(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'category' => ['required', Rule::enum(PlateCategory::class)], 'quantity' => ['required', 'integer', 'min:1', 'max:'.PlateService::MAX_BATCH],
            'revenue_centre_id' => ['required', 'integer', 'exists:revenue_centres,id'],
        ]);
        $office = RevenueCentre::findOrFail($data['revenue_centre_id']);
        $sent = $this->plates->sendToOffice(PlateCategory::from($data['category']), (int) $data['quantity'], $office, $request->user());

        return back()->with('status', $sent.' plates sent to '.$office->name.'.');
    }

    public function writeOff(Request $request, Plate $plate): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in([PlateStatus::Damaged->value, PlateStatus::Lost->value])], 'note' => ['required', 'string', 'max:250'],
        ], ['note.required' => 'Say what happened to the plate.']);
        $this->plates->writeOff($plate, PlateStatus::from($data['status']), $data['note'], $request->user());

        return back()->with('status', 'Plate '.$plate->number.' recorded as '.mb_strtolower(PlateStatus::from($data['status'])->label()).'.');
    }
}
