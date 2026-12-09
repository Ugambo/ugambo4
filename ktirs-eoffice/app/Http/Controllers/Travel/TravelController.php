<?php

namespace App\Http\Controllers\Travel;

use App\Enums\TravelStatus;
use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\Document;
use App\Models\Setting;
use App\Models\TravelDayBand;
use App\Models\TravelRate;
use App\Models\TravelReason;
use App\Models\TravelRequest;
use App\Services\Travel\TravelPdf;
use App\Services\Travel\TravelService;
use App\Support\Attachments;
use App\Support\TravelAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Travel on duty: asking, recommending and approving, the advance, the report and the retirement. */
class TravelController extends Controller
{
    private const VIEWS = ['mine', 'decide', 'advance', 'retiring', 'toretire', 'overdue', 'live', 'all'];

    public function __construct(private TravelService $service) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $finance = TravelAccess::isFinance($user);
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'string', Rule::in([...self::VIEWS, ...array_map(fn ($s) => $s->value, TravelStatus::cases())])],
        ]);
        $toDecide = TravelAccess::awaiting(TravelRequest::query(), $user)->count();
        $status = $filters['status'] ?? ($toDecide ? 'decide' : ($finance ? 'advance' : 'mine'));
        $base = $status === 'decide' ? TravelAccess::awaiting(TravelRequest::query(), $user) : TravelAccess::scope(TravelRequest::query(), $user);

        $travel = $base->with('traveller', 'directorate')
            ->when($status === 'mine', fn ($q) => $q->where(fn ($w) => $w->whereIn('traveller_id', array_filter([$user->id, $user->pa_to_id]))->orWhere('created_by', $user->id)))
            ->when($status === 'advance', fn ($q) => $q->where('status', TravelStatus::Approved->value)->where('advance_requested', '>', 0))
            ->when($status === 'retiring', fn ($q) => $q->where('status', TravelStatus::Retiring->value))
            ->when($status === 'toretire', fn ($q) => $q->toRetire())
            ->when($status === 'overdue', fn ($q) => $q->whereIn('id', TravelRequest::toRetire()->get()->filter->retirementOverdue()->pluck('id')->all() ?: [0]))
            ->when($status === 'live', fn ($q) => $q->live())
            ->when(! in_array($status, self::VIEWS, true), fn ($q) => $q->where('status', $status))
            ->when($filters['q'] ?? null, fn ($q, $t) => $q->where(fn ($w) => $w->where('number', 'like', "%{$t}%")->orWhere('destination', 'like', "%{$t}%")
                ->orWhere('purpose', 'like', "%{$t}%")->orWhereHas('traveller', fn ($r) => $r->where('name', 'like', "%{$t}%")->orWhere('staff_id', 'like', "%{$t}%"))))
            ->when(in_array($status, ['decide', 'advance', 'retiring', 'toretire', 'overdue'], true), fn ($q) => $q->orderBy('departs_on'), fn ($q) => $q->orderByDesc('departs_on'))
            ->orderByDesc('id')->paginate(25)->withQueryString();

        return view('travel.index', [
            'travel' => $travel, 'filters' => ['status' => $status] + $filters, 'finance' => $finance, 'toDecide' => $toDecide,
            'seesAll' => TravelAccess::seesAll($user), 'directorates' => TravelAccess::directorateIds($user) !== [],
        ]);
    }

    public function create(Request $request): View
    {
        $user = $request->user();
        $doc = $request->filled('reference') ? Document::where('reference', (string) $request->input('reference'))->first() : null;
        if ($doc && ! $user->can('view', $doc)) {
            $doc = null;
        }
        $travellers = TravelAccess::travellersFor($user);

        return view('travel.create', [
            'travellers' => $travellers, 'doc' => $doc, 'modes' => TravelRequest::MODES, 'scopes' => TravelRate::SCOPES,
            'rates' => TravelRate::orderBy('gl_from')->get(), 'dayBands' => TravelDayBand::orderBy('km_from')->get(), 'reasons' => TravelReason::active()->get(),
            'grades' => $travellers->mapWithKeys(fn ($t) => [$t->id => TravelService::gradeFor($t)]),
            'routes' => $travellers->mapWithKeys(fn ($t) => [$t->id => $this->routeText($t)]),
            'threshold' => (float) Setting::get('travel_ec_threshold', 1000000),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'traveller_id' => ['nullable', 'integer'], 'purpose' => ['required', 'string', 'max:2000'], 'destination' => ['required', 'string', 'max:255'],
            'travel_reason_id' => ['required', 'integer', Rule::exists('travel_reasons', 'id')->where('active', true)],
            'distance_km' => ['nullable', 'required_unless:scope,abroad', 'integer', 'min:1', 'max:20000'],
            'scope' => ['required', Rule::in(array_keys(TravelRate::SCOPES))], 'departs_on' => ['required', 'date', 'after_or_equal:today'],
            'returns_on' => ['required', 'date', 'after_or_equal:departs_on'], 'mode' => ['required', Rule::in(array_keys(TravelRequest::MODES))],
            'fare' => ['nullable', 'numeric', 'min:0', 'max:999999999'], 'other_costs' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'other_note' => ['nullable', 'string', 'max:255'], 'advance_requested' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'reference' => ['nullable', 'string', 'max:100'],
        ] + Attachments::rules(), Attachments::messages() + ['distance_km.required_unless' => 'Give the kilometres covered, there and back.',
            'travel_reason_id.required' => 'Choose the reason for the trip.', 'departs_on.after_or_equal' => 'Ask before the trip: the departure date cannot be in the past.']);
        $data['document_id'] = null;
        if ($ref = trim((string) ($data['reference'] ?? ''))) {
            $doc = Document::where('reference', $ref)->first();
            if (! $doc || ! $request->user()->can('view', $doc)) {
                throw ValidationException::withMessages(['reference' => 'No document you can see has that reference.']);
            }
            $data['document_id'] = $doc->id;
        }
        $t = $this->service->request($data, $request->user(), $request->file('attachments'));
        $next = $t->recommender ?? $t->approver;

        return redirect()->route('travel.show', $t)->with('status', 'Request '.$t->number.' sent'
            .($t->status->pending() ? ' to '.$next->name.($t->recommender ? ' to recommend.' : ' for approval.') : '. It needs no approval.'));
    }

    public function show(Request $request, TravelRequest $travel): View
    {
        $user = $request->user();
        abort_unless(TravelAccess::canSee($user, $travel), 403);
        $travel->load('reason', 'traveller.staffRecord', 'creator', 'recommender', 'approver', 'approvedBy', 'advancer', 'retirer', 'directorate', 'department',
            'document', 'events.user', 'attachments', 'diaryEntry');

        return view('travel.show', [
            't' => $travel, 'canRecommend' => TravelAccess::canRecommend($user, $travel), 'canApprove' => TravelAccess::canApprove($user, $travel),
            'canPay' => TravelAccess::canPayAdvance($user, $travel), 'canRetire' => TravelAccess::canRetire($user, $travel),
            'canSettle' => TravelAccess::canSettle($user, $travel), 'canCancel' => TravelAccess::canCancel($user, $travel),
            'canSeeDocument' => $travel->document && $user->can('view', $travel->document),
            'balanceText' => $travel->balance !== null ? $this->service->balanceText((float) $travel->balance) : null,
        ]);
    }

    public function recommend(Request $request, TravelRequest $travel): RedirectResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:1000']]);
        $this->service->recommend($travel, $data['note'] ?? null, $request->user());

        return back()->with('status', 'Recommended.'.($travel->approver ? ' Sent to '.$travel->approver->name.' for approval.' : ''));
    }

    public function approve(Request $request, TravelRequest $travel): RedirectResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:1000']]);
        $this->service->approve($travel, $data['note'] ?? null, $request->user());

        return back()->with('status', 'Approved. '.$travel->traveller->name.($travel->hasAdvance() ? ' and Finance & Accounts have' : ' has').' been told.');
    }

    public function reject(Request $request, TravelRequest $travel): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);
        $this->service->reject($travel, $data['reason'], $request->user());

        return back()->with('status', 'Not approved. '.$travel->traveller->name.' has been told.');
    }

    public function cancel(Request $request, TravelRequest $travel): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);
        $this->service->cancel($travel, $data['reason'], $request->user());

        return back()->with('status', 'Request cancelled.');
    }

    public function advance(Request $request, TravelRequest $travel): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01', 'max:999999999'], 'paid_on' => ['required', 'date', 'before_or_equal:today'],
            'reference' => ['required', 'string', 'max:60'],
        ]);
        $this->service->recordAdvance($travel, (float) $data['amount'], $data['paid_on'], $data['reference'], $request->user());

        return back()->with('status', 'Advance recorded. '.$travel->traveller->name.' has been told when to retire it.');
    }

    public function retire(Request $request, TravelRequest $travel): RedirectResponse
    {
        $data = $request->validate([
            'report' => ['required', 'string', 'max:20000'], 'returned_on' => ['required', 'date'],
            'actual_fare' => ['nullable', 'numeric', 'min:0', 'max:999999999'], 'actual_other' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
        ] + Attachments::rules(), Attachments::messages());
        $this->service->submitRetirement($travel, $data, $request->file('attachments'), $request->user());
        $travel->refresh();

        return back()->with('status', $travel->status === TravelStatus::Retired ? 'Report sent. Nothing to retire: the travel is closed.'
            : 'Report and retirement sent to Finance & Accounts: '.$this->service->balanceText((float) $travel->balance).'.');
    }

    public function query(Request $request, TravelRequest $travel): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);
        $this->service->query($travel, $data['reason'], $request->user());

        return back()->with('status', 'Retirement returned to '.$travel->traveller->name.'.');
    }

    public function settle(Request $request, TravelRequest $travel): RedirectResponse
    {
        $data = $request->validate([
            'settled_reference' => ['nullable', 'string', 'max:60'], 'settled_on' => ['nullable', 'date', 'before_or_equal:today'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);
        $this->service->settle($travel, $data['settled_reference'] ?? null, $data['settled_on'] ?? null, $data['note'] ?? null, $request->user());

        return back()->with('status', 'Retirement accepted. '.$travel->number.' is closed.');
    }

    public function approval(Request $request, TravelRequest $travel, TravelPdf $pdf): Response
    {
        abort_unless(TravelAccess::canSee($request->user(), $travel), 403);
        abort_unless($travel->status->live() || $travel->status === TravelStatus::Retired, 404);

        return $pdf->approval($travel);
    }

    public function statement(Request $request, TravelRequest $travel, TravelPdf $pdf): Response
    {
        abort_unless(TravelAccess::canSee($request->user(), $travel), 403);
        abort_unless(in_array($travel->status, [TravelStatus::Retiring, TravelStatus::Retired], true) && $travel->submitted_at, 404);

        return $pdf->statement($travel);
    }

    public function attachment(Request $request, TravelRequest $travel, Attachment $attachment): Response
    {
        $user = $request->user();
        abort_unless(TravelAccess::canSee($user, $travel), 403);
        abort_unless($attachment->attachable_type === $travel->getMorphClass() && (int) $attachment->attachable_id === $travel->id, 404);
        abort_unless(Storage::disk($attachment->disk)->exists($attachment->path), 404);
        activity('travel')->causedBy($user)->performedOn($travel)->event('download')
            ->withProperties(['file' => $attachment->original_name, 'ip' => $request->ip()])->log('Downloaded a paper from '.$travel->number);

        return Storage::disk($attachment->disk)->download($attachment->path, $attachment->original_name, [
            'Content-Type' => $attachment->mime, 'Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** "Recommended by X, approved by Y" for the request form. */
    private function routeText($traveller): string
    {
        $recommender = TravelAccess::recommenderFor($traveller);
        $approver = TravelAccess::approverFor($traveller, 'within_state', 0);
        if ($recommender && ($recommender->is($approver) || $recommender->isEc() || $recommender->isEd())) {
            $recommender = null;
        }
        if (! $approver) {
            return 'Your own travel needs no approval: it goes straight to Finance & Accounts for any advance.';
        }

        return 'It goes '.($recommender ? 'to '.$recommender->name.' to recommend, then ' : '').'to '.$approver->name.' for approval'
            .($approver->isEc() ? '' : ' (the Executive Chairman for travel abroad or large estimates)').', then to Finance & Accounts for any advance.';
    }
}
