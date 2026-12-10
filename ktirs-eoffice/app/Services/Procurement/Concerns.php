<?php

namespace App\Services\Procurement;

use App\Models\User;
use App\Notifications\OfficeNotice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;

/** What the procurement services share: the history of each record, the activity log and notices. */
trait Concerns
{
    private function event(Model $subject, User $by, string $body, string $kind = 'status'): void
    {
        $subject->events()->create(['user_id' => $by->id, 'kind' => $kind, 'body' => $body]);
    }

    private function log(Model $subject, User $by, string $event, string $text): void
    {
        activity('procurement')->causedBy($by)->performedOn($subject)->event($event)
            ->withProperties(['number' => $subject->number ?? $subject->tag ?? $subject->name ?? null, 'ip' => request()?->ip()])->log($text);
    }

    /** Tells each active person once, never the one who acted. */
    private function tell(iterable $users, User $by, string $headline, string $detail, string $route, array $params, ?string $reference): void
    {
        $to = Collection::make($users)->filter(fn ($u) => $u && $u->is_active && ! $u->is($by))->unique('id');
        if ($to->isNotEmpty()) {
            Notification::send($to, new OfficeNotice($headline, $detail, $route, $params, $reference));
        }
    }
}
