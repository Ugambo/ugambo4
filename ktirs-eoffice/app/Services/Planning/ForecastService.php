<?php

namespace App\Services\Planning;

use App\Enums\ReturnStatus;
use App\Models\RevenueForecast;
use App\Models\RevenueReturn;
use App\Models\Setting;
use App\Models\TaxHead;
use App\Models\User;
use App\Services\Concerns\KeepsUnitTrail;
use App\Support\PlanningAccess;
use App\Support\ReferenceNumber;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Revenue forecasts: prepared by PRS (started, if wished, from last year's collections in the office returns with a
 * growth rate), approved by the EC (or the Director), and compared through the year with what is collected.
 */
class ForecastService
{
    use KeepsUnitTrail;

    protected function logName(): string
    {
        return 'planning';
    }

    public function create(array $data, User $by): RevenueForecast
    {
        return DB::transaction(function () use ($data, $by) {
            $forecast = RevenueForecast::create([
                'number' => ReferenceNumber::planning('FCT'), 'year' => (int) $data['year'], 'title' => trim($data['title']),
                'method' => $data['method'], 'assumptions' => trim($data['assumptions']), 'status' => 'draft', 'prepared_by' => $by->id,
            ]);
            $growth = (float) ($data['growth'] ?? 0) / 100;
            $spread = (float) Setting::get('planning_forecast_spread', 10) / 100;
            $last = RevenueForecast::collected($forecast->year - 1);
            // Last year still running (a forecast made before it ends): what is in so far, run to a full year
            $months = (int) RevenueReturn::where('year', $forecast->year - 1)->where('status', ReturnStatus::Accepted->value)->max('month');
            $scale = $months > 0 && $months < 12 && $forecast->year - 1 >= now()->year ? 12 / $months : 1;
            $last = $last->map(fn ($v) => round($v * $scale, 2));
            $heads = TaxHead::where('is_active', true)->orderBy('sort_order')->orderBy('name')->get();
            foreach ($heads->isEmpty() ? [null] : $heads as $n => $head) {
                $base = $head ? ($last[$head->id] ?? 0.0) : (float) $last->sum();
                $expected = round($base * (1 + $growth), -3);
                $forecast->lines()->create([
                    'tax_head_id' => $head?->id, 'label' => $head?->name ?? 'All revenue', 'base_amount' => $base,
                    'low' => round($expected * (1 - $spread), -3), 'expected' => $expected, 'high' => round($expected * (1 + $spread), -3), 'sort_order' => $n,
                ]);
            }
            $this->event($forecast, $by, 'Started from '.($forecast->year - 1).' collections'.($scale > 1 ? ' ('.$months.' months, run to a full year)' : '').($growth ? ' with '.($growth * 100).'% growth' : '').'. Figures rounded to the nearest thousand.');
            $this->log($forecast, $by, 'created', 'Started revenue forecast '.$forecast->number);

            return $forecast;
        });
    }

    /** @param array<int, array{low: string, expected: string, high: string, note?: string}> $lines keyed by line id */
    public function update(RevenueForecast $forecast, array $data, User $by): void
    {
        if (! $forecast->isEditable()) {
            throw ValidationException::withMessages(['title' => 'Only a draft or a returned forecast can be changed.']);
        }
        DB::transaction(function () use ($forecast, $data) {
            $forecast->update(collect($data)->only(['title', 'method', 'assumptions'])->all());
            foreach ($forecast->lines as $line) {
                $row = $data['lines'][$line->id] ?? null;
                if (! $row) {
                    continue;
                }
                [$low, $expected, $high] = [(float) $row['low'], (float) $row['expected'], (float) $row['high']];
                if ($low > $expected || $expected > $high) {
                    throw ValidationException::withMessages(['lines.'.$line->id.'.expected' => $line->label.': the low case cannot be above the expected, nor the expected above the high.']);
                }
                $line->update(['low' => $low, 'expected' => $expected, 'high' => $high, 'note' => trim((string) ($row['note'] ?? '')) ?: null]);
            }
        });
    }

    public function submit(RevenueForecast $forecast, User $by): void
    {
        if (! $forecast->isEditable()) {
            throw ValidationException::withMessages(['status' => 'It has already been sent.']);
        }
        if ($forecast->lines()->sum('expected') <= 0) {
            throw ValidationException::withMessages(['status' => 'Enter the expected figures first.']);
        }
        $forecast->forceFill(['status' => 'submitted', 'submitted_at' => now()])->save();
        $approver = PlanningAccess::forecastApprover($forecast->preparer);
        $this->event($forecast, $by, 'Sent to '.($approver?->name ?? 'the approver').' for approval.');
        $this->log($forecast, $by, 'submitted', 'Sent revenue forecast '.$forecast->number.' for approval');
        $this->tell([$approver], $by, 'Revenue forecast for approval', $forecast->number.': '.$forecast->title.'.', 'planning.forecasts.show', ['forecast' => $forecast->id], $forecast->number);
    }

    public function decide(RevenueForecast $forecast, bool $approve, ?string $note, User $by): void
    {
        if ($forecast->status !== 'submitted') {
            throw ValidationException::withMessages(['decision' => 'It is not waiting for approval.']);
        }
        if (! $approve && trim((string) $note) === '') {
            throw ValidationException::withMessages(['note' => 'Say what should change.']);
        }
        DB::transaction(function () use ($forecast, $approve, $note, $by) {
            if ($approve) {
                RevenueForecast::where('year', $forecast->year)->where('status', 'approved')->where('id', '!=', $forecast->id)->update(['status' => 'superseded']);
            }
            $forecast->forceFill(['status' => $approve ? 'approved' : 'returned', 'decided_by' => $by->id, 'decided_at' => now(), 'decision_note' => $note ? trim($note) : null])->save();
            $this->event($forecast, $by, ($approve ? 'Approved' : 'Returned').($note ? ': '.trim($note) : '.'));
            $this->log($forecast, $by, $approve ? 'approved' : 'returned', ($approve ? 'Approved' : 'Returned').' revenue forecast '.$forecast->number);
            $this->tell(array_merge([$forecast->preparer], PlanningAccess::officers()->all()), $by, $approve ? 'Revenue forecast approved' : 'Revenue forecast returned',
                $forecast->number.': '.$forecast->title.'.', 'planning.forecasts.show', ['forecast' => $forecast->id], $forecast->number);
        });
    }
}
