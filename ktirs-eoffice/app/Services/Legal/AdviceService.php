<?php

namespace App\Services\Legal;

use App\Enums\AdviceKind;
use App\Enums\AdviceStatus;
use App\Models\LegalAdviceRequest;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Support\Attachments;
use App\Support\LegalAccess;
use App\Support\ReferenceNumber;
use App\Support\WorkingDays;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Requests for legal advice. Any member of staff asks, with the papers; Legal's managers are told;
 * a manager assigns it, or an officer takes it; the officer and the person asking exchange
 * messages (Legal may keep notes to itself); the officer gives the advice, with any papers. The
 * person asking may come back with a follow-up, which reopens it with a new deadline, or withdraw it.
 */
class AdviceService
{
    public function ask(array $data, User $by, ?array $files = null): LegalAdviceRequest
    {
        $urgent = ! empty($data['urgent']);
        $advice = DB::transaction(function () use ($data, $by, $urgent, $files) {
            $advice = LegalAdviceRequest::create([
                'number' => ReferenceNumber::legal('ADV'), 'kind' => AdviceKind::from($data['kind']), 'subject' => $data['subject'], 'details' => $data['details'],
                'requester_id' => $by->id, 'directorate_id' => $by->directorate_id, 'department_id' => $by->department_id, 'urgent' => $urgent,
                'due_on' => self::dueFrom(now(), $urgent), 'status' => AdviceStatus::Open, 'created_by' => $by->id,
            ]);
            Attachments::storeMany($files, $advice, $by, 'request');

            return $advice;
        });
        activity('legal')->causedBy($by)->performedOn($advice)->event('advice_requested')->log('Asked Legal for advice: '.$advice->number.' '.$advice->subject);
        $to = LegalAccess::managers()->reject(fn ($u) => $u->is($by));
        if ($to->isNotEmpty()) {
            Notification::send($to, $this->notice($advice, 'Request for legal advice'.($urgent ? ' (urgent)' : '').': '.$advice->subject,
                $by->name.', '.$advice->unitName().'. '.$advice->kind->label().'. Due by '.$advice->due_on->format('j M Y').'.'));
        }

        return $advice;
    }

    public static function dueFrom(CarbonInterface $from, bool $urgent): CarbonImmutable
    {
        $days = $urgent ? (int) Setting::get('legal_advice_urgent_days', 2) : (int) Setting::get('legal_advice_days', 10);

        return CarbonImmutable::parse(WorkingDays::add(CarbonImmutable::parse($from)->startOfDay(), $days));
    }

    /** A manager assigns or reassigns; an officer may take a request nobody has. */
    public function assign(LegalAdviceRequest $advice, User $to, ?string $note, User $by): void
    {
        $this->mustBeOpen($advice, 'assigned_to');
        $taking = $to->is($by) && LegalAccess::isOfficer($by) && ! $advice->assigned_to;
        if (! LegalAccess::isManager($by) && ! $taking) {
            throw new AuthorizationException('A legal manager assigns requests; an officer may take one nobody has.');
        }
        if (! $to->is_active || ! LegalAccess::isOfficer($to)) {
            throw ValidationException::withMessages(['assigned_to' => 'Choose a member of Legal Services.']);
        }
        if ($advice->assigned_to === $to->id) {
            throw ValidationException::withMessages(['assigned_to' => 'It is already with '.$to->name.'.']);
        }
        $advice->forceFill(['assigned_to' => $to->id, 'status' => AdviceStatus::InProgress])->save();
        $this->comment($advice, $by, 'assigned', ($taking ? 'Taken by ' : 'Assigned to ').$to->name.($note ? ': '.$note : '.'));
        if (! $to->is($by)) {
            $to->notify($this->notice($advice, 'Legal advice for you to give: '.$advice->subject, $advice->requester->name.'. Due by '.$advice->due_on->format('j M Y').'.'.($note ? ' '.$note : '')));
        }
        if (! $advice->requester->is($by) && ! $advice->requester->is($to)) {
            $advice->requester->notify($this->notice($advice, 'Your request for legal advice is with '.$to->name, $advice->number.': '.$advice->subject));
        }
    }

    /** A message between the person asking and Legal; Legal may keep a note to itself. */
    public function addComment(LegalAdviceRequest $advice, string $body, bool $internal, User $by, ?array $files = null): void
    {
        $officer = LegalAccess::isOfficer($by);
        $requester = $advice->requester_id === $by->id;
        if (! $officer && ! $requester) {
            throw new AuthorizationException('Only the person who asked and Legal Services write here.');
        }
        if ($advice->status === AdviceStatus::Withdrawn) {
            throw ValidationException::withMessages(['body' => 'The request was withdrawn.']);
        }
        $internal = $internal && $officer;
        DB::transaction(function () use ($advice, $by, $body, $internal, $files, $requester) {
            $this->comment($advice, $by, 'comment', $body.($files ? ' ('.count($files).' paper'.(count($files) === 1 ? '' : 's').' attached)' : ''), $internal);
            Attachments::storeMany($files, $advice, $by, $requester ? 'request' : ($internal ? 'internal' : 'advice'));
        });
        if ($internal) {
            return;
        }
        if ($requester && ! $officer) {
            $to = $advice->officer ? collect([$advice->officer]) : LegalAccess::managers();
            Notification::send($to->reject(fn ($u) => $u->is($by)), $this->notice($advice, 'Reply on request for advice '.$advice->number, $by->name.': '.Str::limit($body, 150)));
        } elseif (! $advice->requester->is($by)) {
            $advice->requester->notify($this->notice($advice, 'Legal Services on '.$advice->number, $by->name.': '.Str::limit($body, 150)));
        }
    }

    public function answer(LegalAdviceRequest $advice, string $text, ?array $files, User $by): void
    {
        if (! LegalAccess::isOfficer($by)) {
            throw new AuthorizationException('Only Legal Services gives advice.');
        }
        $this->mustBeOpen($advice, 'advice');
        DB::transaction(function () use ($advice, $text, $files, $by) {
            $advice->forceFill([
                'status' => AdviceStatus::Answered, 'advice' => $text, 'answered_at' => now(), 'answered_by' => $by->id, 'assigned_to' => $advice->assigned_to ?? $by->id,
            ])->save();
            $this->comment($advice, $by, 'status', 'Advice given'.($files ? ' with '.count($files).' paper'.(count($files) === 1 ? '' : 's') : '').'.');
            Attachments::storeMany($files, $advice, $by, 'advice');
        });
        activity('legal')->causedBy($by)->performedOn($advice)->event('advice_given')->log('Gave advice on '.$advice->number.($advice->answeredOnTime() ? '' : ' (after the due date)'));
        if (! $advice->requester->is($by)) {
            $advice->requester->notify($this->notice($advice, 'Legal advice given: '.$advice->subject, Str::limit($text, 200)));
        }
    }

    /** A follow-up question from the person asking, or Legal reopening it: back to work with a new deadline. */
    public function reopen(LegalAdviceRequest $advice, string $question, User $by): void
    {
        if ($advice->requester_id !== $by->id && ! LegalAccess::isOfficer($by)) {
            throw new AuthorizationException('The person who asked, or Legal Services, reopens a request.');
        }
        if ($advice->status !== AdviceStatus::Answered) {
            throw ValidationException::withMessages(['question' => 'Only a request that has been answered is reopened.']);
        }
        $advice->forceFill(['status' => $advice->assigned_to ? AdviceStatus::InProgress : AdviceStatus::Open, 'due_on' => self::dueFrom(now(), $advice->urgent)])->save();
        $this->comment($advice, $by, 'status', 'Reopened: '.$question);
        $to = $advice->officer ? collect([$advice->officer]) : LegalAccess::managers();
        Notification::send($to->filter(fn ($u) => $u->is_active)->reject(fn ($u) => $u->is($by)),
            $this->notice($advice, 'Follow-up on legal advice '.$advice->number, Str::limit($question, 150).' Due by '.$advice->due_on->format('j M Y').'.'));
    }

    public function withdraw(LegalAdviceRequest $advice, string $reason, User $by): void
    {
        if ($advice->requester_id !== $by->id && ! LegalAccess::isManager($by)) {
            throw new AuthorizationException('The person who asked, or a legal manager, withdraws a request.');
        }
        $this->mustBeOpen($advice, 'reason');
        $advice->forceFill(['status' => AdviceStatus::Withdrawn])->save();
        $this->comment($advice, $by, 'status', 'Withdrawn: '.$reason);
        $to = collect([$advice->officer, $advice->requester])->filter()->reject(fn ($u) => $u->is($by));
        if ($to->isNotEmpty()) {
            Notification::send($to, $this->notice($advice, 'Request for legal advice withdrawn: '.$advice->number, $reason));
        }
    }

    private function comment(LegalAdviceRequest $advice, User $by, string $kind, string $body, bool $internal = false): void
    {
        $advice->comments()->create(['user_id' => $by->id, 'kind' => $kind, 'body' => $body, 'internal' => $internal]);
    }

    private function notice(LegalAdviceRequest $advice, string $headline, string $detail): OfficeNotice
    {
        return new OfficeNotice($headline, $detail, 'legal.advice.show', [$advice->id], $advice->number);
    }

    private function mustBeOpen(LegalAdviceRequest $advice, string $field): void
    {
        if (! $advice->status->isOpen()) {
            throw ValidationException::withMessages([$field => 'This request is '.mb_strtolower($advice->status->label()).'.']);
        }
    }
}
