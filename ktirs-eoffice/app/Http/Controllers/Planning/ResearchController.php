<?php

namespace App\Http\Controllers\Planning;

use App\Http\Controllers\Concerns\DownloadsUnitPapers;
use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\Directorate;
use App\Models\ResearchProject;
use App\Models\User;
use App\Services\Planning\ResearchService;
use App\Support\Attachments;
use App\Support\PlanningAccess;
use App\Support\UserOptions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Research projects and studies of Planning, Research & Statistics. */
class ResearchController extends Controller
{
    use DownloadsUnitPapers;

    public function __construct(private ResearchService $service) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless(PlanningAccess::seesResearch($user) || PlanningAccess::isOfficer($user), 403);
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'], 'kind' => ['nullable', Rule::in(array_keys(ResearchProject::KINDS))],
            'status' => ['nullable', Rule::in(array_merge(['open', 'mine', 'all'], array_keys(ResearchProject::STATUSES)))],
        ]);
        $status = $filters['status'] ?? 'open';
        $projects = PlanningAccess::scopeResearch(ResearchProject::query(), $user)->with('lead', 'directorate')
            ->when($status === 'open', fn ($q) => $q->open())
            ->when($status === 'mine', fn ($q) => $q->where(fn ($w) => $w->where('lead_id', $user->id)->orWhereJsonContains('team_ids', $user->id)->orWhere('created_by', $user->id)))
            ->when(! in_array($status, ['open', 'mine', 'all'], true), fn ($q) => $q->where('status', $status))
            ->when($filters['kind'] ?? null, fn ($q, $k) => $q->where('kind', $k))
            ->when($filters['q'] ?? null, fn ($q, $t) => $q->where(fn ($w) => $w->where('number', 'like', "%{$t}%")->orWhere('title', 'like', "%{$t}%")))
            ->latest('id')->paginate(25)->withQueryString();

        return view('planning.research.index', ['projects' => $projects, 'filters' => ['status' => $status] + $filters, 'officer' => PlanningAccess::isOfficer($user)]);
    }

    public function create(Request $request): View
    {
        abort_unless(PlanningAccess::isOfficer($request->user()), 403);

        return $this->form(new ResearchProject(['kind' => 'revenue_study', 'lead_id' => $request->user()->id]));
    }

    public function edit(Request $request, ResearchProject $project): View
    {
        abort_unless(PlanningAccess::isOfficer($request->user()), 403);

        return $this->form($project);
    }

    private function form(ResearchProject $project): View
    {
        return view('planning.research.form', ['project' => $project, 'units' => Directorate::active()->orderBy('name')->get(['id', 'name']), 'userOptions' => UserOptions::active()]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(PlanningAccess::isOfficer($request->user()), 403);
        $data = $request->validate($this->rules() + Attachments::rules(), $this->messages());
        $project = $this->service->propose($data, $request->file('attachments'), $request->user());

        return redirect()->route('planning.research.show', $project)->with('status', 'Proposed as '.$project->number.' and sent for approval.');
    }

    public function update(Request $request, ResearchProject $project): RedirectResponse
    {
        abort_unless(PlanningAccess::isOfficer($request->user()), 403);
        $this->service->update($project, $request->validate($this->rules(), $this->messages()), $request->user());

        return redirect()->route('planning.research.show', $project)->with('status', 'Changed.');
    }

    private function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'], 'kind' => ['required', Rule::in(array_keys(ResearchProject::KINDS))],
            'directorate_id' => ['nullable', 'integer', 'exists:directorates,id'], 'objectives' => ['required', 'string', 'max:5000'],
            'methodology' => ['nullable', 'string', 'max:5000'], 'scope' => ['nullable', 'string', 'max:2000'],
            'lead_id' => ['required', 'integer', 'exists:users,id'], 'team_ids' => ['nullable', 'array', 'max:20'], 'team_ids.*' => ['integer', 'exists:users,id'],
            'starts_on' => ['nullable', 'date'], 'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'], 'budget' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
        ];
    }

    private function messages(): array
    {
        return ['lead_id.required' => 'Choose who leads it.', 'ends_on.after_or_equal' => 'The end cannot be before the start.'];
    }

    public function show(Request $request, ResearchProject $project): View
    {
        $user = $request->user();
        abort_unless(PlanningAccess::canSeeResearch($user, $project), 403);
        $project->load('lead', 'directorate', 'decider', 'accepter', 'creator', 'events.user', 'attachments');
        $approver = PlanningAccess::researchApprover($project->creator);

        return view('planning.research.show', [
            'project' => $project, 'team' => $project->team(), 'approver' => $approver, 'isApprover' => $approver?->is($user) ?? false,
            'officer' => PlanningAccess::isOfficer($user), 'isLead' => $project->lead_id === $user->id, 'isHead' => PlanningAccess::isHead($user),
        ]);
    }

    public function decide(Request $request, ResearchProject $project): RedirectResponse
    {
        $this->assertApprover($request->user(), $project);
        $data = $request->validate(['decision' => ['required', 'in:approve,reject'], 'note' => ['nullable', 'string', 'max:2000']]);
        $this->service->decide($project, $data['decision'] === 'approve', $data['note'] ?? null, $request->user());

        return back()->with('status', $data['decision'] === 'approve' ? 'Approved.' : 'Not approved.');
    }

    public function start(Request $request, ResearchProject $project): RedirectResponse
    {
        abort_unless($project->lead_id === $request->user()->id || PlanningAccess::isOfficer($request->user()), 403);
        $this->service->start($project, $request->user());

        return back()->with('status', 'Marked under way.');
    }

    public function report(Request $request, ResearchProject $project): RedirectResponse
    {
        abort_unless($project->lead_id === $request->user()->id, 403);
        $data = $request->validate(['findings' => ['required', 'string', 'max:10000'], 'recommendations' => ['required', 'string', 'max:10000']] + Attachments::rules(), Attachments::messages());
        $this->service->submitReport($project, $data, $request->file('attachments'), $request->user());

        return back()->with('status', 'Report sent for acceptance.');
    }

    public function review(Request $request, ResearchProject $project): RedirectResponse
    {
        $this->assertApprover($request->user(), $project);
        $data = $request->validate(['decision' => ['required', 'in:accept,return'], 'note' => ['nullable', 'string', 'max:2000']]);
        $this->service->review($project, $data['decision'] === 'accept', $data['note'] ?? null, $request->user());

        return back()->with('status', $data['decision'] === 'accept' ? 'Report accepted; the project is completed.' : 'Report returned to the lead.');
    }

    public function cancel(Request $request, ResearchProject $project): RedirectResponse
    {
        abort_unless(PlanningAccess::isHead($request->user()) || $request->user()->isEc(), 403);
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);
        $this->service->cancel($project, $data['reason'], $request->user());

        return back()->with('status', 'Cancelled.');
    }

    public function comment(Request $request, ResearchProject $project): RedirectResponse
    {
        abort_unless(PlanningAccess::canSeeResearch($request->user(), $project), 403);
        $data = $request->validate(['body' => ['required', 'string', 'max:5000']] + Attachments::rules(), Attachments::messages());
        $this->service->comment($project, $data['body'], $request->file('attachments'), $request->user());

        return back()->with('status', 'Message added.');
    }

    public function attachment(Request $request, ResearchProject $project, Attachment $attachment): Response
    {
        abort_unless(PlanningAccess::canSeeResearch($request->user(), $project), 403);

        return $this->download($request, $project, $attachment, 'planning');
    }

    private function assertApprover(User $user, ResearchProject $project): void
    {
        abort_unless(PlanningAccess::researchApprover($project->creator)?->is($user), 403);
    }
}
