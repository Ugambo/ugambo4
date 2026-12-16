<?php

namespace App\Services\Hr;

use App\Enums\AttendanceExceptionKind as Kind;
use App\Enums\AttendanceResolution as Resolution;
use App\Enums\AttendanceStatus as Status;
use App\Enums\TravelStatus;
use App\Models\AttendanceDay;
use App\Models\AttendanceDevice;
use App\Models\AttendanceException;
use App\Models\AttendanceOutsideDuty;
use App\Models\AttendancePunch;
use App\Models\LeaveRecord;
use App\Models\LeaveType;
use App\Models\Setting;
use App\Models\StaffRecord;
use App\Models\TravelRequest;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Support\AttendanceAccess;
use App\Support\WorkingDays;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Clocking in and out, the close of each working day, exceptions and official duty outside the office.
 *
 * Times come from the settings (work starts and ends, minutes of grace). Lateness, leaving early, absence and a
 * missing clock-out become exceptions only from the "mark absences from" date and only for officers who must
 * clock in; before that, clocking in simply records the times.
 */
class AttendanceService
{
    public function start(CarbonInterface $day): Carbon
    {
        return Carbon::parse($day->toDateString().' '.Setting::get('attendance_work_start', '08:00'));
    }

    public function end(CarbonInterface $day): Carbon
    {
        return Carbon::parse($day->toDateString().' '.Setting::get('attendance_work_end', '16:00'));
    }

    private function grace(): int
    {
        return (int) Setting::get('attendance_grace_minutes', 15);
    }

    /** Are exceptions raised for this day (on or after the "mark absences from" date, and a working day)? */
    public function enforced(CarbonInterface $day): bool
    {
        $from = Setting::get('attendance_starts_on');

        return $from && $day->toDateString() >= $from && WorkingDays::isWorkingDay($day);
    }

    public function today(StaffRecord $staff): ?AttendanceDay
    {
        return AttendanceDay::where('staff_record_id', $staff->id)->whereDate('work_date', today()->toDateString())->first();
    }

    public function clockIn(User $user, ?string $ip): AttendanceDay
    {
        $staff = $user->staffRecord;
        if (! $staff) {
            throw ValidationException::withMessages(['clock' => 'You have no HR record, so you cannot clock in. Ask HR.']);
        }
        if ($device = $this->deviceFor($staff)) {
            throw ValidationException::withMessages(['clock' => 'Clock in with your thumb on the fingerprint clock ('.$device->placeLabel().').']);
        }
        if (! AttendanceAccess::networkAllows($ip)) {
            throw ValidationException::withMessages(['clock' => 'Clock in from the office network. This connection ('.$ip.') is not one of the office networks.']);
        }
        $day = $this->today($staff);
        if ($day?->clock_in_at) {
            throw ValidationException::withMessages(['clock' => 'You clocked in at '.$day->clock_in_at->format('H:i').' today.']);
        }

        return DB::transaction(function () use ($staff, $user, $ip, $day) {
            $day ??= new AttendanceDay(['staff_record_id' => $staff->id, 'work_date' => today()->toDateString()]);
            $day->fill(['user_id' => $user->id, 'clock_in_at' => now(), 'clock_in_ip' => $ip]);
            $this->assess($day, $staff);
            $day->save();
            $this->raiseFromDay($day, $staff);

            return $day;
        });
    }

    public function clockOut(User $user, ?string $ip): AttendanceDay
    {
        $staff = $user->staffRecord;
        $day = $staff ? $this->today($staff) : null;
        if (! $day?->clock_in_at) {
            throw ValidationException::withMessages(['clock' => 'You have not clocked in today.']);
        }
        if ($day->clock_out_at) {
            throw ValidationException::withMessages(['clock' => 'You clocked out at '.$day->clock_out_at->format('H:i').' today.']);
        }
        if ($device = $this->deviceFor($staff)) {
            throw ValidationException::withMessages(['clock' => 'Clock out with your thumb on the fingerprint clock ('.$device->placeLabel().').']);
        }

        return DB::transaction(function () use ($day, $staff, $ip) {
            $day->fill(['clock_out_at' => now(), 'clock_out_ip' => $ip]);
            $this->assess($day, $staff);
            $day->save();
            $this->raiseFromDay($day, $staff);

            return $day;
        });
    }

    /**
     * HR, or a head over the officer, records (or corrects) a day: for staff without a computer, or a clock-in
     * forgotten or wrong. Exceptions that no longer apply are closed with a note.
     */
    public function record(StaffRecord $staff, string $date, ?string $in, ?string $out, string $note, User $by): AttendanceDay
    {
        if (! AttendanceAccess::canRecordFor($by, $staff)) {
            throw new AuthorizationException('You may not record attendance for this officer.');
        }
        $date = Carbon::parse($date)->startOfDay();
        if ($date->isFuture()) {
            throw ValidationException::withMessages(['work_date' => 'The day cannot be in the future.']);
        }
        $clockIn = $in ? Carbon::parse($date->toDateString().' '.$in) : null;
        $clockOut = $out ? Carbon::parse($date->toDateString().' '.$out) : null;
        if (! $clockIn) {
            throw ValidationException::withMessages(['clock_in' => 'Give the time the officer came in.']);
        }
        if ($clockOut && $clockOut->lte($clockIn)) {
            throw ValidationException::withMessages(['clock_out' => 'The time out must be after the time in.']);
        }

        return DB::transaction(function () use ($staff, $date, $clockIn, $clockOut, $note, $by) {
            $day = AttendanceDay::firstOrNew(['staff_record_id' => $staff->id, 'work_date' => $date->toDateString()]);
            $day->fill(['user_id' => $staff->user_id, 'clock_in_at' => $clockIn, 'clock_out_at' => $clockOut, 'recorded_by' => $by->id,
                'remarks' => trim('Recorded by '.$by->name.': '.$note)]);
            $this->assess($day, $staff);
            $day->save();

            // Exceptions this record removes (absent, late or no clock-out that no longer stand)
            $this->settleStale($day, $staff, 'Day recorded by '.$by->name.': '.$note, $by->id);
            if ($date->lt(today()) || $clockOut) {
                $this->raiseFromDay($day, $staff, closing: $date->lt(today()));
            }
            activity('attendance')->causedBy($by)->performedOn($day)->event('recorded')
                ->withProperties(['staff' => $staff->file_number, 'date' => $date->toDateString(), 'in' => $clockIn->format('H:i'), 'out' => $clockOut?->format('H:i')])
                ->log('Recorded attendance for '.$staff->displayName());

            return $day;
        });
    }

    /**
     * The fingerprint clock an officer must use, if any: with "fingerprint clocks only", the clock in use at their area
     * office (their department or the area office above it), or at headquarters for everyone else. Null means the
     * dashboard button may be used.
     */
    public function deviceFor(StaffRecord $staff): ?AttendanceDevice
    {
        if (Setting::get('attendance_clock_method', 'both') !== 'device') {
            return null;
        }
        $dept = $staff->department;
        $office = $dept?->isAreaOffice() ? $dept : ($dept?->parent?->isAreaOffice() ? $dept->parent : null);

        return AttendanceDevice::active()->where('department_id', $office?->id)->orderBy('id')->first();
    }

    /**
     * Applies an officer's fingerprint punches on a day: the first punch is the time in and the last, if at least
     * ten minutes later, the time out (a second touch straight after the first is not a clock-out). A day HR or a
     * head recorded by hand is left as recorded. Exceptions that no longer stand are closed.
     */
    public function fromDevice(StaffRecord $staff, CarbonInterface $date): ?AttendanceDay
    {
        $date = Carbon::parse($date->toDateString());
        $punches = AttendancePunch::where('staff_record_id', $staff->id)
            ->whereBetween('punched_at', [$date->copy()->startOfDay(), $date->copy()->endOfDay()])->orderBy('punched_at')->get();
        if ($punches->isEmpty()) {
            return null;
        }

        return DB::transaction(function () use ($staff, $date, $punches) {
            $day = AttendanceDay::firstOrNew(['staff_record_id' => $staff->id, 'work_date' => $date->toDateString()]);
            if ($day->exists && $day->recorded_by) {
                return $day;
            }
            $first = $punches->first();
            $last = $punches->last();
            $out = $last->punched_at->gte($first->punched_at->copy()->addMinutes(10)) ? $last : null;
            $day->fill([
                'user_id' => $staff->user_id, 'clock_in_at' => $first->punched_at, 'clock_out_at' => $out?->punched_at,
                'attendance_device_id' => $first->attendance_device_id, 'clock_in_ip' => null, 'clock_out_ip' => null,
            ]);
            $this->assess($day, $staff);
            $day->save();
            $this->settleStale($day, $staff, 'Fingerprint clock: in '.$first->punched_at->format('H:i').($out ? ', out '.$out->punched_at->format('H:i') : '').'.');
            if ($date->lt(today()) || $out) {
                $this->raiseFromDay($day, $staff, closing: $date->lt(today()));
            }

            return $day;
        });
    }

    /** Closes the open exceptions of a day that its times no longer support (absent, late, early, no clock-out). */
    private function settleStale(AttendanceDay $day, StaffRecord $staff, string $note, ?int $by = null): void
    {
        foreach (AttendanceException::where('staff_record_id', $staff->id)->whereDate('work_date', Carbon::parse($day->work_date)->toDateString())->unresolved()->get() as $ex) {
            $stands = match ($ex->kind) {
                Kind::Absent => ! $day->clock_in_at,
                Kind::Late => $day->late_minutes > 0,
                Kind::Early => $day->early_minutes > 0,
                Kind::NoClockOut => ! $day->clock_out_at,
            };
            if (! $stands) {
                $ex->forceFill(['status' => 'resolved', 'resolution' => Resolution::Excused, 'resolution_note' => $note,
                    'resolved_by' => $by, 'resolved_at' => now(), 'attendance_day_id' => $day->id])->save();
            } elseif ($ex->kind === Kind::Late || $ex->kind === Kind::Early) {
                $ex->forceFill(['minutes' => $ex->kind === Kind::Late ? $day->late_minutes : $day->early_minutes, 'attendance_day_id' => $day->id])->save();
            }
        }
    }

    /** Works out the status, lateness, leaving early and time worked of a day that has a clock-in. */
    private function assess(AttendanceDay $day, StaffRecord $staff): void
    {
        $date = Carbon::parse($day->work_date);
        $counts = AttendanceAccess::mustClockIn($staff) && WorkingDays::isWorkingDay($date);
        $in = $day->clock_in_at;
        $late = $counts && $in && $in->gt($this->start($date)->addMinutes($this->grace())) ? (int) $this->start($date)->diffInMinutes($in) : 0;
        $out = $day->clock_out_at;
        $early = $counts && $out && $out->lt($this->end($date)->subMinutes($this->grace())) ? (int) $out->diffInMinutes($this->end($date)) : 0;
        $day->late_minutes = min($late, 65000);
        $day->early_minutes = min($early, 65000);
        $day->worked_minutes = $in && $out ? (int) $in->diffInMinutes($out) : 0;
        $day->status = $late > 0 ? Status::Late : Status::Present;
    }

    /** Raises the exceptions a clocked day calls for (when enforced): late, left early and, at the close, no clock-out. */
    private function raiseFromDay(AttendanceDay $day, StaffRecord $staff, bool $closing = false): Collection
    {
        $date = Carbon::parse($day->work_date);
        $raised = collect();
        if (! $this->enforced($date) || ! AttendanceAccess::mustClockIn($staff)) {
            return $raised;
        }
        if ($day->late_minutes > 0) {
            $raised->push($this->raise($staff, $day, Kind::Late, $day->late_minutes));
        }
        if ($day->early_minutes > 0) {
            $raised->push($this->raise($staff, $day, Kind::Early, $day->early_minutes));
        }
        if ($closing && $day->clock_in_at && ! $day->clock_out_at) {
            $raised->push($this->raise($staff, $day, Kind::NoClockOut, 0));
        }

        return $raised->filter();
    }

    private function raise(StaffRecord $staff, ?AttendanceDay $day, Kind $kind, int $minutes, ?CarbonInterface $date = null): ?AttendanceException
    {
        $date ??= Carbon::parse($day->work_date);
        $ex = AttendanceException::firstOrNew(['staff_record_id' => $staff->id, 'work_date' => $date->toDateString(), 'kind' => $kind->value]);
        if ($ex->exists && $ex->isResolved()) {
            return null;
        }
        $fresh = ! $ex->exists;
        $ex->fill(['attendance_day_id' => $day?->id, 'minutes' => min($minutes, 65000)]);
        if ($fresh) {
            $ex->fill(['status' => 'open', 'explain_by' => WorkingDays::add(today(), (int) Setting::get('attendance_explain_days', 2))->toDateString()]);
        }
        $ex->save();

        return $fresh ? $ex : null;
    }

    /**
     * Closes a working day: officers who must clock in and did not are marked on leave, away on official duty
     * (confirmed outside duty or approved travel) or absent; a clock-in without a clock-out is an exception.
     * Each officer with something new to explain is told once.
     *
     * @return array{absent: int, on_leave: int, outside: int, exceptions: int}
     */
    public function closeDay(CarbonInterface $date): array
    {
        $date = $date->copy()->startOfDay();
        $counts = ['absent' => 0, 'on_leave' => 0, 'outside' => 0, 'exceptions' => 0];
        if (! WorkingDays::isWorkingDay($date)) {
            return $counts;
        }
        $enforced = $this->enforced($date);
        $iso = $date->toDateString();
        $days = AttendanceDay::whereDate('work_date', $iso)->get()->keyBy('staff_record_id');
        $leave = LeaveRecord::where('status', 'granted')->whereDate('start_date', '<=', $iso)->whereDate('end_date', '>=', $iso)->pluck('staff_record_id')->flip();
        $outside = AttendanceOutsideDuty::where('status', 'confirmed')->covering($iso)->pluck('staff_record_id')->flip();
        $travelling = TravelRequest::whereIn('status', [TravelStatus::Approved->value, TravelStatus::Advanced->value, TravelStatus::Retiring->value, TravelStatus::Retired->value])
            ->whereDate('departs_on', '<=', $iso)->whereDate('returns_on', '>=', $iso)->pluck('traveller_id')->flip();
        $tell = [];

        AttendanceAccess::clockingStaff()->with('user')->orderBy('id')->chunk(200, function ($chunk) use (&$counts, &$tell, $days, $leave, $outside, $travelling, $enforced, $date, $iso) {
            foreach ($chunk as $staff) {
                DB::transaction(function () use ($staff, &$counts, &$tell, $days, $leave, $outside, $travelling, $enforced, $date, $iso) {
                    $day = $days->get($staff->id);
                    if ($day?->clock_in_at) {
                        $new = $this->raiseFromDay($day, $staff, closing: true);
                    } elseif ($day) {
                        return; // already marked (on leave, outside duty, excused)
                    } elseif (isset($leave[$staff->id])) {
                        AttendanceDay::create(['staff_record_id' => $staff->id, 'user_id' => $staff->user_id, 'work_date' => $iso, 'status' => Status::OnLeave, 'remarks' => 'On leave']);
                        $counts['on_leave']++;
                        $new = collect();
                    } elseif (isset($outside[$staff->id]) || isset($travelling[$staff->user_id])) {
                        AttendanceDay::create(['staff_record_id' => $staff->id, 'user_id' => $staff->user_id, 'work_date' => $iso, 'status' => Status::OutsideDuty,
                            'remarks' => isset($outside[$staff->id]) ? 'Official duty outside the office' : 'On approved travel']);
                        $counts['outside']++;
                        $new = collect();
                    } elseif ($enforced) {
                        $day = AttendanceDay::create(['staff_record_id' => $staff->id, 'user_id' => $staff->user_id, 'work_date' => $iso, 'status' => Status::Absent]);
                        $counts['absent']++;
                        $new = collect([$this->raise($staff, $day, Kind::Absent, 0, $date)])->filter();
                    } else {
                        return;
                    }
                    if ($new->isNotEmpty() && $staff->user) {
                        $counts['exceptions'] += $new->count();
                        $tell[$staff->user_id] = [$staff->user, $new];
                    }
                });
            }
        });

        foreach ($tell as [$user, $new]) {
            Notification::send($user, new OfficeNotice(
                'Please explain your attendance',
                $new->map(fn (AttendanceException $e) => $e->detail())->join(', ').' on '.$date->format('j M').'. Explain by '.$new->first()->explain_by->format('j M').'.',
                'attendance.index', [], 'Attendance'));
        }

        return $counts;
    }

    public function explain(AttendanceException $ex, string $text, User $by): void
    {
        if ($ex->staff?->user_id !== $by->id) {
            throw new AuthorizationException('Only the officer can explain.');
        }
        if ($ex->isResolved()) {
            throw ValidationException::withMessages(['explanation' => 'HR has already decided on this.']);
        }
        $ex->forceFill(['explanation' => trim($text), 'explained_at' => now(), 'status' => 'explained'])->save();
    }

    public function resolve(AttendanceException $ex, Resolution $resolution, ?string $note, User $by): void
    {
        if (! AttendanceAccess::isManager($by) || $ex->staff?->user_id === $by->id) {
            throw new AuthorizationException('Only HR can decide, and never on their own attendance.');
        }
        if ($ex->isResolved()) {
            throw ValidationException::withMessages(['resolution' => 'This has already been decided.']);
        }
        if ($resolution === Resolution::Leave && $ex->kind !== Kind::Absent) {
            throw ValidationException::withMessages(['resolution' => 'Only an absence can be counted as a day of leave.']);
        }
        DB::transaction(function () use ($ex, $resolution, $note, $by) {
            $leave = null;
            if ($resolution === Resolution::Leave) {
                $type = LeaveType::where('code', 'ANNUAL')->first() ?? LeaveType::orderBy('sort')->firstOrFail();
                $date = Carbon::parse($ex->work_date);
                $leave = $ex->staff->leaveRecords()->create([
                    'leave_type_id' => $type->id, 'year' => $date->year, 'start_date' => $date->toDateString(), 'end_date' => $date->toDateString(),
                    'resumption_date' => WorkingDays::add($date, 1)->toDateString(), 'days' => 1, 'status' => 'granted',
                    'note' => 'Absence on '.$date->format('j M Y').' counted as leave', 'granted_by' => $by->id,
                ]);
            }
            $ex->forceFill(['status' => 'resolved', 'resolution' => $resolution, 'resolution_note' => $note ? trim($note) : null,
                'resolved_by' => $by->id, 'resolved_at' => now(), 'leave_record_id' => $leave?->id])->save();

            $day = $ex->day ?? AttendanceDay::where('staff_record_id', $ex->staff_record_id)->whereDate('work_date', Carbon::parse($ex->work_date)->toDateString())->first();
            if ($day && $resolution->clears()) {
                $day->status = match (true) {
                    $resolution === Resolution::Leave => Status::OnLeave,
                    $resolution === Resolution::OutsideDuty => Status::OutsideDuty,
                    $day->status === Status::Absent => Status::Excused,
                    $day->status === Status::Late && $ex->kind === Kind::Late => Status::Present,
                    default => $day->status,
                };
                $day->save();
            }
        });
        if ($ex->staff?->user && $ex->staff->user->is_active) {
            Notification::send($ex->staff->user, new OfficeNotice('HR decided on your attendance',
                $ex->detail().' on '.$ex->work_date->format('j M').': '.mb_strtolower($resolution->label()).'.', 'attendance.index', [], 'Attendance'));
        }
    }

    /**
     * Official duty outside the office. Asked by the officer, it waits for their head; recorded by the head (or
     * HR, or someone over the officer) it is confirmed at once.
     *
     * @param  array{starts_on: string, ends_on: string, place: string, reason: string}  $data
     */
    public function askOutsideDuty(StaffRecord $staff, array $data, User $by): AttendanceOutsideDuty
    {
        $own = $staff->user_id === $by->id;
        if (! $own && ! AttendanceAccess::canRecordFor($by, $staff)) {
            throw new AuthorizationException('You may not record duty for this officer.');
        }
        $starts = Carbon::parse($data['starts_on'])->startOfDay();
        $ends = Carbon::parse($data['ends_on'])->startOfDay();
        if ($ends->lt($starts) || $starts->diffInDays($ends) > 31) {
            throw ValidationException::withMessages(['ends_on' => 'The last day must be on or after the first, within 31 days.']);
        }
        if ($starts->lt(today()->subDays(30))) {
            throw ValidationException::withMessages(['starts_on' => 'Duty more than 30 days ago cannot be recorded here: ask HR.']);
        }
        $confirmer = AttendanceAccess::confirmerFor($staff);
        $duty = AttendanceOutsideDuty::create([
            'staff_record_id' => $staff->id, 'starts_on' => $starts->toDateString(), 'ends_on' => $ends->toDateString(),
            'place' => trim($data['place']), 'reason' => trim($data['reason']), 'status' => 'pending',
            'requested_by' => $by->id, 'confirmer_id' => $confirmer?->id,
        ]);
        if (! $own || ! $confirmer) {
            $this->decideOutsideDuty($duty, true, $own ? 'No one above to confirm.' : null, $by, force: true);
        } elseif ($confirmer->is_active) {
            Notification::send($confirmer, new OfficeNotice('Official duty to confirm',
                $staff->displayName().': '.$duty->place.', '.$duty->datesLabel().'.', 'attendance.outside', [], 'Attendance'));
        }

        return $duty->refresh();
    }

    public function decideOutsideDuty(AttendanceOutsideDuty $duty, bool $confirm, ?string $note, User $by, bool $force = false): void
    {
        if (! $force && ! AttendanceAccess::canConfirm($by, $duty)) {
            throw new AuthorizationException('You may not confirm this.');
        }
        if (! $confirm && ! trim((string) $note)) {
            throw ValidationException::withMessages(['note' => 'Say why it is not confirmed.']);
        }
        DB::transaction(function () use ($duty, $confirm, $note, $by) {
            $duty->forceFill(['status' => $confirm ? 'confirmed' : 'declined', 'decided_by' => $by->id, 'decided_at' => now(), 'decision_note' => $note ? trim($note) : null])->save();
            if ($confirm) {
                $this->applyOutsideDuty($duty, $by);
            }
        });
        $officer = $duty->staff?->user;
        if ($officer && $officer->is_active && ! $officer->is($by)) {
            Notification::send($officer, new OfficeNotice($confirm ? 'Official duty confirmed' : 'Official duty not confirmed',
                $duty->place.', '.$duty->datesLabel().($note ? ': '.$note : '.'), 'attendance.outside', [], 'Attendance'));
        }
    }

    /** Days already closed in the period become official duty, and their absence or lateness is settled. */
    private function applyOutsideDuty(AttendanceOutsideDuty $duty, User $by): void
    {
        $from = $duty->starts_on->toDateString();
        $to = min($duty->ends_on->toDateString(), today()->toDateString());
        AttendanceDay::where('staff_record_id', $duty->staff_record_id)->whereBetween('work_date', [$from, $to])
            ->whereIn('status', [Status::Absent->value, Status::Excused->value])->update(['status' => Status::OutsideDuty->value, 'remarks' => 'Official duty outside the office']);
        AttendanceException::where('staff_record_id', $duty->staff_record_id)->whereBetween('work_date', [$from, $to])->unresolved()
            ->whereIn('kind', [Kind::Absent->value, Kind::Late->value, Kind::Early->value, Kind::NoClockOut->value])
            ->update(['status' => 'resolved', 'resolution' => Resolution::OutsideDuty->value, 'resolution_note' => 'Official duty confirmed: '.$duty->place,
                'resolved_by' => $by->id, 'resolved_at' => now()]);
    }

    public function cancelOutsideDuty(AttendanceOutsideDuty $duty, User $by): void
    {
        if ($duty->status !== 'pending' || $duty->requested_by !== $by->id) {
            throw new AuthorizationException('Only the person who asked can cancel, before it is decided.');
        }
        $duty->forceFill(['status' => 'cancelled', 'decided_at' => now()])->save();
    }

    /**
     * Sums for a period, by officer: days at work, late, absent, on leave, on duty outside, minutes late and the
     * average arrival time.
     *
     * @param  Collection<int, StaffRecord>  $staff
     * @return Collection<int, array<string, mixed>>
     */
    public function summary(Collection $staff, CarbonInterface $from, CarbonInterface $to): Collection
    {
        $days = AttendanceDay::whereIn('staff_record_id', $staff->pluck('id')->all())->whereBetween('work_date', [$from->toDateString(), $to->toDateString()])->get()->groupBy('staff_record_id');
        $working = 0;
        for ($d = $from->copy(); $d->lte($to); $d = $d->addDay()) {
            $working += WorkingDays::isWorkingDay($d) ? 1 : 0;
        }

        return $staff->map(function (StaffRecord $s) use ($days, $working) {
            $mine = $days->get($s->id, collect());
            $by = fn (Status $st) => $mine->filter(fn ($d) => $d->status === $st)->count();
            $arrivals = $mine->filter(fn ($d) => $d->clock_in_at)->map(fn ($d) => $d->clock_in_at->hour * 60 + $d->clock_in_at->minute);
            $avg = $arrivals->isNotEmpty() ? (int) round($arrivals->avg()) : null;

            return [
                'staff' => $s, 'working' => $working,
                'present' => $by(Status::Present), 'late' => $by(Status::Late), 'absent' => $by(Status::Absent), 'excused' => $by(Status::Excused),
                'on_leave' => $by(Status::OnLeave), 'outside' => $by(Status::OutsideDuty), 'late_minutes' => (int) $mine->sum('late_minutes'),
                'average_in' => $avg !== null ? sprintf('%02d:%02d', intdiv($avg, 60), $avg % 60) : null,
                'punctuality' => ($n = $by(Status::Present) + $by(Status::Late)) ? (int) round(100 * $by(Status::Present) / $n) : null,
            ];
        })->values();
    }
}
