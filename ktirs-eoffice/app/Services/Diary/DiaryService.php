<?php

namespace App\Services\Diary;

use App\Enums\MeetingStatus;
use App\Models\AppointmentRequest;
use App\Models\DiaryEntry;
use App\Models\Meeting;
use App\Models\User;
use App\Models\Visitor;
use App\Notifications\OfficeNotice;
use App\Support\DiaryAccess;
use App\Support\Office;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The office diary. The P.A.s (or the principal) book engagements, invite staff, move, cancel or mark
 * them held; a booking that clashes with another is refused unless the office books it anyway. Staff
 * ask for appointments, which the office books or declines. Visitors are signed in, seen, sent to
 * another officer or signed out. Everyone concerned is told.
 */
class DiaryService
{
    /**
     * @param  array{kind: string, title: string, starts_at: string, ends_at: string, location?: ?string, with_whom?: ?string,
     *     contact?: ?string, notes?: ?string, attendees?: int[], document_id?: ?int, anyway?: bool}  $data
     */
    public function schedule(int $officeId, array $data, User $by, ?AppointmentRequest $request = null): DiaryEntry
    {
        if (! DiaryAccess::keepsDiary($by, $officeId)) {
            throw new AuthorizationException('Only the office keeps its diary.');
        }
        [$from, $to] = $this->period($data);
        $this->checkClashes($officeId, $from, $to, null, ! empty($data['anyway']));
        $attendees = $this->attendees($data['attendees'] ?? [], $officeId, $request?->requested_by);

        return DB::transaction(function () use ($officeId, $data, $by, $request, $from, $to, $attendees) {
            $entry = DiaryEntry::create([
                'office_id' => $officeId, 'kind' => $data['kind'], 'title' => $data['title'], 'starts_at' => $from, 'ends_at' => $to,
                'location' => $data['location'] ?? null, 'with_whom' => $data['with_whom'] ?? null, 'contact' => $data['contact'] ?? null,
                'notes' => $data['notes'] ?? null, 'document_id' => $data['document_id'] ?? null, 'status' => DiaryEntry::SCHEDULED,
                'created_by' => $by->id, 'updated_by' => $by->id,
            ]);
            $entry->attendees()->sync($attendees->pluck('id'));
            $office = Office::label($entry->office);

            if ($request) {
                $request->update(['status' => AppointmentRequest::BOOKED, 'diary_entry_id' => $entry->id, 'responded_by' => $by->id,
                    'responded_at' => now(), 'response' => $data['response'] ?? null]);
                $request->requester->notify(new OfficeNotice('Appointment booked: '.$entry->when(),
                    'Your appointment with the '.$office.' ('.Str::limit($request->subject, 60).') is booked for '.$entry->when()
                    .($entry->location ? ', '.$entry->location : '').'.'.(! empty($data['response']) ? ' '.$data['response'] : ''),
                    'diary.entries.show', ['entry' => $entry->id], 'Diary'));
            }
            foreach ($attendees->where('id', '!=', $request?->requested_by) as $u) {
                $u->notify(new OfficeNotice('Invited: '.Str::limit($entry->title, 60),
                    'You are expected at '.$entry->title.' ('.$office.'), '.$entry->when().($entry->location ? ', '.$entry->location : '').'.',
                    'diary.entries.show', ['entry' => $entry->id], 'Diary'));
            }

            $this->tellOffice($entry, 'Added to the diary', 'added', $by);

            return $entry;
        });
    }

    /** Change an engagement; those invited are told if it moved, and newcomers are invited. */
    public function update(DiaryEntry $entry, array $data, User $by): DiaryEntry
    {
        $this->mustManage($entry, $by);
        if ($entry->isCancelled()) {
            throw ValidationException::withMessages(['title' => 'This engagement was cancelled.']);
        }
        [$from, $to] = $this->period($data);
        $this->checkClashes($entry->office_id, $from, $to, $entry->id, ! empty($data['anyway']));
        $attendees = $this->attendees($data['attendees'] ?? [], $entry->office_id, $entry->request?->requested_by);
        $wasWhen = $entry->when();
        $moved = ! $from->equalTo($entry->starts_at) || ! $to->equalTo($entry->ends_at) || ($data['location'] ?? null) !== $entry->location;

        return DB::transaction(function () use ($entry, $data, $by, $from, $to, $attendees, $wasWhen, $moved) {
            $before = $entry->attendees()->pluck('users.id')->all();
            $entry->update([
                'kind' => $data['kind'], 'title' => $data['title'], 'starts_at' => $from, 'ends_at' => $to, 'location' => $data['location'] ?? null,
                'with_whom' => $data['with_whom'] ?? null, 'contact' => $data['contact'] ?? null, 'notes' => $data['notes'] ?? null,
                'document_id' => $data['document_id'] ?? $entry->document_id, 'updated_by' => $by->id,
            ]);
            $entry->attendees()->sync($attendees->pluck('id'));
            $entry->refresh();
            $where = $entry->location ? ', '.$entry->location : '';
            $requester = $entry->request?->requester;
            foreach ($attendees as $u) {
                if (! in_array($u->id, $before, true) && $u->id !== $requester?->id) {
                    $u->notify(new OfficeNotice('Invited: '.Str::limit($entry->title, 60),
                        'You are expected at '.$entry->title.' ('.Office::label($entry->office).'), '.$entry->when().$where.'.',
                        'diary.entries.show', ['entry' => $entry->id], 'Diary'));
                } elseif ($moved) {
                    $u->notify(new OfficeNotice('Moved: '.Str::limit($entry->title, 60),
                        $entry->title.' is now '.$entry->when().$where.' (was '.$wasWhen.').', 'diary.entries.show', ['entry' => $entry->id], 'Diary'));
                }
            }
            $this->tellOffice($entry, 'Changed in the diary', 'changed', $by);
            foreach (User::whereIn('id', array_diff($before, $attendees->pluck('id')->all()))->get() as $u) {
                $u->notify(new OfficeNotice('No longer needed: '.Str::limit($entry->title, 60),
                    'You are no longer expected at '.$entry->title.', '.$wasWhen.'.', 'dashboard', [], 'Diary'));
            }

            return $entry;
        });
    }

    public function markHeld(DiaryEntry $entry, User $by): void
    {
        $this->mustManage($entry, $by);
        if (! $entry->isOpen()) {
            throw ValidationException::withMessages(['status' => 'Only a scheduled engagement can be marked held.']);
        }
        if ($entry->starts_at->isFuture()) {
            throw ValidationException::withMessages(['status' => 'It has not started yet.']);
        }
        $entry->update(['status' => DiaryEntry::HELD, 'updated_by' => $by->id]);
    }

    public function cancel(DiaryEntry $entry, string $reason, User $by): void
    {
        $this->mustManage($entry, $by);
        if (! $entry->isOpen()) {
            throw ValidationException::withMessages(['status' => 'Only a scheduled engagement can be cancelled.']);
        }
        DB::transaction(function () use ($entry, $reason, $by) {
            $entry->update(['status' => DiaryEntry::CANCELLED, 'cancel_reason' => $reason, 'updated_by' => $by->id]);
            $people = $entry->attendees;
            if ($entry->request) {
                $people = $people->push($entry->request->requester)->unique('id');
            }
            $this->tellOffice($entry, 'Cancelled in the diary', 'cancelled', $by);
            foreach ($people as $u) {
                $u->notify(new OfficeNotice('Cancelled: '.Str::limit($entry->title, 60),
                    $entry->title.', '.$entry->when().', is cancelled. '.$reason, 'diary.entries.show', ['entry' => $entry->id], 'Diary'));
            }
        });
    }

    // ---------------------------------------------------------------- appointment requests

    /** @param  array{office_id: int, subject: string, purpose: string, preferred_on?: ?string, preferred_time?: ?string, minutes?: ?int}  $data */
    public function requestAppointment(array $data, User $by): AppointmentRequest
    {
        $office = DiaryAccess::principals()->firstWhere('id', (int) $data['office_id']);
        if (! $office) {
            throw ValidationException::withMessages(['office_id' => 'Choose the EC or an ED.']);
        }
        if ($office->id === $by->id) {
            throw ValidationException::withMessages(['office_id' => 'This is your own office.']);
        }

        return DB::transaction(function () use ($data, $by, $office) {
            $request = AppointmentRequest::create([
                'office_id' => $office->id, 'requested_by' => $by->id, 'subject' => $data['subject'], 'purpose' => $data['purpose'],
                'preferred_on' => $data['preferred_on'] ?? null, 'preferred_time' => $data['preferred_time'] ?? 'any',
                'minutes' => $data['minutes'] ?? 30, 'status' => AppointmentRequest::PENDING,
            ]);
            activity('diary')->causedBy($by)->performedOn($request)->event('requested')->log('Asked the '.Office::label($office).' for an appointment');
            $pas = Office::pas($office);
            foreach ($pas->isEmpty() ? collect([$office]) : $pas as $u) {
                $u->notify(new OfficeNotice('Appointment request: '.$by->name,
                    $by->name.' asks to see the '.($office->isEc() ? 'EC' : $office->name).': '.Str::limit($data['subject'], 80).'. '.$request->preferenceLabel().'.',
                    'diary.requests.index', [], 'Diary'));
            }

            return $request;
        });
    }

    public function decline(AppointmentRequest $request, string $response, User $by): void
    {
        $this->mustAnswer($request, $by);
        $request->update(['status' => AppointmentRequest::DECLINED, 'response' => $response, 'responded_by' => $by->id, 'responded_at' => now()]);
        activity('diary')->causedBy($by)->performedOn($request)->event('declined')->log('Declined an appointment request from '.$request->requester->name);
        $request->requester->notify(new OfficeNotice('Appointment not booked',
            'The '.Office::label($request->office).' could not book "'.Str::limit($request->subject, 60).'". '.$response, 'diary.mine', [], 'Diary'));
    }

    public function withdraw(AppointmentRequest $request, User $by): void
    {
        if ($request->requested_by !== $by->id) {
            throw new AuthorizationException('Only the person who asked can withdraw it.');
        }
        if (! $request->isPending()) {
            throw ValidationException::withMessages(['status' => 'The office has already answered.']);
        }
        $request->update(['status' => AppointmentRequest::WITHDRAWN, 'responded_at' => now()]);
    }

    // ---------------------------------------------------------------- visitors

    /** @param  array{name: string, organisation?: ?string, phone?: ?string, purpose: string, tag_no?: ?string, diary_entry_id?: ?int}  $data */
    public function signIn(int $officeId, array $data, User $by): Visitor
    {
        if (! DiaryAccess::canSignIn($by, $officeId)) {
            throw new AuthorizationException('Only the office or Registry\'s front desk signs visitors in.');
        }
        $entryId = ! empty($data['diary_entry_id']) ? DiaryEntry::where('office_id', $officeId)->whereKey($data['diary_entry_id'])->value('id') : null;
        $visitor = Visitor::create([
            'office_id' => $officeId, 'name' => $data['name'], 'organisation' => $data['organisation'] ?? null, 'phone' => $data['phone'] ?? null,
            'purpose' => $data['purpose'], 'tag_no' => $data['tag_no'] ?? null, 'diary_entry_id' => $entryId, 'arrived_at' => now(),
            'outcome' => 'waiting', 'logged_by' => $by->id,
        ]);
        activity('diary')->causedBy($by)->performedOn($visitor)->event('signed_in')->log('Signed in a visitor: '.$visitor->name);
        $principal = User::find($officeId);
        $who = $visitor->name.($visitor->organisation ? ' ('.$visitor->organisation.')' : '');
        $where = DiaryAccess::runsOffice($by, $officeId) ? '' : ' at the front desk';
        if ($principal && $principal->id !== $by->id) {
            $principal->notify(new OfficeNotice('Visitor waiting: '.$visitor->name,
                $who.' is waiting'.$where.' to see you: '.Str::limit($visitor->purpose, 80).'.', 'diary.visitors.index', [], 'Diary', sms: true));
        }
        if ($where) {
            Notification::send(Office::pas($principal)->reject(fn ($u) => $u->id === $by->id), new OfficeNotice('Visitor at the front desk: '.$visitor->name,
                $who.' is at the front desk to see '.($principal?->name ?? 'your principal').': '.Str::limit($visitor->purpose, 80).'. Signed in by '.$by->name.'.',
                'diary.visitors.index', ['office' => $officeId], 'Diary'));
        }

        return $visitor;
    }

    public function outcome(Visitor $visitor, string $outcome, ?int $referredTo, ?string $note, User $by): void
    {
        if (! DiaryAccess::canLogVisitor($by, $visitor)) {
            throw new AuthorizationException('Only the office keeps its visitors register.');
        }
        if (! array_key_exists($outcome, Visitor::OUTCOMES) || $outcome === 'waiting') {
            throw ValidationException::withMessages(['outcome' => 'Choose what happened.']);
        }
        $officer = null;
        if ($outcome === 'referred') {
            $officer = $referredTo ? User::active()->find($referredTo) : null;
            if (! $officer) {
                throw ValidationException::withMessages(['referred_to' => 'Choose the officer the visitor was sent to.']);
            }
        }
        $visitor->update(['outcome' => $outcome, 'referred_to' => $officer?->id, 'note' => $note ?: $visitor->note,
            'left_at' => $outcome === 'left' ? ($visitor->left_at ?? now()) : $visitor->left_at]);
        activity('diary')->causedBy($by)->performedOn($visitor)->event('outcome')->log('Visitor '.$visitor->name.': '.$visitor->outcomeLabel());
        $officer?->notify(new OfficeNotice('Visitor sent to you: '.$visitor->name,
            'The '.Office::label($visitor->office).' has sent '.$visitor->name.($visitor->organisation ? ' ('.$visitor->organisation.')' : '')
            .' to you: '.Str::limit($visitor->purpose, 80).'.'.($note ? ' '.$note : ''), 'dashboard', [], 'Diary'));
    }

    public function signOut(Visitor $visitor, User $by): void
    {
        if (! DiaryAccess::canSignOut($by, $visitor)) {
            throw new AuthorizationException('Only the office or Registry\'s front desk signs visitors out.');
        }
        if ($visitor->left_at) {
            throw ValidationException::withMessages(['visitor' => 'Already signed out.']);
        }
        $visitor->update(['left_at' => now(), 'outcome' => $visitor->outcome === 'waiting' ? 'seen' : $visitor->outcome]);
    }

    // ---------------------------------------------------------------- the diary as a whole

    /**
     * Everything in an office's diary between two dates: its own engagements, and the committee meetings
     * the principal sits on (notice sent), as rows [starts_at, ends_at, kind, title, ...].
     *
     * @return Collection<int, array<string, mixed>>
     */
    public static function agenda(int $officeId, Carbon $from, Carbon $to, bool $withCancelled = true): Collection
    {
        $entries = DiaryEntry::where('office_id', $officeId)->overlapping($from, $to)
            ->when(! $withCancelled, fn ($q) => $q->active())->with('attendees', 'request.requester')->get()
            ->map(fn (DiaryEntry $e) => ['starts_at' => $e->starts_at, 'ends_at' => $e->ends_at, 'entry' => $e, 'meeting' => null]);

        $meetings = self::committeeMeetings($officeId, $from, $to)
            ->map(fn (Meeting $m) => ['starts_at' => $m->starts_at, 'ends_at' => $m->starts_at->copy()->addHour(), 'entry' => null, 'meeting' => $m]);

        return $entries->concat($meetings)->sortBy(fn ($row) => $row['starts_at']->timestamp)->values();
    }

    /** @return Collection<int, Meeting> committee meetings (notice sent) the principal is called to */
    public static function committeeMeetings(int $officeId, Carbon $from, Carbon $to): Collection
    {
        return Meeting::whereNotIn('status', [MeetingStatus::Draft->value, MeetingStatus::Cancelled->value])
            ->whereBetween('starts_at', [$from, $to->copy()->subSecond()])
            ->where(fn ($q) => $q->where('chaired_by', $officeId)->orWhereHas('attendees', fn ($a) => $a->where('user_id', $officeId)))
            ->with('committee')->orderBy('starts_at')->get();
    }

    // ---------------------------------------------------------------- helpers

    /** @return array{0: Carbon, 1: Carbon} */
    private function period(array $data): array
    {
        $from = Carbon::parse($data['starts_at']);
        $to = Carbon::parse($data['ends_at']);
        if ($to->lte($from)) {
            throw ValidationException::withMessages(['ends_at' => 'It must end after it starts.']);
        }

        return [$from, $to];
    }

    private function checkClashes(int $officeId, Carbon $from, Carbon $to, ?int $except, bool $anyway): void
    {
        if ($anyway) {
            return;
        }
        $clashes = DiaryEntry::clashing($officeId, $from, $to, $except)->map(fn ($e) => $e->timeRange().' '.$e->title)
            ->concat(self::committeeMeetings($officeId, $from->copy()->subHour()->addSecond(), $to)->map(fn ($m) => $m->starts_at->format('H:i').' '.$m->title));
        if ($clashes->isNotEmpty()) {
            throw ValidationException::withMessages(['starts_at' => 'It clashes with: '.$clashes->implode('; ').'. Tick "Book it anyway" to keep both.']);
        }
    }

    /** @return Collection<int, User> */
    private function attendees(array $ids, int $officeId, ?int $alsoId): Collection
    {
        $ids = collect($ids)->map(fn ($id) => (int) $id)->push($alsoId)->filter()->reject(fn ($id) => $id === $officeId)->unique();

        return User::active()->whereIn('id', $ids)->get();
    }

    /** When the EC (or the EC's P.A.) changes an ED's diary, the ED and their P.A.s are told. */
    private function tellOffice(DiaryEntry $entry, string $headline, string $what, User $by): void
    {
        if (DiaryAccess::runsOffice($by, $entry->office_id)) {
            return;
        }
        $office = User::find($entry->office_id);
        $people = collect([$office])->merge(Office::pas($office))->filter()->reject(fn ($u) => $u->id === $by->id);
        Notification::send($people, new OfficeNotice($headline.': '.Str::limit($entry->title, 60),
            $by->name.($by->isEc() ? '' : ' (for the Executive Chairman)').' '.$what.' '.$entry->title.', '.$entry->when().' in the diary of the '.Office::label($office).'.',
            'diary.entries.show', ['entry' => $entry->id], 'Diary'));
    }

    private function mustManage(DiaryEntry $entry, User $by): void
    {
        if (! DiaryAccess::canManageEntry($by, $entry)) {
            throw new AuthorizationException('Only the office keeps its diary.');
        }
    }

    private function mustAnswer(AppointmentRequest $request, User $by): void
    {
        if (! DiaryAccess::canAnswer($by, $request)) {
            throw new AuthorizationException('Only the office answers its appointment requests.');
        }
        if (! $request->isPending()) {
            throw ValidationException::withMessages(['status' => 'This request has already been answered.']);
        }
    }

    /** Book a request into the diary. */
    public function book(AppointmentRequest $request, array $data, User $by): DiaryEntry
    {
        $this->mustAnswer($request, $by);
        $data += ['kind' => 'appointment', 'title' => 'Appointment: '.$request->requester->name.' ('.$request->subject.')'];

        return $this->schedule($request->office_id, $data, $by, $request);
    }
}
