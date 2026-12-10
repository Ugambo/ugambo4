<?php

namespace App\Services\Hr;

use App\Enums\DisciplineCategory;
use App\Enums\DisciplinePenalty;
use App\Enums\DisciplineStatus;
use App\Enums\FileCategory;
use App\Enums\HistoryKind;
use App\Models\DisciplinaryCase;
use App\Models\OfficeFile;
use App\Models\Setting;
use App\Models\StaffRecord;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Services\Files\FileService;
use App\Support\Attachments;
use App\Support\DisciplineAccess;
use App\Support\ReferenceNumber;
use App\Support\WorkingDays;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * A disciplinary case from the query to the end: the reply, consideration, the panel, the decision and the
 * appeal. The outcome goes on the officer's HR record and the letter into their personal file.
 */
class DisciplineService
{
    public function __construct(private DisciplinePdf $pdf, private FileService $files) {}

    /** @param  array{category: string, subject: string, allegation: string, reply_days?: int|string|null}  $data */
    public function issue(StaffRecord $staff, array $data, User $by, array $files = []): DisciplinaryCase
    {
        if (! DisciplineAccess::canIssue($by, $staff)) {
            throw new AuthorizationException('You cannot query this officer.');
        }
        $days = max(1, (int) ($data['reply_days'] ?? 0) ?: (int) Setting::get('discipline_reply_days', 3));

        $case = DB::transaction(function () use ($staff, $data, $by, $files, $days) {
            $case = DisciplinaryCase::create([
                'number' => ReferenceNumber::disciplinaryCase(), 'staff_record_id' => $staff->id, 'user_id' => $staff->user_id,
                'directorate_id' => $staff->directorate_id, 'department_id' => $staff->department_id,
                'category' => DisciplineCategory::from($data['category']), 'subject' => trim($data['subject']), 'allegation' => trim($data['allegation']),
                'status' => DisciplineStatus::Query, 'issued_by' => $by->id, 'reply_due_on' => WorkingDays::add(today(), $days)->toDateString(),
            ]);
            Attachments::storeMany($files, $case, $by, 'query');
            $this->event($case, $by, 'Query issued: '.$case->subject.'. Reply due by '.$case->reply_due_on->format('j M Y').'.');
            $this->log($case, $by, 'case_issued', 'Issued query '.$case->number.' to '.$staff->displayName());

            return $case;
        });

        $this->tell([$case->officer], $by, 'You have been issued a query', $case->subject.'. Reply in writing by '.$case->reply_due_on->format('j M Y').'.', $case);
        $this->tell(DisciplineAccess::officers(), $by, 'Query issued to '.$staff->displayName(), $case->subject.' (by '.$by->name.').', $case);

        return $case;
    }

    /** The officer's reply, or one they gave on paper recorded by a discipline officer. */
    public function reply(DisciplinaryCase $case, string $reply, User $by, array $files = []): void
    {
        if (! DisciplineAccess::canReply($by, $case)) {
            throw new AuthorizationException('This query is not waiting for your reply.');
        }
        $own = DisciplineAccess::isSubject($by, $case);
        DB::transaction(function () use ($case, $reply, $by, $files, $own) {
            $case->forceFill(['reply' => trim($reply), 'replied_at' => now(), 'reply_recorded_by' => $own ? null : $by->id, 'status' => DisciplineStatus::Replied])->save();
            Attachments::storeMany($files, $case, $by, 'reply');
            $this->event($case, $by, $own ? 'Reply sent'.($case->reply_due_on->lt(today()) ? ', after the date given.' : '.') : 'Reply given on paper, recorded by '.$by->name.'.');
            $this->log($case, $by, 'case_replied', 'Reply to query '.$case->number);
        });
        $this->tell([$case->issuer, ...DisciplineAccess::officers()], $by, 'Reply to query: '.$case->subject, $case->staff->displayName().' has replied.', $case);
    }

    /**
     * After the reply (or once its date has passed without one): close with no further action, send for a
     * decision with the penalty proposed, or refer to a disciplinary panel.
     */
    public function consider(DisciplinaryCase $case, string $outcome, string $note, ?string $penalty, User $by): void
    {
        if (! DisciplineAccess::canConsider($by, $case)) {
            throw new AuthorizationException('This case is not waiting for you to consider it.');
        }
        $noReply = $case->status === DisciplineStatus::Query;
        $case->forceFill(['consideration' => trim($note), 'considered_by' => $by->id, 'considered_at' => now()]);

        match ($outcome) {
            'close' => $this->closeAccepted($case, $note, $by, $noReply),
            'decide' => $this->toDecision($case, DisciplinePenalty::tryFrom((string) $penalty) ?? throw ValidationException::withMessages(['penalty' => 'Choose the penalty proposed.']),
                $by, ($noReply ? 'No reply by the date given. ' : 'Reply considered. ').'Sent for a decision; proposed: ', $note),
            'panel' => $this->toPanel($case, $note, $by, $noReply),
            default => throw ValidationException::withMessages(['outcome' => 'Choose what happens next.']),
        };
    }

    private function closeAccepted(DisciplinaryCase $case, string $note, User $by, bool $noReply): void
    {
        if ($noReply) {
            throw ValidationException::withMessages(['outcome' => 'There is no reply to accept. Send the case for a decision or to a panel, or withdraw the query.']);
        }
        DB::transaction(function () use ($case, $note, $by) {
            $case->forceFill(['status' => DisciplineStatus::Closed, 'closed_at' => now()])->save();
            $this->event($case, $by, 'Reply accepted; no further action. '.$note);
            $this->record($case, $by, 'Query: '.$case->subject.' (reply accepted, no further action)', $note);
            $this->log($case, $by, 'case_closed', 'Closed '.$case->number.' with no further action');
        });
        $this->fileLetter($case, $by, 'query');
        $this->tell([$case->officer], $by, 'Your reply has been accepted', $case->subject.': no further action.', $case);
    }

    private function toDecision(DisciplinaryCase $case, DisciplinePenalty $penalty, User $by, string $lead, string $note): void
    {
        $level = DisciplineAccess::levelFor($case, $penalty);
        $decider = DisciplineAccess::deciderFor($level);
        $case->forceFill(['status' => DisciplineStatus::Decision, 'recommended_penalty' => $penalty, 'decision_level' => $level])->save();
        $this->event($case, $by, $lead.$penalty->label().'. To be decided by '.($decider?->name ?? DisciplinaryCase::levelLabel($level)).'. '.$note, true);
        $this->log($case, $by, 'case_for_decision', 'Sent '.$case->number.' for a decision');
        $this->tell([$decider], $by, 'Disciplinary case for your decision', $case->staff->displayName().': '.$case->subject.'.', $case);
    }

    private function toPanel(DisciplinaryCase $case, string $note, User $by, bool $noReply): void
    {
        $case->forceFill(['status' => DisciplineStatus::Panel])->save();
        $this->event($case, $by, ($noReply ? 'No reply by the date given. ' : 'Reply considered. ').'Referred to a disciplinary panel. '.$note, true);
        $this->event($case, $by, 'Your case has been referred to a disciplinary panel. You will be told when and where to appear.');
        $this->log($case, $by, 'case_to_panel', 'Referred '.$case->number.' to a panel');
        $this->tell(DisciplineAccess::officers(), $by, 'Set up a disciplinary panel', $case->staff->displayName().': '.$case->subject.'.', $case);
    }

    /** @param  int[]  $memberIds */
    public function setPanel(DisciplinaryCase $case, int $chairId, array $memberIds, string $hearingOn, ?string $time, string $venue, User $by): void
    {
        if (! DisciplineAccess::canSetPanel($by, $case)) {
            throw new AuthorizationException('Only a discipline officer sets up the panel.');
        }
        $ids = collect([$chairId, ...$memberIds])->map(fn ($id) => (int) $id)->unique();
        if ($case->user_id && $ids->contains($case->user_id)) {
            throw ValidationException::withMessages(['chair_id' => 'The officer cannot sit on their own panel.']);
        }
        $people = User::active()->whereIn('id', $ids->all())->get()->keyBy('id');
        $chair = $people->get($chairId) ?? throw ValidationException::withMessages(['chair_id' => 'Choose the chair of the panel.']);
        $first = ! $case->panel_chair_id;

        DB::transaction(function () use ($case, $chair, $people, $hearingOn, $time, $venue, $by, $first) {
            $case->forceFill(['panel_chair_id' => $chair->id, 'hearing_on' => $hearingOn, 'hearing_time' => $time ?: null, 'hearing_venue' => trim($venue)])->save();
            $case->panel()->sync($people->keys()->reject(fn ($id) => $id === $chair->id)->all());
            $when = $case->hearing_on->format('l j F Y').($case->hearing_time ? ' at '.$case->hearing_time : '').', '.$case->hearing_venue;
            $this->event($case, $by, ($first ? 'Panel set up: ' : 'Panel changed: ').$chair->name.' (chair)'
                .($people->count() > 1 ? ', '.$people->except($chair->id)->pluck('name')->implode(', ') : '').'. Hearing '.$when.'.', true);
            $this->event($case, $by, 'You are invited to appear before the disciplinary panel on '.$when.'. You may bring any papers and a witness.');
            $this->log($case, $by, 'panel_set', 'Set the panel for '.$case->number);
        });
        $when = $case->hearing_on->format('j M Y').($case->hearing_time ? ' at '.$case->hearing_time : '').', '.$case->hearing_venue;
        $this->tell($people->values(), $by, 'You sit on a disciplinary panel', $case->staff->displayName().': '.$case->subject.'. Hearing '.$when.'.', $case);
        $this->tell([$case->officer], $by, 'Invitation to a disciplinary hearing', $when.'. You may bring any papers and a witness.', $case);
    }

    public function panelReport(DisciplinaryCase $case, string $report, string $penalty, User $by, array $files = []): void
    {
        if (! DisciplineAccess::canReportPanel($by, $case)) {
            throw new AuthorizationException('Only the chair of the panel, or a discipline officer for it, sends the report.');
        }
        $recommended = DisciplinePenalty::tryFrom($penalty) ?? throw ValidationException::withMessages(['penalty' => 'Choose what the panel recommends.']);
        DB::transaction(function () use ($case, $report, $recommended, $by, $files) {
            $case->forceFill(['panel_report' => trim($report), 'panel_reported_by' => $by->id, 'panel_reported_at' => now()])->save();
            Attachments::storeMany($files, $case, $by, 'panel');
            $this->toDecision($case, $recommended, $by, 'Panel report sent; the panel recommends: ', '');
        });
    }

    public function decide(DisciplinaryCase $case, string $penalty, string $decision, User $by): void
    {
        if (! DisciplineAccess::canDecide($by, $case)) {
            throw new AuthorizationException('This case is not waiting for your decision.');
        }
        $p = DisciplinePenalty::tryFrom($penalty) ?? throw ValidationException::withMessages(['penalty' => 'Choose the decision.']);
        if (! $by->isEc() && DisciplineAccess::levelFor($case, $p) === 'ec') {
            // A heavier penalty than the head of Human Capital Management may impose: it goes to the EC with their recommendation.
            $this->toDecision($case, $p, $by, 'The head of Human Capital Management recommends: ', trim($decision));

            return;
        }
        $final = $p === DisciplinePenalty::None;
        DB::transaction(function () use ($case, $p, $decision, $by, $final) {
            $case->forceFill([
                'penalty' => $p, 'decision' => trim($decision), 'decided_by' => $by->id, 'decided_at' => now(),
                'status' => $final ? DisciplineStatus::Closed : DisciplineStatus::Decided, 'closed_at' => $final ? now() : null,
                'appeal_due_on' => $final ? null : WorkingDays::add(today(), (int) Setting::get('discipline_appeal_days', 10))->toDateString(),
            ])->save();
            $this->event($case, $by, 'Decided: '.$p->label().'. '.trim($decision).($final ? '' : ' Any appeal to the EC by '.$case->appeal_due_on->format('j M Y').'.'));
            if ($p->changesStatus()) {
                $this->event($case, $by, 'HR to change '.$case->staff->displayName().'\'s status on the staff record.', true);
            }
            $this->record($case, $by, 'Disciplinary case: '.$case->subject.': '.$p->label(), trim($decision));
            $this->log($case, $by, 'case_decided', 'Decided '.$case->number.': '.$p->label());
        });
        $this->fileLetter($case, $by, 'decision');
        $this->tell([$case->officer], $by, 'Decision on your disciplinary case', $p->label().($final ? '.' : '. You may appeal to the EC by '.$case->appeal_due_on->format('j M Y').'.'), $case);
        $this->tell([$case->issuer, ...DisciplineAccess::officers()], $by, 'Disciplinary case decided', $case->staff->displayName().': '.$p->label().'.', $case);
    }

    /** The officer appeals to the EC within the time allowed (or a discipline officer records an appeal given on paper). */
    public function appeal(DisciplinaryCase $case, string $appeal, User $by, array $files = []): void
    {
        if (! DisciplineAccess::canAppeal($by, $case)) {
            throw new AuthorizationException('This decision can no longer be appealed.');
        }
        $own = DisciplineAccess::isSubject($by, $case);
        DB::transaction(function () use ($case, $appeal, $by, $files, $own) {
            $case->forceFill(['appeal' => trim($appeal), 'appealed_at' => now(), 'status' => DisciplineStatus::Appeal])->save();
            Attachments::storeMany($files, $case, $by, 'appeal');
            $this->event($case, $by, $own ? 'Appeal to the Executive Chairman sent.' : 'Appeal given on paper, recorded by '.$by->name.'.');
            $this->log($case, $by, 'case_appealed', 'Appeal on '.$case->number);
        });
        $this->tell([DisciplineAccess::deciderFor('ec')], $by, 'Appeal on a disciplinary decision', $case->staff->displayName().': '.$case->subject.'.', $case);
        $this->tell(DisciplineAccess::officers(), $by, 'Appeal received', $case->staff->displayName().' has appealed.', $case);
    }

    public function decideAppeal(DisciplinaryCase $case, string $outcome, ?string $penalty, string $note, User $by): void
    {
        if (! DisciplineAccess::canDecideAppeal($by, $case)) {
            throw new AuthorizationException('Only the Executive Chairman decides an appeal.');
        }
        if (! array_key_exists($outcome, DisciplinaryCase::APPEAL_OUTCOMES)) {
            throw ValidationException::withMessages(['outcome' => 'Choose the outcome of the appeal.']);
        }
        $new = $outcome === 'varied' ? (DisciplinePenalty::tryFrom((string) $penalty) ?? throw ValidationException::withMessages(['penalty' => 'Choose the new penalty.'])) : null;
        if ($new && $new === $case->penalty) {
            throw ValidationException::withMessages(['penalty' => 'That is the penalty already decided. Uphold the decision instead.']);
        }
        DB::transaction(function () use ($case, $outcome, $new, $note, $by) {
            $case->forceFill(['appeal_outcome' => $outcome, 'appeal_penalty' => $new, 'appeal_decision' => trim($note), 'appeal_decided_by' => $by->id,
                'appeal_decided_at' => now(), 'status' => DisciplineStatus::Closed, 'closed_at' => now()])->save();
            $label = DisciplinaryCase::APPEAL_OUTCOMES[$outcome].($new ? ': '.$new->label() : '');
            $this->event($case, $by, 'Appeal decided: '.$label.'. '.trim($note));
            if ($outcome !== 'upheld') {
                $this->record($case, $by, 'Appeal on '.$case->subject.': '.$label, trim($note));
                if ($case->penalty?->changesStatus()) {
                    $this->event($case, $by, 'HR to review '.$case->staff->displayName().'\'s status on the staff record.', true);
                }
            }
            $this->log($case, $by, 'appeal_decided', 'Appeal on '.$case->number.': '.$label);
        });
        $this->fileLetter($case, $by, 'appeal');
        $this->tell([$case->officer], $by, 'Decision on your appeal', DisciplinaryCase::APPEAL_OUTCOMES[$outcome].($new ? ': '.$new->label() : '').'.', $case);
        $this->tell([$case->decider, ...DisciplineAccess::officers()], $by, 'Appeal decided', $case->staff->displayName().': '.DisciplinaryCase::APPEAL_OUTCOMES[$outcome].'.', $case);
    }

    /** The time to appeal has passed: the case is closed (the scheduled reminders do this each morning). */
    public function closeUnappealed(DisciplinaryCase $case): bool
    {
        if ($case->status !== DisciplineStatus::Decided || ! $case->appeal_due_on || ! $case->appeal_due_on->lt(today())) {
            return false;
        }
        $case->forceFill(['status' => DisciplineStatus::Closed, 'closed_at' => now()])->save();
        $case->events()->create(['user_id' => null, 'kind' => 'status', 'internal' => false, 'body' => 'No appeal by '.$case->appeal_due_on->format('j M Y').'; the case is closed.']);

        return true;
    }

    public function withdraw(DisciplinaryCase $case, string $note, User $by): void
    {
        if (! DisciplineAccess::canWithdraw($by, $case)) {
            throw new AuthorizationException('You cannot withdraw this query.');
        }
        $case->forceFill(['status' => DisciplineStatus::Withdrawn, 'closed_at' => now()])->save();
        $this->event($case, $by, 'Query withdrawn. '.trim($note));
        $this->log($case, $by, 'case_withdrawn', 'Withdrew '.$case->number);
        $this->tell([$case->officer], $by, 'Query withdrawn', $case->subject.'.', $case);
    }

    /** A note on the case. Notes by anyone but the officer are internal: the officer does not see them. */
    public function comment(DisciplinaryCase $case, string $body, User $by, array $files = []): void
    {
        if (! DisciplineAccess::canSee($by, $case) || ! $case->status->isOpen()) {
            throw new AuthorizationException('You cannot write on this case.');
        }
        $own = DisciplineAccess::isSubject($by, $case);
        DB::transaction(function () use ($case, $body, $by, $files, $own) {
            $case->events()->create(['user_id' => $by->id, 'kind' => 'comment', 'internal' => ! $own, 'body' => trim($body)]);
            Attachments::storeMany($files, $case, $by, $own ? 'reply' : 'note');
        });
        if ($own) {
            $this->tell(DisciplineAccess::officers(), $by, 'Message on a disciplinary case', $case->staff->displayName().' wrote on '.$case->number.'.', $case);
        }
    }

    // Shared

    private function record(DisciplinaryCase $case, User $by, string $title, ?string $details): void
    {
        $case->staff?->history()->create([
            'kind' => HistoryKind::Discipline, 'event_date' => today()->toDateString(), 'title' => mb_substr($title, 0, 200),
            'details' => $details ? mb_substr($details, 0, 3000) : null, 'reference' => $case->number, 'recorded_by' => $by->id,
        ]);
    }

    /** The letter goes into the officer's personal file, when one is open. */
    private function fileLetter(DisciplinaryCase $case, User $by, string $kind): void
    {
        $file = OfficeFile::where('staff_record_id', $case->staff_record_id)->where('category', FileCategory::Personal->value)
            ->where('status', OfficeFile::OPEN)->orderBy('id')->first();
        if (! $file) {
            return;
        }
        [$title, $bytes] = [$this->pdf->title($case->fresh(), $kind), $this->pdf->bytes($case->fresh(), $kind)];
        $this->files->filePdf($file, $title, $case->number, today()->toDateString(), $bytes, str_replace('/', '-', $case->number).'-'.$kind.'.pdf', $by);
        $this->event($case, $by, $title.' filed in '.$file->file_number.'.', true);
    }

    private function event(DisciplinaryCase $case, ?User $by, string $body, bool $internal = false): void
    {
        $case->events()->create(['user_id' => $by?->id, 'kind' => 'status', 'internal' => $internal, 'body' => trim($body)]);
    }

    private function log(DisciplinaryCase $case, User $by, string $event, string $text): void
    {
        activity('discipline')->causedBy($by)->performedOn($case)->event($event)
            ->withProperties(['number' => $case->number, 'ip' => request()?->ip()])->log($text);
    }

    /** Tells each active person once, never the one who acted. */
    private function tell(iterable $users, User $by, string $headline, string $detail, DisciplinaryCase $case): void
    {
        $to = Collection::make($users)->filter(fn ($u) => $u && $u->is_active && ! $u->is($by))->unique('id');
        if ($to->isNotEmpty()) {
            Notification::send($to, new OfficeNotice($headline, $detail, 'hr.discipline.show', [$case->id], $case->number));
        }
    }
}
