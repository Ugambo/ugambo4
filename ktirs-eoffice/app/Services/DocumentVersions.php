<?php

namespace App\Services;

use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\User;
use App\Services\Records\TemplateService;
use App\Support\Attachments;
use App\Support\HtmlBody;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Keeps each version of a document: drafts as they are saved (several saves by the same person within a quarter of
 * an hour count as one), the text as sent, and each revision after a return. A draft can be put back to an earlier
 * version; a returned document can be revised by its author before it goes on.
 */
class DocumentVersions
{
    /** Saves made within this many minutes by the same person replace the last draft version. */
    private const DRAFT_MERGE_MINUTES = 15;

    public function __construct(private DocumentWorkflow $workflow) {}

    public static function fingerprint(Document $doc): string
    {
        return hash('sha256', json_encode([
            trim((string) $doc->subject),
            (string) $doc->body,
            self::items($doc),
            $doc->attachments()->orderBy('id')->pluck('original_name')->all(),
        ]));
    }

    private static function items(Document $doc): array
    {
        return $doc->items()->get()->map(fn ($i) => [
            'description' => $i->description, 'unit' => $i->unit, 'quantity' => (string) $i->quantity,
            'unit_price' => $i->unit_price === null ? null : (string) $i->unit_price, 'amount' => $i->amount === null ? null : (string) $i->amount,
            'item_code' => $i->item_code,
        ])->all();
    }

    /** Records the document as it now stands, if it differs from the last version. */
    public function snapshot(Document $doc, User $by, string $stage, ?string $note = null): ?DocumentVersion
    {
        $fingerprint = self::fingerprint($doc);
        $last = $doc->versions()->reorder()->orderByDesc('number')->first();

        if ($last && $last->fingerprint === $fingerprint) {
            // Unchanged: a draft that is now sent becomes the sent version; otherwise nothing new to keep
            if ($last->isDraft() && $stage !== 'draft') {
                $last->update(['stage' => $stage, 'note' => $note, 'saved_by' => $by->id]);

                return $last;
            }

            return null;
        }

        $values = [
            'stage' => $stage, 'subject' => (string) $doc->subject, 'body' => $doc->body, 'items' => self::items($doc) ?: null,
            'total_amount' => $doc->total_amount, 'attachment_names' => $doc->attachments()->orderBy('id')->pluck('original_name')->all() ?: null,
            'note' => $note, 'fingerprint' => $fingerprint, 'saved_by' => $by->id,
        ];

        if ($stage === 'draft' && $last?->isDraft() && $last->saved_by === $by->id && $last->updated_at->gt(now()->subMinutes(self::DRAFT_MERGE_MINUTES))) {
            $last->update($values);

            return $last;
        }

        return $doc->versions()->create($values + ['number' => ($last?->number ?? 0) + 1]);
    }

    /** Puts a draft back to an earlier version: its subject, content and (where it has them) items. */
    public function restore(Document $doc, DocumentVersion $version, User $by): DocumentVersion
    {
        if (! $doc->isDraft()) {
            throw ValidationException::withMessages(['version' => 'Only a draft can be put back to an earlier version.']);
        }

        return DB::transaction(function () use ($doc, $version, $by) {
            $doc->subject = $version->subject;
            $doc->body = $version->body;
            if ($doc->type->hasItems() && is_array($version->items)) {
                $doc->items()->delete();
                foreach ($version->items as $n => $item) {
                    $doc->items()->create(collect($item)->only(['description', 'unit', 'quantity', 'unit_price', 'amount', 'item_code'])->all() + ['line_no' => $n + 1]);
                }
                $doc->total_amount = $doc->type->hasAmounts() ? collect($version->items)->sum(fn ($i) => (float) ($i['amount'] ?? 0)) : null;
            }
            $doc->save();
            activity('documents')->causedBy($by)->performedOn($doc)->event('restored')
                ->withProperties(['reference' => $doc->reference, 'version' => $version->number, 'ip' => request()?->ip()])
                ->log('Draft put back to version '.$version->number);

            return $this->snapshot($doc, $by, 'restored', 'Put back to version '.$version->number.'.')
                ?? $doc->versions()->reorder()->orderByDesc('number')->first();
        });
    }

    /**
     * The author revises a document returned to them: a new subject and content, and any further papers, with a note
     * of what changed. The earlier text stays in the history.
     *
     * @param  UploadedFile[]|null  $files
     */
    public function revise(Document $doc, User $principal, User $actor, array $data, ?array $files): DocumentVersion
    {
        $body = HtmlBody::clean($data['body'] ?? null);
        if (! $doc->type->hasItems() && HtmlBody::plain($body) === '') {
            throw ValidationException::withMessages(['body' => 'The content cannot be empty.']);
        }
        if ($blanks = TemplateService::blanks($data['subject'] ?? null, $body)) {
            throw ValidationException::withMessages(['body' => 'Fill in the parts left from the template: '.implode(', ', array_slice($blanks, 0, 5)).'.']);
        }

        return DB::transaction(function () use ($doc, $principal, $actor, $data, $files, $body) {
            // The text as it stood before, if no version holds it yet (documents sent before versions were kept)
            if (! $doc->versions()->exists()) {
                $this->snapshot($doc, $doc->creator ?? $principal, 'sent', 'As first sent.');
            }
            $doc->subject = trim($data['subject']);
            $doc->body = $body;
            $doc->save();
            Attachments::storeMany($files, $doc, $actor, 'revision');
            $this->workflow->revise($doc, $principal, $actor, trim($data['note']));

            $version = $this->snapshot($doc, $actor, 'revised', trim($data['note']));
            if (! $version) {
                throw ValidationException::withMessages(['body' => 'Nothing was changed. Change the subject, the content or add a paper, then save the revision.']);
            }

            return $version;
        });
    }
}
