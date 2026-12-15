<?php

namespace App\Notifications;

use App\Models\Setting;
use App\Notifications\Channels\SmsChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * A notice to a person from an office of the e-Office (HR, Registry…). Opens a
 * named route, so a notification can never redirect outside the e-Office.
 * Notices marked $sms (a visitor waiting, a serious security incident) also go
 * by text message to those who asked for text messages on their profile.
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
        public bool $sms = false,
    ) {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        $via = $notifiable->email_notifications && $notifiable->email ? ['database', 'mail'] : ['database'];

        return $this->sms && SmsChannel::wants($notifiable) ? [...$via, SmsChannel::class] : $via;
    }

    public function toSms(object $notifiable): string
    {
        return Setting::get('org_short_name').' e-Office: '.$this->headline.'. '.$this->detail;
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
