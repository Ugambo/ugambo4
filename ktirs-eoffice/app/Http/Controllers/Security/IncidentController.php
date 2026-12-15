<?php

namespace App\Http\Controllers\Security;

use App\Enums\IncidentKind;
use App\Enums\IncidentSeverity;
use App\Enums\IncidentStatus;
use App\Http\Controllers\Concerns\DownloadsUnitPapers;
use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\SecurityIncident;
use App\Models\User;
use App\Services\Security\SecurityPdf;
use App\Services\Security\SecurityService;
use App\Support\Attachments;
use App\Support\SecurityAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Security incidents: reported by anyone, looked into by Security, closed by the head of Security or the EC. */
class IncidentController extends Controller
{
    use DownloadsUnitPapers;

    public function __construct(private SecurityService $service) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $all = SecurityAccess::seesAll($user);
        $filters = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'kind' => ['nullable', Rule::enum(IncidentKind::class)],
            'severity' => ['nullable', Rule::enum(IncidentSeverity::class)], 'status' => ['nullable', 'in:open,all,'.implode(',', array_keys(IncidentStatus::options()))]]);
        $status = $filters['status'] ?? ($all ? 'open' : 'all');
        $incidents = SecurityAccess::scopeIncidents(SecurityIncident::query(), $user)->with('reporter', 'assignee')
            ->when($status === 'open', fn ($q) => $q->where('status', '!=', IncidentStatus::Closed->value))
            ->when(! in_array($status, ['open', 'all'], true), fn ($q) => $q->where('status', $status))
            ->when($filters['kind'] ?? null, fn ($q, $k) => $q->where('kind', $k))
            ->when($filters['severity'] ?? null, fn ($q, $s) => $q->where('severity', $s))
            ->when($filters['q'] ?? null, fn ($q, $t) => $q->where(fn ($w) => $w->where('number', 'like', "%{$t}%")->orWhere('location', 'like', "%{$t}%")->orWhere('description', 'like', "%{$t}%")))
            ->latest('occurred_at')->latest('id')->paginate(25)->withQueryString();

        return view('security.incidents.index', ['incidents' => $incidents, 'filters' => ['status' => $status] + $filters, 'all' => $all,
            'kinds' => IncidentKind::options(), 'severities' => IncidentSeverity::options(), 'statuses' => IncidentStatus::options()]);
    }

    public function create(): View
    {
        return view('security.incidents.create', ['kinds' => IncidentKind::options(), 'severities' => IncidentSeverity::options()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::enum(IncidentKind::class)], 'severity' => ['required', Rule::enum(IncidentSeverity::class)],
            'occurred_at' => ['required', 'date', 'before_or_equal:now'], 'location' => ['required', 'string', 'max:200'],
            'description' => ['required', 'string', 'max:10000'], 'persons_involved' => ['nullable', 'string', 'max:2000'], 'property_involved' => ['nullable', 'string', 'max:2000'],
        ] + Attachments::rules(), Attachments::messages());
        unset($data['attachments']);
        $incident = $this->service->report($data, $request->file('attachments') ?? [], $request->user());

        return redirect()->route('security.incidents.show', $incident)->with('status', 'Reported to Security as '.$incident->number.'.');
    }

    public function show(Request $request, SecurityIncident $incident): View
    {
        $user = $request->user();
        abort_unless(SecurityAccess::canSeeIncident($user, $incident), 403);
        $incident->load('reporter', 'assignee', 'closer', 'events.user', 'attachments');

        return view('security.incidents.show', ['incident' => $incident, 'officer' => SecurityAccess::isOfficer($user),
            'manager' => SecurityAccess::isManager($user), 'officers' => SecurityAccess::isOfficer($user) ? SecurityAccess::officers() : collect()]);
    }

    public function assign(Request $request, SecurityIncident $incident): RedirectResponse
    {
        abort_unless(SecurityAccess::isOfficer($request->user()), 403);
        $data = $request->validate(['assigned_to' => ['required', 'integer', 'exists:users,id']]);
        $this->service->assign($incident, User::findOrFail($data['assigned_to']), $request->user());

        return back()->with('status', 'Investigation assigned.');
    }

    public function comment(Request $request, SecurityIncident $incident): RedirectResponse
    {
        abort_unless(SecurityAccess::canSeeIncident($request->user(), $incident), 403);
        $data = $request->validate(['body' => ['required', 'string', 'max:5000']] + Attachments::rules(), Attachments::messages());
        $this->service->comment($incident, $data['body'], $request->file('attachments'), $request->user());

        return back()->with('status', 'Added to the trail.');
    }

    public function police(Request $request, SecurityIncident $incident): RedirectResponse
    {
        abort_unless(SecurityAccess::isOfficer($request->user()), 403);
        $data = $request->validate(['police_informed' => ['boolean'], 'police_station' => ['nullable', 'string', 'max:150'], 'police_reference' => ['nullable', 'string', 'max:100']]);
        $data['police_informed'] = $request->boolean('police_informed');
        $this->service->police($incident, $data, $request->user());

        return back()->with('status', 'Saved.');
    }

    public function close(Request $request, SecurityIncident $incident): RedirectResponse
    {
        abort_unless(SecurityAccess::isManager($request->user()), 403);
        $data = $request->validate(['findings' => ['required', 'string', 'max:10000'], 'action_taken' => ['required', 'string', 'max:10000']]);
        $this->service->close($incident, $data['findings'], $data['action_taken'], $request->user());

        return back()->with('status', 'Incident closed.');
    }

    public function reopen(Request $request, SecurityIncident $incident): RedirectResponse
    {
        abort_unless(SecurityAccess::isManager($request->user()), 403);
        $data = $request->validate(['note' => ['required', 'string', 'max:2000']]);
        $this->service->reopen($incident, $data['note'], $request->user());

        return back()->with('status', 'Reopened.');
    }

    public function pdf(Request $request, SecurityIncident $incident, SecurityPdf $pdf): Response
    {
        abort_unless(SecurityAccess::canSeeIncident($request->user(), $incident), 403);

        return $pdf->incident($incident);
    }

    public function attachment(Request $request, SecurityIncident $incident, Attachment $attachment): Response
    {
        abort_unless(SecurityAccess::canSeeIncident($request->user(), $incident), 403);

        return $this->download($request, $incident, $attachment, 'security');
    }
}
