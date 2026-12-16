<?php

namespace App\Support;

use App\Enums\IntelClassification;
use App\Models\Directorate;
use App\Models\IntelCase;
use App\Models\IntelCaseMember;
use App\Models\IntelEscalation;
use App\Models\IntelTip;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Intelligence & Investigation (IIU, a setting). Cases are seen only by the EC, the lead officer and the people
 * named on them, plus the head of the unit (unless secret) and every intelligence officer (if restricted).
 * Nobody sees a case through a delegation or a P.A. office, and the member of staff a case is about never sees it.
 */
final class IntelAccess
{
    public static function department(): ?Directorate
    {
        return Directorate::where('abbreviation', (string) config('eoffice.intelligence_department', 'IIU'))->first();
    }

    /** The head of Intelligence & Investigation. */
    public static function head(): ?User
    {
        $id = self::department()?->head_user_id;

        return $id ? User::active()->find($id) : null;
    }

    public static function isHead(User $user): bool
    {
        $id = self::department()?->head_user_id;

        return $id !== null && (int) $id === $user->id;
    }

    /** An intelligence officer: the head of the unit or anyone with the intelligence role. */
    public static function isOfficer(User $user): bool
    {
        return self::isHead($user) || $user->can(Roles::DO_INTEL);
    }

    /** Runs the unit: the EC and the head. */
    public static function isManager(User $user): bool
    {
        return $user->isEc() || self::isHead($user);
    }

    public static function canOpenCase(User $user): bool
    {
        return $user->is_active && (self::isOfficer($user) || $user->isEc());
    }

    /** Who may choose each classification: secret is for the EC and the head only. @return array<string, string> */
    public static function classifications(User $user): array
    {
        return collect(IntelClassification::cases())
            ->filter(fn ($c) => $c !== IntelClassification::Secret || self::isManager($user))
            ->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }

    /** The unit's own work: the Intelligence menu, case lists and reports. */
    public static function usesModule(User $user): bool
    {
        return self::isOfficer($user) || $user->isEc() || self::namedAnywhere($user);
    }

    public static function namedAnywhere(User $user): bool
    {
        return IntelCase::where('lead_id', $user->id)->exists()
            || IntelCaseMember::where('user_id', $user->id)->whereNull('revoked_at')->exists();
    }

    public static function member(User $user, IntelCase $case): ?IntelCaseMember
    {
        return $case->relationLoaded('activeMembers')
            ? $case->activeMembers->firstWhere('user_id', $user->id)
            : $case->activeMembers()->where('user_id', $user->id)->first();
    }

    public static function seesCase(User $user, IntelCase $case): bool
    {
        if (! $user->is_active || ($case->subject_user_id && $case->subject_user_id === $user->id)) {
            return false;
        }
        if ($user->isEc() || $case->lead_id === $user->id || self::member($user, $case)) {
            return true;
        }
        if ($case->classification !== IntelClassification::Secret && self::isHead($user)) {
            return true;
        }

        return $case->classification === IntelClassification::Restricted && self::isOfficer($user);
    }

    /** May add evidence, reports, findings and notes: on a live case, a manager who sees it, the lead, or a contributing member. */
    public static function canContribute(User $user, IntelCase $case): bool
    {
        if (! $case->status->isLive() || ! self::seesCase($user, $case)) {
            return false;
        }

        return self::isManager($user) || $case->lead_id === $user->id || self::member($user, $case)?->level === 'contribute';
    }

    /** May change the case, its lead and who is on it, review reports, decide findings and close it. */
    public static function canManage(User $user, IntelCase $case): bool
    {
        return self::isManager($user) && self::seesCase($user, $case);
    }

    /** Moves the case along (start, send for review): the lead or a manager. */
    public static function canLead(User $user, IntelCase $case): bool
    {
        return self::seesCase($user, $case) && ($case->lead_id === $user->id || self::isManager($user));
    }

    /** The case brief: managers and the lead. */
    public static function canPrint(User $user, IntelCase $case): bool
    {
        return self::canLead($user, $case);
    }

    /** Cases $user may see, by the same rules as seesCase. */
    public static function scopeCases(Builder $query, User $user): Builder
    {
        $query->where(fn ($q) => $q->whereNull('subject_user_id')->orWhere('subject_user_id', '!=', $user->id));
        if (! $user->is_active) {
            return $query->whereRaw('1 = 0');
        }
        if ($user->isEc()) {
            return $query;
        }
        $head = self::isHead($user);
        $officer = self::isOfficer($user);

        return $query->where(function ($q) use ($user, $head, $officer) {
            $q->where('lead_id', $user->id)
                ->orWhereHas('activeMembers', fn ($m) => $m->where('user_id', $user->id));
            if ($head) {
                $q->orWhere('classification', '!=', IntelClassification::Secret->value);
            } elseif ($officer) {
                $q->orWhere('classification', IntelClassification::Restricted->value);
            }
        });
    }

    // ------------------------------------------------------------------ information (tips)

    /** Handles information given: the head (or, with no head, the EC). */
    public static function handlesTips(User $user): bool
    {
        return self::isManager($user);
    }

    public static function seesTip(User $user, IntelTip $tip): bool
    {
        return $tip->reporter_id === $user->id || self::handlesTips($user);
    }

    /** The name investigators see for whoever gave the information. */
    public static function reporterName(User $user, IntelTip $tip): string
    {
        if (! $tip->hide_name || $tip->reporter_id === $user->id || self::handlesTips($user)) {
            return $tip->reporter?->name ?? '–';
        }

        return 'A member of staff (name withheld)';
    }

    // ------------------------------------------------------------------ escalations

    public static function canAnswerEscalation(User $user, IntelEscalation $escalation): bool
    {
        return $escalation->to_user_id === $user->id && $escalation->status !== 'actioned';
    }
}
