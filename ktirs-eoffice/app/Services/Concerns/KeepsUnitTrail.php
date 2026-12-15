<?php

namespace App\Services\Concerns;

use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Support\Attachments;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;

/** What the Public Relations and Security services share: the record's trail, the activity log and notices. */
trait KeepsUnitTrail
{
    abstract protected function logName(): string;

    protected function event(Model $subject, User $by, string $body, string $kind = 'status'): void
    {
        $subject->events()->create(['user_id' => $by->id, 'kind' => $kind, 'body' => $body]);
    }

    /**
     * A message on the record's trail, with any papers.
     *
     * @param  UploadedFile[]|null  $files
     */
    public function comment(Model $subject, string $body, ?array $files, User $by): void
    {
        $this->event($subject, $by, $body, 'comment');
        Attachments::storeMany($files, $subject, $by, 'comment');
    }

    protected function log(Model $subject, User $by, string $event, string $text): void
    {
        activity($this->logName())->causedBy($by)->performedOn($subject)->event($event)
            ->withProperties(['number' => $subject->number ?? null, 'ip' => request()?->ip()])->log($text);
    }

    /** Tells each active person once, never the one who acted. */
    protected function tell(iterable $users, User $by, string $headline, string $detail, string $route, array $params, ?string $reference, bool $sms = false): void
    {
        $to = Collection::make($users)->filter(fn ($u) => $u && $u->is_active && ! $u->is($by))->unique('id');
        if ($to->isNotEmpty()) {
            Notification::send($to, new OfficeNotice($headline, $detail, $route, $params, $reference, sms: $sms));
        }
    }
}
