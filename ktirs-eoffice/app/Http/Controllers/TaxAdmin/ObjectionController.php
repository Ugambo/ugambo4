<?php

namespace App\Http\Controllers\TaxAdmin;

use App\Enums\ObjectionStatus;
use App\Http\Controllers\Controller;
use App\Models\Assessment;
use App\Models\Objection;
use App\Services\TaxAdmin\AssessmentService;
use App\Support\TaxAdminAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Spatie\Activitylog\Models\Activity;

/** Objections to assessments and the manager's decisions. */
class ObjectionController extends Controller
{
    public function __construct(private AssessmentService $service) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->canSeeTaxAdmin(), 403);
        $filters = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'status' => ['nullable', 'string', 'in:open,'.implode(',', array_keys(ObjectionStatus::options()))]]);
        $status = $filters['status'] ?? 'open';
        $ids = TaxAdminAccess::officeIds($user);
        $objections = Objection::with('assessment.taxpayer', 'assessment.taxHead', 'assessment.office')
            ->when($ids !== null, fn ($q) => $q->whereHas('assessment', fn ($a) => $a->whereIn('revenue_centre_id', $ids ?: [0])))
            ->when($status === 'open', fn ($q) => $q->open(), fn ($q) => $status ? $q->where('status', $status) : $q)
            ->when($filters['q'] ?? null, fn ($q, $t) => $q->where(fn ($w) => $w->where('number', 'like', "%{$t}%")
                ->orWhereHas('assessment', fn ($a) => $a->where('number', 'like', "%{$t}%")->orWhereHas('taxpayer', fn ($tp) => $tp->where('name', 'like', "%{$t}%")))))
            ->latest('id')->paginate(25)->withQueryString();

        return view('tax-admin.objections.index', ['objections' => $objections, 'filters' => ['status' => $status] + $filters, 'statuses' => ObjectionStatus::options()]);
    }

    public function store(Request $request, Assessment $assessment): RedirectResponse
    {
        $data = $request->validate([
            'received_on' => ['required', 'date'], 'grounds' => ['required', 'string', 'max:5000'], 'amount_disputed' => ['nullable', 'numeric', 'min:0', 'max:99999999999999'],
        ]);
        $objection = $this->service->receiveObjection($assessment, $data, $request->user());

        return redirect()->route('tax-admin.objections.show', $objection)->with('status', 'Objection '.$objection->number.' recorded'.($objection->late ? ' — it was received after the objection period' : '').'.');
    }

    public function show(Request $request, Objection $objection): View
    {
        $user = $request->user();
        $objection->load('assessment.taxpayer', 'assessment.taxHead', 'assessment.office', 'revised', 'decider', 'creator');
        abort_unless(TaxAdminAccess::canSeeOffice($user, $objection->assessment->revenue_centre_id), 403);

        return view('tax-admin.objections.show', [
            'objection' => $objection, 'canWork' => TaxAdminAccess::canWorkAt($user, $objection->assessment->revenue_centre_id),
            'isManager' => TaxAdminAccess::isManager($user), 'history' => Activity::forSubject($objection)->with('causer')->latest('id')->get(),
        ]);
    }

    public function review(Request $request, Objection $objection): RedirectResponse
    {
        $this->service->startReview($objection, $request->user());

        return back()->with('status', 'Objection under review.');
    }

    public function decide(Request $request, Objection $objection): RedirectResponse
    {
        $data = $request->validate([
            'outcome' => ['required', Rule::in([ObjectionStatus::Upheld->value, ObjectionStatus::PartlyUpheld->value, ObjectionStatus::Refused->value])],
            'decision' => ['required', 'string', 'max:5000'], 'revised_amount' => ['nullable', 'numeric', 'min:0', 'max:99999999999999'],
        ], ['decision.required' => 'Give the reasons for the decision; they go to the taxpayer.']);
        $this->service->decideObjection($objection, ObjectionStatus::from($data['outcome']), $data, $request->user());

        return back()->with('status', 'Decision recorded.');
    }

    public function withdraw(Request $request, Objection $objection): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:1000']]);
        $this->service->withdrawObjection($objection, $data['note'], $request->user());

        return back()->with('status', 'Objection withdrawn; the assessment stands.');
    }

    public function appeal(Request $request, Objection $objection): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:1000']]);
        $this->service->markAppealed($objection, $data['note'], $request->user());

        return back()->with('status', 'Appeal recorded.');
    }
}
