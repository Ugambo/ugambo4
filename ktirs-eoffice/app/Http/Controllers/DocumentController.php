<?php

namespace App\Http\Controllers;

use App\Enums\DocumentStatus;
use App\Enums\DocumentType;
use App\Enums\FileClassification;
use App\Enums\Urgency;
use App\Http\Controllers\Files\FileActionController;
use App\Http\Controllers\Hr\LeaveController;
use App\Models\BudgetLine;
use App\Models\Department;
use App\Models\Directorate;
use App\Models\Document;
use App\Models\LeaveRecord;
use App\Models\LeaveType;
use App\Models\LetterTemplate;
use App\Models\OfficeFile;
use App\Models\ReplyTracker;
use App\Models\Setting;
use App\Models\StockItem;
use App\Models\Store;
use App\Models\User;
use App\Policies\DocumentPolicy;
use App\Services\Correspondence\CorrespondenceService;
use App\Services\DocumentSigner;
use App\Services\DocumentVersions;
use App\Services\DocumentWorkflow;
use App\Services\Files\FileService;
use App\Services\Finance\BudgetService;
use App\Services\Hr\LeaveService;
use App\Services\Records\TemplateService;
use App\Services\Registry\DispatchMailer;
use App\Services\Routing;
use App\Support\Attachments;
use App\Support\CorrespondenceAccess;
use App\Support\HtmlBody;
use App\Support\Roles;
use App\Support\SigningGuard;
use App\Support\UserOptions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class DocumentController extends Controller
{
    public function __construct(
        private DocumentWorkflow $workflow,
        private Routing $routing,
        private DocumentPolicy $policy,
        private TemplateService $templates,
    ) {}

    // ================================================================ lists

    /** Items waiting for me (or for a principal I act for), most urgent first. */
    public function inbox(Request $request): View
    {
        $query = Document::inboxFor($request->user())
            ->inboxOrder();

        return $this->listing($request, $query, 'inbox', 'Inbox', 'Items awaiting your action, most urgent first.');
    }

    public function sent(Request $request): View
    {
        $user = $request->user();
        $query = Document::where('status', '!=', DocumentStatus::Draft->value)
            ->where(fn ($q) => $q->where('created_by', $user->id)->orWhere('composed_by', $user->id))
            ->latest('sent_at');

        return $this->listing($request, $query, 'sent', 'Sent', 'Items you wrote, and where each one is now.');
    }

    public function drafts(Request $request): View
    {
        $user = $request->user();
        $query = Document::where('status', DocumentStatus::Draft->value)
            ->where(fn ($q) => $q->where('created_by', $user->id)->orWhere('composed_by', $user->id))
            ->latest('updated_at');

        return $this->listing($request, $query, 'drafts', 'Drafts', 'Not yet sent. Only you can see them.');
    }

    public function copied(Request $request): View
    {
        $user = $request->user();
        $query = Document::where('status', '!=', DocumentStatus::Draft->value)
            ->whereHas('recipients', fn ($r) => $r->where('user_id', $user->id))
            ->latest('sent_at');

        return $this->listing($request, $query, 'copied', 'Copied to me', 'Items you were copied on: you can read and comment.');
    }

    /** Directorate/department register: every activity of a unit the user may oversee. */
    public function register(Request $request): View
    {
        $user = $request->user();
        $all = $user->isEc() || $user->can(Roles::AUDIT_DOCUMENTS);
        $scope = Document::registerScope($user);

        $directorates = $all ? Directorate::ordered()->get()
            : Directorate::ordered()->whereIn('id', array_merge(
                $scope['directorates'],
                Department::whereIn('id', $scope['departments'])->pluck('directorate_id')->all()
            ))->get();
        abort_if($directorates->isEmpty(), 403, 'You do not oversee a department or unit register.');

        $query = Document::visibleTo($user)->latest('sent_at');
        if (! $all) {
            $query->where(fn ($q) => $q->whereIn('directorate_id', $scope['directorates'])->orWhereIn('department_id', $scope['departments']));
        }

        return $this->listing($request, $query, 'register', 'Department register', 'All activities of the departments and units you oversee.', $directorates);
    }

    /** Search everything the user may read. */
    public function search(Request $request): View
    {
        $query = Document::visibleTo($request->user())->latest('sent_at');

        return $this->listing($request, $query, 'search', 'Search', 'Search all documents you are allowed to see.', Directorate::ordered()->get());
    }

    private function listing(Request $request, Builder $query, string $mode, string $title, string $intro, $directorates = null): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', new Enum(DocumentType::class)],
            'status' => ['nullable', new Enum(DocumentStatus::class)],
            'urgency' => ['nullable', new Enum(Urgency::class)],
            'directorate' => ['nullable', 'integer'],
            'department' => ['nullable', 'integer'],
            'sender' => ['nullable', 'string', 'max:100'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        $documents = $query->filter($filters)
            ->with(['creator', 'holder', 'directorate', 'department', 'latestTransfer.from', 'latestTransfer.actedBy'])
            ->withCount('attachments')
            ->paginate(20)->withQueryString();

        return view('documents.index', [
            'documents' => $documents,
            'mode' => $mode,
            'title' => $title,
            'intro' => $intro,
            'filters' => $filters,
            'directorates' => $directorates,
            'departments' => $directorates ? Department::whereIn('directorate_id', $directorates->pluck('id'))->orderBy('name')->get() : collect(),
            'sla' => (int) Setting::get('sla_working_days', 3),
        ]);
    }

    // ================================================================ compose / drafts

    public function create(Request $request): View
    {
        $type = DocumentType::tryFrom((string) $request->query('type')) ?? DocumentType::Memo;
        if (! $type->isComposable()) {
            $type = DocumentType::Memo;
        }
        $doc = new Document(['type' => $type, 'urgency' => Urgency::Normal, 'is_confidential' => false]);
        if ($type === DocumentType::HrRequest && array_key_exists((string) $request->query('kind'), self::HR_REQUEST_KINDS)) {
            $doc->meta = ['request_kind' => $request->query('kind')];
        }
        if ($type->isHrMatter()) {
            $doc->is_confidential = true; // personal matters: only the trail sees them
        }

        if ($ref = $request->query('related')) {
            $related = Document::where('reference', $ref)->first();
            if ($related && $request->user()->can('view', $related)) {
                $doc->related_document_id = $related->id;
                $doc->subject = 'RE: '.$related->subject;
                // A reminder of one of our letters: to the same addressee, quoting it
                if ($type === DocumentType::Outgoing && $related->type === DocumentType::Outgoing) {
                    $doc->subject = 'Reminder: '.preg_replace('/^Reminder: /', '', $related->subject);
                    $doc->meta = array_filter(collect($related->meta ?? [])->only(['recipient_name', 'recipient_organisation', 'recipient_address', 'recipient_email', 'their_reference', 'their_date'])->all());
                }
                // Replying to an outside body: address the letter back to the sender
                if ($type === DocumentType::Outgoing && $related->type === DocumentType::Incoming) {
                    $doc->subject = $related->subject;
                    $doc->meta = array_filter([
                        'recipient_name' => $related->meta['sender_name'] ?? null,
                        'recipient_organisation' => $related->external_party,
                        'recipient_address' => $related->meta['sender_address'] ?? null,
                        'their_reference' => $related->external_reference,
                        'their_date' => $related->external_date?->toDateString(),
                    ]);
                }
            }
        }

        // Starting from a standard letter or memo
        if (! $request->query('related') && ($templateId = (int) $request->query('template'))) {
            $template = LetterTemplate::offeredTo($request->user())->find($templateId);
            if ($template) {
                $this->templates->apply($template, $doc, $request->user());
                $template->increment('uses_count');
            }
        }

        return view('documents.form', $this->formData($request->user(), $doc));
    }

    public function store(Request $request): RedirectResponse
    {
        return $this->save($request, new Document);
    }

    public function edit(Request $request, Document $document): View
    {
        $this->authorize('editDraft', $document);

        return view('documents.form', $this->formData($request->user(), $document->load('items', 'ccUsers', 'attachments', 'related')));
    }

    public function update(Request $request, Document $document): RedirectResponse
    {
        $this->authorize('editDraft', $document);

        return $this->save($request, $document);
    }

    /** Delete a draft that was never sent. Anything with a reference is an official record and stays. */
    public function destroy(Request $request, Document $document): RedirectResponse
    {
        $this->authorize('editDraft', $document);
        if ($document->reference) {
            return back()->withErrors(['action' => 'This draft was sent before (it has a reference), so it is kept on record. Edit and resend it instead.']);
        }
        $document->delete();

        return redirect()->route('drafts.index')->with('status', 'Draft deleted.');
    }

    private function formData(User $user, Document $doc): array
    {
        $author = $doc->exists ? $doc->creator : $user;
        $recipients = $this->routing->recipientsFor($author);

        return [
            'document' => $doc,
            'templates' => $doc->exists ? collect() : LetterTemplate::offeredTo($user)->orderBy('name')->get(['id', 'name', 'document_type']),
            'types' => DocumentType::composable(),
            'urgencies' => Urgency::options(),
            'principals' => $user->currentPrincipals(),
            'recipientOptions' => $this->recipientOptions($recipients),
            'allUserOptions' => $this->recipientOptions(User::active()->whereKeyNot($author->id)->with('directorate')->orderBy('name')->get()),
            'suggested' => $this->routing->suggestedNext($author),
            'attachmentExtensions' => Attachments::extensions(),
            'maxUploadMb' => Setting::get('max_upload_mb'),
            'leaveTypes' => ($staff = $author->staffRecord) ? LeaveType::active()->get()->filter(fn ($t) => $t->allows($staff))->values() : collect(),
            'leaveBalances' => $staff ? LeaveType::active()->get()->mapWithKeys(fn ($t) => [$t->id => $staff->leaveBalance($t)])->all() : [],
            'hrRequestKinds' => self::HR_REQUEST_KINDS,
            'authorHasHrRecord' => (bool) $staff,
            'requireFile' => Setting::requireFile(),
            'stores' => Store::options(),
            'budgetLines' => app(BudgetService::class)->optionsFor($author, (int) now()->year),
            'catalogue' => StockItem::active()->with('levels')->orderBy('code')->get()->mapWithKeys(fn (StockItem $i) => [strtoupper($i->code) => [
                'code' => $i->code, 'name' => $i->name, 'unit' => $i->unit,
                'stock' => $i->levels->mapWithKeys(fn ($l) => [$l->store_id => (float) $l->quantity])->all(),
            ]])->all(),
        ];
    }

    public const HR_REQUEST_KINDS = [
        'permission' => 'Permission to be absent (a few hours / days)',
        'excuse_duty' => 'Excuse duty (medical)',
        'record_update' => 'Correction / update of my HR record',
        'letter' => 'Letter of introduction / reference / confirmation',
        'general' => 'Other HR matter',
    ];

    private function recipientOptions($users): array
    {
        return $users->map(fn (User $u) => [
            'id' => $u->id,
            'name' => $u->name,
            'detail' => trim(($u->designation ?: $u->rank->label()).($u->directorate ? ' · '.$u->directorate->abbreviation : '')),
        ])->values()->all();
    }

    private function save(Request $request, Document $doc): RedirectResponse
    {
        $user = $request->user();
        $sending = $request->input('intent') === 'send';

        $data = $request->validate(array_merge([
            'intent' => ['required', 'in:draft,send'],
            'type' => ['required', Rule::in(array_map(fn ($t) => $t->value, DocumentType::composable()))],
            'author_id' => ['nullable', 'integer'],
            'subject' => ['required_unless:type,leave', 'nullable', 'string', 'max:250'],
            'body' => ['nullable', 'string', 'max:200000'],
            'urgency' => ['required', new Enum(Urgency::class)],
            'is_confidential' => ['boolean'],
            'addressed_to_id' => [$sending ? 'required' : 'nullable', 'integer', Rule::exists('users', 'id')->where('is_active', true)],
            'through_ids' => ['nullable', 'array', 'max:5'],
            'through_ids.*' => ['integer', Rule::exists('users', 'id')->where('is_active', true)],
            'cc_ids' => ['nullable', 'array', 'max:30'],
            'cc_ids.*' => ['integer', Rule::exists('users', 'id')->where('is_active', true)],
            'related_reference' => ['nullable', 'string', 'max:80'],
            'file_id' => ['nullable', 'integer', 'exists:files,id'],
            'cover_minute' => ['nullable', 'string', 'max:2000'],
            'meta' => ['nullable', 'array'],
            'meta.payee_name' => ['nullable', 'string', 'max:150'],
            'meta.payee_bank' => ['nullable', 'string', 'max:100'],
            'meta.payee_account' => ['nullable', 'string', 'max:30', 'regex:/^[0-9\- ]*$/'],
            'meta.budget_head' => ['nullable', 'string', 'max:100'],
            'meta.budget_line_id' => ['nullable', 'integer', Rule::exists('budget_lines', 'id')->where('is_active', true)],
            'meta.store' => ['nullable', 'string', 'max:100'],
            'meta.store_id' => ['nullable', 'integer', Rule::exists('stores', 'id')->where('is_active', true)],
            'meta.needed_by' => ['nullable', 'date'],
            'meta.period_from' => ['nullable', 'date'],
            'meta.period_to' => ['nullable', 'date', 'after_or_equal:meta.period_from'],
            'meta.leave_type_id' => ['nullable', 'integer', 'exists:leave_types,id'],
            'meta.start_date' => ['nullable', 'date'],
            'meta.end_date' => ['nullable', 'date'],
            'meta.relief_user_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('is_active', true)],
            'meta.contact_address' => ['nullable', 'string', 'max:300'],
            'meta.contact_phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+\-\s()]*$/'],
            'meta.request_kind' => ['nullable', Rule::in(array_keys(self::HR_REQUEST_KINDS))],
            'meta.recipient_name' => ['nullable', 'string', 'max:150'],
            'meta.recipient_title' => ['nullable', 'string', 'max:150'],
            'meta.recipient_organisation' => ['nullable', 'string', 'max:200'],
            'meta.recipient_address' => ['nullable', 'string', 'max:500'],
            'meta.recipient_email' => ['nullable', 'email', 'max:150'],
            'meta.recipient_cc' => ['nullable', 'string', 'max:500', function ($attribute, $value, $fail) {
                foreach (DispatchMailer::addresses($value) as $address) {
                    if (! filter_var($address, FILTER_VALIDATE_EMAIL)) {
                        $fail("\"{$address}\" is not an email address.");
                    }
                }
            }],
            'meta.salutation' => ['nullable', 'string', 'max:100'],
            'meta.their_reference' => ['nullable', 'string', 'max:100'],
            'meta.their_date' => ['nullable', 'date'],
            'items' => ['nullable', 'array', 'max:50'],
            'items.*.item_code' => ['nullable', 'string', 'max:50'],
            'items.*.description' => ['nullable', 'string', 'max:250'],
            'items.*.unit' => ['nullable', 'string', 'max:30'],
            'items.*.quantity' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'items.*.unit_price' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
        ], Attachments::rules()), array_merge(Attachments::messages(), [
            'addressed_to_id.required' => 'Choose who it is addressed to (the "To" field).',
        ]), [
            'addressed_to_id' => 'addressee',
            'through_ids' => '"through" list',
            'cc_ids' => 'copy list',
            'meta.payee_name' => 'payee',
            'meta.payee_account' => 'account number',
            'meta.needed_by' => '"needed by" date',
            'meta.period_from' => 'period start',
            'meta.period_to' => 'period end',
            'meta.leave_type_id' => 'type of leave',
            'meta.start_date' => 'first day of leave',
            'meta.end_date' => 'last day of leave',
            'meta.relief_user_id' => 'relief officer',
            'meta.request_kind' => 'kind of request',
            'meta.recipient_name' => 'addressee name',
            'meta.recipient_organisation' => 'addressee organisation',
            'meta.recipient_address' => 'addressee address',
            'meta.recipient_email' => 'addressee email',
            'items.*.quantity' => 'quantity',
            'items.*.unit_price' => 'unit price',
            'items.*.description' => 'description',
        ]);

        $type = DocumentType::from($data['type']);
        if ($type === DocumentType::LeaveApplication && empty($data['subject'])) {
            $leaveType = LeaveType::find($data['meta']['leave_type_id'] ?? 0);
            $data['subject'] = 'Application for '.strtolower($leaveType?->name ?? 'leave');
        }

        // Writing on behalf of a principal (e.g. the PA drafting for the EC)
        $author = $doc->exists ? $doc->creator : $user;
        if (! $doc->exists && ! empty($data['author_id']) && (int) $data['author_id'] !== $user->id) {
            $author = User::active()->find($data['author_id']);
            if (! $author || ! $user->canActFor($author)) {
                throw ValidationException::withMessages(['author_id' => 'You do not currently have a delegation from that person.']);
            }
        }

        $items = $this->cleanItems($data['items'] ?? [], $type);
        $body = HtmlBody::clean($data['body'] ?? null);
        $through = array_values(array_unique(array_diff(array_map('intval', $data['through_ids'] ?? []), [(int) ($data['addressed_to_id'] ?? 0), $author->id])));

        $verifiedBy = null;
        if ($sending) {
            $this->assertReadyToSend($type, $body, $items, $data, $through, $author,
                (bool) $request->file('attachments') || ($doc->exists && $doc->attachments()->exists()));

            if ($request->boolean('sign')) {
                if (! $author->is($user)) {
                    throw ValidationException::withMessages(['sign' => 'Only '.$author->name.' can sign it. Send it unsigned, or save it as a draft for them.']);
                }
                DocumentSigner::assertCanSign($user, 'signing_secret');
                $verifiedBy = SigningGuard::check($user, $request->input('signing_secret'));
            }
        }

        // The file it goes into, chosen as it is written
        $file = ! empty($data['file_id']) ? OfficeFile::find($data['file_id']) : null;
        if ($file && (int) $file->id !== (int) $doc->file_id && ! $user->can('addDocument', $file) && ! $author->can('addDocument', $file)) {
            throw ValidationException::withMessages(['file_id' => 'You cannot put documents into '.$file->file_number.'. Choose another file or ask its custodian.']);
        }
        if ($sending) {
            $confidential = $request->boolean('is_confidential');
            if (! $file && $type->needsFileWhenSent() && ! $confidential && Setting::requireFile()) {
                throw ValidationException::withMessages(['file_id' => 'Choose the file this goes into. Every '.strtolower($type->label()).' is kept in a file.']);
            }
            if ($file && $confidential && $file->classification !== FileClassification::Confidential) {
                throw ValidationException::withMessages(['file_id' => 'A confidential document can only go into a confidential file.']);
            }
            if ($file && $file->isClosed()) {
                throw ValidationException::withMessages(['file_id' => "{$file->file_number} is closed. Choose another file."]);
            }
        }

        $related = null;
        if (! empty($data['related_reference'])) {
            $related = Document::where('reference', trim($data['related_reference']))->first();
            if (! $related || ! $user->can('view', $related)) {
                throw ValidationException::withMessages(['related_reference' => 'No document you can see has that reference.']);
            }
        }

        $doc = DB::transaction(function () use ($doc, $data, $type, $author, $user, $items, $body, $through, $related, $request, $file) {
            $doc->fill([
                'type' => $type,
                'subject' => $data['subject'],
                'body' => $body,
                'urgency' => $data['urgency'],
                'is_confidential' => $request->boolean('is_confidential'),
                'addressed_to_id' => $data['addressed_to_id'] ?? null,
                'through_ids' => $through ?: null,
                'related_document_id' => $related?->id,
                'meta' => $meta = ($this->cleanMeta($data['meta'] ?? [], $type) ?: null),
                'external_party' => $type === DocumentType::Outgoing ? ($meta['recipient_organisation'] ?? $meta['recipient_name'] ?? null) : null,
                'total_amount' => $type->hasAmounts() ? collect($items)->sum('amount') : null,
            ]);
            $doc->store_id = $type === DocumentType::StoreRequisition ? ($meta['store_id'] ?? null) : null;
            $doc->budget_line_id = $type === DocumentType::Voucher ? ($meta['budget_line_id'] ?? null) : null;
            // A draft names the file it is meant for; it is filed when sent
            if (! $doc->exists || $doc->isDraft()) {
                $doc->file_id = $file?->id;
            }
            if (! $doc->exists) {
                $doc->created_by = $author->id;
                $doc->composed_by = $author->is($user) ? null : $user->id;
                $doc->directorate_id = $author->directorate_id;
                $doc->department_id = $author->department_id;
                $doc->status = DocumentStatus::Draft;
            }
            $doc->save();

            $doc->items()->delete();
            foreach ($items as $i => $item) {
                $doc->items()->create($item + ['line_no' => $i + 1]);
            }

            $cc = array_values(array_diff(array_map('intval', $data['cc_ids'] ?? []), [$author->id]));
            $doc->ccUsers()->sync(collect($cc)->mapWithKeys(fn ($id) => [$id => ['added_by' => $user->id]])->all());

            Attachments::storeMany($request->file('attachments'), $doc, $user);

            return $doc;
        });

        if (! $sending) {
            app(DocumentVersions::class)->snapshot($doc->fresh(), $user, 'draft');

            return redirect()->route('documents.edit', $doc)->with('status', 'Draft saved.');
        }

        $firstId = $through[0] ?? (int) $data['addressed_to_id'];
        DB::transaction(function () use ($doc, $author, $user, $firstId, $data, $verifiedBy) {
            $sent = $this->workflow->send($doc->fresh(), $author, $user, User::findOrFail($firstId), $data['cover_minute'] ?? null);
            // Filed before signing, so the signed copy carries the file number
            $files = app(FileService::class);
            $files->fileOnSend($doc->fresh(), $user)
                ?? ($doc->type->isHrMatter() ? $files->fileInPersonalFile($doc->fresh(), $user) : null);
            if ($verifiedBy) {
                $this->workflow->signAsAuthor($doc->fresh(), $author, $sent, $verifiedBy);
            }
            $versions = app(DocumentVersions::class);
            $again = $doc->versions()->whereNotIn('stage', ['draft', 'restored'])->exists();
            $versions->snapshot($doc->fresh(), $user, 'sent', $again ? 'Sent again after it was recalled.' : null);
        });

        return redirect()->route('documents.show', $doc)->with('status', $doc->type->label().' '.$doc->fresh()->reference.' sent.');
    }

    private function cleanItems(array $rows, DocumentType $type): array
    {
        if (! $type->hasItems()) {
            return [];
        }
        $out = [];
        foreach ($rows as $row) {
            $description = trim((string) ($row['description'] ?? ''));
            if ($description === '') {
                continue;
            }
            $qty = isset($row['quantity']) && $row['quantity'] !== '' ? round((float) $row['quantity'], 2) : null;
            $item = [
                'item_code' => trim((string) ($row['item_code'] ?? '')) ?: null,
                'description' => $description,
                'unit' => trim((string) ($row['unit'] ?? '')) ?: null,
                'quantity' => $qty,
                'unit_price' => null,
                'amount' => null,
            ];
            if ($type->hasAmounts()) {
                $price = isset($row['unit_price']) && $row['unit_price'] !== '' ? round((float) $row['unit_price'], 2) : null;
                $item['unit_price'] = $price;
                $item['amount'] = $price !== null ? round(($qty ?? 1) * $price, 2) : null;
            }
            $out[] = $item;
        }

        return $out;
    }

    /** @return array<string,string> */
    private function leaveProblems(array $meta, User $author, bool $hasAttachments): array
    {
        $staff = $author->staffRecord;
        if (! $staff) {
            return ['type' => 'Your login is not linked to an HR record, so leave cannot be applied for yet. Please contact HR.'];
        }
        $errors = [];
        foreach (['leave_type_id' => 'Choose the type of leave.', 'start_date' => 'Enter the first day of leave.', 'end_date' => 'Enter the last day of leave.'] as $key => $message) {
            if (empty($meta[$key])) {
                $errors['meta.'.$key] = $message;
            }
        }
        if ($errors) {
            return $errors;
        }
        $type = LeaveType::find($meta['leave_type_id']);
        $errors = app(LeaveService::class)->check($staff, $type, Carbon::parse($meta['start_date']), Carbon::parse($meta['end_date']), 'meta.');
        if ($type->requires_document && ! $hasAttachments) {
            $errors['attachments'] = $type->name.' needs a supporting document (e.g. a medical certificate). Attach it before sending.';
        }
        if (! empty($meta['relief_user_id']) && (int) $meta['relief_user_id'] === $author->id) {
            $errors['meta.relief_user_id'] = 'The relief officer must be someone else.';
        }

        return $errors;
    }

    private function cleanMeta(array $meta, DocumentType $type): array
    {
        $keys = match ($type) {
            DocumentType::LeaveApplication => ['leave_type_id', 'start_date', 'end_date', 'relief_user_id', 'contact_address', 'contact_phone'],
            DocumentType::HrRequest => ['request_kind', 'period_from', 'period_to'],
            DocumentType::Voucher => ['payee_name', 'payee_bank', 'payee_account', 'budget_head', 'budget_line_id'],
            DocumentType::StoreRequisition => ['store_id', 'store', 'needed_by'],
            DocumentType::Report => ['period_from', 'period_to'],
            DocumentType::Outgoing => ['recipient_name', 'recipient_title', 'recipient_organisation', 'recipient_address', 'recipient_email', 'recipient_cc', 'salutation', 'their_reference', 'their_date'],
            default => [],
        };

        $meta = array_filter(array_intersect_key($meta, array_flip($keys)), fn ($v) => $v !== null && $v !== '');
        foreach (['leave_type_id', 'relief_user_id', 'store_id', 'budget_line_id'] as $id) {
            if (isset($meta[$id])) {
                $meta[$id] = (int) $meta[$id];
            }
        }
        // A requisition to a store in the catalogue carries the store's name for the PDF
        if (isset($meta['store_id'])) {
            $meta['store'] = Store::whereKey($meta['store_id'])->value('name');
        }
        // A voucher charged to a budget line carries the line's code and name for the PDF
        if (isset($meta['budget_line_id']) && ($line = BudgetLine::with('directorate')->find($meta['budget_line_id']))) {
            $meta['budget_head'] = $line->label();
        }

        return $meta;
    }

    private function assertReadyToSend(DocumentType $type, string $body, array $items, array $data, array $through, User $author, bool $hasAttachments = false): void
    {
        $errors = [];
        if ($type === DocumentType::LeaveApplication) {
            $errors = $this->leaveProblems($data['meta'] ?? [], $author, $hasAttachments);
        } elseif ($type === DocumentType::HrRequest && empty($data['meta']['request_kind'])) {
            $errors['meta.request_kind'] = 'Choose what the request is about.';
        } elseif ($type === DocumentType::Outgoing) {
            if (empty($data['meta']['recipient_name']) && empty($data['meta']['recipient_organisation'])) {
                $errors['meta.recipient_organisation'] = 'Enter who the letter goes to (organisation or person).';
            }
            if (empty($data['meta']['recipient_address']) && empty($data['meta']['recipient_email'])) {
                $errors['meta.recipient_address'] = 'Enter the postal address or an email address, so Registry can dispatch it.';
            }
        }
        if (! $type->hasItems() && $type !== DocumentType::LeaveApplication && HtmlBody::plain($body) === '') {
            $errors['body'] = 'Write the content before sending.';
        }
        if ($blanks = TemplateService::blanks($data['subject'] ?? null, $body)) {
            $errors[str_contains((string) ($data['subject'] ?? ''), '[[') ? 'subject' : 'body'] = 'Fill in the parts left from the template: '.implode(', ', array_slice($blanks, 0, 5)).(count($blanks) > 5 ? ' …' : '').'.';
        }
        if ($type->hasItems() && ! $items) {
            $errors['items'] = 'Add at least one line.';
        }
        if ($type === DocumentType::Voucher) {
            if (empty($data['meta']['payee_name'])) {
                $errors['meta.payee_name'] = 'Enter the payee.';
            }
            if (collect($items)->contains(fn ($i) => $i['amount'] === null)) {
                $errors['items'] = 'Every voucher line needs an amount.';
            }
            $lineId = (int) ($data['meta']['budget_line_id'] ?? 0);
            if (! $lineId && BudgetLine::active()->exists()) {
                $errors['meta.budget_line_id'] = 'Choose the budget line this payment is charged to.';
            } elseif ($lineId && ! BudgetLine::active()->forDirectorate($author->directorate_id)->whereKey($lineId)->exists()) {
                $errors['meta.budget_line_id'] = 'That budget line belongs to another department.';
            }
        }
        if ($type === DocumentType::StoreRequisition && collect($items)->contains(fn ($i) => ! $i['quantity'])) {
            $errors['items'] = 'Every requisition line needs a quantity.';
        }
        if ($type === DocumentType::StoreRequisition && empty($data['meta']['store_id']) && Store::active()->exists()) {
            $errors['meta.store_id'] = 'Choose the store you are requesting from.';
        }

        $first = User::find($through[0] ?? (int) ($data['addressed_to_id'] ?? 0));
        if ($first && ! $this->routing->canSendTo($author, $first)) {
            $errors[$through ? 'through_ids' : 'addressed_to_id'] = "You are not permitted to send directly to {$first->name}.";
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
    }

    // ================================================================ view and act

    public function show(Request $request, Document $document): View|RedirectResponse
    {
        $user = $request->user();
        if ($document->isDraft() && $user->can('editDraft', $document)) {
            return redirect()->route('documents.edit', $document);
        }
        $this->authorize('view', $document);

        $this->workflow->markRead($document, $user);

        $document->load([
            'creator', 'composer', 'holder', 'addressedTo', 'directorate', 'department', 'related', 'finalApprover',
            'items', 'attachments.uploader', 'ccUsers',
            'movements.from', 'movements.actedBy', 'movements.to', 'movements.attachments',
            'signatures', 'pdfs', 'file',
        ]);

        // Every opening of a confidential document is recorded, noting whether the reader is in its trail
        if ($document->is_confidential) {
            $inTrail = $document->trailUserIds()->contains($user->id);
            activity('documents')->causedBy($user)->performedOn($document)->event('confidential_view')
                ->withProperties(['reference' => $document->reference, 'in_trail' => $inTrail, 'ip' => $request->ip()])
                ->log($inTrail ? 'Viewed a confidential document' : 'Viewed a confidential document (outside its trail)');
        }

        $principal = $this->policy->actingPrincipal($user, $document);
        $canCopy = $document->isOpen() && ($principal || $document->created_by === $user->id);

        return view('documents.show', [
            'document' => $document,
            'principal' => $principal,
            'canApprove' => $user->can('approve', $document),
            'approvalNeedsPrincipal' => $principal && ! $principal->is($user) && $principal->canApprove() && ! $document->isFinallyApproved(),
            'canRecall' => $user->can('recall', $document),
            'canComment' => $user->can('comment', $document),
            'recipientOptions' => $principal ? $this->recipientOptions($this->routing->recipientsFor($principal, $document)) : [],
            'canCopy' => $canCopy,
            'allUserOptions' => $canCopy ? $this->recipientOptions(User::active()->with('directorate')->orderBy('name')->get()) : [],
            'suggested' => $principal ? $this->routing->suggestedNext($principal, $document) : null,
            'earlier' => $principal ? $document->earlierHolders() : collect(),
            'sla' => (int) Setting::get('sla_working_days', 3),
            'attachmentExtensions' => Attachments::extensions(),
            'leave' => $this->leaveContext($document, $user, $principal),
            'dispatch' => $document->type === DocumentType::Outgoing ? $document->latestDispatch()->first() : null,
            // File it: anyone in the trail or Registry; moving between files only Registry or the file's custodian
            'canFile' => FileActionController::mayFile($user, $document)
                && (! $document->file_id || $user->isFileManager() || $document->file?->custodian_id === $user->id),
            'canSendForDispatch' => $principal !== null && $document->type === DocumentType::Outgoing
                && $document->status === DocumentStatus::Approved && $document->signatures->contains('kind', 'approval'),
            'reply' => $this->replyPanel($document, $user),
        ]);
    }

    /** The reply being followed up on this letter, for the office and the officer; or the offer to start following it up. */
    private function replyPanel(Document $document, User $user): ?array
    {
        if (! in_array($document->type, [DocumentType::Incoming, DocumentType::Outgoing], true)) {
            return null;
        }
        $tracker = ReplyTracker::with('events.user', 'officer', 'office', 'answer')->where('document_id', $document->id)->first();
        $answers = ReplyTracker::with('document')->where('answer_document_id', $document->id)->get()->filter(fn ($t) => $user->can('view', $t->document));
        if ($tracker && ! CorrespondenceAccess::canSee($user, $tracker)) {
            $tracker = null;
            $canTrack = false;
        } else {
            $canTrack = ! $tracker && ! ReplyTracker::where('document_id', $document->id)->exists() && CorrespondenceAccess::canTrack($user, $document);
        }
        if (! $tracker && ! $canTrack && $answers->isEmpty()) {
            return null;
        }
        $manage = $tracker && CorrespondenceAccess::canManage($user, $tracker);

        return [
            'tracker' => $tracker,
            'manage' => $manage,
            'note' => $tracker && CorrespondenceAccess::canNote($user, $tracker),
            'track' => $canTrack,
            'answers' => $answers,
            'defaultDue' => $canTrack ? CorrespondenceService::defaultDue($document)->toDateString() : null,
            'defaultOfficer' => $canTrack ? CorrespondenceService::defaultOfficer($document)?->id : null,
            'userOptions' => $manage || $canTrack ? UserOptions::active() : [],
            // Letters written in reply (owed) or reminders sent (awaited), drafts included, that this person can see
            'drafts' => Document::where('related_document_id', $document->id)->where('type', DocumentType::Outgoing->value)
                ->visibleTo($user)->orderBy('id')->get(['id', 'reference', 'subject', 'status', 'created_at']),
        ];
    }

    /** Leave application details for the page: the applicant's balance, the grant form for HR, the granted record. */
    private function leaveContext(Document $document, User $user, ?User $principal): ?array
    {
        if ($document->type !== DocumentType::LeaveApplication) {
            return null;
        }
        $staff = $document->creator?->staffRecord;
        $type = LeaveType::find($document->meta['leave_type_id'] ?? 0);
        $canGrant = $staff && $principal && $principal->is($user) && $document->isOpen()
            && $user->can(Roles::MANAGE_STAFF) && $staff->user_id !== $user->id;

        return [
            'staff' => $staff,
            'type' => $type,
            'types' => $canGrant ? LeaveType::active()->get()->filter(fn ($t) => $t->allows($staff)) : collect(),
            'days' => $type && isset($document->meta['start_date'], $document->meta['end_date'])
                ? LeaveService::days($type, Carbon::parse($document->meta['start_date']), Carbon::parse($document->meta['end_date'])) : null,
            'balance' => $staff && $type ? $staff->leaveBalance($type, Carbon::parse($document->meta['start_date'] ?? now())->year) : null,
            'relief' => isset($document->meta['relief_user_id']) ? User::find($document->meta['relief_user_id']) : null,
            'record' => LeaveRecord::where('document_id', $document->id)->with('type')->latest('id')->first(),
            'canGrant' => $canGrant,
            'recommended' => $canGrant && app(LeaveController::class)->hasRecommendation($document),
        ];
    }

    /** Forward, approve, return, request clarification, reject, note, close. */
    public function act(Request $request, Document $document): RedirectResponse
    {
        $user = $request->user();
        $principal = $this->policy->actingPrincipal($user, $document);
        abort_unless($principal, 403, 'This document is not with you.');

        $action = $request->validate(['action' => ['required', 'in:forward,approve,return,clarify,reject,note,close']])['action'];
        $needsReason = in_array($action, ['return', 'clarify', 'reject'], true);

        $data = $request->validate(array_merge([
            'to_user_id' => [in_array($action, ['forward', 'return', 'clarify'], true) ? 'required' : 'nullable', 'integer', 'exists:users,id'],
            'minute' => [$needsReason ? 'required' : 'nullable', 'string', 'max:5000'],
            'file_id' => ['nullable', 'integer', 'exists:files,id'],
        ], Attachments::rules()), array_merge(Attachments::messages(), [
            'minute.required' => 'Please give a reason.',
            'to_user_id.required' => 'Choose who to send it to.',
        ]));

        $verifiedBy = null;
        if ($action === 'approve') {
            $this->authorize('approve', $document);
            DocumentSigner::assertCanSign($user, 'signing_secret');
            $verifiedBy = SigningGuard::check($user, $request->input('signing_secret'));
        }

        $to = ! empty($data['to_user_id']) ? User::findOrFail($data['to_user_id']) : null;
        $minute = $data['minute'] ?? null;

        // "Close and file": the file is checked before anything changes. Nothing is closed unfiled.
        $file = $action === 'close' && ! empty($data['file_id']) && ! $document->file_id ? OfficeFile::findOrFail($data['file_id']) : null;
        if ($action === 'close' && ! $file && ! $document->file_id && Setting::requireFile()) {
            throw ValidationException::withMessages(['file_id' => 'Choose the file it goes into before closing it.']);
        }
        if ($file) {
            $this->authorize('addDocument', $file);
        }

        $movement = DB::transaction(function () use ($action, $document, $principal, $user, $to, $minute, $verifiedBy, $file) {
            if ($file) {
                app(FileService::class)->fileDocument($document, $file, $user);
            }

            return match ($action) {
                'forward' => $this->workflow->forward($document, $principal, $user, $to, $minute),
                'approve' => $this->workflow->approve($document, $principal, $user, $minute, $to, $verifiedBy),
                'return' => $this->workflow->returnTo($document, $principal, $user, $to, $minute),
                'clarify' => $this->workflow->returnTo($document, $principal, $user, $to, $minute, clarification: true),
                'reject' => $this->workflow->reject($document, $principal, $user, $minute),
                'note' => $this->workflow->note($document, $principal, $user, $minute),
                'close' => $this->workflow->close($document, $principal, $user, $minute),
            };
        });
        Attachments::storeMany($request->file('attachments'), $movement, $user);

        $label = $movement->action->label();
        $where = $to && in_array($action, ['forward', 'return', 'clarify', 'approve'], true) ? ' — now with '.$to->name : '';

        // After handing it on, go back to the inbox; otherwise stay on the document
        return $document->fresh()->current_holder_id === $principal->id
            ? redirect()->route('documents.show', $document)->with('status', $label.'.')
            : redirect()->route('inbox.index')->with('status', "{$document->reference}: {$label}{$where}.");
    }

    public function recall(Request $request, Document $document): RedirectResponse
    {
        $this->authorize('recall', $document);
        // Recorded on the author's authority, whoever (author or their delegate) clicked
        $this->workflow->recall($document, $document->creator, $request->user());

        return redirect()->route('documents.edit', $document)->with('status', 'Recalled. It is a draft again: edit and send it when ready.');
    }

    public function comment(Request $request, Document $document): RedirectResponse
    {
        $this->authorize('comment', $document);
        $data = $request->validate(['minute' => ['required', 'string', 'max:5000']]);

        $this->workflow->comment($document, $request->user(), $data['minute']);

        return redirect()->route('documents.show', $document)->with('status', 'Comment added to the minute trail.');
    }

    /** The holder (or author) may copy more people in. */
    public function addCopies(Request $request, Document $document): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->policy->actingPrincipal($user, $document) || $document->created_by === $user->id, 403);
        abort_unless($document->isOpen(), 422, 'This document is no longer open.');

        $data = $request->validate([
            'cc_ids' => ['required', 'array', 'max:30'],
            'cc_ids.*' => ['integer', Rule::exists('users', 'id')->where('is_active', true)],
        ]);
        $this->workflow->addCopies($document, $user, $data['cc_ids']);

        activity('documents')->causedBy($user)->performedOn($document)->event('copied')
            ->withProperties(['users' => User::whereIn('id', $data['cc_ids'])->pluck('name')])->log('Copied people in');

        return back()->with('status', 'Copied in.');
    }

    /** Minimal JSON for the "related document" lookup on the compose form. */
    public function lookup(Request $request)
    {
        $term = (string) $request->query('q', '');
        abort_if(strlen($term) < 3, 422);

        return Document::visibleTo($request->user())
            ->where(fn ($q) => $q->where('reference', 'like', "%{$term}%")->orWhere('subject', 'like', "%{$term}%"))
            ->latest('sent_at')->limit(10)
            ->get(['id', 'reference', 'subject', 'is_confidential'])
            ->map(fn ($d) => ['reference' => $d->reference, 'subject' => $d->subject]);
    }
}
