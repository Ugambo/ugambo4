<?php

namespace App\Console\Commands;

use App\Enums\PlateCategory;
use App\Models\Department;
use App\Models\Directorate;
use App\Models\RevenueCentre;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Services\RoadTax\CollectionService;
use App\Services\RoadTax\PlateService;
use App\Support\RoadTaxAccess;
use App\Support\Roles;
use Illuminate\Console\Command;

/**
 * Working days: tells each office's road taxes officers and its heads which days' banking does not
 * match the collections and has not been explained, and tells the Road Taxes managers which offices
 * are low on plates. One notice per person.
 */
class RoadTaxReminders extends Command
{
    protected $signature = 'roadtax:reminders';

    protected $description = 'Remind road taxes officers and heads of unexplained banking differences, and managers of low plate stock';

    public function handle(CollectionService $collections): int
    {
        $lines = [];
        $offices = RevenueCentre::active()->get()->keyBy('id');
        $officers = User::active()->permission(Roles::DO_ROAD_TAX)->get();
        $managers = User::active()->get()->filter(fn (User $u) => RoadTaxAccess::isManager($u) && ! $u->isEc());

        $headIds = Directorate::pluck('head_user_id')->merge(Directorate::pluck('supervising_ed_id'))->merge(Department::pluck('head_user_id'))->filter()->unique();
        $heads = User::active()->whereIn('id', $headIds->all() ?: [0])->get()->mapWithKeys(fn (User $u) => [$u->id => RoadTaxAccess::headedOfficeIds($u)]);
        $byOffice = $collections->unexplained()->groupBy('office');
        foreach ($byOffice as $officeId => $days) {
            $office = $offices[$officeId] ?? null;
            if (! $office) {
                continue;
            }
            $people = $officers->filter(fn (User $u) => $office->hasMember($u))->pluck('id')
                ->merge($heads->filter(fn (array $ids) => in_array($officeId, $ids, true))->keys());
            foreach ($people->unique() as $id) {
                $lines[$id]['banking'][] = $office->name.' ('.$days->count().' day'.($days->count() === 1 ? '' : 's').')';
            }
        }

        $low = (int) Setting::get('roadtax_low_plate_stock', 20);
        $short = [];
        foreach (PlateService::summary() as $place => $cats) {
            if ($place === 0 || ! isset($offices[$place])) {
                continue;
            }
            foreach ($cats as $cat => $statuses) {
                $in = $statuses['in_stock'] ?? 0;
                if ($in < $low && ($statuses['issued'] ?? 0) > 0) {
                    $short[] = $offices[$place]->name.': '.$in.' '.mb_strtolower(PlateCategory::from($cat)->label());
                }
            }
        }
        if ($short) {
            foreach ($managers as $m) {
                $lines[$m->id]['plates'] = $short;
            }
        }

        $sent = 0;
        foreach (User::active()->whereIn('id', array_keys($lines))->get() as $user) {
            $l = $lines[$user->id];
            $parts = array_filter([
                isset($l['banking']) ? 'Banking that does not match the collections, not explained: '.implode(', ', $l['banking']) : null,
                isset($l['plates']) ? 'Offices low on plates: '.implode('; ', $l['plates']) : null,
            ]);
            $user->notify(new OfficeNotice(
                'Road taxes: action due', implode('. ', $parts).'.',
                isset($l['banking']) ? 'road-taxes.collections.index' : 'road-taxes.plates.index',
                isset($l['banking']) ? ['unexplained' => 1, 'from' => today()->subDays(90)->toDateString()] : [], 'Road Taxes',
            ));
            $sent++;
        }
        $this->info("Sent {$sent} road taxes reminder(s).");

        return self::SUCCESS;
    }
}
