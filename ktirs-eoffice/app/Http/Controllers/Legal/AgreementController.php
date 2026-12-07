<?php

namespace App\Http\Controllers\Legal;

use App\Enums\AdviceKind;
use App\Enums\AgreementKind;
use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\Directorate;
use App\Models\LegalAdviceRequest;
use App\Models\LegalAgreement;
use App\Services\Legal\AgreementService;
use App\Support\Attachments;
use App\Support\LegalAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** The agreements register: Legal keeps it; heads of department read their department's. */
class AgreementController extends Controller
{
    public function __construct(private AgreementService $service) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless(LegalAccess::seesAgreements($user), 403);
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'], 'kind' => ['nullable', Rule::enum(AgreementKind::class)],
            'status' => ['nullable', 'in:active,renew,terminated,all'], 'directorate_id' => ['nullable', 'integer'],
        ]);
        $status = $filters['status'] ?? 'active';
        $agreements = LegalAccess::scopeAgreements(LegalAgreement::query(), $user)->with('directorate')
            ->when($status === 'active', fn ($q) => $q->active())
            ->when($status === 'renew', fn ($q) => $q->toRenew())
            ->when($status === 'terminated', fn ($q) => $q->where('status', 'terminated'))
            ->when($filters['kind'] ?? null, fn ($q, $k) => $q->where('kind', $k))
            ->when($filters['directorate_id'] ?? null, fn ($q, $d) => $q->where('directorate_id', $d))
            ->when($filters['q'] ?? null, fn ($q, $t) => $q->where(fn ($w) => $w->where('number', 'like', "%{$t}%")->orWhere('title', 'like', "%{$t}%")->orWhere('counterparty', 'like', "%{$t}%")))
            ->orderByRaw('case when ends_on is null then 1 else 0 end')->orderBy('ends_on')->latest('id')->paginate(25)->withQueryString();

        return view('legal.agreements.index', [
            'agreements' => $agreements, 'filters' => ['status' => $status] + $filters, 'kinds' => AgreementKind::options(),
            'officer' => LegalAccess::isOfficer($user), 'directorates' => LegalAccess::seesAll($user) ? Directorate::orderBy('name')->get(['id', 'name']) : collect(),
            'toRenew' => LegalAccess::scopeAgreements(LegalAgreement::toRenew(), $user)->count(),
        ]);
    }

    public function create(Request $request): View
    {
        abort_unless(LegalAccess::isOfficer($request->user()), 403);

        return view('legal.agreements.form', $this->formData() + ['agreement' => new LegalAgreement]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate($this->rules() + ['ends_on' => ['nullable', 'date']] + Attachments::rules(), Attachments::messages());
        $agreement = $this->service->register($data, $request->file('attachments'), $request->user());

        return redirect()->route('legal.agreements.show', $agreement)->with('status', 'Agreement '.$agreement->number.' registered.');
    }

    public function show(Request $request, LegalAgreement $agreement): View
    {
        $user = $request->user();
        abort_unless(LegalAccess::canSeeAgreement($user, $agreement), 403);
        $agreement->load('directorate', 'review', 'creator', 'events.user', 'attachments');

        return view('legal.agreements.show', ['agreement' => $agreement, 'officer' => LegalAccess::isOfficer($user), 'manager' => LegalAccess::isManager($user)]);
    }

    public function edit(Request $request, LegalAgreement $agreement): View
    {
        abort_unless(LegalAccess::isOfficer($request->user()) && ! $agreement->isTerminated(), 403);

        return view('legal.agreements.form', $this->formData() + ['agreement' => $agreement]);
    }

    public function update(Request $request, LegalAgreement $agreement): RedirectResponse
    {
        $this->service->update($agreement, $request->validate($this->rules()), $request->user());

        return redirect()->route('legal.agreements.show', $agreement)->with('status', 'Saved.');
    }

    public function renew(Request $request, LegalAgreement $agreement): RedirectResponse
    {
        $data = $request->validate([
            'ends_on' => ['nullable', 'date'], 'value' => ['nullable', 'numeric', 'min:0', 'max:9999999999999'], 'note' => ['required', 'string', 'max:2000'],
        ] + Attachments::rules(), Attachments::messages());
        $this->service->renew($agreement, $data['ends_on'] ?? null, $data['value'] ?? null, $data['note'], $request->file('attachments'), $request->user());

        return back()->with('status', 'Renewal recorded.');
    }

    public function terminate(Request $request, LegalAgreement $agreement): RedirectResponse
    {
        $data = $request->validate(['terminated_on' => ['required', 'date'], 'reason' => ['required', 'string', 'max:2000']]);
        $this->service->terminate($agreement, $data['terminated_on'], $data['reason'], $request->user());

        return back()->with('status', 'Termination recorded.');
    }

    public function note(Request $request, LegalAgreement $agreement): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:2000']] + Attachments::rules(), Attachments::messages());
        $this->service->addNote($agreement, $data['note'], $request->file('attachments'), $request->user());

        return back()->with('status', 'Added to the agreement.');
    }

    public function attachment(Request $request, LegalAgreement $agreement, Attachment $attachment): Response
    {
        abort_unless(LegalAccess::canSeeAgreement($request->user(), $agreement), 403);
        abort_unless($attachment->attachable_type === $agreement->getMorphClass() && (int) $attachment->attachable_id === $agreement->id, 404);
        abort_unless(Storage::disk($attachment->disk)->exists($attachment->path), 404);
        activity('legal')->causedBy($request->user())->performedOn($agreement)->event('download')
            ->withProperties(['file' => $attachment->original_name, 'ip' => $request->ip()])->log('Downloaded a paper from '.$agreement->number);

        return Storage::disk($attachment->disk)->download($attachment->path, $attachment->original_name, [
            'Content-Type' => $attachment->mime, 'Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'], 'kind' => ['required', Rule::enum(AgreementKind::class)], 'counterparty' => ['required', 'string', 'max:255'],
            'directorate_id' => ['nullable', 'integer', 'exists:directorates,id'], 'value' => ['nullable', 'numeric', 'min:0', 'max:9999999999999'],
            'signed_on' => ['nullable', 'date'], 'starts_on' => ['nullable', 'date'],
            'legal_advice_request_id' => ['nullable', 'integer', 'exists:legal_advice_requests,id'], 'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }

    private function formData(): array
    {
        return [
            'kinds' => AgreementKind::options(), 'directorates' => Directorate::orderBy('name')->get(['id', 'name']),
            'reviews' => LegalAdviceRequest::where('kind', AdviceKind::Contract->value)->whereNotNull('answered_at')->latest('answered_at')->limit(50)->get(['id', 'number', 'subject']),
        ];
    }
}
