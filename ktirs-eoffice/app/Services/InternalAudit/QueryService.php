<?php

namespace App\Services\InternalAudit;

use App\Enums\AuditQueryStatus;
use App\Enums\EngagementStatus;
use App\Models\AuditEngagement;
use App\Models\AuditQuery;
use App\Models\Directorate;
use App\Models\Setting;
use App\Models\User;
use App\Support\Attachments;
use App\Support\InternalAuditAccess;
use App\Support\ReferenceNumber;
use App\Support\WorkingDays;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Audit queries. An internal auditor queries a department (addressed to its head, or to an officer
 * in it) with a date to reply by; the officer addressed or the head replies, with papers; the
 * auditor closes the query as satisfactory or unsatisfactory, or queries again with a new date.
 * A manager may refer a query to the EC. Both sides may write messages on it while it is open.
 */
class QueryService
{
    use Concerns;

    public static function dueFrom(CarbonImmutable|\DateTimeInterface $from, ?int $days = null): CarbonImmutable
    {
        $days ??= (int) Setting::get('internal_audit_query_days', 10);

        return CarbonImmutable::parse(WorkingDays::add(CarbonImmutable::parse($from)->startOfDay(), $days));
    }

    /** @param array{directorate_id: int, addressed_to?: ?int, subject: string, details: string, audit_engagement_id?: ?int, document_id?: ?int, days?: ?int} $data */
    public function issue(array $data, User $by, ?array $files = null): AuditQuery
    {
        if (! InternalAuditAccess::isAuditor($by)) {
            throw new AuthorizationException('Only Internal Audit issues audit queries.');
        }
        $unit = Directorate::findOrFail($data['directorate_id']);
        $to = ! empty($data['addressed_to']) ? User::find($data['addressed_to']) : $unit->head;
        $engagement = ! empty($data['audit_engagement_id']) ? AuditEngagement::find($data['audit_engagement_id']) : null;
        $errors = [];
        if (! $to || ! $to->is_active) {
            $errors['addressed_to'] = $unit->name.' has no head recorded; choose the officer to address.';
        } elseif ($to->isEc()) {
            $errors['addressed_to'] = 'Queries go to departments, not to the Executive Chairman.';
        }
        if ($engagement && ! in_array($engagement->status, [EngagementStatus::Fieldwork, EngagementStatus::Reported], true)) {
            $errors['audit_engagement_id'] = 'Queries are raised on an audit once fieldwork has started.';
        }
        if ($engagement && $engagement->directorate_id !== $unit->id) {
            $errors['directorate_id'] = 'This audit is of '.$engagement->directorate->name.'.';
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
        $query = DB::transaction(function () use ($data, $by, $files, $unit, $to, $engagement) {
            $query = AuditQuery::create([
                'number' => ReferenceNumber::internalAudit('AQ'), 'audit_engagement_id' => $engagement?->id, 'document_id' => $data['document_id'] ?? null,
                'directorate_id' => $unit->id, 'addressed_to' => $to->id, 'subject' => $data['subject'], 'details' => $data['details'],
                'due_on' => self::dueFrom(now(), isset($data['days']) ? (int) $data['days'] : null), 'status' => AuditQueryStatus::Issued, 'raised_by' => $by->id,
            ]);
            Attachments::storeMany($files, $query, $by, 'query');
            $this->event($query, $by, 'Query issued to '.$to->name.'; reply by '.$query->due_on->format('j M Y').'.');

            return $query;
        });
        $this->log($query, $by, 'query_issued', 'Issued audit query '.$query->number.' to '.$unit->name.': '.$query->subject);
        $this->tell([$to, $unit->head], $by, 'Audit query: '.$query->subject, 'From Internal Audit. Reply by '.$query->due_on->format('l j M Y').'.',
            'internal-audit.queries.show', [$query->id], $query->number);

        return $query;
    }

    public function reply(AuditQuery $query, string $reply, ?array $files, User $by): void
    {
        if (! InternalAuditAccess::canReply($by, $query)) {
            throw new AuthorizationException('The officer queried or the head of the department replies.');
        }
        if ($query->status !== AuditQueryStatus::Issued) {
            throw ValidationException::withMessages(['reply' => 'This query is not waiting for a reply.']);
        }
        DB::transaction(function () use ($query, $reply, $files, $by) {
            $query->forceFill(['status' => AuditQueryStatus::Replied, 'reply' => $reply, 'replied_at' => now(), 'replied_by' => $by->id])->save();
            Attachments::storeMany($files, $query, $by, 'reply');
            $this->event($query, $by, 'Replied'.($query->repliedOnTime() ? '' : ' after the date').($files ? ', with '.count($files).' paper(s)' : '').'.');
        });
        $this->log($query, $by, 'query_replied', 'Replied to audit query '.$query->number);
        $this->tell(collect([$query->raiser])->merge(InternalAuditAccess::managers()), $by, 'Reply to audit query '.$query->number,
            $by->name.': '.Str::limit($reply, 200), 'internal-audit.queries.show', [$query->id], $query->number);
    }

    /** A message on an open query, from Internal Audit, the department or (once referred) the EC. */
    public function comment(AuditQuery $query, string $body, ?array $files, User $by): void
    {
        $audit = InternalAuditAccess::isAuditor($by);
        $unit = InternalAuditAccess::canReply($by, $query);
        if (! $audit && ! $unit && ! ($by->isEc() && $query->status === AuditQueryStatus::Escalated)) {
            throw new AuthorizationException('Only Internal Audit and the department queried write here.');
        }
        if (! $query->status->isOpen()) {
            throw ValidationException::withMessages(['body' => 'This query is closed.']);
        }
        DB::transaction(function () use ($query, $body, $files, $by) {
            $this->event($query, $by, $body.($files ? ' ('.count($files).' paper(s) attached)' : ''), 'comment');
            Attachments::storeMany($files, $query, $by, 'comment');
        });
        $to = $audit ? [$query->addressee, $query->directorate->head] : array_merge([$query->raiser], InternalAuditAccess::managers()->all());
        if ($query->status === AuditQueryStatus::Escalated) {
            $to = array_merge($to, [$query->raiser, $query->addressee], User::active()->get()->filter(fn (User $u) => $u->isEc())->all());
        }
        $this->tell($to, $by, 'On audit query '.$query->number, $by->name.': '.Str::limit($body, 200), 'internal-audit.queries.show', [$query->id], $query->number);
    }

    /** Not answered: query again with a new date. */
    public function requery(AuditQuery $query, string $note, User $by): void
    {
        $this->mustAudit($by);
        if ($query->status !== AuditQueryStatus::Replied) {
            throw ValidationException::withMessages(['note' => 'Only a query that has been replied to is queried again.']);
        }
        $query->forceFill(['status' => AuditQueryStatus::Issued, 'due_on' => self::dueFrom(now())])->save();
        $this->event($query, $by, 'Queried again: '.$note.' Reply by '.$query->due_on->format('j M Y').'.');
        $this->tell([$query->addressee, $query->directorate->head], $by, 'Audit query '.$query->number.' needs a further reply',
            $note.' Reply by '.$query->due_on->format('l j M Y').'.', 'internal-audit.queries.show', [$query->id], $query->number);
    }

    /** A manager refers a query to the EC: not answered, or answered in a way that needs management's decision. */
    public function escalate(AuditQuery $query, string $note, User $by): void
    {
        if (! InternalAuditAccess::isManager($by)) {
            throw new AuthorizationException('The head of Internal Audit refers queries to the Executive Chairman.');
        }
        if (! in_array($query->status, [AuditQueryStatus::Issued, AuditQueryStatus::Replied], true)) {
            throw ValidationException::withMessages(['note' => 'This query cannot be referred now.']);
        }
        $query->forceFill(['status' => AuditQueryStatus::Escalated])->save();
        $this->event($query, $by, 'Referred to the Executive Chairman: '.$note);
        $this->log($query, $by, 'query_escalated', 'Referred audit query '.$query->number.' to the EC');
        $this->tell(array_merge(User::active()->get()->filter(fn (User $u) => $u->isEc())->all(), [$query->addressee, $query->directorate->head]), $by,
            'Audit query referred to the Executive Chairman: '.$query->subject, $query->directorate->name.'. '.$note,
            'internal-audit.queries.show', [$query->id], $query->number);
    }

    public function close(AuditQuery $query, string $outcome, ?string $note, User $by): void
    {
        $this->mustAudit($by);
        if (! $query->status->isOpen()) {
            throw ValidationException::withMessages(['outcome' => 'This query is already closed.']);
        }
        if ($query->status === AuditQueryStatus::Issued && ! InternalAuditAccess::isManager($by)) {
            throw ValidationException::withMessages(['outcome' => 'The query has not been replied to. Wait for the reply, or ask the head of Internal Audit to close it.']);
        }
        if ($outcome === 'unsatisfactory' && ! $note) {
            throw ValidationException::withMessages(['note' => 'Say why the reply is unsatisfactory, and what follows (for example a finding).']);
        }
        $query->forceFill(['status' => AuditQueryStatus::Closed, 'outcome' => $outcome, 'closed_at' => now(), 'closed_by' => $by->id])->save();
        $this->event($query, $by, 'Closed: '.($outcome === 'satisfactory' ? 'reply satisfactory' : 'reply unsatisfactory').($note ? '. '.$note : '.'));
        $this->log($query, $by, 'query_closed', 'Closed audit query '.$query->number.' ('.$outcome.')');
        $this->tell([$query->addressee, $query->replier], $by, 'Audit query '.$query->number.' closed',
            ($outcome === 'satisfactory' ? 'Internal Audit is satisfied with the reply.' : 'Internal Audit found the reply unsatisfactory.').($note ? ' '.$note : ''),
            'internal-audit.queries.show', [$query->id], $query->number);
    }

    private function mustAudit(User $by): void
    {
        if (! InternalAuditAccess::isAuditor($by)) {
            throw new AuthorizationException('Only Internal Audit does this.');
        }
    }
}
