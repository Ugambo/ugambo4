<?php

namespace App\Models;

use App\Models\Concerns\StoresPlainDates;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A key performance indicator kept by Planning, Research & Statistics: what is measured, the unit answerable for it,
 * its target and how often it is read. The officer named (or the head of the unit) records a reading for each period.
 */
class PlanningKpi extends Model
{
    use StoresPlainDates;

    public const CATEGORIES = [
        'revenue' => 'Revenue', 'compliance' => 'Compliance', 'service' => 'Taxpayer service',
        'people' => 'Staff and training', 'operations' => 'Operations', 'ict' => 'ICT and data',
    ];

    public const MEASURES = ['percent' => 'Per cent (%)', 'naira' => 'Naira (₦)', 'number' => 'Number', 'days' => 'Days'];

    public const FREQUENCIES = ['monthly' => 'Monthly', 'quarterly' => 'Quarterly', 'yearly' => 'Yearly'];

    protected array $plainDates = ['starts_on'];

    protected $fillable = ['code', 'name', 'description', 'category', 'directorate_id', 'reporter_id', 'measure', 'baseline', 'target',
        'higher_is_better', 'frequency', 'starts_on', 'is_active', 'created_by'];

    protected function casts(): array
    {
        return ['baseline' => 'decimal:2', 'target' => 'decimal:2', 'higher_is_better' => 'boolean', 'is_active' => 'boolean', 'starts_on' => 'date'];
    }

    public function directorate(): BelongsTo
    {
        return $this->belongsTo(Directorate::class);
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }

    public function readings(): HasMany
    {
        return $this->hasMany(PlanningKpiReading::class)->orderByDesc('period_ends_on');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /** Who records the readings: the officer named, else the head of the unit. */
    public function answerable(): ?User
    {
        $user = $this->reporter ?? ($this->directorate?->head_user_id ? User::find($this->directorate->head_user_id) : null);

        return $user?->is_active ? $user : null;
    }

    public function categoryLabel(): string
    {
        return self::CATEGORIES[$this->category] ?? ucfirst($this->category);
    }

    public function frequencyLabel(): string
    {
        return self::FREQUENCIES[$this->frequency] ?? $this->frequency;
    }

    public function format(float|string|null $value): string
    {
        if ($value === null) {
            return '—';
        }
        $v = (float) $value;
        $n = number_format($v, fmod($v, 1.0) == 0.0 ? 0 : 2);

        return match ($this->measure) {
            'percent' => $n.'%',
            'naira' => '₦'.$n,
            'days' => $n.' day'.($v == 1.0 ? '' : 's'),
            default => $n,
        };
    }

    /** The period a date falls in: its key, its last day and a label. @return array{0: string, 1: CarbonImmutable, 2: string} */
    public function periodOf(CarbonImmutable $date): array
    {
        return match ($this->frequency) {
            'monthly' => [$date->format('Y-m'), $date->endOfMonth()->startOfDay(), $date->format('M Y')],
            'quarterly' => [$date->year.'-Q'.$date->quarter, $date->endOfQuarter()->startOfDay(), 'Q'.$date->quarter.' '.$date->year],
            default => [(string) $date->year, $date->endOfYear()->startOfDay(), (string) $date->year],
        };
    }

    public function periodLabel(string $key): string
    {
        return match (true) {
            (bool) preg_match('/^\d{4}-\d{2}$/', $key) => CarbonImmutable::createFromFormat('Y-m-d', $key.'-01')->format('M Y'),
            (bool) preg_match('/^(\d{4})-Q(\d)$/', $key, $m) => 'Q'.$m[2].' '.$m[1],
            default => $key,
        };
    }

    /**
     * The periods that have ended since the indicator started, newest first.
     *
     * @return list<array{0: string, 1: CarbonImmutable, 2: string}>
     */
    public function endedPeriods(int $limit = 24): array
    {
        $out = [];
        $date = CarbonImmutable::today();
        [$key, $end] = $this->periodOf($date);
        if ($end->gte(CarbonImmutable::today())) {
            $date = $this->step($date, -1);
        }
        $start = CarbonImmutable::parse($this->starts_on);
        while (count($out) < $limit) {
            $period = $this->periodOf($date);
            if ($period[1]->lt($start)) {
                break;
            }
            $out[] = $period;
            $date = $this->step($date, -1);
        }

        return $out;
    }

    private function step(CarbonImmutable $date, int $by): CarbonImmutable
    {
        return match ($this->frequency) {
            'monthly' => $date->startOfMonth()->addMonthsNoOverflow($by),
            'quarterly' => $date->startOfQuarter()->addMonthsNoOverflow(3 * $by),
            default => $date->startOfYear()->addYears($by),
        };
    }

    /** The last day to record the reading for a period. */
    public static function dueOn(CarbonImmutable $periodEnd): CarbonImmutable
    {
        return $periodEnd->addDays((int) Setting::get('planning_kpi_report_days', 10));
    }

    /** Ended periods with no reading, newest first. */
    public function missingPeriods(): array
    {
        $have = $this->readings->pluck('period')->all();

        return array_values(array_filter($this->endedPeriods(), fn ($p) => ! in_array($p[0], $have, true)));
    }

    /** Achievement against a target, in per cent; for a figure where less is better, the target over the actual. */
    public function achievement(float $actual, float $target): ?float
    {
        if ($this->higher_is_better) {
            return $target > 0 ? round($actual / $target * 100, 1) : null;
        }

        return $actual > 0 ? round($target / $actual * 100, 1) : ($target >= 0 ? 100.0 : null);
    }

    /** good, warn or bad. */
    public static function tone(?float $achievement): string
    {
        if ($achievement === null) {
            return 'none';
        }

        return $achievement >= 100 ? 'good' : ($achievement >= (float) Setting::get('planning_kpi_amber_percent', 90) ? 'warn' : 'bad');
    }

    public static function toneClasses(string $tone): string
    {
        return match ($tone) {
            'good' => 'bg-green-100 text-green-800',
            'warn' => 'bg-gold-100 text-gold-900',
            'bad' => 'bg-red-100 text-red-800',
            default => 'bg-gray-100 text-gray-600',
        };
    }
}
