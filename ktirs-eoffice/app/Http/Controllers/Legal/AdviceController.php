<?php

namespace App\Http\Controllers\Legal;

use App\Enums\AdviceKind;
use App\Enums\AdviceStatus;
use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\LegalAdviceRequest;
use App\Models\User;
use App\Services\Legal\AdviceService;
use App\Services\Legal\LegalPdf;
use App\Support\Attachments;
use App\Support\LegalAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Requests for legal advice: anyone's own, their department's for heads, and Legal's queue. */
class AdviceController extends Controller
{
    public function __construct(private AdviceService $service) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $officer = LegalAccess::isOfficer($user);
        $unit = LegalAccess::seesUnitAdvice($user);
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'], 'kind' => ['nullable', Rule::enum(AdviceKind::class)],
            'status' => ['nullable', 'string', 'in:open,unassigned,overdue,mine,raised,all,'.implode(',', array_keys(AdviceStatus::options()))],
        ]);
        $status = $filters['status'] ?? ($officer ? 'open' : 'raised');
        $requests = LegalAccess::scopeAdvice(LegalAdviceRequest::query(), $user)->with('requester', 'officer', 'department', 'directorate')
            ->when($status === 'open', fn ($q) => $q->open())
            ->when($status === 'unassigned', fn ($q) => $q->open()->whereNull('assigned_to'))
            ->when($status === 'overdue', fn ($q) => $q->overdue())
            ->when($status === 'mine', fn ($q) => $q->open()->where('assigned_to', $user->id))
            ->when($status === 'raised', fn ($q) => $q->where('requester_id', $user->id))
            ->when(! in_array($status, ['open', 'unassigned', 'overdue', 'mine', 'raised', 'all'], true), fn ($q) => $q->where('status', $status))
            ->when($filters['kind'] ?? null, fn ($q, $k) => $q->where('kind', $k))
            ->when($filters['q'] ?? null, fn ($q, $t) => $q->where(fn ($w) => $w->where('number', 'like', "%{$t}%")->orWhere('subject', 'like', "%{$t}%")
                ->orWhereHas('requester', fn ($r) => $r->where('name', 'like', "%{$t}%"))))
            ->orderByRaw('case when status in (?, ?) then 0 else 1 end', array_map(fn ($s) => $s->value, AdviceStatus::open()))
            ->orderByDesc('urgent')->orderBy('due_on')->latest('id')->paginate(25)->withQueryString();

        return view('legal.advice.index', [
            'requests' => $requests, 'filters' => ['status' => $status] + $filters, 'officer' => $officer, 'unit' => $unit,
            'statuses' => AdviceStatus::options(), 'kinds' => AdviceKind::options(),
        ]);
    }

    public function create(): View
    {
        return view('legal.advice.create', ['kinds' => AdviceKind::options()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::enum(AdviceKind::class)], 'subject' => ['required', 'string', 'max:255'], 'details' => ['required', 'string', 'max:10000'],
            'urgent' => ['nullable', 'boolean'],
        ] + Attachments::rules(), Attachments::messages());
        $advice = $this->service->ask($data, $request->user(), $request->file('attachments'));

        return redirect()->route('legal.advice.show', $advice)->with('status', 'Request '.$advice->number.' sent to Legal Services.');
    }

    public function show(Request $request, LegalAdviceRequest $advice): View
    {
        $user = $request->user();
        abort_unless(LegalAccess::canSeeAdvice($user, $advice), 403);
        $officer = LegalAccess::isOfficer($user);
        $advice->load('requester', 'officer', 'answerer', 'creator', 'department', 'directorate', 'comments.user', 'attachments');
        $seesInternal = $officer || LegalAccess::seesAll($user);

        return view('legal.advice.show', [
            'advice' => $advice, 'officer' => $officer, 'manager' => LegalAccess::isManager($user), 'isRequester' => $advice->requester_id === $user->id,
            'comments' => $seesInternal ? $advice->comments : $advice->comments->reject(fn ($c) => $c->internal)->values(),
            'papers' => $seesInternal ? $advice->attachments : $advice->attachments->reject(fn ($a) => $a->category === 'internal')->values(),
            'team' => LegalAccess::team(),
        ]);
    }

    public function assign(Request $request, LegalAdviceRequest $advice): RedirectResponse
    {
        $data = $request->validate(['assigned_to' => ['required', 'integer', 'exists:users,id'], 'note' => ['nullable', 'string', 'max:1000']]);
        $this->service->assign($advice, User::findOrFail($data['assigned_to']), $data['note'] ?? null, $request->user());

        return back()->with('status', (int) $data['assigned_to'] === $request->user()->id ? 'The request is with you.' : 'Request assigned.');
    }

    public function comment(Request $request, LegalAdviceRequest $advice): RedirectResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:5000'], 'internal' => ['nullable', 'boolean']] + Attachments::rules(), Attachments::messages());
        $this->service->addComment($advice, $data['body'], ! empty($data['internal']), $request->user(), $request->file('attachments'));

        return back()->with('status', 'Recorded.');
    }

    public function answer(Request $request, LegalAdviceRequest $advice): RedirectResponse
    {
        $data = $request->validate(['advice' => ['required', 'string', 'max:20000']] + Attachments::rules(), Attachments::messages());
        $this->service->answer($advice, $data['advice'], $request->file('attachments'), $request->user());

        return back()->with('status', 'Advice given. The person who asked has been told.');
    }

    public function reopen(Request $request, LegalAdviceRequest $advice): RedirectResponse
    {
        $data = $request->validate(['question' => ['required', 'string', 'max:5000']]);
        $this->service->reopen($advice, $data['question'], $request->user());

        return back()->with('status', 'Sent back to Legal Services.');
    }

    public function withdraw(Request $request, LegalAdviceRequest $advice): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);
        $this->service->withdraw($advice, $data['reason'], $request->user());

        return back()->with('status', 'Request withdrawn.');
    }

    /** The advice given, printed on the letterhead. */
    public function pdf(Request $request, LegalAdviceRequest $advice, LegalPdf $pdf): Response
    {
        abort_unless(LegalAccess::canSeeAdvice($request->user(), $advice) && $advice->answered_at, 403);
        activity('legal')->causedBy($request->user())->performedOn($advice)->event('printed')->log('Printed the advice on '.$advice->number);

        return $pdf->advice($advice);
    }

    public function attachment(Request $request, LegalAdviceRequest $advice, Attachment $attachment): Response
    {
        $user = $request->user();
        abort_unless(LegalAccess::canSeeAdvice($user, $advice), 403);
        abort_unless($attachment->attachable_type === $advice->getMorphClass() && (int) $attachment->attachable_id === $advice->id, 404);
        abort_if($attachment->category === 'internal' && ! LegalAccess::seesAll($user), 403);
        abort_unless(Storage::disk($attachment->disk)->exists($attachment->path), 404);
        activity('legal')->causedBy($user)->performedOn($advice)->event('download')
            ->withProperties(['file' => $attachment->original_name, 'ip' => $request->ip()])->log('Downloaded a paper from '.$advice->number);

        return Storage::disk($attachment->disk)->download($attachment->path, $attachment->original_name, [
            'Content-Type' => $attachment->mime, 'Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
