<?php

namespace App\Services\Audit;

use App\Enums\PaperStatus;
use App\Models\AuditCase;
use App\Models\AuditEngagement;
use App\Models\Setting;
use App\Models\User;
use App\Models\WorkingPaper;
use App\Notifications\OfficeNotice;
use App\Support\Attachments;
use App\Support\WorkingPaperAccess;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Working papers on internal audits and tax audit cases. An auditor on the team drafts a paper
 * (WP-01, WP-02… within the audit) with its schedules attached and sends it for review; the lead or
 * a manager, never the preparer, reviews it or returns it with what is missing. A reviewed paper is
 * locked. While the setting is on, an internal audit's report, or a tax audit's findings, cannot go
 * out until every paper on it is reviewed.
 */
class WorkingPaperService
{
    /** @param array{title: string, objective?: ?string, work_done: string, results?: ?string, conclusion?: ?string} $data */
    public function create(Model $owner, array $data, ?array $files, User $by): WorkingPaper
    {
        if (! WorkingPaperAccess::canWrite($by, $owner)) {
            throw new AuthorizationException('Only the audit team adds working papers, while the audit is open.');
        }
        $paper = DB::transaction(function () use ($owner, $data, $files, $by) {
            $paper = $owner->papers()->create($this->fields($data) + [
                'reference' => $this->nextReference($owner), 'status' => PaperStatus::Draft, 'prepared_by' => $by->id,
            ]);
            Attachments::storeMany($files, $paper, $by, 'paper');

            return $paper;
        });
        $this->trail($owner, $by, 'Working paper '.$paper->reference.' started.');
        $this->log($paper, $by, 'paper_created', 'Started working paper '.$paper->fullReference());

        return $paper;
    }

    public function update(WorkingPaper $paper, array $data, ?array $files, User $by): void
    {
        if (! WorkingPaperAccess::canEdit($by, $paper)) {
            throw new AuthorizationException('Only the preparer changes a working paper, until it is sent for review.');
        }
        DB::transaction(function () use ($paper, $data, $files, $by) {
            $paper->update($this->fields($data));
            Attachments::storeMany($files, $paper, $by, 'paper');
        });
        $this->log($paper, $by, 'paper_changed', 'Changed working paper '.$paper->fullReference());
    }

    public function submit(WorkingPaper $paper, User $by): void
    {
        if (! WorkingPaperAccess::canEdit($by, $paper)) {
            throw new AuthorizationException('Only the preparer sends a working paper for review.');
        }
        if (! $paper->conclusion) {
            throw ValidationException::withMessages(['conclusion' => 'Write the conclusion before sending the paper for review.']);
        }
        $paper->forceFill(['status' => PaperStatus::ForReview, 'submitted_at' => now()])->save();
        $owner = $paper->workable;
        $this->trail($owner, $by, 'Working paper '.$paper->reference.' sent for review.');
        $this->log($paper, $by, 'paper_submitted', 'Sent working paper '.$paper->fullReference().' for review');
        $this->tell(WorkingPaperAccess::reviewers($owner), $by, 'Working paper to review: '.$paper->reference.' '.$paper->title,
            'Prepared by '.$by->name.' on '.$owner->number.'.', 'working-papers.show', [$paper->id], $owner->number);
    }

    /** The reviewer signs the paper off (locking it), or returns it saying what is missing. */
    public function review(WorkingPaper $paper, bool $approve, ?string $note, User $by): void
    {
        if (! WorkingPaperAccess::canReview($by, $paper)) {
            throw new AuthorizationException('The audit\'s lead or a manager reviews working papers, and never their own.');
        }
        if ($paper->status !== PaperStatus::ForReview) {
            throw ValidationException::withMessages(['review_note' => 'This paper is not waiting for review.']);
        }
        if (! $approve && ! $note) {
            throw ValidationException::withMessages(['review_note' => 'Say what is missing or needs more work.']);
        }
        $paper->forceFill([
            'status' => $approve ? PaperStatus::Reviewed : PaperStatus::Returned, 'reviewed_by' => $by->id, 'reviewed_at' => now(), 'review_note' => $note,
        ])->save();
        $owner = $paper->workable;
        $this->trail($owner, $by, 'Working paper '.$paper->reference.($approve ? ' reviewed.' : ' returned to the preparer.'));
        $this->log($paper, $by, $approve ? 'paper_reviewed' : 'paper_returned', ($approve ? 'Reviewed' : 'Returned').' working paper '.$paper->fullReference());
        $this->tell([$paper->preparer], $by, 'Working paper '.$paper->reference.($approve ? ' reviewed' : ' returned to you'),
            $note ?: 'Reviewed by '.$by->name.'.', 'working-papers.show', [$paper->id], $owner->number);
    }

    /** Stops an internal audit report, or tax audit findings, going out while papers are not reviewed. */
    public static function mustAllBeReviewed(Model $owner, string $field): void
    {
        $setting = $owner instanceof AuditEngagement ? 'internal_audit_papers_reviewed' : 'tax_audit_papers_reviewed';
        if ((string) Setting::get($setting, '1') !== '1') {
            return;
        }
        $waiting = $owner->papers()->where('status', '!=', PaperStatus::Reviewed->value)->pluck('reference');
        if ($waiting->isNotEmpty()) {
            throw ValidationException::withMessages([$field => 'Working paper(s) '.$waiting->join(', ').' are not yet reviewed. Have them reviewed first.']);
        }
    }

    private function fields(array $data): array
    {
        return collect($data)->only(['title', 'objective', 'work_done', 'results', 'conclusion'])
            ->map(fn ($v) => is_string($v) ? (trim($v) === '' ? null : trim($v)) : $v)->all();
    }

    private function nextReference(Model $owner): string
    {
        $n = $owner->papers()->count() + 1;
        do {
            $ref = 'WP-'.str_pad((string) $n++, 2, '0', STR_PAD_LEFT);
        } while ($owner->papers()->where('reference', $ref)->exists());

        return $ref;
    }

    /** A line on the audit's own record: the reference only, since the audited department reads that record. */
    private function trail(Model $owner, User $by, string $text): void
    {
        if ($owner instanceof AuditEngagement) {
            $owner->events()->create(['user_id' => $by->id, 'kind' => 'note', 'body' => $text]);
        } elseif ($owner instanceof AuditCase) {
            $owner->events()->create(['kind' => 'papers', 'happened_on' => today(), 'note' => $text, 'user_id' => $by->id]);
        }
    }

    private function log(WorkingPaper $paper, User $by, string $event, string $text): void
    {
        activity($paper->isInternal() ? 'internal_audit' : 'tax_audit')->causedBy($by)->performedOn($paper)->event($event)
            ->withProperties(['number' => $paper->workable?->number, 'paper' => $paper->reference, 'ip' => request()?->ip()])->log($text);
    }

    private function tell(iterable $users, User $by, string $headline, string $detail, string $route, array $params, ?string $reference): void
    {
        $to = collect($users)->filter(fn ($u) => $u && $u->is_active && ! $u->is($by))->unique('id');
        if ($to->isNotEmpty()) {
            Notification::send($to, new OfficeNotice($headline, $detail, $route, $params, $reference));
        }
    }
}
