<?php

namespace App\Console\Commands;

use App\Enums\TripStatus;
use App\Models\FleetDriver;
use App\Models\FleetVehicle;
use App\Models\Setting;
use App\Models\TripRequest;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Support\ExpiryState;
use App\Support\TransportAccess;
use App\Support\WorkingDays;
use Illuminate\Console\Command;

/**
 * Working days: tells the transport unit of approved requests waiting for a vehicle, trips that
 * should be back and are not closed, vehicle papers and drivers' licences expiring (at the notice
 * period, then 14, 7 and 1 day before, on the day, and weekly once expired) and services due;
 * tells each driver of their own licence; and reminds approvers of requests waiting more than a
 * working day. One notice per person.
 */
class TransportReminders extends Command
{
    protected $signature = 'transport:reminders';

    protected $description = 'Remind the transport unit, drivers and approvers of trips, papers, licences and services';

    public function handle(): int
    {
        if (today()->isWeekend()) {
            return self::SUCCESS;
        }
        $lines = [];
        $team = TransportAccess::team()->pluck('id');
        $notice = (int) Setting::get('transport_papers_notice_days', 30);
        $due = fn ($date) => $date && (in_array($d = ExpiryState::daysLeft($date), [$notice, 14, 7, 1, 0], true) || ($d < 0 && today()->isMonday()));

        $waiting = TripRequest::where('status', TripStatus::Approved->value)->count();
        $late = TripRequest::where('status', TripStatus::Allocated->value)->where('returns_at', '<', now()->subHours(2))->pluck('number')->all();
        foreach ($team as $id) {
            if ($waiting) {
                $lines[$id]['waiting'] = $waiting;
            }
            if ($late) {
                $lines[$id]['late'] = $late;
            }
        }

        foreach (FleetVehicle::active()->get() as $v) {
            foreach (FleetVehicle::PAPERS as $col => $label) {
                if ($due($v->{$col})) {
                    foreach ($team as $id) {
                        $lines[$id]['papers'][] = $v->plate_number.' '.mb_strtolower($label).' ('.mb_strtolower(ExpiryState::label($v->{$col})).')';
                    }
                }
            }
            if ($v->serviceDue() && (today()->isMonday() || $v->serviceOverdue())) {
                foreach ($team as $id) {
                    $lines[$id]['service'][] = $v->plate_number;
                }
            }
        }

        foreach (FleetDriver::active()->with('user')->get() as $d) {
            if ($due($d->licence_expires_on)) {
                foreach ($team->merge([$d->user_id])->unique() as $id) {
                    $lines[$id]['licences'][] = ($id === $d->user_id ? 'your driving licence' : $d->user->name).' ('.mb_strtolower($d->licenceLabel()).')';
                }
            }
        }

        foreach (TripRequest::where('status', TripStatus::PendingApproval->value)->whereNotNull('approver_id')->get() as $t) {
            if (WorkingDays::between($t->created_at, now()) >= 1) {
                $lines[$t->approver_id]['approve'] = ($lines[$t->approver_id]['approve'] ?? 0) + 1;
            }
        }

        $sent = 0;
        foreach (User::active()->whereIn('id', array_keys($lines))->get() as $user) {
            $l = $lines[$user->id];
            $parts = array_filter([
                isset($l['approve']) ? $l['approve'].' vehicle request(s) waiting for your approval' : null,
                isset($l['waiting']) ? $l['waiting'].' approved request(s) waiting for a vehicle' : null,
                isset($l['late']) ? 'Trips that should be back: '.implode(', ', $l['late']) : null,
                isset($l['papers']) ? 'Papers to renew: '.implode(', ', array_unique($l['papers'])) : null,
                isset($l['service']) ? 'Service due: '.implode(', ', array_unique($l['service'])) : null,
                isset($l['licences']) ? 'Driving licences to renew: '.implode(', ', array_unique($l['licences'])) : null,
            ]);
            [$route, $params] = match (true) {
                isset($l['approve']) => ['transport.trips.index', ['status' => 'approve']],
                isset($l['waiting']) => ['transport.trips.index', ['status' => 'waiting']],
                isset($l['late']) => ['transport.trips.index', ['status' => 'overdue']],
                isset($l['papers']) => ['transport.fleet.index', ['status' => 'papers']],
                isset($l['service']) => ['transport.fleet.index', ['status' => 'service']],
                $team->contains($user->id) => ['transport.drivers.index', []],
                default => ['transport.trips.index', ['status' => 'driving']],
            };
            $user->notify(new OfficeNotice('Transport: action due', implode('. ', $parts).'.', $route, $params, 'Transport'));
            $sent++;
        }
        $this->info("Sent {$sent} transport reminder(s).");

        return self::SUCCESS;
    }
}
