<?php

namespace App\Http\Controllers\TaxAdmin;

use App\Enums\AssessmentKind;
use App\Enums\AssessmentStatus;
use App\Http\Controllers\Controller;
use App\Models\Assessment;
use App\Models\RevenueCentre;
use App\Models\TaxCollection;
use App\Models\TaxHead;
use App\Models\Taxpayer;
use App\Services\TaxAdmin\AssessmentService;
use App\Services\TaxAdmin\TaxAdminPdf;
use App\Support\TaxAdminAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Spatie\Activitylog\Models\Activity;
use Symfony\Component\HttpFoundation\Response;

/** Assessments: drafted by officers, issued by a manager or head over the office, paid by receipts linked to them. */
class AssessmentController extends Controller
{
    public function __construct(private AssessmentService $service) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->canSeeTaxAdmin(), 403);
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'], 'status' => ['nullable', Rule::enum(AssessmentStatus::class)], 'head' => ['nullable', 'integer'],
            'office' => ['nullable', 'integer'], 'year' => ['nullable', 'integer', 'min:2000', 'max:2100'], 'overdue' => ['nullable', 'boolean'],
        ]);
        $assessments = TaxAdminAccess::scope(Assessment::query(), $user)->with('taxpayer', 'taxHead', 'office')->withSum('collections as paid_total', 'amount')
            ->when($filters['q'] ?? null, fn ($q, $t) => $q->where(fn ($w) => $w->where('number', 'like', "%{$t}%")
                ->orWhereHas('taxpayer', fn ($tp) => $tp->where('name', 'like', "%{$t}%")->orWhere('tin', 'like', "%{$t}%"))))
            ->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($filters['head'] ?? null, fn ($q, $h) => $q->where('tax_head_id', $h))
            ->when($filters['office'] ?? null, fn ($q, $o) => $q->where('revenue_centre_id', $o))
            ->when($filters['year'] ?? null, fn ($q, $y) => $q->where('year', $y))
            ->when($filters['overdue'] ?? false, fn ($q) => $q->standing()->where('due_on', '<', today()->toDateString())
                ->whereRaw('amount > (select coalesce(sum(amount), 0) from tax_collections where tax_collections.assessment_id = assessments.id)'))
            ->latest('id')->paginate(25)->withQueryString();

        return view('tax-admin.assessments.index', [
            'assessments' => $assessments, 'filters' => $filters, 'statuses' => AssessmentStatus::options(),
            'heads' => TaxHead::ordered()->get(['id', 'name']),
            'offices' => TaxAdminAccess::scope(RevenueCentre::query(), $user, 'id')->ordered()->get(['id', 'name']),
            'canAdd' => TaxAdminAccess::workOffices($user)->isNotEmpty(),
        ]);
    }

    public function create(Request $request): View
    {
        $user = $request->user();
        $offices = TaxAdminAccess::workOffices($user);
        abort_if($offices->isEmpty(), 403);
        $taxpayer = $request->integer('taxpayer') ? Taxpayer::find($request->integer('taxpayer')) : null;
        abort_if($taxpayer && ! TaxAdminAccess::canSeeOffice($user, $taxpayer->revenue_centre_id), 403);

        return view('tax-admin.assessments.form', [
            'assessment' => new Assessment(['taxpayer_id' => $taxpayer?->id, 'year' => today()->year - 1, 'kind' => AssessmentKind::SelfAssessment, 'revenue_centre_id' => $taxpayer?->revenue_centre_id]),
            ...$this->formData($request),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $assessment = $this->service->create($request->validate($this->rules()), $request->user());

        return redirect()->route('tax-admin.assessments.show', $assessment)->with('status', 'Assessment '.$assessment->number.' drafted. A manager or a head over the office issues it.');
    }

    public function show(Request $request, Assessment $assessment): View
    {
        $user = $request->user();
        abort_unless(TaxAdminAccess::canSeeOffice($user, $assessment->revenue_centre_id), 403);
        $assessment->load('taxpayer', 'taxHead', 'office', 'creator', 'issuer', 'supersedes', 'revision', 'collections.bankLine', 'objections.decider');
        $canWork = TaxAdminAccess::canWorkAt($user, $assessment->revenue_centre_id);
        $linkable = $assessment->status->isStanding() && ($canWork || $user->canManageRevenue())
            ? TaxCollection::whereNull('assessment_id')->where('tax_head_id', $assessment->tax_head_id)
                ->where(fn ($q) => $q->where('taxpayer_id', $assessment->taxpayer_id)->when($assessment->taxpayer->tin, fn ($w, $tin) => $w->orWhere('tin', $tin)))
                ->orderByDesc('paid_on')->limit(50)->get()
            : collect();
        $history = Activity::forSubject($assessment)->with('causer')->latest('id')->get();

        return view('tax-admin.assessments.show', [
            'assessment' => $assessment, 'canWork' => $canWork, 'canIssue' => TaxAdminAccess::canExplain($user, $assessment->revenue_centre_id),
            'isManager' => TaxAdminAccess::isManager($user), 'linkable' => $linkable, 'history' => $history,
        ]);
    }

    public function edit(Request $request, Assessment $assessment): View
    {
        abort_unless(TaxAdminAccess::canWorkAt($request->user(), $assessment->revenue_centre_id) && $assessment->status === AssessmentStatus::Draft, 403);

        return view('tax-admin.assessments.form', ['assessment' => $assessment, ...$this->formData($request)]);
    }

    public function update(Request $request, Assessment $assessment): RedirectResponse
    {
        $data = $request->validate(collect($this->rules())->except('taxpayer_id')->all());
        $this->service->update($assessment, $data, $request->user());

        return redirect()->route('tax-admin.assessments.show', $assessment)->with('status', 'Assessment saved.');
    }

    public function issue(Request $request, Assessment $assessment): RedirectResponse
    {
        $this->service->issue($assessment, $request->user());

        return back()->with('status', 'Assessment issued. Print the notice and serve it on the taxpayer.');
    }

    public function withdraw(Request $request, Assessment $assessment): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $this->service->withdraw($assessment, $data['reason'], $request->user());

        return back()->with('status', 'Assessment withdrawn.');
    }

    public function link(Request $request, Assessment $assessment): RedirectResponse
    {
        $data = $request->validate(['receipts' => ['required', 'array', 'min:1'], 'receipts.*' => ['integer']], ['receipts.required' => 'Tick the receipts that pay this assessment.']);
        $n = $this->service->linkReceipts($assessment, $data['receipts'], $request->user());

        return back()->with('status', $n.' receipt(s) linked.');
    }

    public function unlink(Request $request, Assessment $assessment, TaxCollection $receipt): RedirectResponse
    {
        abort_unless($receipt->assessment_id === $assessment->id, 404);
        $this->service->unlinkReceipt($receipt, $request->user());

        return back()->with('status', 'Receipt '.$receipt->receipt_number.' unlinked.');
    }

    public function notice(Request $request, Assessment $assessment, TaxAdminPdf $pdf): Response
    {
        abort_unless(TaxAdminAccess::canSeeOffice($request->user(), $assessment->revenue_centre_id), 403);
        abort_unless($assessment->status !== AssessmentStatus::Draft && $assessment->status !== AssessmentStatus::Withdrawn, 404);

        return $pdf->notice($assessment);
    }

    private function formData(Request $request): array
    {
        $user = $request->user();

        return [
            'offices' => TaxAdminAccess::workOffices($user), 'kinds' => AssessmentKind::options(), 'heads' => TaxHead::active()->ordered()->get(['id', 'name', 'code']),
            'taxpayers' => TaxAdminAccess::scope(Taxpayer::active(), $user)->orderBy('name')->limit(500)->get(['id', 'name', 'tin']),
        ];
    }

    private function rules(): array
    {
        return [
            'taxpayer_id' => ['required', 'integer', 'exists:taxpayers,id'], 'tax_head_id' => ['required', 'integer', 'exists:tax_heads,id'],
            'kind' => ['required', Rule::enum(AssessmentKind::class)], 'year' => ['required', 'integer', 'min:2000', 'max:'.(today()->year + 1)],
            'period_from' => ['nullable', 'date'], 'period_to' => ['nullable', 'date'], 'income' => ['nullable', 'numeric', 'min:0', 'max:99999999999999'],
            'amount' => ['required', 'numeric', 'min:1', 'max:99999999999999'], 'revenue_centre_id' => ['required', 'integer', 'exists:revenue_centres,id'],
            'basis' => ['nullable', 'string', 'max:2000'], 'note' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
