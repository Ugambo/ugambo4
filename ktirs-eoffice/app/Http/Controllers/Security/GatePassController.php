<?php

namespace App\Http\Controllers\Security;

use App\Enums\GatePassReason;
use App\Enums\GatePassStatus;
use App\Http\Controllers\Controller;
use App\Models\GatePass;
use App\Services\Security\SecurityPdf;
use App\Services\Security\SecurityService;
use App\Support\SecurityAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Gate passes: any officer asks to take property out; the head of their department approves; Security checks it at the gate. */
class GatePassController extends Controller
{
    public function __construct(private SecurityService $service) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $officer = SecurityAccess::isOfficer($user);
        $filters = $request->validate(['q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:to_me,mine,live,overdue,all,'.implode(',', array_keys(GatePassStatus::options()))]]);
        $status = $filters['status'] ?? ($officer ? 'live' : 'all');
        $passes = SecurityAccess::scopePasses(GatePass::query(), $user)->with('requester', 'directorate', 'approver')
            ->when($status === 'to_me', fn ($q) => $q->where('status', 'requested')->where('approver_id', $user->id))
            ->when($status === 'mine', fn ($q) => $q->where('requested_by', $user->id))
            ->when($status === 'live', fn ($q) => $q->whereIn('status', ['requested', 'approved', 'out']))
            ->when($status === 'overdue', fn ($q) => $q->where('status', 'out')->whereNotNull('expected_return_on')->where('expected_return_on', '<', today()->toDateString()))
            ->when(! in_array($status, ['to_me', 'mine', 'live', 'overdue', 'all'], true), fn ($q) => $q->where('status', $status))
            ->when($filters['q'] ?? null, fn ($q, $t) => $q->where(fn ($w) => $w->where('number', 'like', "%{$t}%")->orWhere('items', 'like', "%{$t}%")))
            ->orderByRaw('case status when ? then 0 when ? then 1 when ? then 2 else 3 end', ['requested', 'approved', 'out'])->latest('id')
            ->paginate(25)->withQueryString();

        return view('security.passes.index', ['passes' => $passes, 'filters' => ['status' => $status] + $filters, 'officer' => $officer,
            'seesAll' => SecurityAccess::seesAll($user), 'statuses' => GatePassStatus::options()]);
    }

    public function create(Request $request): View
    {
        return view('security.passes.create', ['reasons' => GatePassReason::options(), 'approver' => SecurityAccess::passApproverFor($request->user())]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'items' => ['required', 'string', 'max:5000'], 'reason' => ['required', Rule::enum(GatePassReason::class)],
            'destination' => ['nullable', 'string', 'max:200'], 'carrier_name' => ['nullable', 'string', 'max:150'],
            'returnable' => ['boolean'], 'expected_return_on' => ['nullable', 'required_if:returnable,1', 'date', 'after_or_equal:today'],
        ], ['expected_return_on.required_if' => 'Say when it will be brought back.']);
        $data['returnable'] = $request->boolean('returnable');
        $pass = $this->service->requestPass($data, $request->user());

        return redirect()->route('security.passes.show', $pass)->with('status', 'Gate pass '.$pass->number.' sent to '.$pass->approver->name.' for approval.');
    }

    public function show(Request $request, GatePass $pass): View
    {
        $user = $request->user();
        abort_unless(SecurityAccess::canSeePass($user, $pass), 403);
        $pass->load('requester', 'directorate', 'approver', 'outBy', 'returnedBy', 'events.user');

        return view('security.passes.show', ['pass' => $pass, 'officer' => SecurityAccess::isOfficer($user),
            'canDecide' => SecurityAccess::canDecidePass($user, $pass), 'mine' => $pass->requested_by === $user->id]);
    }

    public function decide(Request $request, GatePass $pass): RedirectResponse
    {
        $data = $request->validate(['decision' => ['required', 'in:approve,decline'], 'note' => ['nullable', 'required_if:decision,decline', 'string', 'max:2000']],
            ['note.required_if' => 'Say why it is not approved.']);
        $this->service->decidePass($pass, $data['decision'] === 'approve', $data['note'] ?? null, $request->user());

        return back()->with('status', $data['decision'] === 'approve' ? 'Approved.' : 'Not approved.');
    }

    public function cancel(Request $request, GatePass $pass): RedirectResponse
    {
        abort_unless($pass->requested_by === $request->user()->id || SecurityAccess::isOfficer($request->user()), 403);
        $this->service->cancelPass($pass, $request->user());

        return back()->with('status', 'Cancelled.');
    }

    public function out(Request $request, GatePass $pass): RedirectResponse
    {
        abort_unless(SecurityAccess::isOfficer($request->user()), 403);
        $data = $request->validate(['note' => ['nullable', 'string', 'max:1000']]);
        $this->service->passOut($pass, $data['note'] ?? null, $request->user());

        return back()->with('status', 'Checked out at the gate.');
    }

    public function returned(Request $request, GatePass $pass): RedirectResponse
    {
        abort_unless(SecurityAccess::isOfficer($request->user()), 403);
        $data = $request->validate(['return_note' => ['nullable', 'string', 'max:500']]);
        $this->service->passReturned($pass, $data['return_note'] ?? null, $request->user());

        return back()->with('status', 'Recorded as brought back.');
    }

    public function pdf(Request $request, GatePass $pass, SecurityPdf $pdf): Response
    {
        abort_unless(SecurityAccess::canSeePass($request->user(), $pass), 403);

        return $pdf->pass($pass);
    }
}
