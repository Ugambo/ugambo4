<?php

namespace App\Http\Controllers\TaxAdmin;

use App\Enums\RefundStatus;
use App\Http\Controllers\Controller;
use App\Models\Refund;
use App\Models\TaxHead;
use App\Models\Taxpayer;
use App\Services\TaxAdmin\RefundService;
use App\Support\TaxAdminAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Spatie\Activitylog\Models\Activity;

/** Refund claims: review, approval (the EC above the threshold) and payment by Finance. */
class RefundController extends Controller
{
    public function __construct(private RefundService $service) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->canSeeTaxAdmin() || $user->canManageFinance(), 403);
        $filters = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'status' => ['nullable', 'string', 'in:open,all,'.implode(',', array_keys(RefundStatus::options()))]]);
        $status = $filters['status'] ?? ($user->canSeeTaxAdmin() ? 'open' : RefundStatus::Approved->value);
        $refunds = $this->scoped($user)->with('taxpayer', 'taxHead', 'office')
            ->when($status === 'open', fn ($q) => $q->open(), fn ($q) => $status !== 'all' ? $q->where('status', $status) : $q)
            ->when($filters['q'] ?? null, fn ($q, $t) => $q->where(fn ($w) => $w->where('number', 'like', "%{$t}%")->orWhereHas('taxpayer', fn ($tp) => $tp->where('name', 'like', "%{$t}%")->orWhere('tin', 'like', "%{$t}%"))))
            ->latest('id')->paginate(25)->withQueryString();

        return view('tax-admin.refunds.index', [
            'refunds' => $refunds, 'filters' => ['status' => $status] + $filters, 'statuses' => RefundStatus::options(),
            'canAdd' => TaxAdminAccess::workOffices($user)->isNotEmpty(),
        ]);
    }

    public function create(Request $request): View
    {
        $user = $request->user();
        $offices = TaxAdminAccess::workOffices($user);
        abort_if($offices->isEmpty(), 403);

        return view('tax-admin.refunds.create', [
            'offices' => $offices, 'heads' => TaxHead::active()->ordered()->get(['id', 'name']), 'selected' => $request->integer('taxpayer') ?: null,
            'taxpayers' => TaxAdminAccess::scope(Taxpayer::active(), $user)->orderBy('name')->limit(500)->get(['id', 'name', 'tin', 'revenue_centre_id']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'taxpayer_id' => ['required', 'integer', 'exists:taxpayers,id'], 'tax_head_id' => ['required', 'integer', 'exists:tax_heads,id'],
            'revenue_centre_id' => ['required', 'integer', 'exists:revenue_centres,id'], 'received_on' => ['required', 'date'],
            'amount_claimed' => ['required', 'numeric', 'min:1', 'max:99999999999999'], 'grounds' => ['required', 'string', 'max:5000'],
        ]);
        $refund = $this->service->receive($data, $request->user());

        return redirect()->route('tax-admin.refunds.show', $refund)->with('status', 'Refund claim '.$refund->number.' recorded.');
    }

    public function show(Request $request, Refund $refund): View
    {
        $user = $request->user();
        abort_unless(TaxAdminAccess::canSeeOffice($user, $refund->revenue_centre_id) || ($user->canManageFinance() && in_array($refund->status, [RefundStatus::Approved, RefundStatus::Paid], true)), 403);
        $refund->load('taxpayer', 'taxHead', 'office', 'creator', 'recommender', 'decider');

        return view('tax-admin.refunds.show', [
            'refund' => $refund, 'canWork' => TaxAdminAccess::canWorkAt($user, $refund->revenue_centre_id), 'isManager' => TaxAdminAccess::isManager($user),
            'canApprove' => RefundService::canApprove($refund, $user), 'canPay' => $user->canManageFinance(),
            'history' => Activity::forSubject($refund)->with('causer')->latest('id')->get(),
        ]);
    }

    public function recommend(Request $request, Refund $refund): RedirectResponse
    {
        $data = $request->validate(['amount_approved' => ['required', 'numeric', 'min:0'], 'review_note' => ['required', 'string', 'max:2000']], ['review_note.required' => 'Say what was checked (receipts, assessment, the overpayment).']);
        $this->service->recommend($refund, (float) $data['amount_approved'], $data['review_note'], $request->user());

        return back()->with('status', 'Recommended for approval.');
    }

    public function approve(Request $request, Refund $refund): RedirectResponse
    {
        $data = $request->validate(['decision_note' => ['nullable', 'string', 'max:2000']]);
        $this->service->approve($refund, $data['decision_note'] ?? null, $request->user());

        return back()->with('status', 'Refund approved. Finance & Accounts is told to pay it.');
    }

    public function reject(Request $request, Refund $refund): RedirectResponse
    {
        $data = $request->validate(['decision_note' => ['required', 'string', 'max:2000']]);
        $this->service->reject($refund, $data['decision_note'], $request->user());

        return back()->with('status', 'Refund claim rejected.');
    }

    public function pay(Request $request, Refund $refund): RedirectResponse
    {
        $data = $request->validate(['paid_on' => ['required', 'date'], 'payment_reference' => ['required', 'string', 'max:100']]);
        $this->service->markPaid($refund, $data, $request->user());

        return back()->with('status', 'Payment recorded.');
    }

    /** Tax administration staff see their offices' claims; Finance sees those approved or paid. */
    private function scoped($user)
    {
        if ($user->canSeeTaxAdmin()) {
            return TaxAdminAccess::scope(Refund::query(), $user);
        }

        return Refund::whereIn('status', [RefundStatus::Approved->value, RefundStatus::Paid->value]);
    }
}
