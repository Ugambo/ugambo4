<?php

namespace App\Services\Sms;

use App\Models\SmsMessage;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Sends a text message through the driver set in .env:
 *   log  (the default) writes it to the log and the message record only: nothing leaves the server;
 *   http a generic SMS gateway: a JSON POST to SMS_HTTP_URL with the number, the sender name and the text
 *        (field names configurable), and a bearer token if one is set.
 * Every message is recorded (sms_messages) with what happened, so ICT can see the gateway is working.
 */
class SmsSender
{
    public const MAX_LENGTH = 300;

    public function send(?User $user, string $phone, string $text): SmsMessage
    {
        $to = self::normalise($phone);
        $body = Str::limit(trim(preg_replace('/\s+/', ' ', $text)), self::MAX_LENGTH, '…');
        $driver = (string) config('eoffice.sms.driver', 'log');
        $message = SmsMessage::create(['user_id' => $user?->id, 'to' => $to ?? $phone, 'body' => $body, 'driver' => $driver, 'status' => 'pending']);

        if ($to === null) {
            return tap($message)->update(['status' => 'failed', 'error' => 'Not a valid phone number.']);
        }

        try {
            if ($driver === 'http') {
                $this->viaHttp($to, $body);
                $message->update(['status' => 'sent']);
            } else {
                Log::info('SMS (log driver) to '.$to.': '.$body);
                $message->update(['status' => 'logged']);
            }
        } catch (Throwable $e) {
            $message->update(['status' => 'failed', 'error' => Str::limit($e->getMessage(), 250)]);
            Log::warning('SMS to '.$to.' failed: '.$e->getMessage());
        }

        return $message;
    }

    private function viaHttp(string $to, string $body): void
    {
        $c = config('eoffice.sms.http');
        if (! ($c['url'] ?? null)) {
            throw new \RuntimeException('SMS_HTTP_URL is not set.');
        }
        $request = Http::timeout(10)->acceptJson();
        if ($c['token'] ?? null) {
            $request = $request->withToken($c['token']);
        }
        $request->post($c['url'], array_filter([
            $c['to_field'] ?? 'to' => $to,
            $c['from_field'] ?? 'from' => config('eoffice.sms.sender'),
            $c['text_field'] ?? 'message' => $body,
        ], fn ($v) => $v !== null && $v !== ''))->throw();
    }

    /** A Nigerian number in international form without the plus (e.g. 08031234567 → 2348031234567); null if it is not a number. */
    public static function normalise(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);
        $code = (string) config('eoffice.sms.country_code', '234');
        if ($digits === '') {
            return null;
        }
        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        } elseif (str_starts_with($digits, '0')) {
            $digits = $code.substr($digits, 1);
        }

        return strlen($digits) >= 10 && strlen($digits) <= 15 ? $digits : null;
    }
}
