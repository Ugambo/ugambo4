<?php

namespace App\Http\Controllers\TaxAudit;

use App\Enums\EnforcementAction;
use App\Enums\EnforcementFinding;
use App\Enums\EnforcementStatus;
use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\EnforcementCase;
use App\Models\LegalMatter;
use App\Models\RevenueCentre;
use App\Services\TaxAudit\EnforcementService;
use App\Services\TaxAudit\TaxAuditLetters;
use App\Support\Attachments;
use App\Support\LegalAccess;
use App\Support\TaxAuditAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Compliance visits and enforcement: the register and each case. */
class EnforcementController extends Controller
{
    public function __construct(private EnforcementService $enforcement) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->canSeeTaxAudit(), 403);
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'], 'status' => ['nullable', 'string', 'max:20'], 'finding' => ['nullable', Rule::enum(EnforcementFinding::class)],
            'office' => ['nullable', 'integer'], 'due' => ['nullable', 'boolean'],
        ]);
        $cases = TaxAuditAccess::scopeEnforcement(EnforcementCase::query(), $user)->with('officer', 'office')
            ->when($filters['q'] ?? null, fn ($q, $t) => $q->where(fn ($w) => $w->where('business_name', 'like', "%{$t}%")->orWhere('tin', 'like', "%{$t}%")->orWhere('number', 'like', "%{$t}%")->orWhere('address', 'like', "%{$t}%")))
            ->when(($filters['status'] ?? 'open') === 'open', fn ($q) => $q->open())
            ->when(EnforcementStatus::tryFrom($filters['status'] ?? ''), fn ($q, $s) => $q->where('status', $s->value))
            ->when($filters['finding'] ?? null, fn ($q, $f) => $q->where('finding', $f))
            ->when($filters['office'] ?? null, fn ($q, $id) => $q->where('revenue_centre_id', $id))
            ->when($filters['due'] ?? false, fn ($q) => $q->where('status', EnforcementStatus::Open->value)->whereNotNull('follow_up_on')->whereDate('follow_up_on', '<=', today()))
            ->orderByRaw('follow_up_on is null')->orderBy('follow_up_on')->latest('id')->paginate(25)->withQueryString();

        return view('tax-audit.enforcement.index', [
            'cases' => $cases, 'filters' => $filters + ['status' => 'open'], 'statuses' => EnforcementStatus::options(), 'findings' => EnforcementFinding::options(),
            'offices' => RevenueCentre::ordered()->get(['id', 'name']), 'canCreate' => TaxAuditAccess::isAuditor($user),
        ]);
    }

    public function create(Request $request): View
    {
        abort_unless(TaxAuditAccess::isAuditor($request->user()), 403);

        return view('tax-audit.enforcement.create', [
            'findings' => EnforcementFinding::options(), 'offices' => RevenueCentre::ordered()->get(['id', 'name']), 'officers' => AuditCaseController::auditors(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'business_name' => ['required', 'string', 'max:200'], 'tin' => ['nullable', 'string', 'max:30'], 'address' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'], 'revenue_centre_id' => ['nullable', 'integer', 'exists:revenue_centres,id'],
            'finding' => ['required', Rule::enum(EnforcementFinding::class)], 'visited_on' => ['required', 'date'], 'visit_note' => ['nullable', 'string', 'max:1000'],
            'follow_up_on' => ['nullable', 'date', 'after_or_equal:visited_on'], 'officer_id' => ['nullable', 'integer', 'exists:users,id'],
            ...Attachments::rules(),
        ], Attachments::messages());
        $case = $this->enforcement->open($data, $request->user(), $request->file('attachments'));

        return redirect()->route('tax-audit.enforcement.show', $case)->with('status', 'Compliance visit recorded as '.$case->number.'.');
    }

    public function show(Request $request, EnforcementCase $case): View
    {
        $user = $request->user();
        abort_unless(TaxAuditAccess::canSeeEnforcement($user, $case), 403);
        $case->load('officer', 'office', 'creator', 'steps.user', 'attachments');

        $legalMatter = LegalMatter::where('enforcement_case_id', $case->id)->first();

        return view('tax-audit.enforcement.show', [
            'case' => $case, 'legalMatter' => $legalMatter && LegalAccess::canSeeMatter($user, $legalMatter) ? $legalMatter : null, 'canWork' => TaxAuditAccess::canWorkOnEnforcement($user, $case) && $case->status->isOpen(),
            'canResolve' => TaxAuditAccess::isAuditor($user) && $case->status->isOpen(),
            'actions' => collect(EnforcementAction::cases())->reject(fn ($a) => $a === EnforcementAction::Visit)->mapWithKeys(fn ($a) => [$a->value => $a->label()]),
        ]);
    }

    public function step(Request $request, EnforcementCase $case): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::enum(EnforcementAction::class)], 'done_on' => ['required', 'date'],
            'amount' => ['nullable', 'numeric', 'min:0.01', 'max:99999999999999'], 'note' => ['nullable', 'string', 'max:1000'],
            'follow_up_on' => ['nullable', 'date', 'after_or_equal:done_on'], ...Attachments::rules(),
        ], Attachments::messages());
        $this->enforcement->addStep($case, $data, $request->user(), $request->file('attachments'));

        return back()->with('status', 'Recorded.');
    }

    public function resolve(Request $request, EnforcementCase $case): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', 'in:complied,legal,closed'], 'note' => ['required', 'string', 'max:1000']], ['note.required' => 'Say what was done.']);
        $this->enforcement->resolve($case, EnforcementStatus::from($data['status']), $data['note'], $request->user());

        return back()->with('status', 'Case updated.');
    }

    public function demand(Request $request, EnforcementCase $case, TaxAuditLetters $letters): Response
    {
        abort_unless(TaxAuditAccess::canSeeEnforcement($request->user(), $case), 403);
        abort_unless((float) $case->amount_demanded > 0, 404);
        activity('tax_audit')->causedBy($request->user())->performedOn($case)->event('download')
            ->withProperties(['number' => $case->number, 'ip' => $request->ip()])->log('Printed the demand notice for '.$case->number);

        return $letters->demandNotice($case);
    }

    public function attachment(Request $request, EnforcementCase $case, Attachment $attachment): Response
    {
        abort_unless(TaxAuditAccess::canSeeEnforcement($request->user(), $case), 403);
        abort_unless($attachment->attachable_type === $case->getMorphClass() && (int) $attachment->attachable_id === $case->id, 404);
        abort_unless(Storage::disk($attachment->disk)->exists($attachment->path), 404);

        return Storage::disk($attachment->disk)->download($attachment->path, $attachment->original_name, [
            'Content-Type' => $attachment->mime, 'Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
