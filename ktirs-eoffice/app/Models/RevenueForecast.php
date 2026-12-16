<?php

namespace App\Models;

use App\Enums\ReturnStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * A revenue forecast for a year by Planning, Research & Statistics (KTIRS/PRSD/FCT/2027/0001): low, expected and high
 * figures by tax head with the method and assumptions, approved by the Executive Chairman (or, by setting, the
 * Director). Approving a forecast replaces the one approved before for the same year.
 */
class RevenueForecast extends Model
{
    public const METHODS = [
        'trend' => 'Trend of past years', 'growth' => 'Growth on last year', 'moving_average' => 'Moving average',
        'expert' => 'Judgment of the officers', 'other' => 'Other',
    ];

    public const STATUSES = [
        'draft' => ['Draft', 'bg-gray-100 text-gray-700'],
        'submitted' => ['Waiting for approval', 'bg-gold-100 text-gold-900'],
        'returned' => ['Returned for changes', 'bg-orange-100 text-orange-800'],
        'approved' => ['Approved', 'bg-green-100 text-green-800'],
        'superseded' => ['Replaced', 'bg-gray-100 text-gray-500'],
    ];

    protected $fillable = ['number', 'year', 'title', 'method', 'assumptions', 'status', 'prepared_by'];

    protected function casts(): array
    {
        return ['year' => 'integer', 'submitted_at' => 'datetime', 'decided_at' => 'datetime'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(RevenueForecastLine::class)->orderBy('sort_order')->orderBy('id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(RevenueForecastEvent::class)->orderBy('id');
    }

    public function preparer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'prepared_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function isEditable(): bool
    {
        return in_array($this->status, ['draft', 'returned'], true);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status][0] ?? $this->status;
    }

    public function statusClasses(): string
    {
        return self::STATUSES[$this->status][1] ?? 'bg-gray-100 text-gray-700';
    }

    public function methodLabel(): string
    {
        return self::METHODS[$this->method] ?? $this->method;
    }

    /** @return array{low: float, expected: float, high: float, base: float} */
    public function totals(): array
    {
        return [
            'low' => (float) $this->lines->sum('low'), 'expected' => (float) $this->lines->sum('expected'),
            'high' => (float) $this->lines->sum('high'), 'base' => (float) $this->lines->sum('base_amount'),
        ];
    }

    /**
     * Collections in accepted office returns, by tax head, for a year (to a month, if given).
     *
     * @return Collection<int, float> keyed by tax head id
     */
    public static function collected(int $year, ?int $toMonth = null): Collection
    {
        return RevenueReturnLine::query()
            ->join('revenue_returns', 'revenue_returns.id', '=', 'revenue_return_lines.revenue_return_id')
            ->where('revenue_returns.year', $year)->where('revenue_returns.status', ReturnStatus::Accepted->value)
            ->when($toMonth, fn ($q) => $q->where('revenue_returns.month', '<=', $toMonth))
            ->groupBy('revenue_return_lines.tax_head_id')
            ->selectRaw('revenue_return_lines.tax_head_id as head, sum(revenue_return_lines.collected) as total')
            ->pluck('total', 'head')->map(fn ($v) => (float) $v);
    }
}
