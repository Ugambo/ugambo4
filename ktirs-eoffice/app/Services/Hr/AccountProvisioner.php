<?php

namespace App\Services\Hr;

use App\Models\StaffRecord;
use App\Models\User;
use App\Support\Password;

/**
 * Creates the login account for a staff record (ICT). The account takes its
 * name, staff ID, rank and posting from the record and starts with a
 * temporary password that must be changed at first sign-in.
 */
class AccountProvisioner
{
    /** @return array{0: User, 1: string} the account and its temporary password */
    public function create(StaffRecord $staff, User $by, ?string $email = null, bool $emailNotifications = true): array
    {
        $password = Password::generate();
        $email = $email ?? $staff->email;
        if ($email && User::where('email', $email)->exists()) {
            $email = null; // the address belongs to another login; they sign in with their staff ID
        }

        $user = new User([
            'staff_id' => $staff->file_number,
            'name' => $staff->displayName(),
            'email' => $email ? strtolower($email) : null,
            'phone' => $staff->phone,
            'rank' => $staff->rank,
            'designation' => $staff->designation ?: $staff->rank->label(),
            'directorate_id' => $staff->directorate_id,
            'department_id' => $staff->department_id,
            'email_notifications' => $emailNotifications,
        ]);
        $user->password = $password;
        $user->must_change_password = true;
        $user->is_active = true;
        $user->save();

        $staff->user_id = $user->id;
        $staff->saveQuietly();

        activity('admin')->causedBy($by)->performedOn($user)->event('account_created')
            ->withProperties(['file_number' => $staff->file_number])->log('Created login account from HR record');

        return [$user, $password];
    }
}
