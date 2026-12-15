<?php

namespace App\Models;

use App\Enums\MdaKind;
use App\Support\NtrAccess;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A ministry, department or agency that collects fees and other non-tax revenue for the State and sends Non-Tax
 * Revenue a return each month (or each quarter). A quarterly return is filed under the last month of the quarter.
 */
class NtrMda extends Model
{
    protected $fillable = ['name', 'abbreviation', 'kind', 'parent', 'revenue_items', 'address', 'contact_name', 'contact_title',
        'phone', 'email', 'frequency', 'returns_from', 'desk_officer_id', 'is_active', 'notes'];

    protected function casts(): array
    {
        return ['kind' => MdaKind::class, 'returns_from' => 'date', 'is_active' => 'boolean'];
    }

    public function returns(): HasMany
    {
        return $this->hasMany(NtrReturn::class)->orderByDesc('year')->orderByDesc('month');
    }

    public function followUps(): HasMany
    {
        return $this->hasMany(NtrFollowUp::class)->orderByDesc('happened_on')->orderByDesc('id');
    }

    public function deskOfficer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'desk_officer_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function isQuarterly(): bool
    {
        return $this->frequency === 'quarterly';
    }

    /** The last day for the return of a period: the due day (a setting) of the month after it. */
    public static function dueDate(int $year, int $month): CarbonImmutable
    {
        $next = CarbonImmutable::create($year, $month, 1)->addMonth();

        return $next->day(min(NtrAccess::returnDueDay(), $next->daysInMonth));
    }

    public function periodLabel(int $year, int $month): string
    {
        $end = CarbonImmutable::create($year, $month, 1);

        return $this->isQuarterly() ? $end->subMonths(2)->format('M').' – '.$end->format('M Y') : $end->format('F Y');
    }

    /**
     * The periods whose return was due by $asOf, from the first period expected, as [year, month] pairs.
     *
     * @return array<int, array{0: int, 1: int}>
     */
    public function expectedPeriods(?CarbonImmutable $asOf = null): array
    {
        $asOf ??= CarbonImmutable::today();
        $p = CarbonImmutable::parse($this->returns_from)->startOfMonth();
        if ($this->isQuarterly()) {
            $p = $p->month((int) ceil($p->month / 3) * 3);
        }
        $out = [];
        while (self::dueDate($p->year, $p->month)->lt($asOf->startOfDay()) && count($out) < 120) {
            $out[] = [$p->year, $p->month];
            $p = $p->addMonths($this->isQuarterly() ? 3 : 1);
        }

        return $out;
    }

    /** @return array<int, array{0: int, 1: int}> periods due by $asOf with no return */
    public function outstandingPeriods(?CarbonImmutable $asOf = null): array
    {
        if (! $this->is_active) {
            return [];
        }
        $have = ($this->relationLoaded('returns') ? $this->returns : $this->returns()->get())
            ->map(fn (NtrReturn $r) => $r->year.'-'.$r->month)->all();

        return array_values(array_filter($this->expectedPeriods($asOf), fn ($p) => ! in_array($p[0].'-'.$p[1], $have, true)));
    }
}
