<?php

namespace App\Services\Ict;

use App\Enums\TicketCategory;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\IctAsset;
use App\Models\IctTicket;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Support\IctAccess;
use App\Support\ReferenceNumber;
use App\Support\WorkingDays;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * The ICT help desk. Anyone raises a request (an ICT officer may raise one for a caller); the ICT
 * team is told; a manager assigns it, or an officer takes it; the technician comments (some notes
 * for ICT staff only), puts it on hold, and resolves it; the requester confirms and rates the fix,
 * or says it is still not fixed. Resolved requests not confirmed in time close by themselves.
 */
class TicketService
{
    public function raise(array $data, User $by): IctTicket
    {
        $officer = IctAccess::isOfficer($by);
        $requester = $by;
        if (($data['requester_id'] ?? null) && (int) $data['requester_id'] !== $by->id) {
            if (! $officer) {
                throw new AuthorizationException('Only ICT officers raise a request for someone else.');
            }
            $requester = User::active()->find($data['requester_id']) ?? throw ValidationException::withMessages(['requester_id' => 'Choose an active member of staff.']);
        }
        $asset = null;
        if ($data['ict_asset_id'] ?? null) {
            $asset = IctAsset::active()->find($data['ict_asset_id']);
            $shared = $asset && $asset->assigned_to === null && $asset->directorate_id !== null && $asset->directorate_id === $requester->directorate_id;
            if (! $asset || (! $officer && $asset->assigned_to !== $requester->id && ! $shared)) {
                throw ValidationException::withMessages(['ict_asset_id' => 'Choose equipment issued to the person asking, or shared in their department.']);
            }
        }
        $priority = TicketPriority::from($data['priority'] ?? 'normal');
        $now = CarbonImmutable::now();

        $ticket = DB::transaction(function () use ($data, $by, $requester, $asset, $priority, $now, $officer) {
            $ticket = IctTicket::create([
                'number' => ReferenceNumber::ict('TKT'), 'requester_id' => $requester->id, 'directorate_id' => $requester->directorate_id, 'department_id' => $requester->department_id,
                'category' => TicketCategory::from($data['category']), 'priority' => $priority, 'subject' => $data['subject'], 'details' => $data['details'],
                'ict_asset_id' => $asset?->id, 'status' => TicketStatus::Open, 'due_on' => self::dueFrom($now, $priority), 'created_by' => $by->id,
            ]);
            if ($officer && ! empty($data['take'])) {
                $ticket->forceFill(['assigned_to' => $by->id, 'status' => TicketStatus::InProgress])->save();
                $this->comment($ticket, $by, 'assigned', 'Taken by '.$by->name.'.');
            }

            return $ticket;
        });
        activity('ict')->causedBy($by)->performedOn($ticket)->event('ticket_raised')
            ->log('Raised '.$ticket->number.($requester->is($by) ? '' : ' for '.$requester->name).': '.$ticket->subject);

        $team = IctAccess::team()->reject(fn ($u) => $u->is($by) || $u->is($requester));
        if ($team->isNotEmpty()) {
            Notification::send($team, $this->notice($ticket, 'New ICT request'.($priority === TicketPriority::Critical ? ' (critical)' : '').': '.$ticket->subject,
                $requester->name.', '.$ticket->unitName().'. '.$ticket->category->label().'. Due by '.$ticket->due_on->format('j M Y').'.'));
        }
        if (! $requester->is($by)) {
            $requester->notify($this->notice($ticket, 'ICT request logged for you: '.$ticket->number, $ticket->subject.'. Due by '.$ticket->due_on->format('j M Y').'.'));
        }

        return $ticket;
    }

    /** The deadline: critical requests the same working day, the others by the settings. */
    public static function dueFrom(CarbonInterface $from, TicketPriority $priority): CarbonImmutable
    {
        $days = $priority->days();
        $start = CarbonImmutable::parse($from)->startOfDay();
        if ($days === 0) {
            return WorkingDays::between($start->subDay(), $start) === 1 ? $start : CarbonImmutable::parse(WorkingDays::add($start, 1));
        }

        return CarbonImmutable::parse(WorkingDays::add($start, $days));
    }

    /** A manager assigns or reassigns to a technician; an officer may take an unassigned request. */
    public function assign(IctTicket $ticket, User $to, ?string $note, User $by): void
    {
        $this->mustBeOpen($ticket, 'assigned_to');
        $taking = $to->is($by) && IctAccess::isOfficer($by) && ! $ticket->assigned_to;
        if (! IctAccess::isManager($by) && ! $taking) {
            throw new AuthorizationException('An ICT manager assigns requests; an officer may take one nobody has.');
        }
        if (! $to->is_active || ! IctAccess::isOfficer($to)) {
            throw ValidationException::withMessages(['assigned_to' => 'Choose a member of the ICT team.']);
        }
        if ($ticket->assigned_to === $to->id) {
            throw ValidationException::withMessages(['assigned_to' => 'It is already with '.$to->name.'.']);
        }
        $ticket->forceFill(['assigned_to' => $to->id, 'status' => $ticket->status === TicketStatus::Open ? TicketStatus::InProgress : $ticket->status])->save();
        $this->comment($ticket, $by, 'assigned', ($taking ? 'Taken by ' : 'Assigned to ').$to->name.($note ? ': '.$note : '.'));
        activity('ict')->causedBy($by)->performedOn($ticket)->event('ticket_assigned')->log('Assigned '.$ticket->number.' to '.$to->name);
        if (! $to->is($by)) {
            $to->notify($this->notice($ticket, 'ICT request for you: '.$ticket->subject, $ticket->requester->name.'. Due by '.$ticket->due_on->format('j M Y').'.'.($note ? ' '.$note : '')));
        }
        if (! $ticket->requester->is($by) && ! $ticket->requester->is($to)) {
            $ticket->requester->notify($this->notice($ticket, 'Your ICT request is with '.$to->name, $ticket->number.': '.$ticket->subject));
        }
    }

    /** A comment from the requester or the ICT team; ICT staff may keep a note to themselves. */
    public function addComment(IctTicket $ticket, string $body, bool $internal, User $by): void
    {
        $officer = IctAccess::isOfficer($by);
        $requester = $ticket->requester_id === $by->id;
        if (! $officer && ! $requester) {
            throw new AuthorizationException('Only the person who asked and the ICT team comment here.');
        }
        $this->mustBeOpen($ticket, 'body');
        $internal = $internal && $officer;
        $this->comment($ticket, $by, 'comment', $body, $internal);
        if ($internal) {
            return;
        }
        if ($requester && ! $officer) {
            if ($ticket->status === TicketStatus::OnHold) {
                $ticket->forceFill(['status' => $ticket->assigned_to ? TicketStatus::InProgress : TicketStatus::Open])->save();
            }
            $to = $ticket->technician ? collect([$ticket->technician]) : IctAccess::managers();
            Notification::send($to->reject(fn ($u) => $u->is($by)), $this->notice($ticket, 'Reply on ICT request '.$ticket->number, $by->name.': '.$body));
        } elseif (! $ticket->requester->is($by)) {
            $ticket->requester->notify($this->notice($ticket, 'ICT reply on '.$ticket->number, $by->name.': '.$body));
        }
    }

    /** Waiting for parts, a vendor or the requester: stays open and on the clock. */
    public function hold(IctTicket $ticket, string $reason, User $by): void
    {
        $this->mustBeOfficer($by);
        $this->mustBeOpen($ticket, 'reason');
        $ticket->forceFill(['status' => TicketStatus::OnHold])->save();
        $this->comment($ticket, $by, 'status', 'On hold: '.$reason);
        if (! $ticket->requester->is($by)) {
            $ticket->requester->notify($this->notice($ticket, 'Your ICT request is on hold', $ticket->number.': '.$reason));
        }
    }

    /** Change the priority; the deadline is worked out again from when it was raised. */
    public function reprioritise(IctTicket $ticket, TicketPriority $priority, string $reason, User $by): void
    {
        $this->mustBeOfficer($by);
        $this->mustBeOpen($ticket, 'priority');
        if ($ticket->priority === $priority) {
            throw ValidationException::withMessages(['priority' => 'The priority is already '.mb_strtolower($priority->short()).'.']);
        }
        $old = $ticket->priority;
        $ticket->forceFill(['priority' => $priority, 'due_on' => self::dueFrom($ticket->created_at, $priority)])->save();
        $this->comment($ticket, $by, 'status', 'Priority changed from '.mb_strtolower($old->short()).' to '.mb_strtolower($priority->short()).' (due '.$ticket->due_on->format('j M Y').'): '.$reason);
    }

    public function resolve(IctTicket $ticket, string $resolution, User $by): void
    {
        $this->mustBeOfficer($by);
        $this->mustBeOpen($ticket, 'resolution');
        $ticket->forceFill([
            'status' => TicketStatus::Resolved, 'resolution' => $resolution, 'resolved_at' => now(), 'resolved_by' => $by->id, 'assigned_to' => $ticket->assigned_to ?? $by->id,
        ])->save();
        $this->comment($ticket, $by, 'status', 'Resolved: '.$resolution);
        activity('ict')->causedBy($by)->performedOn($ticket)->event('ticket_resolved')->log('Resolved '.$ticket->number.($ticket->resolvedOnTime() ? '' : ' (after the due date)'));
        if (! $ticket->requester->is($by)) {
            $ticket->requester->notify($this->notice($ticket, 'Your ICT request is resolved: '.$ticket->subject,
                'Confirm it is fixed and rate the help you got, or say it is still not fixed. '.$resolution));
        }
    }

    /** The requester confirms the fix, with a rating (1–5) if they wish. */
    public function close(IctTicket $ticket, ?int $rating, ?string $feedback, User $by): void
    {
        if ($ticket->requester_id !== $by->id) {
            throw new AuthorizationException('The person who asked confirms the fix.');
        }
        if ($ticket->status !== TicketStatus::Resolved) {
            throw ValidationException::withMessages(['rating' => 'Only a resolved request is confirmed.']);
        }
        $ticket->forceFill(['status' => TicketStatus::Closed, 'closed_at' => now(), 'rating' => $rating, 'feedback' => $feedback])->save();
        $this->comment($ticket, $by, 'status', 'Confirmed fixed'.($rating ? ' · rating '.$rating.'/5' : '').($feedback ? ': '.$feedback : '.'));
    }

    /** Still not fixed (the requester) or came back (ICT): open again with a new deadline. */
    public function reopen(IctTicket $ticket, string $reason, User $by): void
    {
        if ($ticket->requester_id !== $by->id && ! IctAccess::isOfficer($by)) {
            throw new AuthorizationException('The person who asked, or the ICT team, reopens a request.');
        }
        if ($ticket->status->isOpen()) {
            throw ValidationException::withMessages(['reason' => 'The request is still open.']);
        }
        $ticket->forceFill([
            'status' => $ticket->assigned_to ? TicketStatus::InProgress : TicketStatus::Open, 'due_on' => self::dueFrom(now(), $ticket->priority),
            'resolution' => null, 'resolved_at' => null, 'resolved_by' => null, 'closed_at' => null, 'auto_closed' => false, 'rating' => null, 'feedback' => null,
        ])->save();
        $this->comment($ticket, $by, 'status', 'Reopened: '.$reason);
        activity('ict')->causedBy($by)->performedOn($ticket)->event('ticket_reopened')->log('Reopened '.$ticket->number.': '.$reason);
        $to = $ticket->technician ? collect([$ticket->technician]) : IctAccess::managers();
        Notification::send($to->reject(fn ($u) => $u->is($by)), $this->notice($ticket, 'ICT request reopened: '.$ticket->number, $reason.' Due by '.$ticket->due_on->format('j M Y').'.'));
    }

    /** Close resolved requests the requester has not confirmed in time. @return int how many */
    public function autoClose(): int
    {
        $days = (int) Setting::get('ict_autoclose_days', 5);
        $n = 0;
        foreach (IctTicket::where('status', TicketStatus::Resolved->value)->get() as $ticket) {
            if (WorkingDays::between($ticket->resolved_at, now()) < $days) {
                continue;
            }
            $ticket->forceFill(['status' => TicketStatus::Closed, 'closed_at' => now(), 'auto_closed' => true])->save();
            $ticket->comments()->create(['user_id' => $ticket->resolved_by, 'kind' => 'status', 'body' => 'Closed: not confirmed within '.$days.' working days of the fix.']);
            $n++;
        }

        return $n;
    }

    private function comment(IctTicket $ticket, User $by, string $kind, string $body, bool $internal = false): void
    {
        $ticket->comments()->create(['user_id' => $by->id, 'kind' => $kind, 'body' => $body, 'internal' => $internal]);
    }

    private function notice(IctTicket $ticket, string $headline, string $detail): OfficeNotice
    {
        return new OfficeNotice($headline, $detail, 'ict.tickets.show', [$ticket->id], 'ICT help desk');
    }

    private function mustBeOfficer(User $by): void
    {
        if (! IctAccess::isOfficer($by)) {
            throw new AuthorizationException('Only the ICT team works on requests.');
        }
    }

    private function mustBeOpen(IctTicket $ticket, string $field): void
    {
        if (! $ticket->status->isOpen()) {
            throw ValidationException::withMessages([$field => 'This request is '.mb_strtolower($ticket->status->label()).'; reopen it first.']);
        }
    }
}
