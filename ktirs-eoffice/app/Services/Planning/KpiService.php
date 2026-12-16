<?php

namespace App\Services\Planning;

use App\Models\PlanningKpi;
use App\Models\PlanningKpiReading;
use App\Models\User;
use App\Services\Concerns\KeepsUnitTrail;
use App\Support\PlanningAccess;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/** Key performance indicators: kept by PRS, read each period by the officer answerable for them. */
class KpiService
{
    use KeepsUnitTrail;

    protected function logName(): string
    {
        return 'planning';
    }

    public function save(?PlanningKpi $kpi, array $data, User $by): PlanningKpi
    {
        $kpi ??= new PlanningKpi;
        $creating = ! $kpi->exists;
        $kpi->fill(collect($data)->only(['name', 'description', 'category', 'directorate_id', 'reporter_id', 'measure', 'baseline', 'target', 'frequency', 'starts_on'])->all());
        $kpi->higher_is_better = (bool) ($data['higher_is_better'] ?? true);
        $kpi->is_active = (bool) ($data['is_active'] ?? true);
        if ($creating) {
            $n = PlanningKpi::count() + 1;
            do {
                $code = 'KPI-'.str_pad((string) $n++, 3, '0', STR_PAD_LEFT);
            } while (PlanningKpi::where('code', $code)->exists());
            $kpi->code = $code;
            $kpi->created_by = $by->id;
        }
        $kpi->save();
        activity('planning')->causedBy($by)->performedOn($kpi)->event($creating ? 'created' : 'updated')
            ->withProperties(['code' => $kpi->code, 'ip' => request()?->ip()])->log(($creating ? 'Set up' : 'Changed').' indicator '.$kpi->code.' '.$kpi->name);

        return $kpi;
    }

    /** Records (or corrects) the reading for a period that has ended. */
    public function record(PlanningKpi $kpi, string $period, float $actual, ?string $note, User $by): PlanningKpiReading
    {
        $match = collect($kpi->endedPeriods(60))->firstWhere(0, $period);
        if (! $match) {
            throw ValidationException::withMessages(['period' => 'Choose a period that has ended.']);
        }
        $existing = $kpi->readings()->where('period', $period)->first();
        $reading = $kpi->readings()->updateOrCreate(['period' => $period], [
            'period_ends_on' => $match[1]->toDateString(), 'actual' => $actual,
            'target' => $existing?->target ?? $kpi->target, 'note' => $note ? trim($note) : null, 'recorded_by' => $by->id,
        ]);
        activity('planning')->causedBy($by)->performedOn($kpi)->event($existing ? 'reading_corrected' : 'reading')
            ->withProperties(['code' => $kpi->code, 'period' => $period, 'actual' => $actual, 'ip' => request()?->ip()])
            ->log(($existing ? 'Corrected' : 'Recorded').' '.$kpi->code.' for '.$match[2].': '.$kpi->format($actual));

        // PRS hear of a figure well short of target
        $achieved = $kpi->achievement($actual, (float) $reading->target);
        if (PlanningKpi::tone($achieved) === 'bad') {
            $this->tell(PlanningAccess::officers(), $by, 'Indicator below target', $kpi->code.' '.$kpi->name.' for '.$match[2].': '.$kpi->format($actual).' against '.$kpi->format($reading->target).' ('.$achieved.'%).',
                'planning.kpis.show', ['kpi' => $kpi->id], $kpi->code);
        }

        return $reading;
    }

    /** Readings due or late, per indicator: [kpi, period, due on, late?]. */
    public static function outstanding(?User $for = null): array
    {
        $query = PlanningKpi::active()->with('readings', 'directorate', 'reporter');
        if ($for) {
            $query = PlanningAccess::scopeKpis($query, $for);
        }
        $out = [];
        foreach ($query->get() as $kpi) {
            foreach ($kpi->missingPeriods() as [$key, $end, $label]) {
                $due = PlanningKpi::dueOn($end);
                $out[] = ['kpi' => $kpi, 'period' => $key, 'label' => $label, 'due' => $due, 'late' => $due->lt(CarbonImmutable::today())];
            }
        }

        return $out;
    }
}
