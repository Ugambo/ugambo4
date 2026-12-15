<?php

namespace App\Services\NonTaxRevenue;

use App\Enums\FollowUpKind;
use App\Enums\NtrReturnStatus;
use App\Models\NtrFollowUp;
use App\Models\NtrMda;
use App\Models\NtrReturn;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Support\Attachments;
use App\Support\NtrAccess;
use App\Support\ReferenceNumber;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Non-Tax Revenue's work: the register of MDAs, their returns (recorded, then accepted or queried by another
 * officer), and the follow-up of each MDA: letters, visits and calls, and reminder letters for returns not in.
 */
class NtrService
{
    // ---------------------------------------------------------------- the register

    public function saveMda(?NtrMda $mda, array $data, User $by): NtrMda
    {
        $mda ??= new NtrMda;
        $creating = ! $mda->exists;
        $mda->fill($data);
        if ($creating) {
            $mda->created_by = $by->id;
        }
        $mda->save();
        $this->log($mda, $by, $creating ? 'created' : 'updated', ($creating ? 'Added ' : 'Updated ').$mda->name.' to the register of MDAs');

        return $mda;
    }

    // ---------------------------------------------------------------- returns

    /** @param  UploadedFile[]|null  $files */
    public function recordReturn(NtrMda $mda, array $data, ?array $files, User $by): NtrReturn
    {
        [$year, $month] = [(int) $data['year'], (int) $data['month']];
        if ($mda->isQuarterly() && $month % 3 !== 0) {
            throw ValidationException::withMessages(['month' => 'This MDA sends a return each quarter: choose the last month of the quarter (March, June, September or December).']);
        }
        if (CarbonImmutable::create($year, $month, 1)->gt(today()->startOfMonth())) {
            throw ValidationException::withMessages(['month' => 'A return cannot be for a month that has not begun.']);
        }
        if ($mda->returns()->where('year', $year)->where('month', $month)->exists()) {
            throw ValidationException::withMessages(['month' => 'A return for '.$mda->periodLabel($year, $month).' is already recorded for this MDA.']);
        }

        $return = DB::transaction(function () use ($mda, $data, $year, $month, $files, $by) {
            $r = new NtrReturn(['year' => $year, 'month' => $month] + collect($data)->only(['received_on', 'collected', 'remitted', 'receipt_details'])->all());
            $r->ntr_mda_id = $mda->id;
            $r->status = NtrReturnStatus::Received;
            $r->recorded_by = $by->id;
            $r->save();
            Attachments::storeMany($files, $r, $by, 'return');

            return $r;
        });
        $return->setRelation('mda', $mda);
        $this->log($mda, $by, 'return', 'Recorded the return of '.$mda->name.' for '.$return->periodLabel());

        // Reminder letters asking for this period are answered by it
        NtrFollowUp::where('ntr_mda_id', $mda->id)->where('kind', FollowUpKind::Reminder->value)->whereNull('done_at')->get()
            ->each(function (NtrFollowUp $f) use ($mda) {
                $left = array_filter($f->periods ?? [], fn (string $p) => ! $mda->returns()->where('year', (int) substr($p, 0, 4))->where('month', (int) substr($p, 5, 2))->exists());
                if ($left === []) {
                    $f->forceFill(['done_at' => now(), 'done_note' => 'All the returns asked for have been received.'])->save();
                }
            });

        return $return;
    }

    public function acceptReturn(NtrReturn $return, User $by): void
    {
        if ($return->status !== NtrReturnStatus::Received) {
            throw ValidationException::withMessages(['return' => $return->status === NtrReturnStatus::Queried ? 'Correct the queried return first.' : 'This return is already accepted.']);
        }
        if (! NtrAccess::canAccept($by, $return)) {
            throw ValidationException::withMessages(['return' => 'Another officer checks the return you recorded.']);
        }
        $return->forceFill(['status' => NtrReturnStatus::Accepted, 'checked_by' => $by->id, 'checked_at' => now(), 'query_note' => null])->save();
        $this->log($return->mda, $by, 'accepted', 'Accepted the return of '.$return->mda->name.' for '.$return->periodLabel());
    }

    public function queryReturn(NtrReturn $return, string $note, User $by): void
    {
        if ($return->status !== NtrReturnStatus::Received) {
            throw ValidationException::withMessages(['query_note' => 'Only a return waiting to be checked can be queried.']);
        }
        $return->forceFill(['status' => NtrReturnStatus::Queried, 'query_note' => $note, 'checked_by' => $by->id, 'checked_at' => now()])->save();
        $this->log($return->mda, $by, 'queried', 'Queried the return of '.$return->mda->name.' for '.$return->periodLabel().': '.$note);
        $this->tellOfficer($return->mda, $by, 'A return was queried', $return->mda->name.', '.$return->periodLabel().': '.$note);
    }

    /** Corrected figures for a queried return send it back to be checked. @param  UploadedFile[]|null  $files */
    public function correctReturn(NtrReturn $return, array $data, ?array $files, User $by): void
    {
        if ($return->status === NtrReturnStatus::Accepted) {
            throw ValidationException::withMessages(['collected' => 'An accepted return cannot be changed.']);
        }
        $return->fill(collect($data)->only(['received_on', 'collected', 'remitted', 'receipt_details'])->all());
        $return->forceFill(['status' => NtrReturnStatus::Received, 'recorded_by' => $by->id])->save();
        Attachments::storeMany($files, $return, $by, 'return');
        $this->log($return->mda, $by, 'corrected', 'Corrected the return of '.$return->mda->name.' for '.$return->periodLabel());
    }

    // ---------------------------------------------------------------- follow-up

    /** @param  UploadedFile[]|null  $files */
    public function logFollowUp(NtrMda $mda, array $data, ?array $files, User $by): NtrFollowUp
    {
        $f = DB::transaction(function () use ($mda, $data, $files, $by) {
            $f = new NtrFollowUp(collect($data)->only(['kind', 'happened_on', 'subject', 'note', 'document_id', 'follow_up_on'])->all());
            $f->ntr_mda_id = $mda->id;
            $f->user_id = $by->id;
            $f->save();
            Attachments::storeMany($files, $f, $by, 'follow_up');

            return $f;
        });
        $this->log($mda, $by, 'follow_up', $f->kind->label().' to or from '.$mda->name.': '.$f->subject);

        return $f;
    }

    /**
     * A reminder letter for the returns not in. It gets a reference number and is printed on the letterhead; the
     * MDA is to be followed up when the days it is given run out.
     *
     * @param  array<int, string>|null  $periods  Y-m; all outstanding when null
     */
    public function reminder(NtrMda $mda, ?array $periods, User $by): NtrFollowUp
    {
        $outstanding = array_map(fn ($p) => sprintf('%04d-%02d', $p[0], $p[1]), $mda->outstandingPeriods());
        $periods = $periods === null ? $outstanding : array_values(array_intersect($outstanding, $periods));
        if ($periods === []) {
            throw ValidationException::withMessages(['periods' => 'No return of this MDA is outstanding.']);
        }
        sort($periods);
        $days = (int) Setting::get('ntr_reminder_reply_days', 14);

        $f = DB::transaction(function () use ($mda, $periods, $days, $by) {
            $f = new NtrFollowUp([
                'kind' => FollowUpKind::Reminder, 'happened_on' => today(), 'periods' => $periods, 'follow_up_on' => today()->addDays($days),
                'subject' => 'Outstanding returns of non-tax revenue ('.count($periods).')',
            ]);
            $f->number = ReferenceNumber::ntrReminder();
            $f->ntr_mda_id = $mda->id;
            $f->user_id = $by->id;
            $f->save();

            return $f;
        });
        $this->log($mda, $by, 'reminder', 'Reminder letter '.$f->number.' to '.$mda->name.' for '.count($periods).' outstanding returns');

        return $f;
    }

    public function closeFollowUp(NtrFollowUp $f, ?string $note, User $by): void
    {
        if ($f->done_at) {
            throw ValidationException::withMessages(['done_note' => 'This follow-up is already closed.']);
        }
        $f->forceFill(['done_at' => now(), 'done_note' => $note])->save();
        $this->log($f->mda, $by, 'follow_up_done', 'Closed the follow-up "'.$f->subject.'" of '.$f->mda->name);
    }

    // ---------------------------------------------------------------- helpers

    private function tellOfficer(NtrMda $mda, User $by, string $headline, string $detail): void
    {
        $to = $mda->deskOfficer ? [$mda->deskOfficer, NtrAccess::head()] : NtrAccess::officers();
        $to = collect($to)->filter(fn ($u) => $u && $u->is_active && ! $u->is($by))->unique('id');
        if ($to->isNotEmpty()) {
            Notification::send($to, new OfficeNotice($headline, $detail, 'ntr.mdas.show', ['mda' => $mda->id]));
        }
    }

    private function log(NtrMda $mda, User $by, string $event, string $text): void
    {
        activity('non_tax_revenue')->causedBy($by)->performedOn($mda)->event($event)->withProperties(['ip' => request()?->ip()])->log($text);
    }
}
