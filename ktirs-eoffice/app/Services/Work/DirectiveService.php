<?php

namespace App\Services\Work;

use App\Enums\AssignmentStatus;
use App\Enums\DirectiveStatus;
use App\Enums\Urgency;
use App\Models\Directive;
use App\Models\DirectiveAssignment;
use App\Models\DirectiveUpdate;
use App\Models\Setting;
use App\Models\Task;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Support\Attachments;
use App\Support\DirectiveAccess;
use App\Support\ReferenceNumber;
use App\Support\WorkingDays;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Directives: issued to named officers, acknowledged, worked on and reported done by each, accepted or returned
 * by the issuer (or whoever acts for them). The directive is completed when every part is accepted; the issuer
 * may close it early or withdraw it.
 */
class DirectiveService
{
    public function __construct(private TaskService $tasks) {}

    public static function suggestedDue(Urgency $urgency): Carbon
    {
        $days = $urgency === Urgency::Normal ? (int) Setting::get('directive_days', 10) : (int) Setting::get('directive_urgent_days', 3);

        return Carbon::parse(WorkingDays::add(today(), $days)->toDateString());
    }

    /**
     * @param  array{subject: string, instruction: string, urgency: string, due_on: string, document_id?: int|null}  $data
     * @param  int[]  $to
     */
    public function issue(User $issuer, array $data, array $to, array $papers, User $by): Directive
    {
        if (! $by->is($issuer) && ! $by->canActFor($issuer)) {
            throw new AuthorizationException('You do not act for this officer.');
        }
        if (! DirectiveAccess::issues($issuer)) {
            throw new AuthorizationException('Only the EC, EDs, Directors and heads of units give directives.');
        }
        $people = $this->recipients($issuer, $to);
        if (Carbon::parse($data['due_on'])->lt(today())) {
            throw ValidationException::withMessages(['due_on' => 'The due date cannot be in the past.']);
        }

        $directive = DB::transaction(function () use ($issuer, $data, $people, $papers, $by) {
            $directive = Directive::create([
                'number' => ReferenceNumber::directive($issuer), 'subject' => trim($data['subject']), 'instruction' => trim($data['instruction']),
                'issued_by' => $issuer->id, 'recorded_by' => $by->id, 'urgency' => $data['urgency'], 'due_on' => $data['due_on'],
                'status' => DirectiveStatus::Open, 'document_id' => $data['document_id'] ?? null,
            ]);
            foreach ($people as $p) {
                $directive->assignments()->create(['user_id' => $p->id, 'status' => AssignmentStatus::Assigned, 'progress' => 0]);
            }
            Attachments::storeMany($papers, $directive, $by);
            $this->log($directive, null, $by, 'issued', $by->is($issuer) ? null : 'Recorded by '.$by->name.' for '.$issuer->name);
            activity('directives')->causedBy($by)->performedOn($directive)->event('issued')
                ->withProperties(['to' => $people->pluck('name')->all()])->log('Issued directive '.$directive->number);

            return $directive;
        });
        $this->tell($people, $directive, 'New directive from '.$issuer->name, $directive->subject.'. Due '.$directive->due_on->format('j M').'.');

        return $directive;
    }

    /** Adds officers to an open directive. */
    public function addOfficers(Directive $directive, array $to, User $by): void
    {
        $this->mustManage($directive, $by);
        $people = $this->recipients($directive->issuer, $to)->reject(fn ($u) => $directive->assignments->contains('user_id', $u->id));
        if ($people->isEmpty()) {
            throw ValidationException::withMessages(['to' => 'They already have this directive.']);
        }
        DB::transaction(function () use ($directive, $people, $by) {
            foreach ($people as $p) {
                $a = $directive->assignments()->create(['user_id' => $p->id, 'status' => AssignmentStatus::Assigned, 'progress' => 0]);
                $this->log($directive, $a, $by, 'added', $p->name);
            }
        });
        $this->tell($people, $directive, 'New directive from '.$directive->issuer->name, $directive->subject.'. Due '.$directive->due_on->format('j M').'.');
    }

    public function acknowledge(DirectiveAssignment $a, User $by): void
    {
        $this->mustBeOfficer($a, $by);
        if ($a->status === AssignmentStatus::Assigned) {
            $a->forceFill(['status' => AssignmentStatus::Acknowledged, 'acknowledged_at' => now()])->save();
            $this->log($a->directive, $a, $by, 'acknowledged');
        }
    }

    /** The officer records progress (and a note), or reports their part done with evidence. */
    public function report(DirectiveAssignment $a, int $progress, ?string $note, bool $done, array $evidence, User $by): void
    {
        $this->mustBeOfficer($a, $by);
        if (! $a->status->isWorking()) {
            throw ValidationException::withMessages(['progress' => 'This part is no longer with you.']);
        }
        if ($done && ! trim((string) $note)) {
            throw ValidationException::withMessages(['note' => 'Say what was done.']);
        }
        DB::transaction(function () use ($a, $progress, $note, $done, $evidence, $by) {
            $a->forceFill([
                'status' => $done ? AssignmentStatus::Submitted : AssignmentStatus::InProgress,
                'progress' => $done ? 100 : max(0, min(99, $progress)),
                'acknowledged_at' => $a->acknowledged_at ?? now(),
                'submitted_at' => $done ? now() : $a->submitted_at,
                'response' => $done ? trim((string) $note) : $a->response,
            ])->save();
            $update = $this->log($a->directive, $a, $by, $done ? 'submitted' : 'progress', $note ? trim($note) : null, $done ? 100 : $a->progress);
            Attachments::storeMany($evidence, $update, $by);
        });
        $issuer = $a->directive->issuer;
        if ($done && $issuer?->is_active) {
            Notification::send($issuer, new OfficeNotice('Directive reported done', $a->user->name.': '.$a->directive->subject.'.', 'directives.show', ['directive' => $a->directive_id], $a->directive->number));
        }
    }

    /** The issuer accepts the work reported done, or returns it with a note. */
    public function review(DirectiveAssignment $a, bool $accept, ?string $note, User $by): void
    {
        $this->mustManage($a->directive, $by);
        if ($a->status !== AssignmentStatus::Submitted) {
            throw ValidationException::withMessages(['note' => 'Nothing to review: the officer has not reported this done.']);
        }
        if (! $accept && ! trim((string) $note)) {
            throw ValidationException::withMessages(['note' => 'Say what more is needed.']);
        }
        DB::transaction(function () use ($a, $accept, $note, $by) {
            $a->forceFill($accept
                ? ['status' => AssignmentStatus::Completed, 'completed_at' => now(), 'accepted_by' => $by->id]
                : ['status' => AssignmentStatus::InProgress, 'progress' => 90, 'submitted_at' => null])->save();
            $this->log($a->directive, $a, $by, $accept ? 'accepted' : 'returned', $note ? trim($note) : null);
            $this->completeIfDone($a->directive->fresh('assignments'), $by);
        });
        if ($a->user?->is_active) {
            Notification::send($a->user, new OfficeNotice($accept ? 'Directive: your work accepted' : 'Directive returned for more work',
                $a->directive->subject.($note ? ': '.$note : '.'), 'directives.show', ['directive' => $a->directive_id], $a->directive->number));
        }
    }

    /** A note on the directive from the issuer or an officer. */
    public function note(Directive $directive, string $body, array $papers, User $by): void
    {
        $a = $directive->assignments->first(fn ($x) => $x->user_id === $by->id || ($x->user && $by->canActFor($x->user)));
        if (! DirectiveAccess::manages($by, $directive) && ! $a) {
            throw new AuthorizationException('Only the issuer and the officers can write on this directive.');
        }
        $update = $this->log($directive, $a, $by, 'note', trim($body));
        Attachments::storeMany($papers, $update, $by);
        $others = $directive->assignments->map->user->push($directive->issuer)->filter()->reject(fn ($u) => $u->is($by) || ! $u->is_active)->unique('id');
        $this->tell($others, $directive, 'Note on a directive', $by->name.': '.Str::limit($body, 120));
    }

    public function changeDue(Directive $directive, string $due, User $by): void
    {
        $this->mustManage($directive, $by);
        $this->mustBeOpen($directive);
        $old = $directive->due_on->format('j M');
        $directive->update(['due_on' => $due]);
        $this->log($directive, null, $by, 'extended', 'From '.$old.' to '.$directive->due_on->format('j M Y'));
        $this->tell($directive->assignments->filter(fn ($a) => $a->status->isWorking())->map->user, $directive, 'Directive due date changed', $directive->subject.': now due '.$directive->due_on->format('j M').'.');
    }

    /** Closes an open directive before every part is accepted (the rest are closed), or withdraws it. */
    public function close(Directive $directive, bool $withdraw, string $note, User $by): void
    {
        $this->mustManage($directive, $by);
        $this->mustBeOpen($directive);
        DB::transaction(function () use ($directive, $withdraw, $note, $by) {
            $directive->forceFill(['status' => $withdraw ? DirectiveStatus::Withdrawn : DirectiveStatus::Closed, 'closed_at' => now(), 'closed_by' => $by->id, 'closing_note' => trim($note)])->save();
            $directive->assignments()->whereNotIn('status', [AssignmentStatus::Completed->value])->update(['status' => AssignmentStatus::Closed->value]);
            $this->log($directive, null, $by, $withdraw ? 'withdrawn' : 'closed', trim($note));
        });
        $this->tell($directive->assignments->map->user, $directive, $withdraw ? 'Directive withdrawn' : 'Directive closed', $directive->subject.': '.$note);
    }

    /** The officer passes their part on to someone under them as a task. */
    public function delegate(DirectiveAssignment $a, User $to, array $data, User $by): Task
    {
        $this->mustBeOfficer($a, $by);
        if (! $a->status->isWorking()) {
            throw ValidationException::withMessages(['assigned_to' => 'This part is no longer with you.']);
        }
        $officer = $a->user;
        $task = $this->tasks->create($officer, $to, $data + ['directive_assignment_id' => $a->id, 'document_id' => $a->directive->document_id], [], $by);
        if (in_array($a->status, [AssignmentStatus::Assigned, AssignmentStatus::Acknowledged], true)) {
            $a->forceFill(['status' => AssignmentStatus::InProgress, 'acknowledged_at' => $a->acknowledged_at ?? now()])->save();
        }
        $this->log($a->directive, $a, $by, 'delegated', 'Task '.$task->number.' to '.$to->name);

        return $task;
    }

    private function completeIfDone(Directive $directive, User $by): void
    {
        if ($directive->status->isOpen() && $directive->assignments->every(fn ($a) => $a->status === AssignmentStatus::Completed)) {
            $directive->forceFill(['status' => DirectiveStatus::Completed, 'closed_at' => now(), 'closed_by' => $by->id])->save();
        }
    }

    /** @return Collection<int, User> */
    private function recipients(User $issuer, array $ids): Collection
    {
        $people = User::active()->whereIn('id', array_unique(array_map('intval', $ids)))->get();
        if ($people->isEmpty()) {
            throw ValidationException::withMessages(['to' => 'Choose at least one officer.']);
        }
        $outside = $people->reject(fn (User $u) => DirectiveAccess::canDirect($issuer, $u));
        if ($outside->isNotEmpty()) {
            throw ValidationException::withMessages(['to' => $outside->pluck('name')->join(', ').' '.($outside->count() > 1 ? 'are' : 'is').' not under '.$issuer->name.'.']);
        }

        return $people;
    }

    private function log(Directive $directive, ?DirectiveAssignment $a, User $by, string $kind, ?string $body = null, ?int $progress = null): DirectiveUpdate
    {
        return $directive->updates()->create(['directive_assignment_id' => $a?->id, 'user_id' => $by->id, 'kind' => $kind, 'body' => $body, 'progress' => $progress]);
    }

    private function tell(Collection $people, Directive $directive, string $headline, string $detail): void
    {
        $people = $people->filter(fn ($u) => $u?->is_active)->unique('id');
        if ($people->isNotEmpty()) {
            Notification::send($people, new OfficeNotice($headline, $detail, 'directives.show', ['directive' => $directive->id], $directive->number,
                sms: $directive->urgency === Urgency::VeryUrgent && $headline !== 'Note on a directive'));
        }
    }

    private function mustManage(Directive $directive, User $by): void
    {
        if (! DirectiveAccess::manages($by, $directive)) {
            throw new AuthorizationException('Only the officer who gave the directive (or whoever acts for them) can do this.');
        }
    }

    private function mustBeOfficer(DirectiveAssignment $a, User $by): void
    {
        if ($a->user_id !== $by->id && ! ($a->user && $by->canActFor($a->user))) {
            throw new AuthorizationException('This part of the directive is not yours.');
        }
        $this->mustBeOpen($a->directive);
    }

    private function mustBeOpen(Directive $directive): void
    {
        if (! $directive->status->isOpen()) {
            throw ValidationException::withMessages(['directive' => 'This directive is '.mb_strtolower($directive->status->label()).'.']);
        }
    }
}
