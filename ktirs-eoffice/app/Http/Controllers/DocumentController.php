<?php

namespace App\Http\Controllers;

use App\Enums\DocumentStatus;
use App\Enums\DocumentType;
use App\Enums\Urgency;
use App\Models\Department;
use App\Models\Directorate;
use App\Models\Document;
use App\Models\Setting;
use App\Models\User;
use App\Policies\DocumentPolicy;
use App\Services\DocumentSigner;
use App\Services\DocumentWorkflow;
use App\Services\Routing;
use App\Support\Attachments;
use App\Support\HtmlBody;
use App\Support\Roles;
use App\Support\SigningGuard;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
        abort_if($directorates->isEmpty(), 403, 'You do not oversee a directorate or department register.');

        $query = Document::visibleTo($user)->latest('sent_at');
        if (! $all) {
            $query->where(fn ($q) => $q->whereIn('directorate_id', $scope['directorates'])->orWhereIn('department_id', $scope['departments']));
        }

        return $this->listing($request, $query, 'register', 'Directorate register', 'All activities of the directorates and departments you oversee.', $directorates);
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
        $doc = new Document(['type' => $type, 'urgency' => Urgency::Normal, 'is_confidential' => false]);

        if ($ref = $request->query('related')) {
            $related = Document::where('reference', $ref)->first();
            if ($related && $request->user()->can('view', $related)) {
                $doc->related_document_id = $related->id;
                $doc->subject = 'RE: '.$related->subject;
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
            'types' => DocumentType::cases(),
            'urgencies' => Urgency::options(),
            'principals' => $user->currentPrincipals(),
            'recipientOptions' => $this->recipientOptions($recipients),
            'allUserOptions' => $this->recipientOptions(User::active()->whereKeyNot($author->id)->with('directorate')->orderBy('name')->get()),
            'suggested' => $this->routing->suggestedNext($author),
            'attachmentExtensions' => Attachments::extensions(),
            'maxUploadMb' => Setting::get('max_upload_mb'),
        ];
    }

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
            'type' => ['required', new Enum(DocumentType::class)],
            'author_id' => ['nullable', 'integer'],
            'subject' => ['required', 'string', 'max:250'],
            'body' => ['nullable', 'string', 'max:200000'],
            'urgency' => ['required', new Enum(Urgency::class)],
            'is_confidential' => ['boolean'],
            'addressed_to_id' => [$sending ? 'required' : 'nullable', 'integer', Rule::exists('users', 'id')->where('is_active', true)],
            'through_ids' => ['nullable', 'array', 'max:5'],
            'through_ids.*' => ['integer', Rule::exists('users', 'id')->where('is_active', true)],
            'cc_ids' => ['nullable', 'array', 'max:30'],
            'cc_ids.*' => ['integer', Rule::exists('users', 'id')->where('is_active', true)],
            'related_reference' => ['nullable', 'string', 'max:80'],
            'cover_minute' => ['nullable', 'string', 'max:2000'],
            'meta' => ['nullable', 'array'],
            'meta.payee_name' => ['nullable', 'string', 'max:150'],
            'meta.payee_bank' => ['nullable', 'string', 'max:100'],
            'meta.payee_account' => ['nullable', 'string', 'max:30', 'regex:/^[0-9\- ]*$/'],
            'meta.budget_head' => ['nullable', 'string', 'max:100'],
            'meta.store' => ['nullable', 'string', 'max:100'],
            'meta.needed_by' => ['nullable', 'date'],
            'meta.period_from' => ['nullable', 'date'],
            'meta.period_to' => ['nullable', 'date', 'after_or_equal:meta.period_from'],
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
            'items.*.quantity' => 'quantity',
            'items.*.unit_price' => 'unit price',
            'items.*.description' => 'description',
        ]);

        $type = DocumentType::from($data['type']);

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
            $this->assertReadyToSend($type, $body, $items, $data, $through, $author);

            if ($request->boolean('sign')) {
                if (! $author->is($user)) {
                    throw ValidationException::withMessages(['sign' => 'Only '.$author->name.' can sign it. Send it unsigned, or save it as a draft for them.']);
                }
                DocumentSigner::assertCanSign($user, 'signing_secret');
                $verifiedBy = SigningGuard::check($user, $request->input('signing_secret'));
            }
        }

        $related = null;
        if (! empty($data['related_reference'])) {
            $related = Document::where('reference', trim($data['related_reference']))->first();
            if (! $related || ! $user->can('view', $related)) {
                throw ValidationException::withMessages(['related_reference' => 'No document you can see has that reference.']);
            }
        }

        $doc = DB::transaction(function () use ($doc, $data, $type, $author, $user, $items, $body, $through, $related, $request) {
            $doc->fill([
                'type' => $type,
                'subject' => $data['subject'],
                'body' => $body,
                'urgency' => $data['urgency'],
                'is_confidential' => $request->boolean('is_confidential'),
                'addressed_to_id' => $data['addressed_to_id'] ?? null,
                'through_ids' => $through ?: null,
                'related_document_id' => $related?->id,
                'meta' => $this->cleanMeta($data['meta'] ?? [], $type) ?: null,
                'total_amount' => $type->hasAmounts() ? collect($items)->sum('amount') : null,
            ]);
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
            return redirect()->route('documents.edit', $doc)->with('status', 'Draft saved.');
        }

        $firstId = $through[0] ?? (int) $data['addressed_to_id'];
        DB::transaction(function () use ($doc, $author, $user, $firstId, $data, $verifiedBy) {
            $sent = $this->workflow->send($doc->fresh(), $author, $user, User::findOrFail($firstId), $data['cover_minute'] ?? null);
            if ($verifiedBy) {
                $this->workflow->signAsAuthor($doc->fresh(), $author, $sent, $verifiedBy);
            }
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

    private function cleanMeta(array $meta, DocumentType $type): array
    {
        $keys = match ($type) {
            DocumentType::Voucher => ['payee_name', 'payee_bank', 'payee_account', 'budget_head'],
            DocumentType::StoreRequisition => ['store', 'needed_by'],
            DocumentType::Report => ['period_from', 'period_to'],
            default => [],
        };

        return array_filter(array_intersect_key($meta, array_flip($keys)), fn ($v) => $v !== null && $v !== '');
    }

    private function assertReadyToSend(DocumentType $type, string $body, array $items, array $data, array $through, User $author): void
    {
        $errors = [];
        if (! $type->hasItems() && HtmlBody::plain($body) === '') {
            $errors['body'] = 'Write the content before sending.';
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
        }
        if ($type === DocumentType::StoreRequisition && collect($items)->contains(fn ($i) => ! $i['quantity'])) {
            $errors['items'] = 'Every requisition line needs a quantity.';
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
            'signatures', 'pdfs',
        ]);

        if ($document->is_confidential && ! $document->trailUserIds()->contains($user->id)) {
            activity('documents')->causedBy($user)->performedOn($document)->event('confidential_view')
                ->withProperties(['reference' => $document->reference, 'ip' => $request->ip()])->log('Viewed a confidential document (outside its trail)');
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
        ]);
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

        $movement = DB::transaction(function () use ($action, $document, $principal, $user, $to, $minute, $verifiedBy) {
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
