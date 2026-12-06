<?php

namespace App\Services\Hr;

use App\Models\Department;
use App\Models\Directorate;
use App\Models\Posting;
use App\Models\StaffRecord;
use App\Models\User;
use App\Notifications\HrNotice;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Postings and redeployments. From the effective date the officer's dashboard,
 * register and head-of-unit access follow the new unit; documents stay with the
 * unit they were written in; the officer keeps access to work they wrote or
 * handled; open items move to the named handover officer.
 */
class PostingService
{
    public function __construct(private Handover $handover) {}

    public function schedule(StaffRecord $staff, array $data, User $by): Posting
    {
        if ($staff->hasLeft()) {
            throw ValidationException::withMessages(['to_directorate_id' => 'This officer is no longer in service.']);
        }
        if ($staff->postings()->where('status', 'scheduled')->exists()) {
            throw ValidationException::withMessages(['effective_date' => 'This officer already has a posting waiting to take effect. Cancel it first.']);
        }

        return DB::transaction(function () use ($staff, $data, $by) {
            $posting = new Posting($data);
            $posting->staff_record_id = $staff->id;
            $posting->from_directorate_id = $staff->directorate_id;
            $posting->from_department_id = $staff->department_id;
            $posting->status = 'scheduled';
            $posting->recorded_by = $by->id;
            $posting->save();

            activity('hr')->causedBy($by)->performedOn($staff)->event('posting_scheduled')
                ->withProperties(['to' => Posting::unitLabel($posting->toDirectorate, $posting->toDepartment), 'effective' => $posting->effective_date->toDateString()])
                ->log('Posting recorded');

            if ($posting->effective_date->lte(today())) {
                $this->apply($posting, $by);
            }

            return $posting->fresh();
        });
    }

    public function apply(Posting $posting, ?User $by = null): void
    {
        if ($posting->status !== 'scheduled') {
            return;
        }

        DB::transaction(function () use ($posting, $by) {
            $staff = $posting->staff()->lockForUpdate()->first();
            $user = $staff->user;
            $by ??= $posting->recorder ?? $user;

            if ($user) {
                // Head-of-unit access stays with the unit, not the person
                Directorate::where('head_user_id', $user->id)->update(['head_user_id' => null]);
                Department::where('head_user_id', $user->id)->update(['head_user_id' => null]);
            }

            $staff->directorate_id = $posting->to_directorate_id;
            $staff->department_id = $posting->to_department_id;
            if ($posting->new_designation) {
                $staff->designation = $posting->new_designation;
            }
            if ($posting->new_rank) {
                $staff->rank = $posting->new_rank;
            }
            $staff->date_posted_to_current = $posting->effective_date;
            $staff->updated_by = $by?->id;
            $staff->save(); // pushes the new unit to the login account

            $moved = 0;
            if ($user) {
                if ($posting->head_of === 'directorate' && $posting->to_directorate_id) {
                    Directorate::whereKey($posting->to_directorate_id)->update(['head_user_id' => $user->id]);
                } elseif ($posting->head_of === 'department' && $posting->to_department_id) {
                    Department::whereKey($posting->to_department_id)->update(['head_user_id' => $user->id]);
                }

                $to = $posting->handoverTo;
                if ($to && $by) {
                    $moved = $this->handover->handOver($user, $to, $by,
                        'Handed over on posting of '.$user->name.' to '.Posting::unitLabel($posting->toDirectorate, $posting->toDepartment)
                        .($posting->reference ? ' (ref. '.$posting->reference.')' : '').'.');
                }
                $this->handover->endDelegations($user);

                $user->notify(new HrNotice(
                    'You have been posted to '.Posting::unitLabel($posting->toDirectorate, $posting->toDepartment),
                    'Effective '.$posting->effective_date->format('j M Y').'. Your dashboard and registers now follow your new unit; your earlier work stays available to you.',
                    'hr.my-record',
                ));
            }

            $posting->forceFill(['status' => 'applied', 'applied_at' => now(), 'items_handed_over' => $moved])->save();

            activity('hr')->causedBy($by)->performedOn($staff)->event('posting_applied')
                ->withProperties(['posting_id' => $posting->id, 'items_handed_over' => $moved])->log('Posting took effect');
        });
    }

    public function cancel(Posting $posting, User $by): void
    {
        if ($posting->status !== 'scheduled') {
            throw ValidationException::withMessages(['posting' => 'Only a posting that has not yet taken effect can be cancelled.']);
        }
        $posting->forceFill(['status' => 'cancelled'])->save();
        activity('hr')->causedBy($by)->performedOn($posting->staff)->event('posting_cancelled')
            ->withProperties(['posting_id' => $posting->id])->log('Posting cancelled');
    }

    /** Applies every scheduled posting whose date has come (run daily by the scheduler). */
    public function applyDue(): int
    {
        $count = 0;
        Posting::where('status', 'scheduled')->whereDate('effective_date', '<=', today())->orderBy('effective_date')->orderBy('id')
            ->each(function (Posting $posting) use (&$count) {
                $this->apply($posting);
                $count++;
            });

        return $count;
    }
}
