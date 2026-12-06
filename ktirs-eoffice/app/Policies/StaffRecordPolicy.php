<?php

namespace App\Policies;

use App\Models\StaffRecord;
use App\Models\User;
use App\Support\Roles;

/**
 * Who may see and change personnel records.
 *  - HR (manage staff records) keeps every record, except their own: a change
 *    to an HR officer's own record is made by another HR officer.
 *  - Auditors and anyone with "view staff records", the EC and EDs read the whole roll.
 *  - Directors and heads of department read the roll of the unit they head.
 *  - Everyone reads their own record.
 * Personal details (date of birth, NIN, address, bank, pension) are shown only
 * to HR and to the person themselves.
 */
class StaffRecordPolicy
{
    public function viewAny(User $user): bool
    {
        return self::seesWholeRoll($user) || StaffRecord::headedUnits($user) !== ['directorates' => [], 'departments' => []];
    }

    public function view(User $user, StaffRecord $record): bool
    {
        if ($record->user_id === $user->id || self::seesWholeRoll($user)) {
            return true;
        }
        $units = StaffRecord::headedUnits($user);

        return in_array($record->directorate_id, $units['directorates'], true)
            || in_array($record->department_id, $units['departments'], true);
    }

    public function viewSensitive(User $user, StaffRecord $record): bool
    {
        return $record->user_id === $user->id || $user->can(Roles::MANAGE_STAFF);
    }

    public function create(User $user): bool
    {
        return $user->can(Roles::MANAGE_STAFF);
    }

    /** Edit details, status, postings, history, leave and the personnel file. */
    public function update(User $user, StaffRecord $record): bool
    {
        return $user->can(Roles::MANAGE_STAFF) && $record->user_id !== $user->id;
    }

    public static function seesWholeRoll(User $user): bool
    {
        return $user->isExecutive() || $user->can(Roles::MANAGE_STAFF) || $user->can(Roles::VIEW_STAFF);
    }
}
