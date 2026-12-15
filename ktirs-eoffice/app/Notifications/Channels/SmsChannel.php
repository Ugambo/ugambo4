<?php

namespace App\Notifications\Channels;

use App\Services\Sms\SmsSender;
use Illuminate\Notifications\Notification;

/** Sends a notification's toSms() text to a person who asked for text messages and gave a phone number. */
class SmsChannel
{
    public function __construct(private SmsSender $sender) {}

    public function send(object $notifiable, Notification $notification): void
    {
        if (! self::wants($notifiable) || ! method_exists($notification, 'toSms')) {
            return;
        }
        $this->sender->send($notifiable, (string) $notifiable->phone, $notification->toSms($notifiable));
    }

    public static function wants(object $notifiable): bool
    {
        return (bool) ($notifiable->sms_alerts ?? false) && trim((string) ($notifiable->phone ?? '')) !== '' && (bool) config('eoffice.sms.enabled', true);
    }
}
