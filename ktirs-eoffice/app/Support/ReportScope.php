<?php

namespace App\Support;

use App\Models\Directorate;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Which part of the organisation a person's reports cover: everything for the
 * EC and document auditors; the directorates an ED supervises or a Director
 * heads; for a P.A., their office. Others have no management reports.
 */
final class ReportScope
{
    /** @param  int[]  $directorates */
    private function __construct(public readonly bool $all, public readonly array $directorates, public readonly bool $ecOffice) {}

    public static function for(User $user): ?self
    {
        if ($user->isEc() || $user->can(Roles::AUDIT_DOCUMENTS)) {
            return new self(true, Directorate::pluck('id')->all(), true);
        }
        $led = Directorate::where('head_user_id', $user->id)->orWhere('supervising_ed_id', $user->id)->pluck('id')->all();
        if ($led) {
            return new self(false, $led, false);
        }
        if ($user->isPa()) {
            $office = $user->paOffice();
            if ($office['ec'] || $office['directorates']) {
                return new self(false, $office['directorates'], $office['ec']);
            }
        }

        return null;
    }

    /** Narrowed to one directorate ('ec' for the Chairman's office), if it is in scope. */
    public function only(?string $directorate): self
    {
        if ($directorate === 'ec') {
            return $this->ecOffice ? new self(false, [], true) : $this;
        }
        if ($directorate !== null && in_array((int) $directorate, $this->directorates, true)) {
            return new self(false, [(int) $directorate], false);
        }

        return $this;
    }

    /** Limits a query on a table with a directorate_id column. */
    public function apply(Builder $query, string $column = 'directorate_id'): Builder
    {
        if ($this->all) {
            return $query;
        }

        return $query->where(fn (Builder $w) => $w->whereIn($column, $this->directorates ?: [0])
            ->when($this->ecOffice, fn ($q) => $q->orWhereNull($column)));
    }

    /** "Whole organisation" / "FOD, PITD" / "Office of the EC". */
    public function label(): string
    {
        if ($this->all) {
            return 'Whole organisation';
        }
        $parts = Directorate::whereIn('id', $this->directorates)->orderBy('abbreviation')->pluck('abbreviation')->all();
        if ($this->ecOffice) {
            array_unshift($parts, 'Office of the EC');
        }

        return implode(', ', $parts) ?: '—';
    }

    /** Choices for the directorate filter. @return array<string, string> */
    public function options(): array
    {
        $options = $this->ecOffice ? ['ec' => 'Office of the EC'] : [];
        foreach (Directorate::whereIn('id', $this->directorates)->ordered()->get(['id', 'name', 'abbreviation']) as $d) {
            $options[(string) $d->id] = $d->name.' ('.$d->abbreviation.')';
        }

        return $options;
    }
}
