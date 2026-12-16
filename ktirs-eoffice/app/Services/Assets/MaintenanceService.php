<?php

namespace App\Services\Assets;

use App\Models\AssetMaintenance;
use App\Models\User;
use App\Support\Attachments;
use App\Support\MaintenanceAccess;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The maintenance log of fixed assets and ICT equipment, and their service schedule: each routine service moves the
 * next one on by the asset's interval, unless a date is given.
 */
class MaintenanceService
{
    /**
     * @param  array{kind: string, done_on: string, description: string, cost?: ?string, done_by?: ?string, next_due_on?: ?string}  $data
     * @param  UploadedFile[]|null  $files
     */
    public function record(Model $asset, array $data, ?array $files, User $by): AssetMaintenance
    {
        $doneOn = Carbon::parse($data['done_on']);
        if ($doneOn->isFuture()) {
            throw ValidationException::withMessages(['done_on' => 'Record work once it is done.']);
        }
        if (! empty($data['next_due_on']) && Carbon::parse($data['next_due_on'])->lte($doneOn)) {
            throw ValidationException::withMessages(['next_due_on' => 'The next service must come after this work.']);
        }

        return DB::transaction(function () use ($asset, $data, $files, $by, $doneOn) {
            $next = ! empty($data['next_due_on']) ? Carbon::parse($data['next_due_on'])
                : ($data['kind'] === 'service' && $asset->service_interval_months ? $doneOn->copy()->addMonthsNoOverflow($asset->service_interval_months) : null);

            $entry = $asset->maintenance()->create([
                'kind' => $data['kind'], 'done_on' => $doneOn->toDateString(), 'description' => trim($data['description']),
                'cost' => $data['cost'] ?? null, 'done_by' => trim((string) ($data['done_by'] ?? '')) ?: null,
                'next_due_on' => $next?->toDateString(), 'recorded_by' => $by->id,
            ]);
            Attachments::storeMany($files, $entry, $by, 'maintenance');

            // The schedule follows the latest work that sets a next date
            $later = $asset->maintenance()->where('id', '!=', $entry->id)->whereNotNull('next_due_on')
                ->where('done_on', '>', $doneOn->toDateString())->exists();
            if ($next && ! $later) {
                $asset->next_service_on = $next->toDateString();
                $asset->save();
            }

            activity(MaintenanceAccess::logName($asset))->causedBy($by)->performedOn($asset)->event('maintained')
                ->withProperties(['tag' => $asset->tag, 'kind' => $entry->kind, 'cost' => $entry->cost, 'ip' => request()?->ip()])
                ->log($entry->kindLabel().' recorded on '.$asset->tag);

            return $entry;
        });
    }

    /** How often it is serviced, and when next. */
    public function schedule(Model $asset, ?int $months, ?string $next, User $by): void
    {
        $last = $asset->maintenance()->where('kind', 'service')->first();
        $nextOn = $next ? Carbon::parse($next)
            : ($months && $last ? $last->done_on->copy()->addMonthsNoOverflow($months) : ($months ? today()->addMonthsNoOverflow($months) : null));
        $asset->service_interval_months = $months;
        $asset->next_service_on = $nextOn?->toDateString();
        $asset->save();

        activity(MaintenanceAccess::logName($asset))->causedBy($by)->performedOn($asset)->event('service_schedule')
            ->withProperties(['tag' => $asset->tag, 'months' => $months, 'next' => $asset->next_service_on?->toDateString(), 'ip' => request()?->ip()])
            ->log('Service schedule set on '.$asset->tag);
    }
}
