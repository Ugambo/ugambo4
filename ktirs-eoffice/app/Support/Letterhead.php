<?php

namespace App\Support;

use App\Models\Department;
use App\Models\Directorate;
use App\Models\ExecutiveDirectorate;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * The official letterhead, as on the Service's letter paper: the seal, KATSINA STATE / INTERNAL REVENUE SERVICE,
 * the address and contacts, and a band naming the office the paper comes from (e.g. ADMINISTRATION & GENERAL
 * SERVICES DEPARTMENT). Memos carry the directorate and department under the name instead.
 */
class Letterhead
{
    /** @return array{name: string, line1: string, line2: ?string, short: string, address: ?string, phone: ?string, email: ?string, website: ?string, slogan: ?string} */
    public static function org(): array
    {
        $name = (string) Setting::get('org_name');
        // "Katsina State Internal Revenue Service" → KATSINA STATE / INTERNAL REVENUE SERVICE
        [$line1, $line2] = preg_match('/^(.*?\bState)\s+(.+)$/i', $name, $m) ? [$m[1], $m[2]] : [$name, null];

        return [
            'name' => $name, 'line1' => $line1, 'line2' => $line2, 'short' => (string) Setting::get('org_short_name'),
            'address' => Setting::get('org_address') ?: null, 'phone' => Setting::get('org_phone') ?: null,
            'email' => Setting::get('org_email') ?: null, 'website' => Setting::get('org_website') ?: null,
            'slogan' => Setting::get('org_slogan') ?: null,
        ];
    }

    /** A unit's name as it reads on paper: "Administration & General Services Department", "Internal Audit Unit". */
    public static function unitName(Directorate $unit): string
    {
        if (preg_match('/\b(Department|Unit|Office|Directorate|Division)$/i', $unit->name)) {
            return $unit->name;
        }

        return $unit->name.($unit->reportsToEc() && str_ends_with((string) $unit->abbreviation, 'U') ? ' Unit' : ' Department');
    }

    /** The office of the EC or an ED that a person writes from (their own, or their principal's as P.A.). */
    public static function officeName(?User $author): ?string
    {
        $principal = $author ? Office::principalFor($author) : null;
        if (! $principal || ! ($author->isEc() || $author->isEd() || $author->isPa())) {
            return null;
        }
        if ($principal->isEc()) {
            return 'Office of the Executive Chairman';
        }
        $ed = ExecutiveDirectorate::where('ed_user_id', $principal->id)->value('name');

        return $ed ? 'Office of the Executive Director, '.$ed : Office::label($principal);
    }

    /**
     * The words in the band: by default the department the paper comes from, as on the sample letter; with the
     * setting letterhead_band = directorate, the ED-led directorate it sits in instead.
     */
    public static function band(?Directorate $unit, ?User $author = null): ?string
    {
        if (! $unit) {
            $office = self::officeName($author);

            return $office ? mb_strtoupper($office) : null;
        }
        if (Setting::get('letterhead_band', 'department') === 'directorate' && $unit->executiveDirectorate) {
            return mb_strtoupper($unit->executiveDirectorate->name);
        }

        return mb_strtoupper(self::unitName($unit));
    }

    /** The band for a unit known by its code (ICTD, LSD …), for papers that belong to one department. */
    public static function bandFor(string $abbreviation): ?string
    {
        $unit = Directorate::where('abbreviation', $abbreviation)->first();

        return $unit ? self::band($unit) : null;
    }

    /**
     * The lines under the name on a memo: the directorate, then the department (and the unit within it when the
     * memo comes from one), e.g. Digital and Statistics Directorate / ICT & Database Management Department.
     *
     * @return list<string>
     */
    public static function memoLines(?Directorate $unit, ?Department $section, ?User $author): array
    {
        if (! $unit) {
            return array_values(array_filter([self::officeName($author)]));
        }

        return array_values(array_filter([
            $unit->executiveDirectorate?->name ?? ($unit->reportsToEc() ? 'Office of the Executive Chairman' : null),
            self::unitName($unit),
        ]));
    }

    /** "The Director, ICT & Database Management": a designation laid out as on a memo, in two lines at the first comma. */
    public static function addressLines(?User $user, ?string $fallbackUnit = null): array
    {
        if (! $user) {
            return [];
        }
        $title = $user->designation ?: $user->rank->label();
        [$first, $rest] = array_pad(array_map('trim', explode(',', $title, 2)), 2, null);
        $first = preg_match('/^(The|Ag\.?|Acting)\b/i', $first) || $user->isPa() ? $first : 'The '.$first;

        return array_values(array_filter([$first.($rest || $fallbackUnit ? ',' : ''), $rest ?: $fallbackUnit]));
    }

    /** 19th July, 2024 */
    public static function date($date): string
    {
        return $date ? Carbon::parse($date)->format('jS F, Y') : '';
    }
}
