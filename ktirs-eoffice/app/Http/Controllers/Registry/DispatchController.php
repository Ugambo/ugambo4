<?php

namespace App\Http\Controllers\Registry;

use App\Enums\DeliveryMethod;
use App\Enums\DispatchStatus;
use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\Directorate;
use App\Models\Dispatch;
use App\Models\Document;
use App\Models\Setting;
use App\Policies\DocumentPolicy;
use App\Services\Registry\DispatchMailer;
use App\Services\Registry\RegistryService;
use App\Support\Attachments;
use App\Support\CsvReader;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The outgoing dispatch register. */
class DispatchController extends Controller
{
    public function __construct(private RegistryService $registry, private DocumentPolicy $policy) {}

    public function index(Request $request): View|StreamedResponse
    {
        $this->authorize('viewAny', Dispatch::class);
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', new Enum(DispatchStatus::class)],
            'method' => ['nullable', new Enum(DeliveryMethod::class)],
            'directorate' => ['nullable', 'integer'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        $query = Dispatch::query()->inRegisterOf($request->user())->filter($filters)->with('directorate', 'requester', 'dispatcher', 'document')
            ->withCount(['attachments as proof_count' => fn ($q) => $q->where('category', 'proof')])
            ->orderByRaw("CASE status WHEN 'pending' THEN 0 ELSE 1 END")->orderByDesc('created_at')->orderByDesc('id');

        if ($request->query('export') === 'csv') {
            return response()->streamDownload(function () use ($query) {
                $out = fopen('php://output', 'w');
                fwrite($out, "\xEF\xBB\xBF");
                fputcsv($out, ['Dispatch no.', 'Letter reference', 'Letter date', 'Subject', 'Addressee', 'Address', 'Email', 'Department', 'Status', 'Method', 'Dispatched', 'Courier', 'Tracking no.', 'Received by', 'Delivered / returned', 'Proof files']);
                $query->chunk(500, function ($rows) use ($out) {
                    foreach ($rows as $d) {
                        fputcsv($out, array_map([CsvReader::class, 'safe'], [
                            $d->dispatch_number, $d->reference, $d->letter_date?->toDateString(), $d->subject, $d->addresseeLine(),
                            $d->addressee_address, $d->addressee_email, $d->directorate?->abbreviation, $d->status->label(), $d->method?->label(),
                            $d->dispatched_at?->format('Y-m-d H:i'), $d->courier_name, $d->tracking_number, $d->received_by_name,
                            $d->delivered_at?->format('Y-m-d'), $d->proof_count + ($d->emailed_by_system ? 1 : 0),
                        ]));
                    }
                });
                fclose($out);
            }, 'dispatch-register-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        return view('registry.dispatch.index', [
            'dispatches' => $query->paginate(25)->withQueryString(),
            'filters' => $filters,
            'directorates' => Directorate::ordered()->get(['id', 'name', 'abbreviation']),
            'statuses' => DispatchStatus::options(),
            'methods' => DeliveryMethod::options(),
            'counts' => Dispatch::inRegisterOf($request->user())->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
            'canRecord' => $request->user()->can('create', Dispatch::class),
        ]);
    }

    public function create(Request $request): View
    {
        $this->authorize('create', Dispatch::class);

        return view('registry.dispatch.create', [
            'directorates' => Directorate::ordered()->get(['id', 'name', 'abbreviation']),
            'maxUploadMb' => Setting::get('max_upload_mb'),
        ]);
    }

    /** A letter produced outside the e-Office, entered with a scan of its signed copy. */
    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', Dispatch::class);
        $data = $request->validate([
            'reference' => ['required', 'string', 'max:100'],
            'letter_date' => ['required', 'date', 'before_or_equal:today'],
            'subject' => ['required', 'string', 'max:250'],
            'addressee_name' => ['nullable', 'string', 'max:150', 'required_without:addressee_organisation'],
            'addressee_organisation' => ['nullable', 'string', 'max:200'],
            'addressee_address' => ['nullable', 'string', 'max:500'],
            'addressee_email' => ['nullable', 'email', 'max:150'],
            'directorate_id' => ['nullable', 'integer', 'exists:directorates,id'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'signed_copy' => ['required', 'array', 'min:1', 'max:5'],
            'signed_copy.*' => ['file', 'max:'.Attachments::maxKilobytes(), 'mimes:pdf,jpg,jpeg,png'],
        ], [
            'signed_copy.required' => 'Attach a scan of the signed copy.',
            'signed_copy.*.mimes' => 'The signed copy must be a PDF, JPG or PNG file.',
            'addressee_name.required_without' => 'Enter the addressee (person or organisation).',
        ]);

        $dispatch = $this->registry->recordExternal(collect($data)->except('signed_copy')->all(), $request->file('signed_copy', []), $request->user());

        return redirect()->route('dispatch.show', $dispatch)->with('status', 'Entered as '.$dispatch->dispatch_number.'. Record the dispatch when it goes out.');
    }

    public function show(Request $request, Dispatch $dispatch): View
    {
        $this->authorize('view', $dispatch);
        $dispatch->load('document.attachments', 'directorate', 'requester', 'dispatcher', 'creator', 'attachments.uploader', 'emails.sender');

        return view('registry.dispatch.show', [
            'dispatch' => $dispatch,
            'canUpdate' => $request->user()->can('update', $dispatch),
            'methods' => DeliveryMethod::options(),
            'hasSignedPdf' => $dispatch->attachments->contains(fn ($a) => $a->category === 'signed_copy' && $a->mime === 'application/pdf'),
            'maxUploadMb' => Setting::get('max_upload_mb'),
            'enclosures' => $dispatch->document?->attachments ?? collect(),
        ]);
    }

    /** The holder of an approved outgoing letter sends it to Registry. */
    public function request(Request $request, Document $document): RedirectResponse
    {
        $user = $request->user();
        $principal = $this->policy->actingPrincipal($user, $document);
        abort_unless($principal, 403);
        $data = $request->validate(['minute' => ['nullable', 'string', 'max:1000']]);

        $dispatch = $this->registry->requestDispatch($document, $principal, $user, $data['minute'] ?? null);

        return redirect()->route('documents.show', $document)
            ->with('status', 'Sent for dispatch ('.$dispatch->dispatch_number.'). Registry and your office P.A. have it; you will be told when it goes out.');
    }

    public function markDispatched(Request $request, Dispatch $dispatch): RedirectResponse
    {
        $this->authorize('update', $dispatch);
        $method = $request->input('method');
        $data = $request->validate([
            'method' => ['required', new Enum(DeliveryMethod::class)],
            'dispatched_at' => ['required', 'date', 'before_or_equal:'.now()->addMinutes(5)->toDateTimeString()],
            'courier_name' => [Rule::requiredIf($method === DeliveryMethod::Courier->value), 'nullable', 'string', 'max:120'],
            'tracking_number' => ['nullable', 'string', 'max:120'],
            'addressee_email' => [Rule::requiredIf($method === DeliveryMethod::Email->value && ! $dispatch->addressee_email), 'nullable', 'email', 'max:150'],
            'email_now' => ['boolean'],
            'cc_emails' => ['nullable', 'string', 'max:500', $this->emailList()],
            'with_enclosures' => ['boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'proofs' => ['nullable', 'array', 'max:5'],
            'proofs.*' => ['file', 'max:'.Attachments::maxKilobytes(), 'mimes:pdf,jpg,jpeg,png'],
        ], [
            'courier_name.required' => 'Enter the courier company.',
            'addressee_email.required' => 'Enter the email address it was sent to.',
            'proofs.*.mimes' => 'Proof must be a PDF, JPG or PNG file.',
        ], ['dispatched_at' => 'date dispatched']);

        // The "send by email" box only means something when the method is email
        $emailNow = $data['method'] === DeliveryMethod::Email->value && $request->boolean('email_now');
        $data['cc_emails'] = DispatchMailer::addresses($data['cc_emails'] ?? null);
        $data['with_enclosures'] = $request->boolean('with_enclosures');
        $this->registry->dispatch($dispatch, $data, $request->file('proofs', []), $emailNow, $request->user());

        return redirect()->route('dispatch.show', $dispatch)->with('status', $emailNow
            ? 'Dispatched: the signed letter is being emailed to '.$dispatch->fresh()->addressee_email.'.'
            : 'Dispatch recorded.');
    }

    /** Emails a dispatched letter again (to the same or a corrected address). */
    public function resend(Request $request, Dispatch $dispatch, DispatchMailer $mailer): RedirectResponse
    {
        $this->authorize('update', $dispatch);
        $data = $request->validate([
            'to_email' => ['required', 'email', 'max:150'],
            'cc_emails' => ['nullable', 'string', 'max:500', $this->emailList()],
            'with_enclosures' => ['boolean'],
        ], [], ['to_email' => 'email address']);
        $mailer->resend($dispatch, strtolower($data['to_email']), DispatchMailer::addresses($data['cc_emails'] ?? null), $request->boolean('with_enclosures'), $request->user());

        return redirect()->route('dispatch.show', $dispatch)->with('status', 'The letter is being emailed to '.$data['to_email'].'. The email log below shows when it has gone.');
    }

    private function emailList(): \Closure
    {
        return function ($attribute, $value, $fail) {
            foreach (DispatchMailer::addresses($value) as $address) {
                if (! filter_var($address, FILTER_VALIDATE_EMAIL)) {
                    $fail("\"{$address}\" is not an email address.");
                }
            }
        };
    }

    public function confirm(Request $request, Dispatch $dispatch): RedirectResponse
    {
        $this->authorize('update', $dispatch);
        $data = $request->validate([
            'outcome' => ['required', 'in:delivered,returned'],
            'delivered_at' => ['required', 'date', 'before_or_equal:today'],
            'received_by_name' => ['nullable', 'string', 'max:150'],
            'notes' => [Rule::requiredIf($request->input('outcome') === 'returned'), 'nullable', 'string', 'max:1000'],
            'proofs' => ['nullable', 'array', 'max:5'],
            'proofs.*' => ['file', 'max:'.Attachments::maxKilobytes(), 'mimes:pdf,jpg,jpeg,png'],
        ], [
            'notes.required' => 'Say why it came back.',
            'proofs.*.mimes' => 'Proof must be a PDF, JPG or PNG file.',
        ], ['delivered_at' => 'date']);

        $this->registry->confirm($dispatch, $data['outcome'], $data, $request->file('proofs', []), $request->user());

        return redirect()->route('dispatch.show', $dispatch)->with('status', $data['outcome'] === 'delivered' ? 'Delivery confirmed.' : 'Recorded as returned undelivered; the requester has been told.');
    }

    /** Adds a signed copy or proof later (e.g. the acknowledged copy comes back). */
    public function addFiles(Request $request, Dispatch $dispatch): RedirectResponse
    {
        $this->authorize('update', $dispatch);
        $data = $request->validate([
            'category' => ['required', Rule::in(array_keys(Dispatch::CATEGORIES))],
            'files' => ['required', 'array', 'min:1', 'max:5'],
            'files.*' => ['file', 'max:'.Attachments::maxKilobytes(), 'mimes:pdf,jpg,jpeg,png'],
        ], ['files.*.mimes' => 'Files must be PDF, JPG or PNG.']);

        Attachments::storeMany($request->file('files'), $dispatch, $request->user(), $data['category']);
        activity('registry')->causedBy($request->user())->performedOn($dispatch)->event('files')->log('Added '.strtolower(Dispatch::CATEGORIES[$data['category']]));

        return back()->with('status', 'File(s) added.');
    }

    public function file(Request $request, Dispatch $dispatch, Attachment $attachment): Response
    {
        $this->authorize('view', $dispatch);
        abort_unless($attachment->attachable_type === $dispatch->getMorphClass() && $attachment->attachable_id === $dispatch->id, 404);
        abort_unless(Storage::disk($attachment->disk)->exists($attachment->path), 404);

        $inline = $request->boolean('inline') && ($attachment->isImage() || $attachment->mime === 'application/pdf');
        activity('registry')->causedBy($request->user())->performedOn($dispatch)->event('download')
            ->withProperties(['file' => $attachment->original_name])->log($inline ? 'Viewed dispatch file' : 'Downloaded dispatch file');

        $headers = [
            'Content-Type' => $attachment->mime,
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox",
        ];

        return $inline
            ? Storage::disk($attachment->disk)->response($attachment->path, $attachment->original_name, $headers)
            : Storage::disk($attachment->disk)->download($attachment->path, $attachment->original_name, $headers);
    }
}
