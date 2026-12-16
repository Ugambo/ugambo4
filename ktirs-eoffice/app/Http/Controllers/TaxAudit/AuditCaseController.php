<?php

namespace App\Http\Controllers\TaxAudit;

use App\Enums\AuditOutcome;
use App\Enums\AuditStatus;
use App\Enums\AuditType;
use App\Enums\TaxpayerType;
use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\AuditCase;
use App\Models\AuditCaseDocument;
use App\Models\AuditCaseEvent;
use App\Models\AuditFinding;
use App\Models\AuditPlan;
use App\Models\LegalMatter;
use App\Models\RevenueCentre;
use App\Models\TaxHead;
use App\Models\User;
use App\Services\TaxAudit\AuditService;
use App\Services\TaxAudit\TaxAuditLetters;
use App\Support\Attachments;
use App\Support\LegalAccess;
use App\Support\Roles;
use App\Support\TaxAuditAccess;
use App\Support\WorkingPaperAccess;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** The audit case register and each case file. */
class AuditCaseController extends Controller
{
    public function __construct(private AuditService $audits) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->canSeeTaxAudit(), 403);
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'], 'status' => ['nullable', 'string', 'max:20'], 'lead' => ['nullable', 'integer'],
            'office' => ['nullable', 'integer'], 'year' => ['nullable', 'integer', 'min:2000', 'max:2100'], 'mine' => ['nullable', 'boolean'],
        ]);
        $cases = TaxAuditAccess::scopeCases(AuditCase::query(), $user)->withTotals()->with('lead', 'office', 'plan')
            ->when($filters['q'] ?? null, fn ($q, $t) => $q->where(fn ($w) => $w->where('taxpayer_name', 'like', "%{$t}%")->orWhere('tin', 'like', "%{$t}%")->orWhere('number', 'like', "%{$t}%")))
            ->when(($filters['status'] ?? '') === 'open', fn ($q) => $q->open())
            ->when(AuditStatus::tryFrom($filters['status'] ?? ''), fn ($q, $s) => $q->where('status', $s->value))
            ->when($filters['lead'] ?? null, fn ($q, $id) => $q->where('lead_id', $id))
            ->when($filters['office'] ?? null, fn ($q, $id) => $q->where('revenue_centre_id', $id))
            ->when($filters['year'] ?? null, fn ($q, $y) => $q->whereYear('created_at', $y))
            ->when($filters['mine'] ?? false, fn ($q) => $q->where(fn ($w) => $w->where('lead_id', $user->id)->orWhereHas('members', fn ($m) => $m->where('users.id', $user->id))))
            ->orderByRaw("case when status = 'closed' then 1 else 0 end")->latest('id')->paginate(25)->withQueryString();

        $counts = TaxAuditAccess::scopeCases(AuditCase::query(), $user)->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        return view('tax-audit.cases.index', [
            'cases' => $cases, 'filters' => $filters, 'counts' => $counts,
            'statuses' => AuditStatus::options(), 'offices' => RevenueCentre::ordered()->get(['id', 'name']),
            'leads' => $this->auditors(), 'isManager' => TaxAuditAccess::isManager($user),
        ]);
    }

    public function create(Request $request): View
    {
        $plan = $request->filled('plan') ? AuditPlan::findOrFail($request->integer('plan')) : null;
        abort_unless($plan ? ($plan->isEditable() && TaxAuditAccess::isAuditor($request->user())) : TaxAuditAccess::isManager($request->user()), 403);

        return view('tax-audit.cases.form', $this->formData($request->user()) + ['case' => new AuditCase(['audit_type' => 'desk', 'taxpayer_type' => 'business']), 'plan' => $plan]);
    }

    public function store(Request $request): RedirectResponse
    {
        $plan = $request->filled('audit_plan_id') ? AuditPlan::findOrFail($request->integer('audit_plan_id')) : null;
        $case = $this->audits->openCase($this->validated($request, true), $request->user(), $plan);

        return $plan ? redirect()->route('tax-audit.plans.show', $plan)->with('status', $case->taxpayer_name.' added to the plan.')
            : redirect()->route('tax-audit.cases.show', $case)->with('status', 'Audit case '.$case->number.' opened.');
    }

    public function show(Request $request, AuditCase $case): View
    {
        $user = $request->user();
        abort_unless(TaxAuditAccess::canSeeCase($user, $case), 403);
        $case->load('plan', 'office', 'lead', 'members', 'creator', 'closer', 'events.user', 'documentsRequested', 'findings.taxHead', 'collections.recorder', 'attachments', 'papers.preparer', 'papers.attachments');

        $legalMatter = LegalMatter::where('audit_case_id', $case->id)->first();

        return view('tax-audit.cases.show', [
            'case' => $case, 'legalMatter' => $legalMatter && LegalAccess::canSeeMatter($user, $legalMatter) ? $legalMatter : null, 'canWork' => TaxAuditAccess::canWorkOn($user, $case), 'isManager' => TaxAuditAccess::isManager($user),
            'taxHeads' => TaxHead::active()->ordered()->get(), 'auditors' => $this->auditors(), 'outcomes' => AuditOutcome::options(),
            'manualKinds' => collect(AuditCaseEvent::MANUAL)->mapWithKeys(fn ($k) => [$k => AuditCaseEvent::KINDS[$k]]),
            'canPaper' => WorkingPaperAccess::canWrite($user, $case),
        ]);
    }

    public function edit(Request $request, AuditCase $case): View
    {
        abort_unless(TaxAuditAccess::canWorkOn($request->user(), $case), 403);

        return view('tax-audit.cases.form', $this->formData($request->user()) + ['case' => $case, 'plan' => $case->plan]);
    }

    public function update(Request $request, AuditCase $case): RedirectResponse
    {
        $this->audits->updateCase($case, $this->validated($request, false), $request->user());

        return redirect()->route('tax-audit.cases.show', $case)->with('status', 'Details saved.');
    }

    public function team(Request $request, AuditCase $case): RedirectResponse
    {
        $data = $request->validate(['lead_id' => ['required', 'integer', 'exists:users,id'], 'member_ids' => ['nullable', 'array'], 'member_ids.*' => ['integer', 'exists:users,id']],
            ['lead_id.required' => 'Choose the team lead.']);
        $this->audits->assignTeam($case, (int) $data['lead_id'], $data['member_ids'] ?? [], $request->user());

        return back()->with('status', 'Audit team saved.');
    }

    public function notice(Request $request, AuditCase $case): RedirectResponse
    {
        $data = $request->validate([
            'issued_on' => ['required', 'date'], 'note' => ['nullable', 'string', 'max:500'],
            'documents' => ['nullable', 'array', 'max:30'], 'documents.*.description' => ['nullable', 'string', 'max:200'], 'documents.*.due_on' => ['nullable', 'date'],
        ]);
        $this->audits->issueNotice($case, CarbonImmutable::parse($data['issued_on']), array_values(array_filter($data['documents'] ?? [], fn ($d) => filled($d['description'] ?? null))), $data['note'] ?? null, $request->user());

        return back()->with('status', 'Audit notice recorded. Print the letter from the case.');
    }

    public function start(Request $request, AuditCase $case): RedirectResponse
    {
        $data = $request->validate(['started_on' => ['required', 'date'], 'note' => ['nullable', 'string', 'max:500']]);
        $this->audits->startAudit($case, CarbonImmutable::parse($data['started_on']), $data['note'] ?? null, $request->user());

        return back()->with('status', 'Audit started.');
    }

    public function requestDocuments(Request $request, AuditCase $case): RedirectResponse
    {
        $data = $request->validate(['documents' => ['required', 'array', 'max:30'], 'documents.*.description' => ['nullable', 'string', 'max:200'], 'documents.*.due_on' => ['nullable', 'date']]);
        $items = array_values(array_filter($data['documents'], fn ($d) => filled($d['description'] ?? null)));
        if ($items === []) {
            throw ValidationException::withMessages(['documents' => 'Describe at least one record.']);
        }
        $this->audits->requestDocuments($case, $items, $request->user());

        return back()->with('status', 'Records requested.');
    }

    public function receiveDocument(Request $request, AuditCase $case, AuditCaseDocument $document): RedirectResponse
    {
        abort_unless($document->audit_case_id === $case->id, 404);
        $data = $request->validate(['received_on' => ['required', 'date']]);
        $this->audits->receiveDocument($document, CarbonImmutable::parse($data['received_on']), $request->user());

        return back()->with('status', 'Marked as received.');
    }

    public function storeFinding(Request $request, AuditCase $case): RedirectResponse
    {
        $this->audits->saveFinding($case, $this->findingData($request), $request->user());

        return back()->with('status', 'Finding added.');
    }

    public function updateFinding(Request $request, AuditCase $case, AuditFinding $finding): RedirectResponse
    {
        abort_unless($finding->audit_case_id === $case->id, 404);
        $this->audits->saveFinding($case, $this->findingData($request), $request->user(), $finding);

        return back()->with('status', 'Finding saved.');
    }

    public function destroyFinding(Request $request, AuditCase $case, AuditFinding $finding): RedirectResponse
    {
        abort_unless($finding->audit_case_id === $case->id, 404);
        $this->audits->deleteFinding($finding, $request->user());

        return back()->with('status', 'Finding removed.');
    }

    public function issueFindings(Request $request, AuditCase $case): RedirectResponse
    {
        $data = $request->validate(['issued_on' => ['required', 'date'], 'note' => ['nullable', 'string', 'max:500']]);
        $this->audits->issueFindings($case, CarbonImmutable::parse($data['issued_on']), $data['note'] ?? null, $request->user());

        return back()->with('status', 'Findings issued. Print the findings letter from the case.');
    }

    public function response(Request $request, AuditCase $case): RedirectResponse
    {
        $data = $request->validate(['response' => ['required', 'in:accepted,objected'], 'responded_on' => ['required', 'date'], 'grounds' => ['nullable', 'string', 'max:2000']]);
        $this->audits->recordResponse($case, $data['response'], CarbonImmutable::parse($data['responded_on']), $data['grounds'] ?? null, $request->user());

        return back()->with('status', 'Response recorded.');
    }

    public function instalments(Request $request, AuditCase $case): RedirectResponse
    {
        $data = $request->validate(['instalments' => ['required', 'integer', 'min:2', 'max:36'], 'first_on' => ['required', 'date'], 'note' => ['nullable', 'string', 'max:500']]);
        $this->audits->agreeInstalments($case, (int) $data['instalments'], CarbonImmutable::parse($data['first_on']), $data['note'] ?? null, $request->user());

        return back()->with('status', 'Instalments recorded.');
    }

    public function collection(Request $request, AuditCase $case): RedirectResponse
    {
        $data = $request->validate([
            'received_on' => ['required', 'date'], 'amount' => ['required', 'numeric', 'min:0.01', 'max:99999999999999'],
            'reference' => ['required', 'string', 'max:100'], 'note' => ['nullable', 'string', 'max:250'],
        ], ['reference.required' => 'Give the receipt or bank reference.']);
        $this->audits->recordCollection($case, $data, $request->user());

        return back()->with('status', 'Payment recorded.');
    }

    public function legal(Request $request, AuditCase $case): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:2000']], ['note.required' => 'Say why the case goes to Legal and what is asked of them.']);
        $this->audits->referToLegal($case, $data['note'], $request->user());

        return back()->with('status', 'Referred to Legal Services.');
    }

    public function close(Request $request, AuditCase $case): RedirectResponse
    {
        $data = $request->validate(['outcome' => ['required', Rule::enum(AuditOutcome::class)], 'note' => ['nullable', 'string', 'max:2000']]);
        $this->audits->close($case, AuditOutcome::from($data['outcome']), $data['note'] ?? null, $request->user());

        return back()->with('status', 'Case closed.');
    }

    public function reopen(Request $request, AuditCase $case): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:1000']], ['note.required' => 'Say why the case is reopened.']);
        $this->audits->reopen($case, $data['note'], $request->user());

        return back()->with('status', 'Case reopened.');
    }

    public function event(Request $request, AuditCase $case): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(AuditCaseEvent::MANUAL)], 'happened_on' => ['required', 'date'], 'note' => ['required', 'string', 'max:2000'],
            ...Attachments::rules(),
        ], Attachments::messages());
        $this->audits->addEvent($case, $data['kind'], CarbonImmutable::parse($data['happened_on']), $data['note'], $request->user(), $request->file('attachments'));

        return back()->with('status', 'Added to the case record.');
    }

    /** The audit notice or the findings letter, to print and send. */
    public function letter(Request $request, AuditCase $case, string $kind, TaxAuditLetters $letters): Response
    {
        abort_unless(TaxAuditAccess::canSeeCase($request->user(), $case), 403);
        abort_unless(in_array($kind, ['notice', 'findings'], true), 404);
        abort_unless($kind === 'notice' ? $case->notice_issued_on !== null : $case->findings_issued_on !== null, 404);
        activity('tax_audit')->causedBy($request->user())->performedOn($case)->event('download')
            ->withProperties(['number' => $case->number, 'letter' => $kind, 'ip' => $request->ip()])->log('Printed the '.$kind.' letter for '.$case->number);

        return $letters->auditLetter($case, $kind);
    }

    public function attachment(Request $request, AuditCase $case, Attachment $attachment): Response
    {
        abort_unless(TaxAuditAccess::canSeeCase($request->user(), $case), 403);
        abort_unless($attachment->attachable_type === $case->getMorphClass() && (int) $attachment->attachable_id === $case->id, 404);
        abort_unless(Storage::disk($attachment->disk)->exists($attachment->path), 404);
        activity('tax_audit')->causedBy($request->user())->performedOn($case)->event('download')
            ->withProperties(['file' => $attachment->original_name, 'ip' => $request->ip()])->log('Downloaded a paper from '.$case->number);

        return Storage::disk($attachment->disk)->download($attachment->path, $attachment->original_name, [
            'Content-Type' => $attachment->mime, 'Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Staff who can be put on an audit team: the department's staff and anyone with a tax audit role. */
    public static function auditors()
    {
        $dept = TaxAuditAccess::department();

        return User::active()->where(fn ($q) => $q->where('directorate_id', $dept?->id ?? 0)
            ->orWhereHas('roles', fn ($r) => $r->whereIn('name', [Roles::TAX_AUDITOR, Roles::TAX_AUDIT_MANAGER])))->orderBy('name')->get(['id', 'name', 'designation']);
    }

    private function formData(User $user): array
    {
        return [
            'taxpayerTypes' => TaxpayerType::options(), 'auditTypes' => AuditType::options(),
            'offices' => RevenueCentre::ordered()->get(['id', 'name']), 'taxHeads' => TaxHead::active()->ordered()->get(),
            'auditors' => $this->auditors(), 'isManager' => TaxAuditAccess::isManager($user),
        ];
    }

    private function validated(Request $request, bool $creating): array
    {
        return $request->validate([
            'taxpayer_name' => ['required', 'string', 'max:200'], 'tin' => ['nullable', 'string', 'max:30'],
            'taxpayer_type' => ['required', Rule::enum(TaxpayerType::class)], 'address' => ['nullable', 'string', 'max:255'], 'phone' => ['nullable', 'string', 'max:30'],
            'revenue_centre_id' => ['nullable', 'integer', 'exists:revenue_centres,id'], 'selection_reason' => ['required', 'string', 'max:2000'],
            'audit_type' => ['required', Rule::enum(AuditType::class)], 'tax_head_ids' => ['nullable', 'array'], 'tax_head_ids.*' => ['integer', 'exists:tax_heads,id'],
            'period_from' => ['required', 'date'], 'period_to' => ['required', 'date'],
            ...($creating ? ['lead_id' => ['nullable', 'integer', 'exists:users,id'], 'member_ids' => ['nullable', 'array'], 'member_ids.*' => ['integer', 'exists:users,id']] : []),
        ], ['selection_reason.required' => 'Say why this taxpayer was selected for audit.']);
    }

    private function findingData(Request $request): array
    {
        $money = ['nullable', 'numeric', 'min:0', 'max:99999999999999'];
        $data = $request->validate([
            'tax_head_id' => ['nullable', 'integer', 'exists:tax_heads,id'], 'description' => ['required', 'string', 'max:250'],
            'tax_due' => $money, 'tax_paid' => $money, 'penalty' => $money, 'interest' => $money, 'note' => ['nullable', 'string', 'max:250'],
        ], ['description.required' => 'Describe the finding (period and item).']);
        foreach (['tax_due', 'tax_paid', 'penalty', 'interest'] as $k) {
            $data[$k] = round((float) ($data[$k] ?? 0), 2);
        }

        return $data;
    }
}
