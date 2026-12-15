<?php

namespace App\Http\Controllers\Work;

use App\Enums\AssignmentStatus;
use App\Enums\Urgency;
use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\Directive;
use App\Models\DirectiveAssignment;
use App\Models\DirectiveUpdate;
use App\Models\Document;
use App\Models\User;
use App\Services\Work\DirectiveService;
use App\Support\Attachments;
use App\Support\DirectiveAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Directives: to me, given by me (or by the principal I act for), each directive's page, and the actions on it. */
class DirectiveController extends Controller
{
    public function __construct(private DirectiveService $directives) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $filters = $request->validate(['view' => ['nullable', 'in:mine,given,all'], 'status' => ['nullable', 'in:open,overdue,review,finished'], 'q' => ['nullable', 'string', 'max:100']]);
        $ids = collect([$user->id])->merge($user->currentPrincipals()->modelKeys())->all();
        $issuers = DirectiveAccess::issuersFor($user);
        $view = $filters['view'] ?? ($issuers->isNotEmpty() && ! DirectiveAssignment::whereIn('user_id', $ids)->whereIn('status', ['assigned', 'acknowledged', 'in_progress'])->exists() ? 'given' : 'mine');
        if ($view === 'all' && ! $user->isEc()) {
            $view = 'mine';
        }
        $status = $filters['status'] ?? 'open';

        $query = Directive::query()->with(['issuer', 'assignments.user'])
            ->when($view === 'mine', fn ($q) => $q->whereHas('assignments', fn ($a) => $a->whereIn('user_id', $ids)))
            ->when($view === 'given', fn ($q) => $q->whereIn('issued_by', $ids))
            ->when($status === 'open', fn ($q) => $q->where('status', 'open'))
            ->when($status === 'overdue', fn ($q) => $q->where('status', 'open')->whereDate('due_on', '<', today()))
            ->when($status === 'review', fn ($q) => $q->where('status', 'open')->whereHas('assignments', fn ($a) => $a->where('status', 'submitted')))
            ->when($status === 'finished', fn ($q) => $q->where('status', '!=', 'open'))
            ->when($filters['q'] ?? null, fn ($q, $t) => $q->where(fn ($w) => $w->where('subject', 'like', "%{$t}%")->orWhere('number', 'like', "%{$t}%")))
            ->orderByRaw("case when status = 'open' then 0 else 1 end")->orderBy('due_on')->orderByDesc('id');

        return view('directives.index', [
            'directives' => $query->paginate(25)->withQueryString(), 'view' => $view, 'status' => $status, 'filters' => $filters,
            'ids' => $ids, 'canIssue' => $issuers->isNotEmpty(),
            'counts' => [
                'mine' => DirectiveAssignment::whereIn('user_id', $ids)->whereIn('status', ['assigned', 'acknowledged', 'in_progress'])->whereHas('directive', fn ($d) => $d->where('status', 'open'))->count(),
                'review' => DirectiveAssignment::where('status', 'submitted')->whereHas('directive', fn ($d) => $d->where('status', 'open')->whereIn('issued_by', $ids))->count(),
            ],
        ]);
    }

    public function create(Request $request): View
    {
        $user = $request->user();
        $issuers = DirectiveAccess::issuersFor($user);
        abort_if($issuers->isEmpty(), 403, 'Only the EC, EDs, Directors and heads of units (or their P.A.s) give directives.');
        $issuer = $issuers->firstWhere('id', (int) $request->query('as')) ?? $issuers->first();

        return view('directives.create', [
            'issuers' => $issuers, 'issuer' => $issuer, 'options' => $this->options(DirectiveAccess::recipients($issuer)->with('directorate')->get()),
            'urgencies' => Urgency::options(), 'due' => collect(Urgency::cases())->mapWithKeys(fn ($u) => [$u->value => DirectiveService::suggestedDue($u)->toDateString()]),
            'documentId' => $request->integer('document') ?: null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'issued_by' => ['required', 'integer'],
            'subject' => ['required', 'string', 'max:200'],
            'instruction' => ['required', 'string', 'max:10000'],
            'urgency' => ['required', Rule::enum(Urgency::class)],
            'due_on' => ['required', 'date'],
            'to' => ['required', 'array', 'min:1', 'max:100'],
            'to.*' => ['integer'],
            'document_id' => ['nullable', 'integer', 'exists:documents,id'],
        ] + Attachments::rules('papers'), Attachments::messages('papers'), ['to' => 'officers', 'due_on' => 'due date']);
        $issuer = DirectiveAccess::issuersFor($request->user())->firstWhere('id', (int) $data['issued_by']);
        abort_unless($issuer, 403);
        if (! empty($data['document_id']) && ! $request->user()->can('view', Document::find($data['document_id']))) {
            unset($data['document_id']);
        }
        $directive = $this->directives->issue($issuer, $data, $data['to'], $request->file('papers', []), $request->user());

        return redirect()->route('directives.show', $directive)->with('status', 'Directive '.$directive->number.' issued to '.$directive->assignments()->count().' officer(s).');
    }

    public function show(Request $request, Directive $directive): View
    {
        $user = $request->user();
        $directive->load('issuer', 'recorder', 'closer', 'document', 'attachments', 'assignments.user.directorate', 'assignments.tasks.assignee', 'updates.user', 'updates.attachments', 'updates.assignment.user');
        abort_unless(DirectiveAccess::canSee($user, $directive), 403);
        $mine = $directive->assignments->first(fn ($a) => $a->user_id === $user->id) ?? $directive->assignments->first(fn ($a) => $a->user && $user->canActFor($a->user));
        if ($mine && $mine->status === AssignmentStatus::Assigned && $directive->status->isOpen()) {
            $this->directives->acknowledge($mine, $user); // opening it is acknowledging it
            $mine->refresh();
        }
        $manages = DirectiveAccess::manages($user, $directive);

        return view('directives.show', [
            'directive' => $directive, 'mine' => $mine, 'manages' => $manages,
            'addOptions' => $manages && $directive->status->isOpen() ? $this->options(DirectiveAccess::recipients($directive->issuer)->whereNotIn('id', $directive->assignments->pluck('user_id'))->with('directorate')->get()) : [],
            'teamOptions' => $mine && $mine->status->isWorking() ? $this->options(DirectiveAccess::recipients($mine->user)->with('directorate')->get()) : [],
        ]);
    }

    public function report(Request $request, DirectiveAssignment $assignment): RedirectResponse
    {
        $data = $request->validate(['progress' => ['nullable', 'integer', 'min:0', 'max:100'], 'note' => ['nullable', 'string', 'max:5000'], 'done' => ['nullable', 'boolean']] + Attachments::rules('evidence'), Attachments::messages('evidence'));
        $done = (bool) ($data['done'] ?? false);
        $this->directives->report($assignment, (int) ($data['progress'] ?? $assignment->progress), $data['note'] ?? null, $done, $request->file('evidence', []), $request->user());

        return back()->with('status', $done ? 'Reported done. '.$assignment->directive->issuer->name.' has been told.' : 'Progress recorded.');
    }

    public function review(Request $request, DirectiveAssignment $assignment): RedirectResponse
    {
        $data = $request->validate(['decision' => ['required', 'in:accept,return'], 'note' => ['nullable', 'string', 'max:2000']]);
        $this->directives->review($assignment, $data['decision'] === 'accept', $data['note'] ?? null, $request->user());

        return back()->with('status', $data['decision'] === 'accept' ? 'Accepted.' : 'Returned to '.$assignment->user->name.'.');
    }

    public function delegate(Request $request, DirectiveAssignment $assignment): RedirectResponse
    {
        $data = $request->validate([
            'assigned_to' => ['required', 'integer', 'exists:users,id'],
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:5000'],
            'due_on' => ['nullable', 'date'],
        ], [], ['assigned_to' => 'officer']);
        $task = $this->directives->delegate($assignment, User::findOrFail($data['assigned_to']), $data + ['urgency' => $assignment->directive->urgency->value], $request->user());

        return back()->with('status', 'Task '.$task->number.' given to '.$task->assignee->name.'.');
    }

    public function note(Request $request, Directive $directive): RedirectResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:5000']] + Attachments::rules('papers'), Attachments::messages('papers'));
        $this->directives->note($directive->load('assignments.user', 'issuer'), $data['body'], $request->file('papers', []), $request->user());

        return back()->with('status', 'Note added.');
    }

    public function officers(Request $request, Directive $directive): RedirectResponse
    {
        $data = $request->validate(['to' => ['required', 'array', 'min:1'], 'to.*' => ['integer']], [], ['to' => 'officers']);
        $this->directives->addOfficers($directive->load('assignments', 'issuer'), $data['to'], $request->user());

        return back()->with('status', 'Added.');
    }

    public function due(Request $request, Directive $directive): RedirectResponse
    {
        $data = $request->validate(['due_on' => ['required', 'date', 'after_or_equal:today']], [], ['due_on' => 'due date']);
        $this->directives->changeDue($directive->load('assignments.user'), $data['due_on'], $request->user());

        return back()->with('status', 'Due date changed.');
    }

    public function close(Request $request, Directive $directive): RedirectResponse
    {
        $data = $request->validate(['action' => ['required', 'in:close,withdraw'], 'closing_note' => ['required', 'string', 'max:500']], [], ['closing_note' => 'reason']);
        $this->directives->close($directive->load('assignments.user'), $data['action'] === 'withdraw', $data['closing_note'], $request->user());

        return back()->with('status', $data['action'] === 'withdraw' ? 'Withdrawn.' : 'Closed.');
    }

    public function paper(Request $request, Directive $directive, Attachment $attachment): Response
    {
        abort_unless(DirectiveAccess::canSee($request->user(), $directive->load('assignments.user', 'issuer')), 403);
        $belongs = ($attachment->attachable_type === $directive->getMorphClass() && (int) $attachment->attachable_id === $directive->id)
            || ($attachment->attachable_type === (new DirectiveUpdate)->getMorphClass() && $directive->updates()->whereKey($attachment->attachable_id)->exists());
        abort_unless($belongs && Storage::disk($attachment->disk)->exists($attachment->path), 404);

        return Storage::disk($attachment->disk)->download($attachment->path, $attachment->original_name, [
            'Content-Type' => $attachment->mime, 'Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** @return list<array{id: int, name: string, detail: string}> */
    private function options(Collection $users): array
    {
        return $users->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'detail' => trim(($u->designation ?: $u->rank->label()).' · '.($u->directorate?->abbreviation ?? 'Office of the EC'))])->values()->all();
    }
}
