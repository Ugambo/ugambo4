<?php

namespace App\Console\Commands;

use App\Models\AppointmentRequest;
use App\Models\DiaryEntry;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Services\Diary\DiaryService;
use App\Support\DiaryAccess;
use App\Support\Office;
use App\Support\WorkingDays;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Working days, early: tells each EC and ED (and their P.A.s) the day's programme; tells staff invited
 * to an engagement today; and tells the P.A.s of appointment requests waiting two working days or more.
 * One notice per person.
 */
class DiaryProgramme extends Command
{
    protected $signature = 'diary:programme';

    protected $description = "Send the day's programme to the offices and those expected, and remind of requests waiting";

    public function handle(): int
    {
        if (today()->isWeekend()) {
            return self::SUCCESS;
        }
        $lines = [];
        foreach (DiaryAccess::principals() as $principal) {
            $rows = DiaryService::agenda($principal->id, today(), today()->addDay(), false);
            $items = $rows->map(function ($r) {
                $e = $r['entry'];
                if (! $e) {
                    return $r['meeting']->starts_at->format('H:i').' '.Str::limit($r['meeting']->title, 50);
                }

                return ($e->isAway() || $e->spansDays() ? 'All day' : $e->starts_at->format('H:i')).' '.Str::limit($e->title, 50);
            });
            $waiting = AppointmentRequest::where('office_id', $principal->id)->pending()
                ->get(['id', 'created_at'])->filter(fn ($r) => WorkingDays::between($r->created_at, today()) >= 2)->count();
            $team = Office::pas($principal)->push($principal);
            foreach ($team as $u) {
                if ($items->isNotEmpty()) {
                    $lines[$u->id]['programme'][] = ($u->id === $principal->id ? 'Your programme today: ' : 'Today in the '.Office::label($principal).': ').$items->implode('; ');
                }
                if ($waiting && $u->id !== $principal->id) {
                    $lines[$u->id]['requests'][] = $waiting.' appointment request'.($waiting === 1 ? '' : 's').' waiting two working days or more';
                }
            }
        }

        foreach (DiaryEntry::active()->onDay(today())->with('attendees', 'office')->orderBy('starts_at')->get() as $e) {
            foreach ($e->attendees as $u) {
                $lines[$u->id]['expected'][] = ($e->isAway() || $e->spansDays() ? 'All day' : $e->starts_at->format('H:i')).' '.Str::limit($e->title, 50)
                    .($e->location ? ', '.$e->location : '').' ('.Office::label($e->office).')';
            }
        }

        $sent = 0;
        foreach (User::active()->whereIn('id', array_keys($lines))->get() as $user) {
            $l = $lines[$user->id];
            $parts = array_merge($l['programme'] ?? [], isset($l['expected']) ? ['You are expected at: '.implode('; ', $l['expected'])] : [], $l['requests'] ?? []);
            $route = isset($l['programme']) || isset($l['requests']) ? 'diary.index' : 'diary.mine';
            if (isset($l['requests']) && ! isset($l['programme'])) {
                $route = 'diary.requests.index';
            }
            $user->notify(new OfficeNotice('Diary: today', Str::limit(implode('. ', $parts).'.', 900), $route, [], 'Diary'));
            $sent++;
        }
        $this->info("Sent {$sent} diary notice(s).");

        return self::SUCCESS;
    }
}
