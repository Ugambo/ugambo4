<?php

namespace App\Services\Meetings;

use App\Enums\MeetingStatus;
use App\Models\AgendaItem;
use App\Models\Committee;
use App\Models\Meeting;
use App\Models\MeetingAction;
use App\Models\MeetingAttendee;
use App\Models\OfficeFile;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Services\Files\FileService;
use App\Support\Attachments;
use App\Support\MeetingAccess;
use App\Support\ReferenceNumber;
use App\Support\WorkingDays;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Meetings from notice to follow-up. The secretary (or the chair) prepares the agenda, members may
 * propose items, the notice goes to everyone on the list; after the meeting the secretary records who
 * attended, the minutes and decisions of each item and the action points, and sends the minutes to
 * whoever chaired. Once approved, the minutes go into the committee's file and everyone is told; each
 * owner is told of their action points, which are followed up until done.
 */
class MeetingService
{
    public const AOB = 'Any other business';

    public function __construct(private FileService $files, private MeetingPdf $pdf) {}

    // ---- Committees ----

    public function saveCommittee(?Committee $committee, array $data, array $memberIds, User $by): Committee
    {
        foreach (['chair_id' => 'chair', 'secretary_id' => 'secretary'] as $field => $what) {
            if (! User::whereKey($data[$field])->where('is_active', true)->exists()) {
                throw ValidationException::withMessages([$field => 'Choose an active member of staff as the '.$what.'.']);
            }
        }
        $memberIds = User::whereIn('id', $memberIds)->where('is_active', true)->pluck('id')->diff([$data['chair_id'], $data['secretary_id']])->values();

        return DB::transaction(function () use ($committee, $data, $memberIds, $by) {
            $attributes = [
                'name' => $data['name'], 'code' => Str::upper($data['code']), 'description' => $data['description'] ?? null,
                'chair_id' => $data['chair_id'], 'secretary_id' => $data['secretary_id'], 'file_id' => $data['file_id'] ?? null,
            ];
            if ($committee) {
                $committee->update($attributes + ['is_active' => ! empty($data['is_active'])]);
            } else {
                $committee = Committee::create($attributes + ['is_active' => true, 'created_by' => $by->id]);
            }
            $committee->members()->sync($memberIds);
            activity('meetings')->causedBy($by)->performedOn($committee)->event('committee_saved')
                ->withProperties(['members' => $memberIds->count()])->log('Saved the committee '.$committee->name);

            return $committee;
        });
    }

    // ---- Calling a meeting ----

    public function create(Committee $committee, array $data, User $by): Meeting
    {
        if (! $committee->runs($by)) {
            throw new AuthorizationException('The chair or the secretary calls a meeting of '.$committee->name.'.');
        }
        if (! $committee->is_active) {
            throw ValidationException::withMessages(['committee_id' => $committee->name.' no longer meets.']);
        }

        return DB::transaction(function () use ($committee, $data, $by) {
            $meeting = Meeting::create([
                'number' => ReferenceNumber::meeting($committee->code), 'committee_id' => $committee->id,
                'title' => ($data['title'] ?? null) ?: $committee->name.' meeting', 'starts_at' => $data['starts_at'], 'venue' => $data['venue'],
                'status' => MeetingStatus::Draft, 'chaired_by' => $committee->chair_id, 'created_by' => $by->id,
            ]);
            foreach ($committee->everyoneIds() as $id) {
                $meeting->attendees()->create(['user_id' => $id, 'role' => 'member']);
            }
            $position = 1;
            if ($previous = $meeting->previous()) {
                $meeting->allItems()->create(['position' => $position++, 'title' => 'Confirmation of the minutes of the last meeting ('.$previous->starts_at->format('j M Y').')']);
                $meeting->allItems()->create(['position' => $position++, 'title' => 'Matters arising']);
            }
            $meeting->allItems()->create(['position' => 999, 'title' => self::AOB]);
            activity('meetings')->causedBy($by)->performedOn($meeting)->event('meeting_created')->log('Prepared '.$meeting->number.' for '.$meeting->starts_at->format('j M Y'));

            return $meeting;
        });
    }

    public function update(Meeting $meeting, array $data, User $by): void
    {
        $this->mustRun($meeting, $by);
        $this->mustBe($meeting, [MeetingStatus::Draft, MeetingStatus::Called], 'starts_at', 'Its date and place can no longer change.');
        $moved = $meeting->status === MeetingStatus::Called
            && (! $meeting->starts_at->eq(Carbon::parse($data['starts_at'])) || $meeting->venue !== $data['venue']);
        $meeting->update(['title' => ($data['title'] ?? null) ?: $meeting->title, 'starts_at' => $data['starts_at'], 'venue' => $data['venue']]);
        if ($moved) {
            activity('meetings')->causedBy($by)->performedOn($meeting)->event('meeting_moved')->log('Moved '.$meeting->number.' to '.$meeting->when());
            $this->tell($meeting, $this->attendeeUsers($meeting, $by), 'Meeting moved: '.$meeting->committee->name, 'Now '.$meeting->when().'.');
        }
    }

    /** The secretary adds an item; a member proposes one, for the secretary to accept or decline. */
    public function addItem(Meeting $meeting, array $data, ?array $papers, User $by): AgendaItem
    {
        $runs = MeetingAccess::runs($by, $meeting);
        if (! $runs && ! MeetingAccess::canSeeMeeting($by, $meeting)) {
            throw new AuthorizationException('Only those on the meeting\'s list propose items.');
        }
        $this->mustBe($meeting, $runs ? [MeetingStatus::Draft, MeetingStatus::Called, MeetingStatus::Held] : [MeetingStatus::Draft, MeetingStatus::Called], 'title',
            'Items can no longer be added to this meeting.');
        if (! $runs && $meeting->hasStarted()) {
            throw ValidationException::withMessages(['title' => 'The meeting has started: raise it under any other business.']);
        }
        $item = DB::transaction(function () use ($meeting, $data, $papers, $by, $runs) {
            $item = $meeting->allItems()->create([
                'position' => (int) $meeting->allItems()->where('position', '<', 999)->max('position') + 1,
                'title' => $data['title'], 'brief' => $data['brief'] ?? null, 'presenter_id' => $data['presenter_id'] ?? ($runs ? null : $by->id),
                'status' => $runs ? AgendaItem::ACCEPTED : AgendaItem::PROPOSED, 'proposed_by' => $runs ? null : $by->id,
            ]);
            Attachments::storeMany($papers, $item, $by, 'paper');

            return $item;
        });
        activity('meetings')->causedBy($by)->performedOn($meeting)->event($runs ? 'item_added' : 'item_proposed')
            ->log(($runs ? 'Added to the agenda of ' : 'Proposed for the agenda of ').$meeting->number.': '.$item->title);
        if (! $runs) {
            $this->tell($meeting, collect([$meeting->committee->secretary])->reject(fn ($u) => $u->is($by)),
                'Item proposed for '.$meeting->committee->name.': '.$item->title, $by->name.' proposed it for the meeting of '.$meeting->starts_at->format('j M Y').'. Accept or decline it.');
        }

        return $item;
    }

    public function updateItem(AgendaItem $item, array $data, User $by): void
    {
        $meeting = $item->meeting;
        $this->mustRun($meeting, $by);
        $this->mustBe($meeting, [MeetingStatus::Draft, MeetingStatus::Called, MeetingStatus::Held], 'title', 'The agenda can no longer change.');
        $item->update([
            'title' => $data['title'], 'brief' => $data['brief'] ?? null, 'presenter_id' => $data['presenter_id'] ?? null,
            'position' => $item->position === 999 ? 999 : max(1, min(998, (int) ($data['position'] ?? $item->position))),
        ]);
    }

    public function decideItem(AgendaItem $item, bool $accept, ?string $reason, User $by): void
    {
        $meeting = $item->meeting;
        $this->mustRun($meeting, $by);
        if ($item->status !== AgendaItem::PROPOSED) {
            throw ValidationException::withMessages(['decline_reason' => 'This item was already '.$item->status.'.']);
        }
        if (! $accept && ! $reason) {
            throw ValidationException::withMessages(['decline_reason' => 'Say why it is not on the agenda.']);
        }
        $item->update(['status' => $accept ? AgendaItem::ACCEPTED : AgendaItem::DECLINED, 'decline_reason' => $accept ? null : $reason]);
        activity('meetings')->causedBy($by)->performedOn($meeting)->event($accept ? 'item_accepted' : 'item_declined')
            ->log(($accept ? 'Put on the agenda of ' : 'Left off the agenda of ').$meeting->number.': '.$item->title);
        if ($item->proposer && ! $item->proposer->is($by)) {
            $this->tell($meeting, collect([$item->proposer]), ($accept ? 'On the agenda: ' : 'Not on the agenda: ').$item->title,
                $meeting->committee->name.', '.$meeting->starts_at->format('j M Y').'.'.($accept ? '' : ' '.$reason));
        }
    }

    public function removeItem(AgendaItem $item, User $by): void
    {
        $this->mustRun($item->meeting, $by);
        $this->mustBe($item->meeting, [MeetingStatus::Draft, MeetingStatus::Called, MeetingStatus::Held], 'title', 'The agenda can no longer change.');
        if ($item->actions()->exists()) {
            throw ValidationException::withMessages(['title' => 'This item has action points. Remove them first.']);
        }
        activity('meetings')->causedBy($by)->performedOn($item->meeting)->event('item_removed')->log('Took off the agenda of '.$item->meeting->number.': '.$item->title);
        $item->attachments()->delete();
        $item->delete();
    }

    /** Papers for an item: from the secretary, its presenter or whoever proposed it. */
    public function addPapers(AgendaItem $item, array $papers, User $by): void
    {
        $meeting = $item->meeting;
        if (! MeetingAccess::runs($by, $meeting) && ! in_array($by->id, [$item->presenter_id, $item->proposed_by], true)) {
            throw new AuthorizationException('The secretary or the presenter adds papers to an item.');
        }
        $this->mustBe($meeting, [MeetingStatus::Draft, MeetingStatus::Called, MeetingStatus::Held], 'papers', 'Papers can no longer be added.');
        Attachments::storeMany($papers, $item, $by, 'paper');
        activity('meetings')->causedBy($by)->performedOn($meeting)->event('papers_added')->log('Added '.count($papers).' paper(s) for '.$item->title.' ('.$meeting->number.')');
        if ($meeting->status === MeetingStatus::Called) {
            $this->tell($meeting, $this->attendeeUsers($meeting, $by), 'Papers for '.$meeting->committee->name.': '.$item->title, 'For the meeting of '.$meeting->when().'.');
        }
    }

    /** Someone who is not a member, asked to attend (a presenter, an adviser). */
    public function invite(Meeting $meeting, array $userIds, User $by): int
    {
        $this->mustRun($meeting, $by);
        $this->mustBe($meeting, [MeetingStatus::Draft, MeetingStatus::Called, MeetingStatus::Held], 'user_ids', 'The list can no longer change.');
        $listed = $meeting->attendees()->pluck('user_id');
        $new = User::whereIn('id', $userIds)->where('is_active', true)->whereNotIn('id', $listed)->get();
        foreach ($new as $u) {
            $meeting->attendees()->create(['user_id' => $u->id, 'role' => 'invited']);
        }
        if ($new->isNotEmpty() && $meeting->status === MeetingStatus::Called) {
            $this->tell($meeting, $new, 'Invitation: '.$meeting->committee->name, 'You are invited to attend on '.$meeting->when().'.');
        }

        return $new->count();
    }

    public function sendNotice(Meeting $meeting, User $by): void
    {
        $this->mustRun($meeting, $by);
        $this->mustBe($meeting, [MeetingStatus::Draft], 'notice', 'The notice was already sent.');
        if ($meeting->hasStarted()) {
            throw ValidationException::withMessages(['notice' => 'The meeting time has passed. Change the date, or record it as held.']);
        }
        if ($meeting->items()->where('title', '!=', self::AOB)->doesntExist()) {
            throw ValidationException::withMessages(['notice' => 'Put at least one item on the agenda first.']);
        }
        $meeting->forceFill(['status' => MeetingStatus::Called, 'notice_sent_at' => now()])->save();
        activity('meetings')->causedBy($by)->performedOn($meeting)->event('notice_sent')->log('Sent the notice of '.$meeting->number);
        $agenda = $meeting->items()->pluck('title')->values()->map(fn ($t, $i) => ($i + 1).'. '.$t)->implode('; ');
        $this->tell($meeting, $this->attendeeUsers($meeting, $by), 'Notice of meeting: '.$meeting->committee->name, $meeting->when().'. Agenda: '.Str::limit($agenda, 300));
    }

    public function cancel(Meeting $meeting, string $reason, User $by): void
    {
        $this->mustRun($meeting, $by);
        $this->mustBe($meeting, [MeetingStatus::Draft, MeetingStatus::Called], 'cancel_reason', 'A meeting that has been held is not cancelled.');
        $called = $meeting->status === MeetingStatus::Called;
        $meeting->forceFill(['status' => MeetingStatus::Cancelled, 'cancel_reason' => $reason])->save();
        activity('meetings')->causedBy($by)->performedOn($meeting)->event('meeting_cancelled')->log('Cancelled '.$meeting->number.': '.$reason);
        if ($called) {
            $this->tell($meeting, $this->attendeeUsers($meeting, $by), 'Meeting cancelled: '.$meeting->committee->name, $meeting->starts_at->format('D j M Y, H:i').'. '.$reason);
        }
    }

    // ---- After the meeting ----

    public function markHeld(Meeting $meeting, User $by): void
    {
        $this->mustRun($meeting, $by);
        $this->mustBe($meeting, [MeetingStatus::Draft, MeetingStatus::Called], 'held', 'It is already recorded as held.');
        if (! $meeting->hasStarted()) {
            throw ValidationException::withMessages(['held' => 'The meeting has not started yet.']);
        }
        $meeting->forceFill(['status' => MeetingStatus::Held, 'held_at' => now()])->save();
        $meeting->allItems()->where('status', AgendaItem::PROPOSED)->update(['status' => AgendaItem::DECLINED, 'decline_reason' => 'Not taken before the meeting.']);
        activity('meetings')->causedBy($by)->performedOn($meeting)->event('meeting_held')->log('Recorded '.$meeting->number.' as held; minutes being written');
    }

    /** @param  array<int, string|null>  $attendance  user id => present, apology or absent */
    public function recordAttendance(Meeting $meeting, array $attendance, ?int $chairedBy, User $by): void
    {
        $this->mustRun($meeting, $by);
        $this->mustBe($meeting, [MeetingStatus::Held], 'attendance', 'Attendance is recorded while the minutes are being written.');
        DB::transaction(function () use ($meeting, $attendance, $chairedBy) {
            foreach ($meeting->attendees as $a) {
                $value = $attendance[$a->user_id] ?? null;
                $a->update(['attendance' => array_key_exists((string) $value, MeetingAttendee::ATTENDANCE) ? $value : null]);
            }
            if ($chairedBy) {
                if (! $meeting->attendees()->where('user_id', $chairedBy)->where('attendance', 'present')->exists()) {
                    throw ValidationException::withMessages(['chaired_by' => 'Whoever chaired must be marked present.']);
                }
                $meeting->forceFill(['chaired_by' => $chairedBy])->save();
            }
        });
    }

    /** @param  array<int, array{minutes?: string|null, decision?: string|null}>  $minutes  item id => text */
    public function saveMinutes(Meeting $meeting, array $minutes, User $by): void
    {
        $this->mustRun($meeting, $by);
        $this->mustBe($meeting, [MeetingStatus::Held], 'minutes', 'The minutes can no longer be changed.');
        foreach ($meeting->items as $item) {
            if (isset($minutes[$item->id])) {
                $item->update(['minutes' => $minutes[$item->id]['minutes'] ?? null, 'decision' => $minutes[$item->id]['decision'] ?? null]);
            }
        }
    }

    public static function defaultDue(Meeting $meeting): CarbonImmutable
    {
        $from = CarbonImmutable::parse(max($meeting->starts_at->copy()->startOfDay(), today()));

        return CarbonImmutable::parse(WorkingDays::add($from, (int) Setting::get('meeting_action_days', 10)));
    }

    public function addAction(Meeting $meeting, array $data, User $by): MeetingAction
    {
        $this->mustRun($meeting, $by);
        $this->mustBe($meeting, [MeetingStatus::Held], 'description', 'Action points are recorded with the minutes.');
        $this->mustBeActive((int) $data['owner_id'], 'owner_id');
        if (! empty($data['agenda_item_id']) && ! $meeting->items()->whereKey($data['agenda_item_id'])->exists()) {
            throw ValidationException::withMessages(['agenda_item_id' => 'Choose an item of this meeting.']);
        }

        return $meeting->actions()->create([
            'agenda_item_id' => $data['agenda_item_id'] ?? null, 'description' => $data['description'], 'owner_id' => $data['owner_id'],
            'due_on' => $data['due_on'] ?? self::defaultDue($meeting)->toDateString(), 'status' => MeetingAction::OPEN, 'created_by' => $by->id,
        ]);
    }

    public function removeAction(MeetingAction $action, User $by): void
    {
        $this->mustRun($action->meeting, $by);
        $this->mustBe($action->meeting, [MeetingStatus::Held], 'description', 'The action points of approved minutes stay on record.');
        $action->delete();
    }

    public function sendMinutes(Meeting $meeting, User $by): void
    {
        $this->mustRun($meeting, $by);
        $this->mustBe($meeting, [MeetingStatus::Held], 'send', 'The minutes are not being written.');
        $meeting->load('attendees', 'items');
        $missing = [];
        if ($meeting->attendees->contains(fn ($a) => ! $a->attendance)) {
            $missing[] = 'whether each person on the list attended';
        }
        if (! $meeting->attendees->contains(fn ($a) => $a->user_id === $meeting->chaired_by && $a->attendance === 'present')) {
            $missing[] = 'who chaired (marked present)';
        }
        $blank = $meeting->items->filter(fn ($i) => blank($i->minutes) && blank($i->decision) && $i->title !== self::AOB);
        if ($blank->isNotEmpty()) {
            $missing[] = 'the minutes of '.$blank->pluck('title')->map(fn ($t) => '"'.Str::limit($t, 40).'"')->implode(', ');
        }
        if ($missing) {
            throw ValidationException::withMessages(['send' => 'Record '.implode('; ', $missing).' first.']);
        }
        $meeting->forceFill(['status' => MeetingStatus::WithChair, 'minutes_sent_at' => now(), 'return_note' => null])->save();
        activity('meetings')->causedBy($by)->performedOn($meeting)->event('minutes_sent')->log('Sent the minutes of '.$meeting->number.' to '.$meeting->chairman->name.' for approval');
        $this->tell($meeting, collect([$meeting->chairman])->reject(fn ($u) => $u->is($by)), 'Minutes for your approval: '.$meeting->committee->name,
            'Meeting of '.$meeting->starts_at->format('j M Y').'. '.$meeting->actions()->count().' action point(s).');
    }

    public function returnMinutes(Meeting $meeting, string $note, User $by): void
    {
        $this->mustChair($meeting, $by);
        $this->mustBe($meeting, [MeetingStatus::WithChair], 'return_note', 'The minutes are not waiting for approval.');
        $meeting->forceFill(['status' => MeetingStatus::Held, 'return_note' => $note])->save();
        activity('meetings')->causedBy($by)->performedOn($meeting)->event('minutes_returned')->log('Returned the minutes of '.$meeting->number.': '.$note);
        $this->tell($meeting, collect([$meeting->committee->secretary])->reject(fn ($u) => $u->is($by)), 'Minutes returned: '.$meeting->committee->name, $note);
    }

    /** Approved: the minutes go into the committee's file, everyone is told, the action points go live. */
    public function approveMinutes(Meeting $meeting, User $by): void
    {
        $this->mustChair($meeting, $by);
        $this->mustBe($meeting, [MeetingStatus::WithChair], 'approve', 'The minutes are not waiting for approval.');
        $file = $meeting->committee->file_id ? OfficeFile::find($meeting->committee->file_id) : null;
        if (! $file && Setting::requireFile()) {
            throw ValidationException::withMessages(['approve' => 'The committee has no file for its minutes. The secretary chooses one under the committee, then approve.']);
        }
        DB::transaction(function () use ($meeting, $by, $file) {
            $meeting->forceFill(['status' => MeetingStatus::Approved, 'approved_at' => now(), 'approved_by' => $by->id, 'return_note' => null])->save();
            if ($file) {
                $item = $this->files->filePdf($file, 'Minutes: '.$meeting->committee->name.', '.$meeting->starts_at->format('j M Y'), $meeting->number,
                    $meeting->starts_at->toDateString(), $this->pdf->minutesBytes($meeting->fresh()), 'minutes-'.str_replace('/', '-', $meeting->number).'.pdf', $by);
                $meeting->forceFill(['file_item_id' => $item->id])->save();
            }
        });
        activity('meetings')->causedBy($by)->performedOn($meeting)->event('minutes_approved')
            ->log('Approved the minutes of '.$meeting->number.($file ? ' (filed in '.$file->file_number.')' : ''));

        $this->tell($meeting, $this->attendeeUsers($meeting, $by), 'Minutes approved: '.$meeting->committee->name, 'Meeting of '.$meeting->starts_at->format('j M Y').'.');
        foreach ($meeting->actions()->with('owner')->get()->groupBy('owner_id') as $actions) {
            $owner = $actions->first()->owner;
            if ($owner->is_active) {
                $owner->notify(new OfficeNotice('Action point'.($actions->count() > 1 ? 's' : '').' for you: '.$meeting->committee->name,
                    $actions->map(fn ($a) => Str::limit($a->description, 120).' (by '.$a->due_on->format('j M').')')->implode('; '),
                    'meetings.actions.index', ['status' => 'mine'], $meeting->number));
            }
        }
    }

    // ---- Action points ----

    public function progress(MeetingAction $action, string $body, User $by): void
    {
        $this->mustWorkOn($action, $by);
        $action->updates()->create(['user_id' => $by->id, 'kind' => 'update', 'body' => $body]);
    }

    public function done(MeetingAction $action, string $note, User $by): void
    {
        $this->mustWorkOn($action, $by);
        if ($action->isDone()) {
            throw ValidationException::withMessages(['note' => 'It is already done.']);
        }
        $action->forceFill(['status' => MeetingAction::DONE, 'done_at' => now()])->save();
        $action->updates()->create(['user_id' => $by->id, 'kind' => 'done', 'body' => $note]);
        activity('meetings')->causedBy($by)->performedOn($action->meeting)->event('action_done')->log('Action point done ('.$action->meeting->number.'): '.Str::limit($action->description, 100));
        $c = $action->meeting->committee;
        $this->tellAbout($action, collect([$c->secretary, $c->chair])->unique('id')->reject(fn ($u) => $u->is($by)), 'Action point done: '.Str::limit($action->description, 80), $by->name.': '.$note);
    }

    public function reopen(MeetingAction $action, string $reason, ?string $dueOn, User $by): void
    {
        $this->mustRun($action->meeting, $by);
        $this->mustBeLive($action);
        if (! $action->isDone()) {
            throw ValidationException::withMessages(['reason' => 'It is still open.']);
        }
        $action->forceFill(['status' => MeetingAction::OPEN, 'done_at' => null, 'due_on' => $dueOn ?: $action->due_on])->save();
        $action->updates()->create(['user_id' => $by->id, 'kind' => 'reopened', 'body' => $reason]);
        $this->tellAbout($action, collect([$action->owner])->reject(fn ($u) => $u->is($by)), 'Action point reopened: '.Str::limit($action->description, 80),
            $reason.' Due by '.$action->due_on->format('j M Y').'.');
    }

    public function reassign(MeetingAction $action, int $ownerId, string $dueOn, ?string $note, User $by): void
    {
        $this->mustRun($action->meeting, $by);
        $this->mustBeLive($action);
        if ($action->isDone()) {
            throw ValidationException::withMessages(['owner_id' => 'It is done. Reopen it first.']);
        }
        $this->mustBeActive($ownerId, 'owner_id');
        $from = $action->owner;
        $action->forceFill(['owner_id' => $ownerId, 'due_on' => $dueOn])->save();
        $action->load('owner');
        $text = ($from->id === $ownerId ? 'Due date changed to ' : 'Given to '.$action->owner->name.', due ').$action->due_on->format('j M Y').($note ? ': '.$note : '.');
        $action->updates()->create(['user_id' => $by->id, 'kind' => 'reassigned', 'body' => $text]);
        $this->tellAbout($action, collect([$action->owner, $from])->unique('id')->reject(fn ($u) => $u->is($by)), 'Action point: '.Str::limit($action->description, 80), $text);
    }

    // ---- Helpers ----

    /** @return Collection<int, User> */
    private function attendeeUsers(Meeting $meeting, User $except): Collection
    {
        return User::whereIn('id', $meeting->attendees()->pluck('user_id'))->where('is_active', true)->whereKeyNot($except->id)->get();
    }

    private function tell(Meeting $meeting, Collection $users, string $headline, string $detail): void
    {
        $users = $users->filter(fn ($u) => $u && $u->is_active);
        if ($users->isNotEmpty()) {
            Notification::send($users, new OfficeNotice($headline, $detail, 'meetings.show', [$meeting->id], $meeting->number));
        }
    }

    private function tellAbout(MeetingAction $action, Collection $users, string $headline, string $detail): void
    {
        $users = $users->filter(fn ($u) => $u && $u->is_active);
        if ($users->isNotEmpty()) {
            Notification::send($users, new OfficeNotice($headline, $detail, 'meetings.actions.show', [$action->id], $action->meeting->number));
        }
    }

    private function mustRun(Meeting $meeting, User $by): void
    {
        if (! MeetingAccess::runs($by, $meeting)) {
            throw new AuthorizationException('The chair or the secretary of '.$meeting->committee->name.' does this.');
        }
    }

    private function mustChair(Meeting $meeting, User $by): void
    {
        if (! MeetingAccess::chairs($by, $meeting)) {
            throw new AuthorizationException('Whoever chaired the meeting approves its minutes.');
        }
    }

    private function mustWorkOn(MeetingAction $action, User $by): void
    {
        if ($action->owner_id !== $by->id && ! MeetingAccess::runs($by, $action->meeting)) {
            throw new AuthorizationException('The owner of the action point, or the chair or the secretary, records progress.');
        }
        $this->mustBeLive($action);
    }

    private function mustBeLive(MeetingAction $action): void
    {
        if ($action->meeting->status !== MeetingStatus::Approved) {
            throw ValidationException::withMessages(['note' => 'The minutes are not yet approved.']);
        }
    }

    private function mustBeActive(int $userId, string $field): void
    {
        if (! User::whereKey($userId)->where('is_active', true)->exists()) {
            throw ValidationException::withMessages([$field => 'Choose an active member of staff.']);
        }
    }

    /** @param  MeetingStatus[]  $allowed */
    private function mustBe(Meeting $meeting, array $allowed, string $field, string $message): void
    {
        if (! in_array($meeting->status, $allowed, true)) {
            throw ValidationException::withMessages([$field => $message]);
        }
    }
}
