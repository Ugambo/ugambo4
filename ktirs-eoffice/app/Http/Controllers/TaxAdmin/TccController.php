<?php

namespace App\Http\Controllers\TaxAdmin;

use App\Enums\TccStatus;
use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\Taxpayer;
use App\Models\TccAdjustment;
use App\Models\TccApplication;
use App\Services\TaxAdmin\TccService;
use App\Support\Attachments;
use App\Support\TaxAdminAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Tax clearance certificate applications as files: assessment, circulation with minutes, the Director's approval, and the number of the certificate issued on the platform. */
class TccController extends Controller
{
    public function __construct(private TccService $service) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->canSeeTaxAdmin(), 403);
        $filters = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'status' => ['nullable', 'string', 'in:open,all,'.implode(',', array_keys(TccStatus::options()))], 'year' => ['nullable', 'integer'], 'mine' => ['nullable', 'boolean']]);
        $status = $filters['status'] ?? 'open';
        $apps = TaxAdminAccess::scope(TccApplication::query(), $user)->with('taxpayer', 'office', 'holder')
            ->when($filters['mine'] ?? false, fn ($q) => $q->where('holder_id', $user->id))
            ->when($status === 'open', fn ($q) => $q->open(), fn ($q) => $status !== 'all' ? $q->where('status', $status) : $q)
            ->when($filters['year'] ?? null, fn ($q, $y) => $q->whereBetween('received_on', ["{$y}-01-01", "{$y}-12-31"]))
            ->when($filters['q'] ?? null, fn ($q, $t) => $q->where(fn ($w) => $w->where('number', 'like', "%{$t}%")->orWhere('tcc_number', 'like', "%{$t}%")
                ->orWhereHas('taxpayer', fn ($tp) => $tp->where('name', 'like', "%{$t}%")->orWhere('tin', 'like', "%{$t}%"))))
            ->orderBy('received_on')->orderBy('id')->paginate(25)->withQueryString();

        return view('tax-admin.tcc.index', [
            'apps' => $apps, 'filters' => ['status' => $status] + $filters, 'statuses' => TccStatus::options(),
            'canAdd' => TaxAdminAccess::workOffices($user)->isNotEmpty(), 'withMe' => TccApplication::where('holder_id', $user->id)->count(),
        ]);
    }

    public function create(Request $request): View
    {
        $user = $request->user();
        $offices = TaxAdminAccess::workOffices($user);
        abort_if($offices->isEmpty(), 403);

        return view('tax-admin.tcc.create', [
            'offices' => $offices, 'selected' => $request->integer('taxpayer') ?: null,
            'taxpayers' => TaxAdminAccess::scope(Taxpayer::active(), $user)->orderBy('name')->limit(500)->get(['id', 'name', 'tin', 'revenue_centre_id']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'taxpayer_id' => ['required', 'integer', 'exists:taxpayers,id'], 'revenue_centre_id' => ['required', 'integer', 'exists:revenue_centres,id'],
            'received_on' => ['required', 'date'], 'purpose' => ['nullable', 'string', 'max:200'], 'minute' => ['nullable', 'string', 'max:2000'],
            ...Attachments::rules('papers'),
        ], Attachments::messages('papers'));
        $app = $this->service->receive($data, $request->user(), $request->file('papers'));

        return redirect()->route('tax-admin.tcc.show', $app)->with('status', 'Application '.$app->number.' received. The three years are filled in from the records: check them against the taxpayer\'s receipts.');
    }

    public function show(Request $request, TccApplication $tcc): View
    {
        $user = $request->user();
        abort_unless(TaxAdminAccess::canSeeOffice($user, $tcc->revenue_centre_id), 403);
        $tcc->load('taxpayer', 'office', 'years', 'adjustments.user', 'minutes.user', 'minutes.recipient', 'attachments', 'holder', 'creator', 'recommender', 'approver', 'decider', 'recorder');
        $owing = $tcc->taxpayer->assessments()->standing()->withSum('collections as paid_total', 'amount')->get()->filter(fn ($a) => $a->balance() > 0);
        $holds = $tcc->holder_id === $user->id;

        return view('tax-admin.tcc.show', [
            'app' => $tcc, 'holds' => $holds, 'canDecide' => $holds && TccService::canApprove($user),
            'canCallFor' => $tcc->status->isOpen() && ! $holds && (TaxAdminAccess::isManager($user) || TccService::canApprove($user)),
            'recipients' => $holds ? TccService::recipients($tcc)->reject(fn ($u) => $u->is($user))->values() : collect(),
            'approvers' => $holds ? TccService::approvers()->reject(fn ($u) => $u->is($user))->values() : collect(), 'owing' => $owing,
        ]);
    }

    public function review(Request $request, TccApplication $tcc): RedirectResponse
    {
        $data = $request->validate([
            'years' => ['required', 'array', 'min:1', 'max:5'], 'years.*.year' => ['required', 'integer', 'min:2000', 'max:'.today()->year, 'distinct'],
            'years.*.income' => ['nullable', 'numeric', 'min:0'], 'years.*.tax_assessed' => ['nullable', 'numeric', 'min:0'], 'years.*.tax_paid' => ['nullable', 'numeric', 'min:0'],
            'years.*.receipts' => ['nullable', 'string', 'max:255'], 'checks' => ['nullable', 'array'], 'checks.*' => ['nullable', 'boolean'],
        ]);
        $this->service->saveReview($tcc, array_values($data['years']), $data['checks'] ?? [], $request->user());

        return back()->with('status', 'Assessment saved.');
    }

    public function adjust(Request $request, TccApplication $tcc): RedirectResponse
    {
        $data = $request->validate([
            'year' => ['required', 'integer'], 'field' => ['required', Rule::in(array_keys(TccAdjustment::FIELDS))],
            'amount' => ['required', 'numeric', 'min:-9999999999', 'max:9999999999'], 'reason' => ['required', 'string', 'max:1000'],
        ], ['reason.required' => 'Give the reason for the adjustment.']);
        $this->service->adjust($tcc, $data, $request->user());

        return back()->with('status', 'Adjustment recorded.');
    }

    public function papers(Request $request, TccApplication $tcc): RedirectResponse
    {
        $request->validate(['papers' => ['required', 'array', 'max:'.Attachments::MAX_FILES], 'papers.*' => Attachments::rules('papers')['papers.*']], Attachments::messages('papers'));
        $this->service->addPapers($tcc, $request->file('papers'), $request->user());

        return back()->with('status', 'Papers added to the file.');
    }

    public function note(Request $request, TccApplication $tcc): RedirectResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:2000']]);
        $this->service->note($tcc, $data['body'], $request->user());

        return back()->with('status', 'Minute added.');
    }

    public function send(Request $request, TccApplication $tcc): RedirectResponse
    {
        $data = $request->validate(['to_user_id' => ['required', 'integer'], 'body' => ['required', 'string', 'max:2000']], ['body.required' => 'Write your minute.']);
        $this->service->send($tcc, (int) $data['to_user_id'], $data['body'], $request->user());

        return redirect()->route('tax-admin.tcc.show', $tcc)->with('status', 'File sent to '.$tcc->fresh('holder')->holder->name.'.');
    }

    public function callFor(Request $request, TccApplication $tcc): RedirectResponse
    {
        $data = $request->validate(['body' => ['nullable', 'string', 'max:2000']]);
        $this->service->callFor($tcc, (string) ($data['body'] ?? ''), $request->user());

        return back()->with('status', 'The file is now with you.');
    }

    public function query(Request $request, TccApplication $tcc): RedirectResponse
    {
        $data = $request->validate(['query_note' => ['required', 'string', 'max:2000']]);
        $this->service->query($tcc, $data['query_note'], $request->user());

        return back()->with('status', 'Query recorded. Save the assessment again when the taxpayer answers.');
    }

    public function recommend(Request $request, TccApplication $tcc): RedirectResponse
    {
        $data = $request->validate(['to_user_id' => ['required', 'integer'], 'body' => ['required', 'string', 'max:2000']], ['body.required' => 'Write your minute to the Director.']);
        $this->service->recommend($tcc, (int) $data['to_user_id'], $data['body'], $request->user());

        return back()->with('status', 'Recommended to the Director.');
    }

    public function approve(Request $request, TccApplication $tcc): RedirectResponse
    {
        $data = $request->validate(['body' => ['nullable', 'string', 'max:2000']]);
        $this->service->approve($tcc, $data['body'] ?? null, $request->user());

        return back()->with('status', 'Approved. The file has gone back to the officer to issue the certificate on the platform.');
    }

    public function sendBack(Request $request, TccApplication $tcc): RedirectResponse
    {
        $data = $request->validate(['to_user_id' => ['nullable', 'integer'], 'body' => ['required', 'string', 'max:2000']], ['body.required' => 'Say what is to be done.']);
        $this->service->sendBack($tcc, isset($data['to_user_id']) ? (int) $data['to_user_id'] : null, $data['body'], $request->user());

        return back()->with('status', 'File returned.');
    }

    public function refuse(Request $request, TccApplication $tcc): RedirectResponse
    {
        $data = $request->validate(['refusal_reason' => ['required', 'string', 'max:2000']]);
        $this->service->refuse($tcc, $data['refusal_reason'], $request->user());

        return back()->with('status', 'Application refused.');
    }

    public function record(Request $request, TccApplication $tcc): RedirectResponse
    {
        $data = $request->validate([
            'tcc_number' => ['required', 'string', 'max:60'], 'issued_on' => ['required', 'date'], 'expires_on' => ['nullable', 'date'],
            'copy' => Attachments::rules('copy')['copy.*'],
        ], ['copy.mimes' => 'The copy must be one of: '.implode(', ', Attachments::extensions()).'.']);
        $this->service->recordIssued($tcc, $data, $request->file('copy'), $request->user());

        return back()->with('status', 'Certificate '.$tcc->fresh()->tcc_number.' recorded. The file is closed.');
    }

    public function attachment(Request $request, TccApplication $tcc, Attachment $attachment): Response
    {
        abort_unless(TaxAdminAccess::canSeeOffice($request->user(), $tcc->revenue_centre_id), 403);
        abort_unless($attachment->attachable_type === $tcc->getMorphClass() && (int) $attachment->attachable_id === $tcc->id, 404);
        abort_unless(Storage::disk($attachment->disk)->exists($attachment->path), 404);
        activity('tax_admin')->causedBy($request->user())->performedOn($tcc)->event('download')
            ->withProperties(['file' => $attachment->original_name, 'ip' => $request->ip()])->log('Downloaded a paper from '.$tcc->number);

        return Storage::disk($attachment->disk)->download($attachment->path, $attachment->original_name, [
            'Content-Type' => $attachment->mime, 'Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
