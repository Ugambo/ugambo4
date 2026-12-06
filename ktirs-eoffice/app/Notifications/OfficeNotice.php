<?php

namespace App\Notifications;

use App\Models\Setting;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * A notice to a person from an office of the e-Office (HR, Registry…). Opens a
 * named route, so a notification can never redirect outside the e-Office.
 */
class OfficeNotice extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public string $headline,
        public string $detail,
        public string $route,
        public array $params = [],
        public ?string $reference = null,
    ) {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return $notifiable->email_notifications && $notifiable->email ? ['database', 'mail'] : ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'headline' => $this->headline,
            'subject' => $this->detail,
            'reference' => $this->reference ?? 'e-Office',
            'route' => $this->route,
            'params' => $this->params,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('['.Setting::get('org_short_name').' e-Office] '.$this->headline)
            ->greeting('Dear '.$notifiable->name.',')
            ->line($this->headline.'.')
            ->line($this->detail)
            ->action('Open in e-Office', route($this->route, $this->params))
            ->line('Please do not reply to this email.');
    }
}
