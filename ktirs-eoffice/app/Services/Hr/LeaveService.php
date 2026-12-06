<?php

namespace App\Services\Hr;

use App\Models\Document;
use App\Models\LeaveRecord;
use App\Models\LeaveType;
use App\Models\Setting;
use App\Models\StaffRecord;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Leave arithmetic and the leave register. Working-day leave skips weekends and
 * the public holidays in Settings; calendar-day leave (e.g. maternity) does not.
 */
class LeaveService
{
    public static function days(LeaveType $type, CarbonInterface $start, CarbonInterface $end): int
    {
        if ($end->lt($start)) {
            return 0;
        }
        if (! $type->working_days) {
            return (int) $start->copy()->startOfDay()->diffInDays($end->copy()->startOfDay()) + 1;
        }
        $holidays = self::holidays();
        $days = 0;
        for ($d = $start->copy()->startOfDay(); $d->lte($end); $d = $d->addDay()) {
            if (! $d->isWeekend() && ! isset($holidays[$d->toDateString()])) {
                $days++;
            }
        }

        return $days;
    }

    /** First working day after the leave ends. */
    public static function resumption(CarbonInterface $end): Carbon
    {
        $holidays = self::holidays();
        $d = Carbon::instance($end)->startOfDay()->addDay();
        while ($d->isWeekend() || isset($holidays[$d->toDateString()])) {
            $d->addDay();
        }

        return $d;
    }

    /**
     * Problems with a request for $type from $start to $end, keyed for the form.
     *
     * @return array<string,string>
     */
    public function check(StaffRecord $staff, LeaveType $type, CarbonInterface $start, CarbonInterface $end, string $prefix = '', ?int $ignoreId = null): array
    {
        $errors = [];
        if (! $staff->status->allowsLogin()) {
            $errors[$prefix.'leave_type_id'] = 'Leave can only be recorded for staff in service.';
        }
        if (! $type->is_active) {
            $errors[$prefix.'leave_type_id'] = 'That type of leave is no longer offered.';
        }
        if (! $type->allows($staff)) {
            $errors[$prefix.'leave_type_id'] = $type->name.' is not available to '.($staff->gender === 'female' ? 'female' : 'male').' staff.';
        }
        if ($end->lt($start)) {
            $errors[$prefix.'end_date'] = 'The last day cannot be before the first day.';

            return $errors;
        }
        if ($start->year !== $end->year) {
            $errors[$prefix.'end_date'] = 'Leave cannot run into the next year. Apply for the days in each year separately.';
        }
        $days = self::days($type, $start, $end);
        if ($days === 0) {
            $errors[$prefix.'end_date'] = 'Those dates contain no working days.';
        }
        $balance = $staff->leaveBalance($type, $start->year);
        if ($balance !== null && $days > $balance + ($ignoreId ? (int) LeaveRecord::find($ignoreId)?->days : 0)) {
            $errors[$prefix.'end_date'] = "That is {$days} day(s), but only {$balance} day(s) of {$type->name} remain for {$start->year}.";
        }
        $overlap = $staff->leaveRecords()->granted()
            ->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))
            ->whereDate('start_date', '<=', $end)->whereDate('end_date', '>=', $start)->with('type')->first();
        if ($overlap) {
            $errors[$prefix.'start_date'] = 'Overlaps leave already granted: '.$overlap->type->name.' from '.$overlap->start_date->format('j M').' to '.$overlap->end_date->format('j M Y').'.';
        }

        return $errors;
    }

    public function record(StaffRecord $staff, LeaveType $type, CarbonInterface $start, CarbonInterface $end, User $by, array $extra = [], ?Document $document = null): LeaveRecord
    {
        $record = $staff->leaveRecords()->create([
            'leave_type_id' => $type->id,
            'year' => $start->year,
            'start_date' => $start->toDateString(),
            'end_date' => $end->toDateString(),
            'resumption_date' => self::resumption($end)->toDateString(),
            'days' => self::days($type, $start, $end),
            'document_id' => $document?->id,
            'relief_user_id' => $extra['relief_user_id'] ?? null,
            'note' => $extra['note'] ?? null,
            'status' => 'granted',
            'granted_by' => $by->id,
        ]);

        activity('hr')->causedBy($by)->performedOn($staff)->event('leave_granted')
            ->withProperties(['type' => $type->name, 'from' => $start->toDateString(), 'to' => $end->toDateString(), 'days' => $record->days, 'reference' => $document?->reference])
            ->log('Leave granted');

        return $record;
    }

    public function cancel(LeaveRecord $record, User $by, string $reason): void
    {
        $record->forceFill(['status' => 'cancelled', 'note' => trim(($record->note ? $record->note.' | ' : '').'Cancelled: '.$reason)])->save();
        activity('hr')->causedBy($by)->performedOn($record->staff)->event('leave_cancelled')
            ->withProperties(['leave_record_id' => $record->id, 'reason' => $reason])->log('Leave cancelled');
    }

    /** @return array<string,bool> */
    private static function holidays(): array
    {
        $out = [];
        foreach (preg_split('/[\s,]+/', (string) Setting::get('public_holidays', ''), -1, PREG_SPLIT_NO_EMPTY) as $date) {
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                $out[$date] = true;
            }
        }

        return $out;
    }
}
