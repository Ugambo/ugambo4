<?php

namespace App\Http\Controllers\Security;

use App\Enums\GateEntryKind;
use App\Enums\GatePassStatus;
use App\Http\Controllers\Controller;
use App\Models\GateEntry;
use App\Models\GatePass;
use App\Models\User;
use App\Services\Security\SecurityService;
use App\Support\SecurityAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** The gate log: visitors, vehicles, deliveries and contractors in and out of the premises. */
class GateController extends Controller
{
    public function __construct(private SecurityService $service) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless(SecurityAccess::seesAll($user), 403);
        $filters = $request->validate(['day' => ['nullable', 'date'], 'gate' => ['nullable', 'string', 'max:100'],
            'kind' => ['nullable', Rule::enum(GateEntryKind::class)], 'q' => ['nullable', 'string', 'max:100']]);
        $day = Carbon::parse($filters['day'] ?? today())->startOfDay();
        $search = fn ($q) => $q->when($filters['gate'] ?? null, fn ($w, $g) => $w->where('gate', $g))
            ->when($filters['kind'] ?? null, fn ($w, $k) => $w->where('kind', $k))
            ->when($filters['q'] ?? null, fn ($w, $t) => $w->where(fn ($x) => $x->where('name', 'like', "%{$t}%")->orWhere('plate_number', 'like', "%{$t}%")
                ->orWhere('organisation', 'like', "%{$t}%")->orWhere('tag_no', 'like', "%{$t}%")));

        return view('security.gate.index', [
            'inside' => GateEntry::onPremises()->with('host', 'logger')->tap($search)->orderBy('in_at')->get(),
            'log' => GateEntry::with('host', 'logger', 'outLogger', 'gatePass')->whereBetween('in_at', [$day, $day->copy()->endOfDay()])->tap($search)->latest('in_at')->get(),
            'day' => $day, 'filters' => $filters, 'gates' => SecurityAccess::gates(), 'kinds' => GateEntryKind::options(),
            'officer' => SecurityAccess::isOfficer($user),
            'staff' => User::active()->orderBy('name')->get(['id', 'name', 'designation']),
            'passes' => GatePass::where('status', GatePassStatus::Approved->value)->with('requester')->latest('decided_at')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(SecurityAccess::isOfficer($request->user()), 403);
        $data = $request->validate([
            'kind' => ['required', Rule::enum(GateEntryKind::class)], 'gate' => ['required', Rule::in(SecurityAccess::gates())],
            'name' => ['required', 'string', 'max:150'], 'organisation' => ['nullable', 'string', 'max:200'], 'phone' => ['nullable', 'string', 'max:30'],
            'plate_number' => ['nullable', 'required_if:kind,vehicle', 'string', 'max:20'], 'host_id' => ['nullable', 'integer', 'exists:users,id'],
            'purpose' => ['required', 'string', 'max:300'], 'items' => ['nullable', 'string', 'max:500'], 'tag_no' => ['nullable', 'string', 'max:20'],
            'gate_pass_id' => ['nullable', 'integer', 'exists:gate_passes,id'],
        ], ['plate_number.required_if' => 'Write the plate number of the vehicle.', 'gate.in' => 'Choose one of the gates.']);
        $entry = $this->service->signIn($data, $request->user());

        return back()->with('status', $entry->name.' signed in at '.$entry->in_at->format('H:i').'.');
    }

    public function signOut(Request $request, GateEntry $entry): RedirectResponse
    {
        abort_unless(SecurityAccess::isOfficer($request->user()), 403);
        $data = $request->validate(['note' => ['nullable', 'string', 'max:200']]);
        $this->service->signOut($entry, $data['note'] ?? null, $request->user());

        return back()->with('status', $entry->name.' signed out.');
    }
}
