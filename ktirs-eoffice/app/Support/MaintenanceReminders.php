<?php

namespace App\Support;

use App\Models\User;
use App\Notifications\OfficeNotice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Notification;

/** On Mondays, tells the officers who keep a register how many assets are due for service or late. */
final class MaintenanceReminders
{
    /**
     * @param  class-string<Model>  $class
     * @param  iterable<User>  $users
     */
    public static function send(string $class, iterable $users, string $route, string $what): int
    {
        if (! today()->isMonday()) {
            return 0;
        }
        $due = $class::query()->whereNull('disposed_on')->serviceDue()->get(['id', 'next_service_on']);
        if ($due->isEmpty()) {
            return 0;
        }
        $late = $due->filter(fn ($a) => $a->next_service_on->lt(today()))->count();
        $to = collect($users)->filter(fn ($u) => $u && $u->is_active)->unique('id');
        Notification::send($to, new OfficeNotice(
            ucfirst($what).' due for service',
            $due->count().' '.$what.' due for service within '.$class::serviceNoticeDays().' days'.($late ? ', '.$late.' of them late' : '').'.',
            $route, []
        ));

        return $to->count();
    }
}
