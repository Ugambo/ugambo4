<?php

namespace App\Http\Controllers\Legal;

use App\Enums\LegalMatterKind;
use App\Enums\MatterOutcome;
use App\Enums\MatterStatus;
use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\Directorate;
use App\Models\LegalHearing;
use App\Models\LegalMatter;
use App\Models\User;
use App\Services\Legal\MatterService;
use App\Support\Attachments;
use App\Support\LegalAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Court matters: the register, the referrals from Tax Audit, one matter with its diary and history. */
class MatterController extends Controller
{
    public function __construct(private MatterService $service) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->canSeeLegalMatters(), 403);
        $officer = LegalAccess::isOfficer($user);
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'], 'kind' => ['nullable', Rule::enum(LegalMatterKind::class)],
            'status' => ['nullable', 'string', 'in:open,mine,week,nodate,unrecorded,all,'.implode(',', array_keys(MatterStatus::options()))],
        ]);
        $status = $filters['status'] ?? ($officer && LegalMatter::open()->where('counsel_id', $user->id)->exists() ? 'mine' : 'open');
        $matters = LegalAccess::scopeMatters(LegalMatter::query(), $user)->with('counsel', 'directorate')
            ->when($status === 'open', fn ($q) => $q->open())
            ->when($status === 'mine', fn ($q) => $q->open()->where('counsel_id', $user->id))
            ->when($status === 'week', fn ($q) => $q->open()->whereBetween('next_hearing_on', [today()->toDateString(), today()->addDays(7)->toDateString()]))
            ->when($status === 'nodate', fn ($q) => $q->withoutDate())
            ->when($status === 'unrecorded', fn ($q) => $q->open()->whereHas('hearings', fn ($h) => $h->unrecorded()))
            ->when(! in_array($status, ['open', 'mine', 'week', 'nodate', 'unrecorded', 'all'], true), fn ($q) => $q->where('status', $status))
            ->when($filters['kind'] ?? null, fn ($q, $k) => $q->where('kind', $k))
            ->when($filters['q'] ?? null, fn ($q, $t) => $q->where(fn ($w) => $w->where('number', 'like', "%{$t}%")->orWhere('title', 'like', "%{$t}%")
                ->orWhere('other_party', 'like', "%{$t}%")->orWhere('suit_number', 'like', "%{$t}%")->orWhere('tin', 'like', "%{$t}%")))
            ->orderByRaw('case when next_hearing_on is null then 1 else 0 end')->orderBy('next_hearing_on')->latest('id')
            ->paginate(25)->withQueryString();

        return view('legal.matters.index', [
            'matters' => $matters, 'filters' => ['status' => $status] + $filters, 'officer' => $officer,
            'kinds' => collect(LegalMatterKind::cases())->mapWithKeys(fn ($k) => [$k->value => $k->short()])->all(), 'statuses' => MatterStatus::options(),
            'referrals' => $officer ? LegalAccess::auditReferrals()->count() + LegalAccess::enforcementReferrals()->count() : 0,
            'unrecorded' => $officer ? LegalAccess::scopeMatters(LegalMatter::open(), $user)->whereHas('hearings', fn ($h) => $h->unrecorded())->count() : 0,
        ]);
    }

    /** Cases Tax Audit has sent to Legal and not yet opened as matters. */
    public function referrals(Request $request): View
    {
        abort_unless(LegalAccess::isOfficer($request->user()), 403);

        return view('legal.matters.referrals', [
            'audits' => LegalAccess::auditReferrals()->withTotals()->with('lead', 'office')->orderBy('referred_on')->get(),
            'enforcement' => LegalAccess::enforcementReferrals()->with('officer', 'office')->orderBy('updated_at')->get(),
        ]);
    }

    public function create(Request $request): View
    {
        abort_unless(LegalAccess::isOfficer($request->user()), 403);
        $data = $request->validate(['audit_case' => ['nullable', 'integer'], 'enforcement_case' => ['nullable', 'integer']]);
        $matter = new LegalMatter(['kind' => LegalMatterKind::TaxRecovery, 'our_side' => 'claimant', 'court' => LegalMatter::COURTS[1]]);
        $audit = null;
        $enforcement = null;
        if ($data['audit_case'] ?? null) {
            $audit = LegalAccess::auditReferrals()->with('findings', 'collections')->findOrFail($data['audit_case']);
            $matter->fill([
                'title' => 'KTIRS v. '.$audit->taxpayer_name, 'other_party' => $audit->taxpayer_name, 'tin' => $audit->tin, 'amount_claimed' => $audit->balance(),
                'summary' => 'Additional tax assessed on audit '.$audit->number.' ('.$audit->periodLabel().') and not paid. Outstanding when referred: ₦'.number_format($audit->balance(), 2).'.',
            ]);
        } elseif ($data['enforcement_case'] ?? null) {
            $enforcement = LegalAccess::enforcementReferrals()->findOrFail($data['enforcement_case']);
            $matter->fill([
                'title' => 'KTIRS v. '.$enforcement->business_name, 'other_party' => $enforcement->business_name, 'tin' => $enforcement->tin, 'amount_claimed' => $enforcement->outstanding(),
                'summary' => $enforcement->finding->label().' ('.$enforcement->number.'). Demanded ₦'.number_format((float) $enforcement->amount_demanded, 2).', outstanding ₦'.number_format($enforcement->outstanding(), 2).'.',
            ]);
        }

        return view('legal.matters.form', $this->formData($request->user()) + ['matter' => $matter, 'audit' => $audit, 'enforcement' => $enforcement]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate($this->rules(true) + Attachments::rules(), Attachments::messages());
        $matter = $this->service->open($data, $request->user(), $request->file('attachments'));

        return redirect()->route('legal.matters.show', $matter)->with('status', 'Matter '.$matter->number.' opened.');
    }

    public function show(Request $request, LegalMatter $matter): View
    {
        $user = $request->user();
        abort_unless(LegalAccess::canSeeMatter($user, $matter), 403);
        $matter->load('counsel', 'directorate', 'taxpayer', 'auditCase.findings', 'auditCase.collections', 'enforcementCase', 'creator', 'closer', 'hearings.attendee', 'hearings.recorder', 'events.user', 'attachments');
        activity('legal')->causedBy($user)->performedOn($matter)->event('viewed')->log('Viewed '.$matter->number);

        return view('legal.matters.show', [
            'matter' => $matter, 'officer' => LegalAccess::isOfficer($user), 'manager' => LegalAccess::isManager($user), 'team' => LegalAccess::team(),
            'outcomes' => MatterOutcome::options(), 'business' => LegalHearing::BUSINESS, 'courts' => LegalMatter::COURTS, 'results' => LegalMatter::RESULTS,
        ]);
    }

    public function edit(Request $request, LegalMatter $matter): View
    {
        abort_unless(LegalAccess::isOfficer($request->user()) && $matter->status->isOpen(), 403);

        return view('legal.matters.form', $this->formData($request->user()) + ['matter' => $matter, 'audit' => $matter->auditCase, 'enforcement' => $matter->enforcementCase]);
    }

    public function update(Request $request, LegalMatter $matter): RedirectResponse
    {
        $this->service->update($matter, $request->validate($this->rules(false)), $request->user());

        return redirect()->route('legal.matters.show', $matter)->with('status', 'Saved.');
    }

    public function assign(Request $request, LegalMatter $matter): RedirectResponse
    {
        $data = $request->validate(['counsel_id' => ['required', 'integer', 'exists:users,id'], 'note' => ['nullable', 'string', 'max:1000']]);
        $this->service->assign($matter, User::findOrFail($data['counsel_id']), $data['note'] ?? null, $request->user());

        return back()->with('status', 'Counsel assigned.');
    }

    public function file(Request $request, LegalMatter $matter): RedirectResponse
    {
        $data = $request->validate([
            'filed_on' => ['required', 'date'], 'suit_number' => ['required', 'string', 'max:100'], 'court' => ['nullable', 'string', 'max:150'], 'note' => ['nullable', 'string', 'max:1000'],
        ]);
        $this->service->file($matter, $data, $request->user());

        return back()->with('status', 'Recorded as filed. Set down the first date in court.');
    }

    public function schedule(Request $request, LegalMatter $matter): RedirectResponse
    {
        $data = $request->validate(['sits_on' => ['required', 'date'], 'business' => ['required', 'string', 'max:150']]);
        $this->service->schedule($matter, $data['sits_on'], $data['business'], $request->user());

        return back()->with('status', 'Date set down.');
    }

    public function record(Request $request, LegalMatter $matter, LegalHearing $hearing): RedirectResponse
    {
        abort_unless($hearing->legal_matter_id === $matter->id, 404);
        $data = $request->validate([
            'outcome' => ['required', 'string', 'max:3000'], 'adjourned_to' => ['nullable', 'date'], 'next_business' => ['nullable', 'string', 'max:150'],
            'attended_by' => ['nullable', 'integer', 'exists:users,id'],
        ]);
        $this->service->recordHearing($hearing, $data, $request->user());

        return back()->with('status', 'Sitting recorded.');
    }

    public function move(Request $request, LegalMatter $matter, LegalHearing $hearing): RedirectResponse
    {
        abort_unless($hearing->legal_matter_id === $matter->id, 404);
        $data = $request->validate(['sits_on' => ['required', 'date'], 'reason' => ['required', 'string', 'max:1000']]);
        $this->service->move($hearing, $data['sits_on'], $data['reason'], $request->user());

        return back()->with('status', 'Date moved.');
    }

    public function judgment(Request $request, LegalMatter $matter): RedirectResponse
    {
        $data = $request->validate([
            'judgment_on' => ['required', 'date'], 'result' => ['required', Rule::in(array_keys(LegalMatter::RESULTS))],
            'amount' => ['nullable', 'numeric', 'min:0', 'max:9999999999999'], 'summary' => ['required', 'string', 'max:3000'],
        ]);
        $this->service->judgment($matter, $data, $request->user());

        return back()->with('status', 'Judgment recorded.');
    }

    public function appeal(Request $request, LegalMatter $matter): RedirectResponse
    {
        $data = $request->validate([
            'by' => ['required', 'in:us,them'], 'court' => ['required', 'string', 'max:150'], 'suit_number' => ['required', 'string', 'max:100'],
            'filed_on' => ['required', 'date'], 'note' => ['nullable', 'string', 'max:1000'],
        ]);
        $this->service->appeal($matter, $data, $request->user());

        return back()->with('status', 'Appeal recorded.');
    }

    public function recovery(Request $request, LegalMatter $matter): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01', 'max:9999999999999'], 'received_on' => ['required', 'date'],
            'reference' => ['required', 'string', 'max:100'], 'note' => ['nullable', 'string', 'max:1000'],
        ]);
        $this->service->recordRecovery($matter, $data, $request->user());

        return back()->with('status', 'Recovery recorded.');
    }

    public function note(Request $request, LegalMatter $matter): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:3000']] + Attachments::rules(), Attachments::messages());
        $this->service->addNote($matter, $data['note'], $request->file('attachments'), $request->user());

        return back()->with('status', 'Added to the matter.');
    }

    public function close(Request $request, LegalMatter $matter): RedirectResponse
    {
        $data = $request->validate(['outcome' => ['required', Rule::enum(MatterOutcome::class)], 'note' => ['required', 'string', 'max:2000']]);
        $this->service->close($matter, MatterOutcome::from($data['outcome']), $data['note'], $request->user());

        return back()->with('status', 'Matter closed.');
    }

    public function reopen(Request $request, LegalMatter $matter): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);
        $this->service->reopen($matter, $data['reason'], $request->user());

        return back()->with('status', 'Matter reopened.');
    }

    public function attachment(Request $request, LegalMatter $matter, Attachment $attachment): Response
    {
        abort_unless(LegalAccess::canSeeMatter($request->user(), $matter), 403);
        abort_unless($attachment->attachable_type === $matter->getMorphClass() && (int) $attachment->attachable_id === $matter->id, 404);
        abort_unless(Storage::disk($attachment->disk)->exists($attachment->path), 404);
        activity('legal')->causedBy($request->user())->performedOn($matter)->event('download')
            ->withProperties(['file' => $attachment->original_name, 'ip' => $request->ip()])->log('Downloaded a paper from '.$matter->number);

        return Storage::disk($attachment->disk)->download($attachment->path, $attachment->original_name, [
            'Content-Type' => $attachment->mime, 'Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function rules(bool $new): array
    {
        return array_filter([
            'kind' => ['required', Rule::enum(LegalMatterKind::class)], 'our_side' => ['required', Rule::in(array_keys(LegalMatter::SIDES))],
            'title' => ['required', 'string', 'max:255'], 'other_party' => ['required', 'string', 'max:255'], 'other_party_counsel' => ['nullable', 'string', 'max:255'],
            'tin' => ['nullable', 'string', 'max:30'], 'court' => ['required', 'string', 'max:150'], 'suit_number' => ['nullable', 'string', 'max:100'],
            'judge' => ['nullable', 'string', 'max:150'], 'amount_claimed' => ['nullable', 'numeric', 'min:0', 'max:9999999999999'],
            'directorate_id' => ['nullable', 'integer', 'exists:directorates,id'], 'external_counsel' => ['nullable', 'string', 'max:255'],
            'fee_agreed' => ['nullable', 'numeric', 'min:0', 'max:9999999999999'], 'summary' => ['required', 'string', 'max:5000'],
            'audit_case_id' => $new ? ['nullable', 'integer', 'exists:audit_cases,id'] : null,
            'enforcement_case_id' => $new ? ['nullable', 'integer', 'exists:enforcement_cases,id'] : null,
            'counsel_id' => $new ? ['nullable', 'integer', 'exists:users,id'] : null,
            'filed_on' => $new ? ['nullable', 'date'] : null,
            'first_hearing_on' => $new ? ['nullable', 'date'] : null,
            'first_business' => $new ? ['nullable', 'string', 'max:150'] : null,
        ]);
    }

    private function formData(User $user): array
    {
        return [
            'kinds' => LegalMatterKind::options(), 'sides' => LegalMatter::SIDES, 'courts' => LegalMatter::COURTS, 'business' => LegalHearing::BUSINESS,
            'directorates' => Directorate::orderBy('name')->get(['id', 'name']), 'team' => LegalAccess::team(), 'manager' => LegalAccess::isManager($user),
            'sideDefaults' => collect(LegalMatterKind::cases())->mapWithKeys(fn ($k) => [$k->value => $k->defaultSide()])->all(),
        ];
    }
}
