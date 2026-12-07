<?php

namespace App\Services\RoadTax;

use App\Enums\PlateCategory;
use App\Enums\PlateStatus;
use App\Models\Plate;
use App\Models\PlateBatch;
use App\Models\RevenueCentre;
use App\Models\User;
use App\Support\RoadTaxAccess;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** The number plate stock: deliveries received at headquarters, plates sent to offices, damaged or lost plates. */
class PlateService
{
    public const MAX_BATCH = 5000;

    /** Receives a run of plates, e.g. prefix KTN, 1 to 500, suffix AA → KTN 001 AA … KTN 500 AA. */
    public function receiveBatch(array $data, User $by): PlateBatch
    {
        $this->mustManage($by);
        $from = (int) $data['from'];
        $to = (int) $data['to'];
        if ($to < $from || $to - $from + 1 > self::MAX_BATCH) {
            throw ValidationException::withMessages(['to' => 'Give a run of 1 to '.number_format(self::MAX_BATCH).' plates.']);
        }
        $on = CarbonImmutable::parse($data['received_on']);
        if ($on->isAfter(today())) {
            throw ValidationException::withMessages(['received_on' => 'The date cannot be in the future.']);
        }
        $width = max(3, strlen((string) $to));
        $prefix = RoadTaxService::formatPlate((string) $data['prefix']);
        $suffix = RoadTaxService::formatPlate((string) ($data['suffix'] ?? ''));
        $numbers = [];
        for ($n = $from; $n <= $to; $n++) {
            $numbers[] = trim($prefix.' '.str_pad((string) $n, $width, '0', STR_PAD_LEFT).' '.$suffix);
        }
        $taken = Plate::whereIn('number', $numbers)->limit(3)->pluck('number');
        if ($taken->isNotEmpty()) {
            throw ValidationException::withMessages(['from' => 'Already in stock: '.$taken->join(', ').'.']);
        }

        return DB::transaction(function () use ($data, $by, $numbers, $on) {
            $batch = PlateBatch::create([
                'reference' => $data['reference'], 'received_on' => $on, 'category' => $data['category'],
                'description' => $numbers[0].(count($numbers) > 1 ? ' to '.end($numbers) : ''), 'quantity' => count($numbers),
                'note' => $data['note'] ?? null, 'received_by' => $by->id,
            ]);
            $now = now();
            foreach (array_chunk($numbers, 500) as $chunk) {
                Plate::insert(array_map(fn ($n) => [
                    'number' => $n, 'category' => $data['category'], 'plate_batch_id' => $batch->id, 'status' => PlateStatus::InStock->value,
                    'created_at' => $now, 'updated_at' => $now,
                ], $chunk));
            }
            activity('road_taxes')->causedBy($by)->performedOn($batch)->event('plates_received')->log('Received '.count($numbers).' plates: '.$batch->description);

            return $batch;
        });
    }

    /** Sends the next $quantity plates of a category from headquarters to an office. @return int sent */
    public function sendToOffice(PlateCategory $category, int $quantity, RevenueCentre $office, User $by): int
    {
        $this->mustManage($by);
        $ids = Plate::inStock()->whereNull('revenue_centre_id')->where('category', $category->value)->orderBy('number')->limit($quantity)->pluck('id');
        if ($ids->count() < $quantity) {
            throw ValidationException::withMessages(['quantity' => 'Only '.$ids->count().' '.mb_strtolower($category->label()).' plates are at headquarters.']);
        }
        Plate::whereIn('id', $ids)->update(['revenue_centre_id' => $office->id, 'sent_on' => today()->toDateString(), 'updated_at' => now()]);
        $first = Plate::whereIn('id', $ids)->orderBy('number')->value('number');
        $last = Plate::whereIn('id', $ids)->orderByDesc('number')->value('number');
        activity('road_taxes')->causedBy($by)->performedOn($office)->event('plates_sent')
            ->withProperties(['category' => $category->value, 'quantity' => $quantity, 'from' => $first, 'to' => $last])
            ->log('Sent '.$quantity.' '.mb_strtolower($category->label()).' plates ('.$first.' to '.$last.') to '.$office->name);

        return $quantity;
    }

    public function writeOff(Plate $plate, PlateStatus $status, string $note, User $by): void
    {
        if (! RoadTaxAccess::isManager($by) && ! RoadTaxAccess::canWorkAt($by, $plate->revenue_centre_id)) {
            throw new AuthorizationException;
        }
        if ($plate->status !== PlateStatus::InStock || ! in_array($status, [PlateStatus::Damaged, PlateStatus::Lost], true)) {
            throw ValidationException::withMessages(['status' => 'Only a plate in stock can be recorded as damaged or lost.']);
        }
        $plate->forceFill(['status' => $status, 'note' => $note])->save();
        activity('road_taxes')->causedBy($by)->performedOn($plate)->event('plate_'.$status->value)->withProperties(['note' => $note])
            ->log('Plate '.$plate->number.' recorded as '.mb_strtolower($status->label()));
    }

    /**
     * Plates by where they are and category: [place id or 0 for headquarters => [category => [status => count]]].
     *
     * @param  int[]|null  $officeIds
     */
    public static function summary(?array $officeIds = null): array
    {
        $rows = Plate::query()->toBase()->selectRaw('coalesce(revenue_centre_id, 0) as place, category, status, count(*) as n')
            ->when($officeIds !== null, fn ($q) => $q->whereIn('revenue_centre_id', $officeIds ?: [0]))
            ->groupBy('place', 'category', 'status')->get();
        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r->place][$r->category][$r->status] = (int) $r->n;
        }

        return $out;
    }

    private function mustManage(User $by): void
    {
        if (! RoadTaxAccess::isManager($by)) {
            throw new AuthorizationException('Only a road taxes manager keeps the plate stock.');
        }
    }
}
