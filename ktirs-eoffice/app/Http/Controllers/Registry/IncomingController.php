<?php

namespace App\Http\Controllers\Registry;

use App\Enums\DeliveryMethod;
use App\Enums\DocumentStatus;
use App\Enums\DocumentType;
use App\Enums\FileClassification;
use App\Enums\Urgency;
use App\Http\Controllers\Controller;
use App\Models\Directorate;
use App\Models\Document;
use App\Models\OfficeFile;
use App\Models\Setting;
use App\Models\User;
use App\Services\DocumentPdfService;
use App\Services\DocumentWorkflow;
use App\Services\Files\FileService;
use App\Services\Registry\RegistryService;
use App\Support\Attachments;
use App\Support\CsvReader;
use App\Support\HtmlBody;
use App\Support\Office;
use App\Support\Roles;
use App\Support\UserOptions;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Incoming correspondence: Registry logs each external letter once; it then moves only digitally. */
class IncomingController extends Controller
{
    public function __construct(private RegistryService $registry, private DocumentWorkflow $workflow, private FileService $files) {}

    public function index(Request $request): View|StreamedResponse
    {
        $user = $request->user();
        abort_unless($user->canSeeRegistry(), 403);

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'in:open,closed,overdue,unfiled'],
            'via' => ['nullable', new Enum(DeliveryMethod::class)],
            'directorate' => ['nullable', 'string', 'max:10'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        $sla = (int) Setting::get('sla_working_days', 3);
        $query = Document::query()->where('type', DocumentType::Incoming->value)
            ->where('status', '!=', DocumentStatus::Draft->value)
            ->when($user->seesOnlyOwnOffice(), fn (Builder $q) => $this->ownOffice($q, $user))
            ->when($filters['q'] ?? null, fn (Builder $q, $t) => $q->where(fn ($w) => $w->where('reference', 'like', "%{$t}%")
                ->orWhere('subject', 'like', "%{$t}%")->orWhere('external_party', 'like', "%{$t}%")->orWhere('external_reference', 'like', "%{$t}%")))
            ->when(($filters['state'] ?? null) === 'open', fn (Builder $q) => $q->open())
            ->when(($filters['state'] ?? null) === 'closed', fn (Builder $q) => $q->whereNotIn('status', DocumentStatus::openValues()))
            ->when(($filters['state'] ?? null) === 'overdue', fn (Builder $q) => $q->overdue($sla))
            ->when(($filters['state'] ?? null) === 'unfiled', fn (Builder $q) => $q->whereNull('file_id'))
            ->when($filters['via'] ?? null, fn (Builder $q, $v) => $q->where('received_via', $v))
            ->when($filters['directorate'] ?? null, fn (Builder $q, $d) => $d === 'none' ? $q->whereNull('directorate_id') : $q->where('directorate_id', $d))
            ->when($filters['from'] ?? null, fn (Builder $q, $d) => $q->whereDate('received_at', '>=', $d))
            ->when($filters['to'] ?? null, fn (Builder $q, $d) => $q->whereDate('received_at', '<=', $d))
            ->with('holder', 'addressedTo', 'directorate', 'creator')
            ->orderByDesc('received_at')->orderByDesc('id');

        $showSubject = fn (Document $d) => ! $d->is_confidential || $user->isRegistry() || $user->isEc() || $user->can(Roles::AUDIT_CONFIDENTIAL);

        if ($request->query('export') === 'csv') {
            return response()->streamDownload(function () use ($query, $showSubject) {
                $out = fopen('php://output', 'w');
                fwrite($out, "\xEF\xBB\xBF");
                fputcsv($out, ['Registry no.', 'Received', 'Via', 'From', 'Their reference', 'Letter date', 'Subject', 'Addressed to', 'Department', 'With now', 'Status', 'Working days with holder']);
                $query->chunk(500, function ($rows) use ($out, $showSubject) {
                    foreach ($rows as $d) {
                        fputcsv($out, array_map([CsvReader::class, 'safe'], [
                            $d->reference, $d->received_at?->format('Y-m-d H:i'), $d->received_via?->label(), $d->external_party,
                            $d->external_reference, $d->external_date?->toDateString(), $showSubject($d) ? $d->subject : 'Confidential',
                            $d->addressedTo?->name, $d->directorate?->abbreviation, $d->holder?->name, $d->status->label(),
                            $d->isOpen() ? $d->daysPending() : '',
                        ]));
                    }
                });
                fclose($out);
            }, 'incoming-register-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        $base = Document::where('type', DocumentType::Incoming->value)->where('status', '!=', DocumentStatus::Draft->value)
            ->when($user->seesOnlyOwnOffice(), fn (Builder $q) => $this->ownOffice($q, $user));

        return view('registry.incoming.index', [
            'letters' => $query->paginate(25)->withQueryString(),
            'filters' => $filters,
            'directorates' => Directorate::ordered()->get(['id', 'name', 'abbreviation']),
            'methods' => DeliveryMethod::options(),
            'showSubject' => $showSubject,
            'sla' => $sla,
            'stats' => [
                'today' => (clone $base)->whereDate('received_at', today())->count(),
                'month' => (clone $base)->where('received_at', '>=', now()->startOfMonth())->count(),
                'open' => (clone $base)->open()->count(),
                'overdue' => (clone $base)->overdue($sla)->count(),
                'unfiled' => (clone $base)->whereNull('file_id')->count(),
            ],
            'canLog' => $user->canLogLetters(),
            'officeName' => $user->seesOnlyOwnOffice() ? Office::label($user->paTo) : null,
        ]);
    }

    /** A P.A.'s view of the register: their office's letters and those they logged. */
    private function ownOffice(Builder $q, User $user): Builder
    {
        return $q->where(fn (Builder $w) => $w->where('office_id', $user->pa_to_id)->orWhere('created_by', $user->id));
    }

    public function create(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->canLogLetters(), 403);

        // A P.A. logs letters for their principal; Registry sends the EC's letters to the EC's P.A.
        $ec = Office::ec();
        $default = $user->isPa() && ! $user->isRegistry() ? $user->paTo : (Office::pas($ec)->first() ?? $ec);

        $people = User::active()->whereKeyNot($user->id)->with('directorate', 'paTo')->get()
            ->sortBy([fn ($a, $b) => $a->rank->level() <=> $b->rank->level(), fn ($a, $b) => strcmp($a->name, $b->name)]);

        return view('registry.incoming.create', [
            'people' => UserOptions::from($people),
            'defaultTo' => $default,
            'methods' => DeliveryMethod::options(),
            'urgencies' => Urgency::options(),
            'maxUploadMb' => Setting::get('max_upload_mb'),
            // Senders seen before, so names are typed the same way every time
            'senders' => Document::where('type', DocumentType::Incoming->value)->whereNotNull('external_party')
                ->distinct()->orderBy('external_party')->limit(300)->pluck('external_party'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->canLogLetters(), 403);

        $data = $request->validate([
            'external_party' => ['required', 'string', 'max:200'],
            'sender_name' => ['nullable', 'string', 'max:150'],
            'sender_address' => ['nullable', 'string', 'max:300'],
            'sender_contact' => ['nullable', 'string', 'max:100'],
            'external_reference' => ['nullable', 'string', 'max:100'],
            'external_date' => ['nullable', 'date', 'before_or_equal:today'],
            'in_reply_to' => ['nullable', 'string', 'max:100'],
            'received_at' => ['required', 'date', 'before_or_equal:'.now()->addMinutes(5)->toDateTimeString()],
            'received_via' => ['required', new Enum(DeliveryMethod::class)],
            'subject' => ['required', 'string', 'max:250'],
            'summary' => ['nullable', 'string', 'max:5000'],
            'enclosures' => ['nullable', 'string', 'max:200'],
            'urgency' => ['required', new Enum(Urgency::class)],
            'is_confidential' => ['boolean'],
            'to_user_id' => ['required', 'integer', Rule::exists('users', 'id')->where('is_active', true)],
            'cc_ids' => ['nullable', 'array', 'max:20'],
            'cc_ids.*' => ['integer', Rule::exists('users', 'id')->where('is_active', true)],
            'minute' => ['nullable', 'string', 'max:2000'],
            'combine_photos' => ['boolean'],
            'file_id' => ['nullable', 'integer', 'exists:files,id'],
            'scans' => ['required', 'array', 'min:1', 'max:'.Attachments::MAX_FILES],
            'scans.*' => ['file', 'max:'.Attachments::maxKilobytes(), 'mimes:pdf,jpg,jpeg,png'],
        ], [
            'scans.required' => 'Attach the scanned letter (PDF) or photos of its pages.',
            'scans.*.mimes' => 'Scans must be PDF, JPG or PNG files.',
            'scans.*.max' => 'Each file may be at most '.Setting::get('max_upload_mb').' MB.',
            'received_at.before_or_equal' => 'The date received cannot be in the future.',
        ], [
            'external_party' => 'sender (organisation or person)',
            'external_date' => 'date on the letter',
            'received_at' => 'date received',
            'received_via' => 'how it was received',
            'to_user_id' => 'first recipient',
        ]);

        $summary = trim((string) ($data['summary'] ?? ''));
        $data['body'] = $summary !== '' ? HtmlBody::clean('<div>'.nl2br(e($summary)).'</div>') : null;
        $data['is_confidential'] = $request->boolean('is_confidential');

        $file = ! empty($data['file_id']) ? OfficeFile::find($data['file_id']) : null;
        if ($file && (! $user->can('addDocument', $file) || ($data['is_confidential'] && $file->classification !== FileClassification::Confidential))) {
            throw ValidationException::withMessages(['file_id' => $data['is_confidential']
                ? 'A confidential letter can only go into a confidential file.'
                : 'You cannot put letters into '.$file->file_number.'.']);
        }

        $to = User::findOrFail($data['to_user_id']);
        $doc = $this->registry->logIncoming($data, $request->file('scans', []), $request->boolean('combine_photos', true), $user, $to, $data['minute'] ?? null);

        if ($cc = array_diff(array_map('intval', $data['cc_ids'] ?? []), [$to->id, $user->id])) {
            $this->workflow->addCopies($doc, $user, $cc);
        }
        if ($file) {
            $this->files->fileDocument($doc->fresh(), $file, $user);
        }

        return redirect()->route('documents.show', $doc)
            ->with('status', 'Logged as '.$doc->reference.' and sent to '.$to->name.'.')
            ->with('slip', route('incoming.slip', $doc));
    }

    /** Acknowledgment slip for the person who delivered the letter (A5 PDF). */
    public function slip(Request $request, Document $document): Response
    {
        abort_unless($document->type === DocumentType::Incoming && ! $document->isDraft(), 404);
        $user = $request->user();
        abort_unless($user->isRegistry() || ($user->isPa() && $document->office_id === $user->pa_to_id) || $user->can('view', $document), 403);

        $document->loadMissing('creator', 'addressedTo', 'attachments');
        activity('registry')->causedBy($user)->performedOn($document)->event('slip')->log('Printed acknowledgment slip');

        $pdf = Pdf::loadView('pdf.acknowledgment', [
            'document' => $document,
            'org' => ['name' => Setting::get('org_name'), 'short' => Setting::get('org_short_name'), 'address' => Setting::get('org_address'),
                'phone' => Setting::get('org_phone'), 'email' => Setting::get('org_email')],
            'logo' => app(DocumentPdfService::class)->logoDataUri(),
            'printedBy' => $user,
        ])->setPaper('a5')->setOption(['isRemoteEnabled' => false]);

        return $pdf->stream('acknowledgment-'.preg_replace('/[^A-Za-z0-9-]+/', '-', $document->reference).'.pdf');
    }
}
