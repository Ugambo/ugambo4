<?php

namespace App\Services\Registry;

use App\Jobs\SendDispatchEmail;
use App\Models\Attachment;
use App\Models\Dispatch;
use App\Models\DispatchEmail;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Emails a dispatched letter from the e-Office: the signed PDF, with copies
 * (cc) and, if asked, the letter's enclosures (the files attached to it),
 * up to the size set in Settings. Every email is logged on the dispatch.
 */
class DispatchMailer
{
    /** The signed PDF on record, or null. */
    public function signedCopy(Dispatch $dispatch): ?Attachment
    {
        return $dispatch->attachments()->where('category', 'signed_copy')->where('mime', 'application/pdf')->latest('id')->first();
    }

    /** Files attached to the letter's document (its enclosures). @return Collection<int,Attachment> */
    public function enclosures(Dispatch $dispatch): Collection
    {
        return $dispatch->document ? $dispatch->document->attachments()->orderBy('id')->get() : collect();
    }

    /**
     * Logs and queues one email.
     *
     * @param  string[]  $cc
     */
    public function send(Dispatch $dispatch, string $to, array $cc, bool $withEnclosures, User $by, string $kind = 'first'): DispatchEmail
    {
        $signed = $this->signedCopy($dispatch);
        if (! $signed) {
            throw ValidationException::withMessages(['email_now' => 'There is no signed PDF to send. Upload the signed copy first, or send it from your mailbox and upload proof.']);
        }

        $limit = (int) Setting::get('email_attachment_limit_mb', 15) * 1024 * 1024;
        $files = collect([$signed]);
        $leftOut = [];
        $total = (int) $signed->size;
        if ($withEnclosures) {
            foreach ($this->enclosures($dispatch) as $enclosure) {
                if ($total + $enclosure->size > $limit) {
                    $leftOut[] = $enclosure->original_name;

                    continue;
                }
                $total += $enclosure->size;
                $files->push($enclosure);
            }
        }

        $email = new DispatchEmail([
            'kind' => $kind, 'to_email' => $to, 'cc' => array_values(array_unique($cc)) ?: null,
            'files' => ['attached' => $files->pluck('original_name')->all(), 'left_out' => $leftOut],
        ]);
        $email->dispatch_id = $dispatch->id;
        $email->sent_by = $by->id;
        $email->save();

        SendDispatchEmail::dispatch($email->id, $files->pluck('id')->all(), $leftOut)->afterCommit();

        return $email;
    }

    /** Sends the letter again (a wrong address, or the addressee asks for it again). @param string[] $cc */
    public function resend(Dispatch $dispatch, string $to, array $cc, bool $withEnclosures, User $by): DispatchEmail
    {
        if (! $dispatch->dispatched_at) {
            throw ValidationException::withMessages(['to_email' => 'Record the dispatch first.']);
        }
        $email = $this->send($dispatch, $to, $cc, $withEnclosures, $by, 'resend');
        activity('registry')->causedBy($by)->performedOn($dispatch)->event('emailed_again')
            ->withProperties(['to' => $to, 'cc' => $cc])->log('Letter emailed again');

        return $email;
    }

    /** Splits a list of addresses typed with commas, semicolons or new lines. @return string[] */
    public static function addresses(?string $list): array
    {
        return collect(preg_split('/[\s,;]+/', (string) $list) ?: [])->map(fn ($a) => strtolower(trim($a)))->filter()->unique()->values()->all();
    }
}
