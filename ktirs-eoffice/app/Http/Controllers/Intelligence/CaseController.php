<?php

namespace App\Http\Controllers\Intelligence;

use App\Enums\IntelClassification;
use App\Enums\IntelOutcome;
use App\Enums\Urgency;
use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\IntelCase;
use App\Models\IntelCaseMember;
use App\Models\IntelEscalation;
use App\Models\IntelEvidence;
use App\Models\IntelHistory;
use App\Models\IntelReport;
use App\Models\IntelTip;
use App\Models\Setting;
use App\Models\User;
use App\Services\DocumentPdfService;
use App\Services\Intel\IntelService;
use App\Support\Attachments;
use App\Support\IntelAccess;
use App\Support\Letterhead;
use App\Support\WorkingDays;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Intelligence cases: the list, opening one, its page, moving it along, who may see it, the brief and its papers. */
class CaseController extends Controller
{
    public function __construct(private IntelService $intel) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless(IntelAccess::usesModule($user), 403);
        $filters = $request->validate([
            'status' => ['nullable', 'in:live,open,investigating,review,shelved,closed,overdue,all'], 'kind' => ['nullable', Rule::in(array_keys(IntelService::KINDS))],
            'view' => ['nullable', 'in:all,lead'], 'q' => ['nullable', 'string', 'max:100'],
        ]);
        $status = $filters['status'] ?? 'live';

        $cases = IntelAccess::scopeCases(IntelCase::query(), $user)->with('lead')
            ->when($status === 'live', fn ($q) => $q->whereIn('status', ['open', 'investigating', 'review']))
            ->when($status === 'overdue', fn ($q) => $q->whereIn('status', ['open', 'investigating'])->whereDate('target_on', '<', today()))
            ->when(in_array($status, ['open', 'investigating', 'review', 'shelved', 'closed'], true), fn ($q) => $q->where('status', $status))
            ->when($filters['kind'] ?? null, fn ($q, $k) => $q->where('kind', $k))
            ->when(($filters['view'] ?? null) === 'lead', fn ($q) => $q->where('lead_id', $user->id))
            ->when($filters['q'] ?? null, fn ($q, $t) => $q->where(fn ($w) => $w->where('number', 'like', "%{$t}%")->orWhere('title', 'like', "%{$t}%")
                ->orWhere('subject_name', 'like', "%{$t}%")->orWhere('subject_org', 'like', "%{$t}%")->orWhere('subject_tin', 'like', "%{$t}%")))
            ->orderByRaw("case status when 'review' then 0 when 'investigating' then 1 when 'open' then 2 when 'shelved' then 3 else 4 end")
            ->orderByDesc('id')->paginate(25)->withQueryString();

        return view('intelligence.cases.index', [
            'cases' => $cases, 'filters' => $filters, 'status' => $status, 'kinds' => IntelService::KINDS,
            'escalations' => IntelEscalation::with('intelCase')->where('to_user_id', $user->id)->where('status', '!=', 'actioned')->latest()->get(),
            'canOpen' => IntelAccess::canOpenCase($user),
        ]);
    }

    public function create(Request $request): View
    {
        $user = $request->user();
        abort_unless(IntelAccess::canOpenCase($user), 403);
        $tip = $request->integer('tip') ? IntelTip::with('reporter')->findOrFail($request->integer('tip')) : null;
        if ($tip) {
            abort_unless(IntelAccess::handlesTips($user) && $tip->status === 'received', 403);
        }

        return view('intelligence.cases.create', $this->formData($user) + ['case' => null, 'tip' => $tip]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate($this->rules() + Attachments::rules('papers') + ['tip_id' => ['nullable', 'integer', 'exists:intel_tips,id']],
            Attachments::messages('papers'), $this->attributes());
        $tip = ! empty($data['tip_id']) ? IntelTip::find($data['tip_id']) : null;
        $case = $this->intel->open($data, $user, $request->file('papers', []), $tip);

        return redirect()->route('intelligence.cases.show', $case)->with('status', 'Case '.$case->number.' opened.');
    }

    public function show(Request $request, IntelCase $case): View
    {
        $user = $request->user();
        abort_unless(IntelAccess::seesCase($user, $case), 403);
        $this->intel->logView($case, $user);
        $case->load('lead', 'opener', 'closer', 'subjectUser', 'tip.reporter', 'tip.attachments', 'attachments', 'activeMembers.user', 'activeMembers.granter',
            'evidence.holder', 'evidence.attachments', 'reports.author', 'reports.reviewer', 'reports.attachments', 'findings.recorder', 'findings.decider',
            'escalations.toUser', 'escalations.escalator');
        $manages = IntelAccess::canManage($user, $case);

        return view('intelligence.cases.show', [
            'case' => $case, 'manages' => $manages, 'leads' => IntelAccess::canLead($user, $case), 'contributes' => IntelAccess::canContribute($user, $case),
            'canPrint' => IntelAccess::canPrint($user, $case), 'kinds' => IntelService::KINDS, 'risks' => IntelService::RISKS,
            'history' => $case->history()->with('user')->when(! $manages, fn ($q) => $q->where('action', '!=', 'viewed'))->latest('id')->limit(200)->get(),
            'viewers' => $manages ? IntelHistory::where('intel_case_id', $case->id)->where('action', 'viewed')->with('user')
                ->selectRaw('user_id, count(*) as times, max(created_at) as last_at')->groupBy('user_id')->orderByDesc('last_at')->get() : collect(),
            'people' => $manages || IntelAccess::canContribute($user, $case) ? $this->people($case) : [],
            'officers' => $manages ? $this->officerOptions() : [],
            'outcomes' => IntelOutcome::options(), 'evidenceKinds' => IntelEvidence::KINDS, 'bodies' => IntelEscalation::BODIES,
            'reporterName' => $case->tip ? IntelAccess::reporterName($user, $case->tip) : null,
        ]);
    }

    public function edit(Request $request, IntelCase $case): View
    {
        abort_unless(IntelAccess::canManage($request->user(), $case), 403);

        return view('intelligence.cases.create', $this->formData($request->user(), $case) + ['case' => $case, 'tip' => null]);
    }

    public function update(Request $request, IntelCase $case): RedirectResponse
    {
        $rules = $this->rules();
        unset($rules['lead_id']);
        $data = $request->validate($rules, [], $this->attributes());
        $this->intel->change($case, $data, $request->user());

        return redirect()->route('intelligence.cases.show', $case)->with('status', 'Saved.');
    }

    /** Moves the case along: start, send for review, return, shelve, resume, close, reopen. */
    public function step(Request $request, IntelCase $case): RedirectResponse
    {
        $data = $request->validate([
            'step' => ['required', 'in:start,review,return,shelve,resume,close,reopen'],
            'note' => ['nullable', 'required_if:step,review,return,shelve,close,reopen', 'string', 'max:5000'],
            'outcome' => ['nullable', 'required_if:step,close', Rule::enum(IntelOutcome::class)],
        ], ['note.required_if' => 'Write a note.', 'outcome.required_if' => 'Choose the outcome.']);
        $user = $request->user();
        $note = (string) ($data['note'] ?? '');
        match ($data['step']) {
            'start' => $this->intel->start($case, $user),
            'review' => $this->intel->sendForReview($case, $note, $user),
            'return' => $this->intel->returnCase($case, $note, $user),
            'shelve' => $this->intel->shelve($case, $note, $user),
            'resume' => $this->intel->resume($case, $user),
            'close' => $this->intel->close($case, $data['outcome'], $note, $user),
            'reopen' => $this->intel->reopen($case, $note, $user),
        };

        return back()->with('status', match ($data['step']) {
            'start' => 'Investigation started.', 'review' => 'Sent for review.', 'return' => 'Returned to the lead officer.', 'shelve' => 'Case shelved.',
            'resume' => 'Case resumed.', 'close' => 'Case closed.', 'reopen' => 'Case reopened.',
        });
    }

    public function lead(Request $request, IntelCase $case): RedirectResponse
    {
        $data = $request->validate(['lead_id' => ['required', 'integer', 'exists:users,id']], [], ['lead_id' => 'lead officer']);
        $this->intel->setLead($case, (int) $data['lead_id'], $request->user());

        return back()->with('status', 'Lead officer changed.');
    }

    public function grant(Request $request, IntelCase $case): RedirectResponse
    {
        $data = $request->validate(['user_id' => ['required', 'integer', 'exists:users,id'], 'level' => ['required', 'in:view,contribute'], 'reason' => ['required', 'string', 'max:300']],
            [], ['user_id' => 'person']);
        $person = User::findOrFail($data['user_id']);
        $this->intel->grant($case, $person, $data['level'], $data['reason'], $request->user());

        return back()->with('status', $person->name.' may now '.($data['level'] === 'contribute' ? 'work on' : 'read').' this case.');
    }

    public function revoke(Request $request, IntelCase $case, IntelCaseMember $member): RedirectResponse
    {
        $this->intel->revoke($case, $member, $request->user());

        return back()->with('status', 'Access taken away from '.$member->user->name.'.');
    }

    public function note(Request $request, IntelCase $case): RedirectResponse
    {
        $data = $request->validate(['body' => ['nullable', 'string', 'max:5000']] + Attachments::rules('papers'), Attachments::messages('papers'));
        $this->intel->note($case, $data['body'] ?? null, $request->user(), $request->file('papers', []));

        return back()->with('status', 'Added to the case.');
    }

    public function brief(Request $request, IntelCase $case, DocumentPdfService $pdfs): Response
    {
        $user = $request->user();
        abort_unless(IntelAccess::canPrint($user, $case), 403);
        $case->load('lead', 'opener', 'closer', 'evidence.holder', 'reports.author', 'findings', 'escalations.toUser', 'activeMembers.user');
        $this->intel->log($case, $user, 'printed');

        return Pdf::loadView('pdf.intel-brief', [
            'case' => $case, 'kinds' => IntelService::KINDS, 'risks' => IntelService::RISKS, 'printedBy' => $user,
            'org' => ['name' => Setting::get('org_name'), 'short' => Setting::get('org_short_name')],
            'logo' => $pdfs->logoDataUri(), 'band' => Letterhead::bandFor((string) config('eoffice.intelligence_department', 'IIU')),
            'evidenceKinds' => IntelEvidence::KINDS,
        ])->setPaper('a4')->setOption(['isRemoteEnabled' => false])->download(str_replace('/', '-', $case->number).'-brief.pdf');
    }

    /** A paper of the case, of its evidence, of its field reports or of the information it came from. */
    public function paper(Request $request, IntelCase $case, Attachment $attachment): Response
    {
        abort_unless(IntelAccess::seesCase($request->user(), $case), 403);
        $id = (int) $attachment->attachable_id;
        $belongs = match ($attachment->attachable_type) {
            IntelCase::class => $id === $case->id,
            IntelEvidence::class => $case->evidence()->whereKey($id)->exists(),
            IntelReport::class => $case->reports()->whereKey($id)->exists(),
            IntelTip::class => $case->tip_id === $id,
            default => false,
        };
        abort_unless($belongs && Storage::disk($attachment->disk)->exists($attachment->path), 404);
        $this->intel->log($case, $request->user(), 'file', 'Downloaded '.$attachment->original_name);

        return Storage::disk($attachment->disk)->download($attachment->path, $attachment->original_name, [
            'Content-Type' => $attachment->mime, 'Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    // ------------------------------------------------------------------ helpers

    private function rules(): array
    {
        return [
            'kind' => ['required', Rule::in(array_keys(IntelService::KINDS))],
            'title' => ['required', 'string', 'max:200'],
            'summary' => ['required', 'string', 'max:10000'],
            'classification' => ['required', Rule::enum(IntelClassification::class)],
            'subject_name' => ['nullable', 'string', 'max:200'],
            'subject_tin' => ['nullable', 'string', 'max:40'],
            'subject_org' => ['nullable', 'string', 'max:200'],
            'subject_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'source' => ['nullable', 'string', 'max:500'],
            'risk' => ['required', Rule::in(array_keys(IntelService::RISKS))],
            'urgency' => ['required', Rule::enum(Urgency::class)],
            'lead_id' => ['required', 'integer', 'exists:users,id'],
            'target_on' => ['nullable', 'date'],
        ];
    }

    private function attributes(): array
    {
        return ['subject_user_id' => 'member of staff', 'lead_id' => 'lead officer', 'target_on' => 'target date', 'subject_tin' => 'TIN'];
    }

    private function formData(User $user, ?IntelCase $case = null): array
    {
        $classes = IntelAccess::classifications($user);
        if ($case && ! isset($classes[$case->classification->value])) {
            $classes[$case->classification->value] = $case->classification->label();
        }

        return [
            'kinds' => IntelService::KINDS, 'risks' => IntelService::RISKS, 'urgencies' => Urgency::options(), 'classifications' => $classes,
            'classHelp' => collect(IntelClassification::cases())->mapWithKeys(fn ($c) => [$c->value => $c->help()])->all(),
            'officers' => $this->officerOptions(), 'staff' => $this->staffOptions(),
            'defaultLead' => IntelAccess::isOfficer($user) ? $user->id : IntelAccess::head()?->id,
            'defaultTarget' => WorkingDays::add(today(), (int) Setting::get('intel_case_days', 20))->toDateString(),
        ];
    }

    /** @return list<array{id: int, name: string, detail: string}> */
    private function officerOptions(): array
    {
        return $this->intel->leads()->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'detail' => $u->designation ?: $u->rank->label()])->values()->all();
    }

    /** @return list<array{id: int, name: string, detail: string}> */
    private function staffOptions(): array
    {
        return User::active()->with('directorate')->orderBy('name')->get()
            ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'detail' => trim(($u->staff_id ? $u->staff_id.' · ' : '').($u->designation ?: $u->rank->label()).' · '.($u->directorate?->abbreviation ?? 'Office of the EC'))])->all();
    }

    /** Staff who may be given access or escalated to: never the subject. */
    private function people(IntelCase $case): array
    {
        return collect($this->staffOptions())->reject(fn ($o) => $o['id'] === $case->subject_user_id)->values()->all();
    }
}
