<?php

namespace App\Services\Files;

use App\Enums\FileCategory;
use App\Enums\FileClassification;
use App\Enums\FileMovementAction;
use App\Enums\FileRequestStatus;
use App\Models\Circular;
use App\Models\Document;
use App\Models\FileItem;
use App\Models\FileMovement;
use App\Models\FileRequest;
use App\Models\OfficeFile;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Services\DocumentWorkflow;
use App\Services\Records\RetentionService;
use App\Support\Attachments;
use App\Support\ReferenceNumber;
use App\Support\ScanBundler;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Everything that changes a file: opening, folios, requests and movements. */
class FileService
{
    public function __construct(private DocumentWorkflow $workflow) {}

    /** @param array $data validated: title, category, classification, directorate_id, …, file_number (optional, existing paper number), custodian_id */
    public function open(array $data, User $by): OfficeFile
    {
        return DB::transaction(function () use ($data, $by) {
            $file = new OfficeFile($data);
            $file->custodian_id = $data['custodian_id'];
            $file->created_by = $by->id;
            $file->opened_on ??= today();
            $file->loadMissing('directorate');
            $file->file_number = trim((string) ($data['file_number'] ?? '')) ?: ReferenceNumber::file($file->directorate?->abbreviation, $file->category);
            $file->save();

            $this->move($file, FileMovementAction::Opened, $by, null, $file->custodian_id, null, $data['location'] ?? null ? 'Kept at '.$data['location'] : null);

            return $file;
        });
    }

    /**
     * Puts an e-Office document into a file as its next folio, or moves it from
     * the file it is in (moving is for Registry or the old file's custodian).
     */
    public function fileDocument(Document $doc, OfficeFile $file, User $by, ?string $note = null): FileItem
    {
        if ($doc->isDraft()) {
            throw ValidationException::withMessages(['file_id' => 'A draft cannot be filed. Send it first.']);
        }
        if ($doc->is_confidential && $file->classification !== FileClassification::Confidential) {
            throw ValidationException::withMessages(['file_id' => 'A confidential document can only go into a confidential file.']);
        }
        if ($file->isClosed()) {
            throw ValidationException::withMessages(['file_id' => "{$file->file_number} is closed. Ask Registry to reopen it, or choose another file."]);
        }
        // Where it is filed now (a draft only names the file it is meant for)
        $old = FileItem::where('document_id', $doc->id)->latest('id')->first()?->file;
        if ($old && $old->is($file)) {
            throw ValidationException::withMessages(['file_id' => "It is already in {$file->file_number}."]);
        }
        if ($old && ! ($by->isFileManager() || $old->custodian_id === $by->id)) {
            throw ValidationException::withMessages(['file_id' => "It is already in {$old->file_number}. Registry or that file's custodian can move it."]);
        }

        return DB::transaction(function () use ($doc, $file, $by, $note, $old) {
            if ($old) {
                FileItem::where('file_id', $old->id)->where('document_id', $doc->id)->get()
                    ->each(fn (FileItem $item) => $this->retire($item, $by, 'Moved to '.$file->file_number));
            }

            $item = $this->newItem($file, $by, [
                'title' => $doc->subject,
                'reference' => $doc->reference,
                'item_date' => ($doc->sent_at ?? $doc->created_at)?->toDateString(),
                'notes' => $note,
            ]);
            $item->document_id = $doc->id;
            $item->save();

            $doc->forceFill(['file_id' => $file->id])->save();
            $this->workflow->recordFiled($doc, $by, trim(($old ? "Moved from {$old->file_number} to " : 'Filed in ')
                ."{$file->file_number} ({$file->title}), folio {$item->folio}.".($note ? ' '.$note : '')));

            return $item;
        });
    }

    /**
     * Files a sent document in the file chosen when it was written. Nothing
     * happens if it is already in that file.
     */
    public function fileOnSend(Document $doc, User $by): ?FileItem
    {
        $file = $doc->file_id ? OfficeFile::find($doc->file_id) : null;
        if (! $file || FileItem::where('document_id', $doc->id)->where('file_id', $file->id)->exists()) {
            return null;
        }

        return $this->fileDocument($doc, $file, $by);
    }

    /** A published circular goes into its file as a folio carrying the signed PDF. */
    public function fileCircular(Circular $circular, OfficeFile $file, string $pdfBytes, User $by): FileItem
    {
        if ($file->isClosed()) {
            throw ValidationException::withMessages(['file_id' => "{$file->file_number} is closed. Choose another file."]);
        }

        return DB::transaction(function () use ($circular, $file, $pdfBytes, $by) {
            $item = $this->newItem($file, $by, [
                'title' => 'Circular: '.$circular->title,
                'reference' => $circular->reference,
                'item_date' => ($circular->published_at ?? now())->toDateString(),
            ]);
            $item->circular_id = $circular->id;
            $item->save();
            Attachments::storeBytes($pdfBytes, str_replace('/', '-', (string) $circular->reference).'.pdf', 'application/pdf', $item, $by, 'paper');

            return $item;
        });
    }

    /** A PDF made in the e-Office (such as approved minutes) goes into a file as a folio. */
    public function filePdf(OfficeFile $file, string $title, ?string $reference, string $date, string $bytes, string $filename, User $by): FileItem
    {
        if ($file->isClosed()) {
            throw ValidationException::withMessages(['file_id' => "{$file->file_number} is closed. Choose another file."]);
        }

        return DB::transaction(function () use ($file, $title, $reference, $date, $bytes, $filename, $by) {
            $item = $this->newItem($file, $by, ['title' => $title, 'reference' => $reference, 'item_date' => $date]);
            $item->save();
            Attachments::storeBytes($bytes, $filename, 'application/pdf', $item, $by, 'paper');

            return $item;
        });
    }

    /**
     * Leave and HR requests go into the applicant's personal file, if it is
     * open in the registry. Returns null if there is none to use.
     */
    public function fileInPersonalFile(Document $doc, User $by): ?FileItem
    {
        if (FileItem::where('document_id', $doc->id)->exists()) {
            return null;
        }
        $staffId = $doc->creator?->staffRecord?->id;
        $file = $staffId ? OfficeFile::where('staff_record_id', $staffId)->where('category', FileCategory::Personal->value)
            ->where('status', OfficeFile::OPEN)->orderBy('id')->first() : null;
        if (! $file || ($doc->is_confidential && $file->classification !== FileClassification::Confidential)) {
            return null;
        }

        return $this->fileDocument($doc, $file, $by, 'Filed automatically in the personal file.');
    }

    /**
     * Uploads a paper (older correspondence, a scanned document) into the file.
     *
     * @param  UploadedFile[]  $uploads
     */
    public function addPaper(OfficeFile $file, array $data, array $uploads, bool $combinePhotos, User $by): FileItem
    {
        if ($file->isClosed()) {
            throw ValidationException::withMessages(['files' => 'This file is closed.']);
        }
        if (! $uploads) {
            throw ValidationException::withMessages(['files' => 'Attach the scanned paper (PDF) or photos of its pages.']);
        }

        return DB::transaction(function () use ($file, $data, $uploads, $combinePhotos, $by) {
            $item = $this->newItem($file, $by, [
                'title' => $data['title'],
                'reference' => $data['reference'] ?? null,
                'item_date' => $data['item_date'] ?? null,
                'tags' => OfficeFile::parseTags($data['tags'] ?? null),
                'notes' => $data['notes'] ?? null,
            ]);
            $item->save();

            $photos = array_values(array_filter($uploads, fn ($f) => ScanBundler::isImage($f)));
            $others = array_values(array_filter($uploads, fn ($f) => ! ScanBundler::isImage($f)));
            if ($combinePhotos && count($photos) > 1) {
                Attachments::storeBytes(ScanBundler::toPdf($photos, $item->title), mb_substr($item->title, 0, 80).' ('.count($photos).' pages).pdf',
                    'application/pdf', $item, $by, 'paper');
            } else {
                Attachments::storeMany($photos, $item, $by, 'paper');
            }
            Attachments::storeMany($others, $item, $by, 'paper');

            return $item;
        });
    }

    /** Takes a folio out of the file (it stays in the record, marked removed). */
    public function removeItem(FileItem $item, string $reason, User $by): void
    {
        DB::transaction(function () use ($item, $reason, $by) {
            $this->retire($item, $by, $reason);
            if ($item->document_id && $item->document && $item->document->file_id === $item->file_id) {
                $item->document->forceFill(['file_id' => null])->save();
                $this->workflow->recordFiled($item->document, $by, "Taken out of {$item->file->file_number} (folio {$item->folio}): {$reason}");
            }
        });
    }

    public function request(OfficeFile $file, User $by, string $reason, Carbon $neededUntil): FileRequest
    {
        if ($file->isDestroyed()) {
            throw ValidationException::withMessages(['reason' => 'This file was destroyed under an approved disposal. Its register entry and electronic folios remain.']);
        }
        if (FileRequest::where('file_id', $file->id)->where('requested_by', $by->id)->where('status', FileRequestStatus::Pending->value)->exists()) {
            throw ValidationException::withMessages(['reason' => 'You have already asked for this file. The custodian will reply.']);
        }

        return DB::transaction(function () use ($file, $by, $reason, $neededUntil) {
            $request = new FileRequest(['reason' => $reason, 'needed_until' => $neededUntil]);
            $request->file_id = $file->id;
            $request->requested_by = $by->id;
            $request->save();

            $this->move($file, FileMovementAction::Requested, $by, null, null, $request, $reason);
            $this->tell($file->custodian, 'File requested', "{$by->name} asks for {$file->file_number} ({$file->title}) until {$neededUntil->format('j M Y')}: {$reason}", $file, $by);

            return $request;
        });
    }

    /** Custodian approves a request: the file is issued to the requester. */
    public function approve(FileRequest $request, User $by, ?string $note = null): void
    {
        $this->assertPending($request);
        $this->issue($request->file, $request->requester, $request->needed_until, $note, $by, $request);
    }

    public function decline(FileRequest $request, User $by, string $note): void
    {
        $this->assertPending($request);
        DB::transaction(function () use ($request, $by, $note) {
            $request->forceFill(['status' => FileRequestStatus::Declined, 'decided_by' => $by->id, 'decided_at' => now(), 'decision_note' => $note])->save();
            $this->move($request->file, FileMovementAction::Declined, $by, null, $request->requested_by, $request, $note);
            $this->tell($request->requester, 'File request declined', "{$request->file->file_number}: {$note}", $request->file, $by);
        });
    }

    public function cancel(FileRequest $request, User $by): void
    {
        $this->assertPending($request);
        $request->forceFill(['status' => FileRequestStatus::Cancelled, 'decided_at' => now()])->save();
        activity('files')->causedBy($by)->performedOn($request->file)->event('request_cancelled')->log('Cancelled a file request');
    }

    /** Gives the file to someone (on a request, or directly by the custodian). */
    public function issue(OfficeFile $file, User $to, Carbon $dueBack, ?string $note, User $by, ?FileRequest $request = null): void
    {
        if ($file->isDestroyed()) {
            throw ValidationException::withMessages(['file' => 'This file was destroyed under an approved disposal.']);
        }
        if ($file->isOut()) {
            throw ValidationException::withMessages(['file' => "The file is with {$file->holder->name}. Record its return before issuing it again."]);
        }
        if ($to->id === $file->custodian_id) {
            throw ValidationException::withMessages(['to_user_id' => 'The custodian already keeps this file.']);
        }
        if (! $to->is_active) {
            throw ValidationException::withMessages(['to_user_id' => "{$to->name}'s account is not active."]);
        }

        DB::transaction(function () use ($file, $to, $dueBack, $note, $by, $request) {
            $file->forceFill(['holder_id' => $to->id, 'held_since' => now(), 'due_back_on' => $dueBack])->save();
            $request?->forceFill(['status' => FileRequestStatus::Issued, 'decided_by' => $by->id, 'decided_at' => now(), 'decision_note' => $note])->save();
            $this->move($file, FileMovementAction::Issued, $by, $file->custodian_id, $to->id, $request, $note);
            $this->tell($to, 'File issued to you', "{$file->file_number} ({$file->title}). Return it by {$dueBack->format('j M Y')}.".($note ? ' '.$note : ''), $file, $by);
        });
    }

    /** The file comes back to its custodian. */
    public function returnFile(OfficeFile $file, User $by, ?string $note = null): void
    {
        if (! $file->isOut()) {
            throw ValidationException::withMessages(['file' => 'The file is already with its custodian.']);
        }

        DB::transaction(function () use ($file, $by, $note) {
            $holder = $file->holder;
            $request = FileRequest::where('file_id', $file->id)->where('requested_by', $file->holder_id)
                ->where('status', FileRequestStatus::Issued->value)->latest('id')->first();
            $request?->forceFill(['status' => FileRequestStatus::Returned, 'returned_at' => now()])->save();

            $file->forceFill(['holder_id' => null, 'held_since' => null, 'due_back_on' => null])->save();
            $this->move($file, FileMovementAction::Returned, $by, $holder?->id, $file->custodian_id, $request, $note);

            if ($by->id !== $file->custodian_id) {
                $this->tell($file->custodian, 'File returned', "{$file->file_number} was handed back by {$holder?->name}.".($note ? ' '.$note : ''), $file, $by);
            }
        });
    }

    public function changeCustodian(OfficeFile $file, User $to, User $by, ?string $note): void
    {
        if ($to->id === $file->custodian_id) {
            throw ValidationException::withMessages(['custodian_id' => "{$to->name} is already the custodian."]);
        }
        DB::transaction(function () use ($file, $to, $by, $note) {
            $from = $file->custodian_id;
            $file->custodian_id = $to->id;
            if ($file->holder_id === $to->id) {
                $file->forceFill(['holder_id' => null, 'held_since' => null, 'due_back_on' => null]);
            }
            $file->save();
            $this->move($file, FileMovementAction::CustodianChanged, $by, $from, $to->id, null, $note);
            $this->tell($to, 'You are now the custodian of a file', "{$file->file_number} ({$file->title}).", $file, $by);
        });
    }

    public function close(OfficeFile $file, User $by, ?string $note): void
    {
        $file->forceFill(['status' => OfficeFile::CLOSED, 'closed_on' => today()])->save();
        app(RetentionService::class)->setDueDate($file);
        $this->move($file, FileMovementAction::Closed, $by, null, null, null, $note);
    }

    public function reopen(OfficeFile $file, User $by, ?string $note): void
    {
        if ($file->archive_status !== null) {
            throw ValidationException::withMessages(['note' => $file->isDestroyed()
                ? 'This file was destroyed under an approved disposal. Open a new file instead.'
                : 'A file in the archive is not reopened. Open a new volume and refer to this one.']);
        }
        $file->forceFill(['status' => OfficeFile::OPEN, 'closed_on' => null, 'retention_due_on' => null, 'reviewed_on' => null])->save();
        $this->move($file, FileMovementAction::Reopened, $by, null, null, null, $note);
    }

    private function newItem(OfficeFile $file, User $by, array $attributes): FileItem
    {
        // Folio numbers are taken under a row lock so two people filing at once never share one
        $locked = OfficeFile::whereKey($file->id)->lockForUpdate()->first();
        $locked->increment('last_folio');
        $file->last_folio = $locked->last_folio;

        $item = new FileItem($attributes);
        $item->file_id = $file->id;
        $item->folio = $locked->last_folio;
        $item->added_by = $by->id;

        return $item;
    }

    private function retire(FileItem $item, User $by, string $reason): void
    {
        $item->forceFill(['removed_by' => $by->id, 'removal_reason' => $reason])->save();
        $item->delete();
    }

    private function assertPending(FileRequest $request): void
    {
        if ($request->status !== FileRequestStatus::Pending) {
            throw ValidationException::withMessages(['request' => 'This request has already been dealt with.']);
        }
    }

    /** Records a line on the file's movement card (and the audit log). */
    public function move(OfficeFile $file, FileMovementAction $action, User $by, ?int $from, ?int $to, ?FileRequest $request, ?string $note): FileMovement
    {
        $movement = $file->movements()->create([
            'action' => $action, 'from_user_id' => $from, 'to_user_id' => $to,
            'file_request_id' => $request?->id, 'note' => $note !== null && trim($note) !== '' ? trim($note) : null, 'by_user_id' => $by->id,
        ]);
        activity('files')->causedBy($by)->performedOn($file)->event($action->value)
            ->withProperties(array_filter(['file' => $file->file_number, 'to' => $to ? User::find($to)?->name : null, 'note' => $movement->note]))
            ->log($action->label());

        return $movement;
    }

    private function tell(?User $user, string $headline, string $detail, OfficeFile $file, User $by): void
    {
        if ($user && $user->is_active && $user->id !== $by->id) {
            $user->notify(new OfficeNotice($headline, $detail, 'files.show', ['file' => $file->id], $file->file_number));
        }
    }
}
