<?php

namespace App\Support;

use App\Enums\FileCategory;
use App\Enums\FileClassification;
use App\Models\Directorate;
use App\Models\OfficeFile;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Who may read a file's contents, in PHP (one file) and SQL (lists). The two
 * must agree; tests cover both.
 *
 * Always: the custodian, whoever holds the file now, the Executive Chairman, and
 * the Director and supervising ED of the owning directorate. Open files: all
 * staff. Restricted: staff of the owning directorate (EDs for files of the
 * Chairman's office), the P.A.s of the office the directorate belongs to, file
 * managers (Registry) and document auditors.
 * Confidential: also holders of "audit confidential documents"; staff personal
 * files also HR. Confidential files are not listed to anyone else.
 */
final class FileAccess
{
    public static function canRead(User $user, OfficeFile $file): bool
    {
        if ($user->isEc() || $file->custodian_id === $user->id || $file->holder_id === $user->id) {
            return true;
        }
        if ($file->directorate_id && in_array($file->directorate_id, self::ledDirectorates($user), true)) {
            return true;
        }
        if ($file->category === FileCategory::Personal && $user->can(Roles::MANAGE_STAFF)) {
            return true;
        }

        return match ($file->classification) {
            FileClassification::Open => true,
            FileClassification::Restricted => $user->isFileManager() || $user->can(Roles::AUDIT_DOCUMENTS) || $user->can(Roles::AUDIT_CONFIDENTIAL)
                || ($file->directorate_id ? $user->directorate_id === $file->directorate_id : $user->isExecutive())
                || $user->paCovers($file->directorate_id),
            FileClassification::Confidential => $user->can(Roles::AUDIT_CONFIDENTIAL),
        };
    }

    /** May see that the file exists (number, title, where it is) and ask for it. */
    public static function canSee(User $user, OfficeFile $file): bool
    {
        return $file->classification !== FileClassification::Confidential || $user->isFileManager() || self::canRead($user, $file);
    }

    public static function readableScope(Builder $query, User $user): Builder
    {
        if ($user->isEc()) {
            return $query;
        }

        return $query->where(fn (Builder $w) => self::readableConditions($w, $user));
    }

    public static function visibleScope(Builder $query, User $user): Builder
    {
        if ($user->isEc() || $user->isFileManager()) {
            return $query;
        }

        return $query->where(fn (Builder $w) => $w->where('classification', '!=', FileClassification::Confidential->value)
            ->orWhere(fn (Builder $r) => self::readableConditions($r, $user)));
    }

    private static function readableConditions(Builder $w, User $user): void
    {
        $w->where('custodian_id', $user->id)
            ->orWhere('holder_id', $user->id)
            ->orWhere('classification', FileClassification::Open->value);

        if ($led = self::ledDirectorates($user)) {
            $w->orWhereIn('directorate_id', $led);
        }
        if ($user->can(Roles::MANAGE_STAFF)) {
            $w->orWhere('category', FileCategory::Personal->value);
        }
        if ($user->isFileManager() || $user->can(Roles::AUDIT_DOCUMENTS) || $user->can(Roles::AUDIT_CONFIDENTIAL)) {
            $w->orWhere('classification', FileClassification::Restricted->value);
        }
        if ($user->can(Roles::AUDIT_CONFIDENTIAL)) {
            $w->orWhere('classification', FileClassification::Confidential->value);
        }
        if ($user->directorate_id) {
            $w->orWhere(fn (Builder $r) => $r->where('classification', FileClassification::Restricted->value)->where('directorate_id', $user->directorate_id));
        }
        if ($user->isExecutive()) {
            $w->orWhere(fn (Builder $r) => $r->where('classification', FileClassification::Restricted->value)->whereNull('directorate_id'));
        }
        // A P.A. keeps the restricted files of their office
        $office = $user->paOffice();
        if ($office['ec']) {
            $w->orWhere(fn (Builder $r) => $r->where('classification', FileClassification::Restricted->value)->whereNull('directorate_id'));
        }
        if ($office['directorates']) {
            $w->orWhere(fn (Builder $r) => $r->where('classification', FileClassification::Restricted->value)->whereIn('directorate_id', $office['directorates']));
        }
    }

    /** Directorates the user heads or supervises as ED. @return int[] */
    public static function ledDirectorates(User $user): array
    {
        return Directorate::where('head_user_id', $user->id)->orWhere('supervising_ed_id', $user->id)->pluck('id')->all();
    }
}
