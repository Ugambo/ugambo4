<?php

namespace App\Http\Controllers\Procurement;

use App\Enums\ProcurementKind;
use App\Enums\PurchaseRequestStatus;
use App\Models\Attachment;
use App\Models\Directorate;
use App\Models\PurchaseRequest;
use App\Models\Quotation;
use App\Models\Setting;
use App\Models\Supplier;
use App\Services\Finance\BudgetService;
use App\Services\Procurement\PurchaseRequestService;
use App\Support\Attachments;
use App\Support\ProcurementAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Purchase requests: raised by a unit, recommended and approved by amount, then sourced and awarded by Procurement. */
class PurchaseRequestController extends Base
{
    public function __construct(private PurchaseRequestService $service) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $officer = ProcurementAccess::isOfficer($user);
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'], 'directorate_id' => ['nullable', 'integer'],
            'status' => ['nullable', 'string', 'in:mine,to_me,open,procurement,all,'.implode(',', array_keys(PurchaseRequestStatus::options()))],
        ]);
        $waiting = ProcurementAccess::awaiting($user)->count();
        $status = $filters['status'] ?? ($waiting ? 'to_me' : ($officer ? 'procurement' : 'mine'));
        $requests = ProcurementAccess::scopeRequests(PurchaseRequest::query(), $user)->with('directorate', 'requester', 'approver', 'order')
            ->when($status === 'mine', fn ($q) => $q->where('requested_by', $user->id))
            ->when($status === 'to_me', fn ($q) => $q->whereIn('id', ProcurementAccess::awaiting($user)->select('id')))
            ->when($status === 'open', fn ($q) => $q->open())
            ->when($status === 'procurement', fn ($q) => $q->whereIn('status', [PurchaseRequestStatus::NeedsCheck->value, PurchaseRequestStatus::Sourcing->value, PurchaseRequestStatus::AwardReview->value]))
            ->when(! in_array($status, ['mine', 'to_me', 'open', 'procurement', 'all'], true), fn ($q) => $q->where('status', $status))
            ->when($filters['directorate_id'] ?? null, fn ($q, $d) => $q->where('directorate_id', $d))
            ->when($filters['q'] ?? null, fn ($q, $t) => $q->where(fn ($w) => $w->where('number', 'like', "%{$t}%")->orWhere('title', 'like', "%{$t}%")))
            ->latest('id')->paginate(25)->withQueryString();

        return view('procurement.requests.index', [
            'requests' => $requests, 'filters' => ['status' => $status] + $filters, 'officer' => $officer, 'waiting' => $waiting,
            'statuses' => PurchaseRequestStatus::options(),
            'units' => ProcurementAccess::seesAll($user) ? Directorate::orderBy('name')->get(['id', 'name']) : collect(),
        ]);
    }

    public function create(Request $request, BudgetService $budget): View
    {
        $user = $request->user();
        abort_unless($user->directorate_id, 403, 'Your account is not posted to a department.');

        return view('procurement.requests.create', [
            'kinds' => ProcurementKind::options(), 'lines' => $budget->optionsFor($user, (int) now()->format('Y')),
            'recommender' => ProcurementAccess::recommenderFor($user),
            'limits' => ['director' => (float) Setting::get('procurement_director_limit', 250000), 'ed' => (float) Setting::get('procurement_ed_limit', 2000000)],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', 'in:'.implode(',', array_keys(ProcurementKind::options()))], 'title' => ['required', 'string', 'max:255'],
            'justification' => ['required', 'string', 'max:10000'], 'budget_line_id' => ['nullable', 'integer', 'exists:budget_lines,id'],
            'needed_by' => ['nullable', 'date', 'after_or_equal:today'],
            'lines' => ['required', 'array', 'max:50'], 'lines.*.description' => ['nullable', 'string', 'max:250'], 'lines.*.unit' => ['nullable', 'string', 'max:30'],
            'lines.*.quantity' => ['nullable', 'numeric', 'min:0', 'max:1000000'], 'lines.*.estimated_unit_cost' => ['nullable', 'numeric', 'min:0', 'max:10000000000'],
        ] + Attachments::rules(), Attachments::messages());
        $pr = $this->service->raise($data, $data['lines'], $request->user(), $request->file('attachments'));

        return redirect()->route('procurement.requests.show', $pr)->with('status', 'Request '.$pr->number.' raised and sent '
            .($pr->status === PurchaseRequestStatus::Recommendation ? 'to '.$pr->recommender?->name.' to recommend.' : 'for approval to '.($pr->approver?->name ?? 'the approver').'.'));
    }

    public function show(Request $request, PurchaseRequest $purchaseRequest): View
    {
        $user = $request->user();
        $pr = $purchaseRequest;
        abort_unless(ProcurementAccess::canSeeRequest($user, $pr), 403);
        $pr->load('lines', 'directorate.head', 'department', 'requester', 'recommender', 'approver', 'approvedBy', 'checker', 'awarder', 'budgetLine.directorate',
            'quotations.supplier', 'quotations.attachments', 'awardedQuotation.supplier', 'order', 'events.user', 'attachments');
        $officer = ProcurementAccess::isOfficer($user);
        $decides = in_array($pr->status, [PurchaseRequestStatus::Approval, PurchaseRequestStatus::AwardReview], true) && ProcurementAccess::canApprove($user, $pr);

        return view('procurement.requests.show', [
            'pr' => $pr, 'officer' => $officer, 'manager' => ProcurementAccess::isManager($user),
            'canRecommend' => ProcurementAccess::canRecommend($user, $pr), 'canApprove' => $decides,
            'budget' => ($decides || $officer) ? $this->service->budgetCheck($pr, $pr->status === PurchaseRequestStatus::AwardReview ? (float) $pr->awardedQuotation?->total : null) : null,
            'suppliers' => $officer && $pr->status === PurchaseRequestStatus::Sourcing
                ? Supplier::active()->whereNotIn('id', $pr->quotations->pluck('supplier_id'))->orderBy('name')->get(['id', 'name', 'categories']) : collect(),
            'minQuotes' => (int) Setting::get('procurement_min_quotations', 3), 'lowest' => $pr->quotations->min('total'),
            'canCancel' => $pr->status->isOpen() && $pr->status !== PurchaseRequestStatus::Ordered && ($pr->requested_by === $user->id || ProcurementAccess::isManager($user)),
        ]);
    }

    public function recommend(Request $request, PurchaseRequest $purchaseRequest): RedirectResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:5000']]);
        $this->service->recommend($purchaseRequest, $data['note'] ?? null, $request->user());

        return back()->with('status', 'Recommended and sent for approval.');
    }

    public function approve(Request $request, PurchaseRequest $purchaseRequest): RedirectResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:5000']]);
        if ($purchaseRequest->status === PurchaseRequestStatus::AwardReview) {
            $this->service->approveAward($purchaseRequest, $data['note'] ?? null, $request->user());

            return back()->with('status', 'Award approved; the order has been issued.');
        }
        $this->service->approve($purchaseRequest, $data['note'] ?? null, $request->user());

        return back()->with('status', 'Approved. Procurement has been told.');
    }

    public function reject(Request $request, PurchaseRequest $purchaseRequest): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:5000']]);
        if ($purchaseRequest->status === PurchaseRequestStatus::AwardReview) {
            $this->service->rejectAward($purchaseRequest, $data['note'], $request->user());

            return back()->with('status', 'Award not approved; back to Procurement.');
        }
        $this->service->reject($purchaseRequest, $data['note'], $request->user());

        return back()->with('status', 'The request has been returned as not approved.');
    }

    public function cancel(Request $request, PurchaseRequest $purchaseRequest): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:5000']]);
        $this->service->cancel($purchaseRequest, $data['note'], $request->user());

        return back()->with('status', 'Request withdrawn.');
    }

    public function comment(Request $request, PurchaseRequest $purchaseRequest): RedirectResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:5000']] + Attachments::rules(), Attachments::messages());
        $this->service->comment($purchaseRequest, $data['body'], $request->file('attachments'), $request->user());

        return back()->with('status', 'Recorded.');
    }

    public function check(Request $request, PurchaseRequest $purchaseRequest): RedirectResponse
    {
        $data = $request->validate(['outcome' => ['required', 'in:store,procure'], 'note' => ['nullable', 'string', 'max:5000']]);
        $this->service->check($purchaseRequest, $data['outcome'], $data['note'] ?? null, $request->user());

        return back()->with('status', $data['outcome'] === 'store' ? 'Closed as supplied from Store.' : 'Record the quotations as they come in.');
    }

    public function storeQuotation(Request $request, PurchaseRequest $purchaseRequest): RedirectResponse
    {
        $data = $request->validate([
            'supplier_id' => ['required', 'integer', 'exists:suppliers,id'], 'reference' => ['nullable', 'string', 'max:60'],
            'quoted_on' => ['required', 'date', 'before_or_equal:today'], 'prices' => ['required', 'array'], 'prices.*' => ['nullable', 'numeric', 'min:0', 'max:10000000000'],
            'delivery_days' => ['nullable', 'integer', 'between:1,365'], 'notes' => ['nullable', 'string', 'max:2000'],
        ] + Attachments::rules(), Attachments::messages());
        $q = $this->service->addQuotation($purchaseRequest, $data, $request->user(), $request->file('attachments'));

        return back()->with('status', 'Quotation from '.$q->supplier->name.' recorded.');
    }

    public function destroyQuotation(Request $request, PurchaseRequest $purchaseRequest, Quotation $quotation): RedirectResponse
    {
        abort_unless($quotation->purchase_request_id === $purchaseRequest->id, 404);
        $this->service->removeQuotation($quotation, $request->user());

        return back()->with('status', 'Quotation removed.');
    }

    public function award(Request $request, PurchaseRequest $purchaseRequest): RedirectResponse
    {
        $data = $request->validate(['quotation_id' => ['required', 'integer'], 'note' => ['nullable', 'string', 'max:5000']]);
        $this->service->award($purchaseRequest, (int) $data['quotation_id'], $data['note'] ?? null, $request->user());
        $pr = $purchaseRequest->fresh('order');

        return $pr->order
            ? redirect()->route('procurement.orders.show', $pr->order)->with('status', $pr->order->kindLabel().' '.$pr->order->number.' issued.')
            : back()->with('status', 'The award is above the approved sum and has gone for approval.');
    }

    public function attachment(Request $request, PurchaseRequest $purchaseRequest, Attachment $attachment): Response
    {
        abort_unless(ProcurementAccess::canSeeRequest($request->user(), $purchaseRequest), 403);

        return $this->download($request, $purchaseRequest, $attachment, $purchaseRequest->quotations);
    }
}
