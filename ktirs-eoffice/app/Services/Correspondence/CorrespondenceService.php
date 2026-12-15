<?php

namespace App\Services\Correspondence;

use App\Enums\DocumentType;
use App\Enums\Urgency;
use App\Models\Document;
use App\Models\ReplyTracker;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Services\DocumentWorkflow;
use App\Support\CorrespondenceAccess;
use App\Support\Office;
use App\Support\WorkingDays;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Following up replies. An office starts following up the reply it owes to a letter it received, or the
 * reply it awaits to a letter it sent, with a due date and an officer. A reply owed is answered when a
 * letter in reply to it is dispatched; a reply awaited, when Registry logs their letter quoting our
 * reference. Either can also be linked by hand, or closed with a reason. The office chases, changes the
 * due date or gives it to someone else; the officer records progress.
 */
class CorrespondenceService
{
    public function __construct(private DocumentWorkflow $workflow) {}

    /** The due date suggested for a letter: working days from receipt (owed) or dispatch (awaited). */
    public static function defaultDue(Document $doc): CarbonImmutable
    {
        if ($doc->type === DocumentType::Incoming) {
            $urgent = in_array($doc->urgency, [Urgency::Urgent, Urgency::VeryUrgent], true);
            $days = (int) Setting::get($urgent ? 'reply_owed_urgent_days' : 'reply_owed_days', $urgent ? 3 : 10);
            $from = $doc->received_at ?? now();
        } else {
            $days = (int) Setting::get('reply_awaited_days', 15);
            $from = $doc->latestDispatch?->dispatched_at ?? now();
        }
        $due = CarbonImmutable::parse(WorkingDays::add(Carbon::parse($from), $days));

        // A letter found late: give at least two working days from today
        return $due->lt(today()) ? CarbonImmutable::parse(WorkingDays::add(today(), 2)) : $due;
    }

    /** Who the reply is usually given to: whoever holds the letter (owed), or its author (awaited). */
    public static function defaultOfficer(Document $doc): ?User
    {
        if ($doc->type === DocumentType::Incoming) {
            return ($doc->isOpen() ? $doc->holder : null) ?? User::find(CorrespondenceAccess::officeFor($doc));
        }

        return $doc->creator;
    }

    /** @param  array{due_on?: ?string, officer_id?: ?int, note?: ?string}  $data */
    public function track(Document $doc, array $data, User $by): ReplyTracker
    {
        if (! CorrespondenceAccess::canTrack($by, $doc)) {
            throw new AuthorizationException('Replies are followed up by the office the letter belongs to.');
        }
        if (ReplyTracker::where('document_id', $doc->id)->exists()) {
            throw ValidationException::withMessages(['due_on' => 'This letter is already being followed up.']);
        }
        $direction = $doc->type === DocumentType::Incoming ? ReplyTracker::OWED : ReplyTracker::AWAITED;
        $officer = ! empty($data['officer_id']) ? User::active()->find($data['officer_id']) : self::defaultOfficer($doc);
        if (! $officer || ! $officer->is_active) {
            throw ValidationException::withMessages(['officer_id' => 'Choose an active member of staff.']);
        }
        $due = ! empty($data['due_on']) ? Carbon::parse($data['due_on']) : self::defaultDue($doc);
        if ($due->lt(today())) {
            throw ValidationException::withMessages(['due_on' => 'The due date cannot be in the past.']);
        }

        return DB::transaction(function () use ($doc, $data, $by, $direction, $officer, $due) {
            $tracker = ReplyTracker::create([
                'direction' => $direction, 'document_id' => $doc->id, 'office_id' => CorrespondenceAccess::officeFor($doc),
                'officer_id' => $officer->id, 'due_on' => $due, 'created_by' => $by->id,
            ]);
            $this->let($doc, $officer, $by);
            $this->event($tracker, 'opened', trim(($direction === ReplyTracker::OWED ? 'Reply due ' : 'Reply expected by ').$due->format('j M Y')
                .', with '.$officer->name.'. '.($data['note'] ?? '')), $by);
            $this->log($tracker, $by, 'opened', ($direction === ReplyTracker::OWED ? 'Following up the reply to ' : 'Waiting for the reply to ').$doc->reference);
            if ($officer->id !== $by->id) {
                $officer->notify(new OfficeNotice(
                    $direction === ReplyTracker::OWED ? 'Reply needed by '.$due->format('j M').': '.Str::limit($doc->subject, 60) : 'Follow up their reply: '.Str::limit($doc->subject, 60),
                    $direction === ReplyTracker::OWED
                        ? 'The '.Office::label($tracker->office).' asks you to prepare the reply to '.$doc->external_party.' by '.$due->format('j M Y').'. '.($data['note'] ?? '')
                        : 'A reply from '.$doc->external_party.' is expected by '.$due->format('j M Y').'. You follow it up. '.($data['note'] ?? ''),
                    'documents.show', ['document' => $doc->id], $doc->reference));
            }

            return $tracker;
        });
    }

    /** The office chases: the officer for a reply owed; for a reply awaited, records the reminder sent to them. */
    public function chase(ReplyTracker $tracker, string $note, User $by): void
    {
        $this->mustManage($tracker, $by);
        $this->mustBeOpen($tracker);
        DB::transaction(function () use ($tracker, $note, $by) {
            $tracker->update(['chases' => $tracker->chases + 1, 'last_chased_at' => now()]);
            $this->event($tracker, 'chased', $note, $by);
            $doc = $tracker->document;
            if ($tracker->isOwed() && $tracker->officer && $tracker->officer_id !== $by->id) {
                $tracker->officer->notify(new OfficeNotice('Reply chased: '.Str::limit($doc->subject, 60),
                    'The reply to '.$doc->external_party.' is '.($tracker->isOverdue() ? 'overdue since '.$tracker->due_on->format('j M') : 'due '.$tracker->due_on->format('j M')).'. '.$note.' ('.$by->name.')',
                    'documents.show', ['document' => $doc->id], $doc->reference));
            }
        });
    }

    /** Progress, by the office or the officer. */
    public function note(ReplyTracker $tracker, string $body, User $by): void
    {
        if (! CorrespondenceAccess::canNote($by, $tracker)) {
            throw new AuthorizationException;
        }
        $this->mustBeOpen($tracker);
        $this->event($tracker, 'note', $body, $by);
    }

    public function changeDue(ReplyTracker $tracker, string $dueOn, string $reason, User $by): void
    {
        $this->mustManage($tracker, $by);
        $this->mustBeOpen($tracker);
        $due = Carbon::parse($dueOn);
        if ($due->lt(today())) {
            throw ValidationException::withMessages(['due_on' => 'The due date cannot be in the past.']);
        }
        DB::transaction(function () use ($tracker, $due, $reason, $by) {
            $old = $tracker->due_on->format('j M Y');
            $tracker->update(['due_on' => $due]);
            $this->event($tracker, 'due_changed', 'From '.$old.' to '.$due->format('j M Y').'. '.$reason, $by);
            if ($tracker->officer && $tracker->officer_id !== $by->id) {
                $tracker->officer->notify(new OfficeNotice('New due date: '.Str::limit($tracker->document->subject, 60),
                    'Now due '.$due->format('j M Y').' (was '.$old.'). '.$reason, 'documents.show', ['document' => $tracker->document_id], $tracker->document->reference));
            }
        });
    }

    public function reassign(ReplyTracker $tracker, int $officerId, ?string $note, User $by): void
    {
        $this->mustManage($tracker, $by);
        $this->mustBeOpen($tracker);
        $officer = User::active()->find($officerId);
        if (! $officer) {
            throw ValidationException::withMessages(['officer_id' => 'Choose an active member of staff.']);
        }
        if ($officer->id === $tracker->officer_id) {
            throw ValidationException::withMessages(['officer_id' => $officer->name.' already has it.']);
        }
        DB::transaction(function () use ($tracker, $officer, $note, $by) {
            $from = $tracker->officer?->name ?? 'nobody';
            $tracker->update(['officer_id' => $officer->id]);
            $doc = $tracker->document;
            $this->let($doc, $officer, $by);
            $this->event($tracker, 'reassigned', 'From '.$from.' to '.$officer->name.'. '.($note ?? ''), $by);
            if ($officer->id !== $by->id) {
                $officer->notify(new OfficeNotice(($tracker->isOwed() ? 'Reply needed by ' : 'Follow up their reply by ').$tracker->due_on->format('j M').': '.Str::limit($doc->subject, 60),
                    ($tracker->isOwed() ? 'You now prepare the reply to ' : 'You now follow up the reply from ').$doc->external_party.'. '.($note ?? ''),
                    'documents.show', ['document' => $doc->id], $doc->reference));
            }
        });
    }

    /** Linked by hand: the reply is a letter (or memo) already in the e-Office, or their letter logged without our reference. */
    public function attachReply(ReplyTracker $tracker, string $reference, User $by): void
    {
        $this->mustManage($tracker, $by);
        $this->mustBeOpen($tracker);
        $reply = Document::where('reference', trim($reference))->first();
        if (! $reply || ! $by->can('view', $reply) || $reply->id === $tracker->document_id || $reply->isDraft()) {
            throw ValidationException::withMessages(['reference' => 'No letter you can see has that reference.']);
        }
        if ($tracker->isOwed() && $reply->type === DocumentType::Incoming) {
            throw ValidationException::withMessages(['reference' => 'That is a letter we received. Give the reference of our reply.']);
        }
        if (! $tracker->isOwed() && $reply->type !== DocumentType::Incoming) {
            throw ValidationException::withMessages(['reference' => 'Give the reference Registry gave their letter when it was logged.']);
        }
        DB::transaction(function () use ($tracker, $reply, $by) {
            if (! $reply->related_document_id) {
                $reply->forceFill(['related_document_id' => $tracker->document_id])->saveQuietly();
            }
            $at = $tracker->isOwed() ? ($reply->latestDispatch?->dispatched_at ?? $reply->approved_at ?? now()) : ($reply->received_at ?? now());
            $this->answered($tracker, $reply, Carbon::parse($at), $by);
        });
    }

    public function close(ReplyTracker $tracker, string $reason, string $note, User $by): void
    {
        $this->mustManage($tracker, $by);
        $this->mustBeOpen($tracker);
        if (! array_key_exists($reason, ReplyTracker::CLOSE_REASONS)) {
            throw ValidationException::withMessages(['close_reason' => 'Choose why it is closed.']);
        }
        DB::transaction(function () use ($tracker, $reason, $note, $by) {
            $tracker->update(['status' => ReplyTracker::CLOSED, 'close_reason' => $reason, 'close_note' => $note, 'closed_by' => $by->id, 'closed_at' => now()]);
            $this->event($tracker, 'closed', explode(' (', ReplyTracker::CLOSE_REASONS[$reason])[0].'. '.$note, $by);
            $this->log($tracker, $by, 'closed', 'Closed the follow-up of '.$tracker->document->reference.': '.ReplyTracker::CLOSE_REASONS[$reason]);
            if ($tracker->officer && $tracker->officer_id !== $by->id) {
                $tracker->officer->notify(new OfficeNotice('No longer needed: '.Str::limit($tracker->document->subject, 60),
                    explode(' (', ReplyTracker::CLOSE_REASONS[$reason])[0].'. '.$note.' ('.$by->name.')', 'documents.show', ['document' => $tracker->document_id], $tracker->document->reference));
            }
        });
    }

    public function reopen(ReplyTracker $tracker, string $reason, ?string $dueOn, User $by): void
    {
        $this->mustManage($tracker, $by);
        if ($tracker->isOpen()) {
            throw ValidationException::withMessages(['reason' => 'It is still open.']);
        }
        $due = $dueOn ? Carbon::parse($dueOn) : WorkingDays::add(today(), 5);
        if ($due->lt(today())) {
            throw ValidationException::withMessages(['due_on' => 'The due date cannot be in the past.']);
        }
        DB::transaction(function () use ($tracker, $reason, $due, $by) {
            $tracker->update(['status' => ReplyTracker::OPEN, 'due_on' => $due, 'answered_at' => null, 'answer_document_id' => null,
                'close_reason' => null, 'close_note' => null, 'closed_by' => null, 'closed_at' => null]);
            $this->event($tracker, 'reopened', 'Due '.$due->format('j M Y').'. '.$reason, $by);
            if ($tracker->officer && $tracker->officer_id !== $by->id) {
                $tracker->officer->notify(new OfficeNotice('Reopened: '.Str::limit($tracker->document->subject, 60),
                    'Due '.$due->format('j M Y').'. '.$reason.' ('.$by->name.')', 'documents.show', ['document' => $tracker->document_id], $tracker->document->reference));
            }
        });
    }

    /** Called by Registry when a letter is dispatched: if it replies to a letter being followed up, that reply is done. */
    public function replyDispatched(Document $letter, Carbon $at, User $by): void
    {
        if (! $letter->related_document_id) {
            return;
        }
        $tracker = ReplyTracker::owed()->open()->where('document_id', $letter->related_document_id)->first();
        if ($tracker) {
            $this->answered($tracker, $letter, $at, $by);
        }
    }

    /** Called by Registry when a letter is logged quoting one of ours: the reply we were waiting for has come. */
    public function replyReceived(Document $letter, User $by): void
    {
        if (! $letter->related_document_id) {
            return;
        }
        $tracker = ReplyTracker::awaited()->open()->where('document_id', $letter->related_document_id)->first();
        if ($tracker) {
            $this->answered($tracker, $letter, Carbon::parse($letter->received_at ?? now()), $by);
        }
    }

    private function answered(ReplyTracker $tracker, Document $reply, Carbon $at, User $by): void
    {
        $tracker->update(['status' => ReplyTracker::ANSWERED, 'answered_at' => $at, 'answer_document_id' => $reply->id]);
        $late = $at->copy()->startOfDay()->gt($tracker->due_on) ? ' (due '.$tracker->due_on->format('j M').')' : '';
        $this->event($tracker, 'answered', ($tracker->isOwed() ? 'Our reply '.$reply->reference.' dispatched ' : 'Their reply logged as '.$reply->reference.', received ')
            .$at->format('j M Y').$late.'.', $by);
        $this->log($tracker, $by, 'answered', ($tracker->isOwed() ? 'Replied to ' : 'Reply received to ').$tracker->document->reference.': '.$reply->reference);
        if (! $tracker->isOwed()) {
            $doc = $tracker->document;
            $tell = collect([$tracker->officer])->merge(Office::pas($tracker->office))->filter()->unique('id')->reject(fn ($u) => $u->id === $by->id);
            foreach ($tell as $u) {
                $this->let($reply, $u, $by);
                $u->notify(new OfficeNotice('Reply received: '.Str::limit($doc->subject, 60),
                    $doc->external_party.' replied to '.$doc->reference.'. Their letter is '.$reply->reference.'.', 'documents.show', ['document' => $reply->id], $reply->reference));
            }
        }
    }

    /** Make sure the officer can open the letter: copy them in if they cannot. */
    private function let(Document $doc, User $officer, User $by): void
    {
        if (! $officer->can('view', $doc)) {
            $this->workflow->addCopies($doc, $by, [$officer->id]);
        }
    }

    private function event(ReplyTracker $tracker, string $kind, ?string $body, User $by): void
    {
        $tracker->events()->create(['kind' => $kind, 'body' => trim((string) $body) ?: null, 'user_id' => $by->id]);
    }

    private function log(ReplyTracker $tracker, User $by, string $event, string $text): void
    {
        activity('correspondence')->causedBy($by)->performedOn($tracker)->event($event)->log($text);
    }

    private function mustManage(ReplyTracker $tracker, User $by): void
    {
        if (! CorrespondenceAccess::canManage($by, $tracker)) {
            throw new AuthorizationException('The office the letter belongs to follows up its reply.');
        }
    }

    private function mustBeOpen(ReplyTracker $tracker): void
    {
        if (! $tracker->isOpen()) {
            throw ValidationException::withMessages(['status' => 'This is no longer open.']);
        }
    }
}
