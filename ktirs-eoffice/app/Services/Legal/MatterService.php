<?php

namespace App\Services\Legal;

use App\Enums\AuditStatus;
use App\Enums\EnforcementStatus;
use App\Enums\LegalMatterKind;
use App\Enums\MatterOutcome;
use App\Enums\MatterStatus;
use App\Models\AuditCase;
use App\Models\EnforcementCase;
use App\Models\LegalHearing;
use App\Models\LegalMatter;
use App\Models\Taxpayer;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Support\Attachments;
use App\Support\LegalAccess;
use App\Support\ReferenceNumber;
use App\Support\Roles;
use App\Support\TaxAuditAccess;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Legal matters: opened by a legal officer (from scratch, or on a case referred by Tax Audit),
 * filed in court, its sittings set down and what happened at each recorded (an adjournment sets
 * down the next date), judgment, appeal, amounts recovered, and closed by a manager with the
 * outcome. Every step is in the matter's history; court processes and filings are attached to it.
 */
class MatterService
{
    public function open(array $data, User $by, ?array $files = null): LegalMatter
    {
        $this->mustBeOfficer($by);
        $kind = LegalMatterKind::from($data['kind']);
        $audit = ($data['audit_case_id'] ?? null) ? AuditCase::with('findings', 'collections')->find($data['audit_case_id']) : null;
        $enforcement = ($data['enforcement_case_id'] ?? null) ? EnforcementCase::find($data['enforcement_case_id']) : null;
        if ($audit && ($audit->status !== AuditStatus::Legal || LegalMatter::where('audit_case_id', $audit->id)->exists())) {
            throw ValidationException::withMessages(['audit_case_id' => 'That audit case is not waiting for a matter.']);
        }
        if ($enforcement && ($enforcement->status !== EnforcementStatus::Legal || LegalMatter::where('enforcement_case_id', $enforcement->id)->exists())) {
            throw ValidationException::withMessages(['enforcement_case_id' => 'That enforcement case is not waiting for a matter.']);
        }
        $counsel = $this->counselFor($data['counsel_id'] ?? null, $by);
        $filed = ($data['filed_on'] ?? null) ? CarbonImmutable::parse($data['filed_on']) : null;
        if ($filed && $filed->gt(today())) {
            throw ValidationException::withMessages(['filed_on' => 'The date filed cannot be in the future.']);
        }
        $first = ($data['first_hearing_on'] ?? null) ? CarbonImmutable::parse($data['first_hearing_on']) : null;
        if ($first && ! $filed) {
            throw ValidationException::withMessages(['first_hearing_on' => 'Record when it was filed before setting a date in court.']);
        }
        if ($first && $first->lt(today())) {
            throw ValidationException::withMessages(['first_hearing_on' => 'Set a date from today; record past sittings on the matter.']);
        }
        $taxpayer = ($data['tin'] ?? null) ? Taxpayer::where('tin', $data['tin'])->first() : null;
        $tacd = TaxAuditAccess::department()?->id;

        $matter = DB::transaction(function () use ($data, $by, $kind, $audit, $enforcement, $counsel, $filed, $first, $taxpayer, $tacd, $files) {
            $matter = new LegalMatter([
                'kind' => $kind, 'our_side' => $data['our_side'] ?? $kind->defaultSide(), 'title' => $data['title'], 'other_party' => $data['other_party'],
                'other_party_counsel' => $data['other_party_counsel'] ?? null, 'tin' => $data['tin'] ?? null, 'taxpayer_id' => $taxpayer?->id,
                'court' => $data['court'], 'suit_number' => $data['suit_number'] ?? null, 'judge' => $data['judge'] ?? null,
                'amount_claimed' => $data['amount_claimed'] ?? null,
                'directorate_id' => $data['directorate_id'] ?? (($audit || $enforcement) ? $tacd : null),
                'audit_case_id' => $audit?->id, 'enforcement_case_id' => $enforcement?->id, 'counsel_id' => $counsel?->id,
                'external_counsel' => $data['external_counsel'] ?? null, 'fee_agreed' => $data['fee_agreed'] ?? null, 'summary' => $data['summary'],
            ]);
            $matter->forceFill([
                'number' => ReferenceNumber::legal('MAT'), 'status' => $filed ? MatterStatus::InCourt : MatterStatus::Preparing, 'filed_on' => $filed, 'created_by' => $by->id,
            ])->save();
            $source = $audit ? ' on audit case '.$audit->number : ($enforcement ? ' on enforcement case '.$enforcement->number : '');
            $this->event($matter, 'opened', today(), 'Opened'.$source.'. Counsel: '.($counsel?->name ?? 'not yet assigned').'.', $by);
            if ($filed) {
                $this->event($matter, 'filed', $filed, 'Filed at the '.$matter->court.($matter->suit_number ? ' as '.$matter->suit_number : '').'.', $by);
            }
            if ($first) {
                $matter->hearings()->create(['sits_on' => $first, 'business' => $data['first_business'] ?? 'Mention', 'created_by' => $by->id]);
                $this->refreshNextDate($matter);
            }
            Attachments::storeMany($files, $matter, $by, 'process');

            return $matter;
        });
        activity('legal')->causedBy($by)->performedOn($matter)->event('matter_opened')->log('Opened '.$matter->number.': '.$matter->title);
        if ($counsel && ! $counsel->is($by)) {
            $counsel->notify($this->notice($matter, 'Legal matter for you: '.$matter->title, $matter->kind->label().', '.$matter->court.'.'));
        }
        if ($audit || $enforcement) {
            $this->tellTaxAudit($matter, 'Legal has opened a matter on your referral: '.$matter->other_party, $matter->number.'. Counsel: '.($counsel?->name ?? 'not yet assigned').'.', $by);
        }

        return $matter;
    }

    public function update(LegalMatter $matter, array $data, User $by): void
    {
        $this->mustBeOfficer($by);
        $this->mustBeOpen($matter, 'title');
        $fields = ['kind', 'our_side', 'title', 'other_party', 'other_party_counsel', 'tin', 'court', 'suit_number', 'judge', 'amount_claimed', 'directorate_id', 'external_counsel', 'fee_agreed', 'summary'];
        $matter->fill(collect($data)->only($fields)->all());
        if ($matter->isDirty('tin')) {
            $matter->taxpayer_id = $matter->tin ? Taxpayer::where('tin', $matter->tin)->value('id') : null;
        }
        $changed = array_keys(collect($matter->getDirty())->except('taxpayer_id')->all());
        if ($changed === []) {
            return;
        }
        $matter->save();
        $labels = ['kind' => 'kind', 'our_side' => 'side', 'title' => 'title', 'other_party' => 'other party', 'other_party_counsel' => 'their counsel', 'tin' => 'TIN',
            'court' => 'court', 'suit_number' => 'suit number', 'judge' => 'judge', 'amount_claimed' => 'amount claimed', 'directorate_id' => 'department',
            'external_counsel' => 'external counsel', 'fee_agreed' => 'fee', 'summary' => 'summary'];
        $this->event($matter, 'edited', today(), 'Changed: '.implode(', ', array_map(fn ($f) => $labels[$f] ?? $f, $changed)).'.', $by);
    }

    /** A manager assigns or changes the counsel; an officer may take a matter nobody has. */
    public function assign(LegalMatter $matter, User $to, ?string $note, User $by): void
    {
        $this->mustBeOpen($matter, 'counsel_id');
        $taking = $to->is($by) && LegalAccess::isOfficer($by) && ! $matter->counsel_id;
        if (! LegalAccess::isManager($by) && ! $taking) {
            throw new AuthorizationException('A legal manager assigns matters; an officer may take one nobody has.');
        }
        if (! $to->is_active || ! LegalAccess::isOfficer($to)) {
            throw ValidationException::withMessages(['counsel_id' => 'Choose a member of Legal Services.']);
        }
        if ($matter->counsel_id === $to->id) {
            throw ValidationException::withMessages(['counsel_id' => 'The matter is already with '.$to->name.'.']);
        }
        $matter->forceFill(['counsel_id' => $to->id])->save();
        $this->event($matter, 'counsel', today(), ($taking ? 'Taken by ' : 'Assigned to ').$to->name.($note ? ': '.$note : '.'), $by);
        if (! $to->is($by)) {
            $to->notify($this->notice($matter, 'Legal matter for you: '.$matter->title, $matter->number.($note ? '. '.$note : '.')));
        }
    }

    public function file(LegalMatter $matter, array $data, User $by): void
    {
        $this->mustBeOfficer($by);
        if ($matter->status !== MatterStatus::Preparing) {
            throw ValidationException::withMessages(['filed_on' => 'The matter is already in court.']);
        }
        $on = CarbonImmutable::parse($data['filed_on']);
        if ($on->gt(today())) {
            throw ValidationException::withMessages(['filed_on' => 'The date filed cannot be in the future.']);
        }
        $matter->forceFill(['status' => MatterStatus::InCourt, 'filed_on' => $on, 'suit_number' => $data['suit_number'], 'court' => $data['court'] ?? $matter->court])->save();
        $this->event($matter, 'filed', $on, 'Filed at the '.$matter->court.' as '.$matter->suit_number.'.'.(($data['note'] ?? null) ? ' '.$data['note'] : ''), $by);
        if ($matter->fromReferral()) {
            $this->tellTaxAudit($matter, 'Suit filed on your referral: '.$matter->other_party, $matter->suit_number.', '.$matter->court.'.', $by);
        }
    }

    /** Set down a date in court. */
    public function schedule(LegalMatter $matter, string $sitsOn, string $business, User $by): LegalHearing
    {
        $this->mustBeOfficer($by);
        $this->mustBeInCourt($matter, 'sits_on');
        $on = CarbonImmutable::parse($sitsOn);
        if ($on->lt(today())) {
            throw ValidationException::withMessages(['sits_on' => 'Set a date from today; record what happened at a past sitting on it.']);
        }
        if ($matter->hearings()->whereNull('recorded_at')->where('sits_on', $on->toDateString())->exists()) {
            throw ValidationException::withMessages(['sits_on' => 'The matter already has a sitting on '.$on->format('j M Y').'.']);
        }
        $hearing = $matter->hearings()->create(['sits_on' => $on, 'business' => $business, 'created_by' => $by->id]);
        $this->refreshNextDate($matter);
        $this->tellCounsel($matter, 'Court date set: '.$matter->title, $on->format('l j M Y').': '.$business.'.', $by);

        return $hearing;
    }

    /**
     * What happened at a sitting (on the day or after). An adjournment sets down the next date;
     * $judgment marks it as the sitting where judgment was given (recorded with judgment()).
     */
    public function recordHearing(LegalHearing $hearing, array $data, User $by): void
    {
        $this->mustBeOfficer($by);
        $matter = $hearing->matter;
        $this->mustBeOpen($matter, 'outcome');
        if ($hearing->isRecorded()) {
            throw ValidationException::withMessages(['outcome' => 'What happened at this sitting is already recorded.']);
        }
        if ($hearing->sits_on->gt(today())) {
            throw ValidationException::withMessages(['outcome' => 'Record it on or after '.$hearing->sits_on->format('j M Y').'. To change the date, move it.']);
        }
        $next = ($data['adjourned_to'] ?? null) ? CarbonImmutable::parse($data['adjourned_to']) : null;
        if ($next && $next->lte($hearing->sits_on)) {
            throw ValidationException::withMessages(['adjourned_to' => 'The next date must be after the sitting.']);
        }
        $attendee = ($data['attended_by'] ?? null) ? User::find($data['attended_by']) : $by;
        DB::transaction(function () use ($hearing, $matter, $data, $by, $next, $attendee) {
            $hearing->forceFill(['outcome' => $data['outcome'], 'adjourned_to' => $next, 'attended_by' => $attendee?->id, 'recorded_by' => $by->id, 'recorded_at' => now()])->save();
            if ($next && $next->gte(today()) && ! $matter->hearings()->whereNull('recorded_at')->where('sits_on', $next->toDateString())->exists()) {
                $matter->hearings()->create(['sits_on' => $next, 'business' => $data['next_business'] ?? 'Continuation', 'created_by' => $by->id]);
            }
            $this->event($matter, 'hearing', $hearing->sits_on, $hearing->business.': '.$data['outcome'].($next ? ' Adjourned to '.$next->format('j M Y').'.' : ''), $by);
            $this->refreshNextDate($matter);
        });
        if ($next && $matter->fromReferral()) {
            $this->tellTaxAudit($matter, 'Court sitting on your referral: '.$matter->other_party, Str::limit($data['outcome'], 120).' Next date: '.$next->format('j M Y').'.', $by);
        }
    }

    /** The court changed a date before it came (vacated, moved): the sitting moves, with the reason. */
    public function move(LegalHearing $hearing, string $to, string $reason, User $by): void
    {
        $this->mustBeOfficer($by);
        $matter = $hearing->matter;
        $this->mustBeOpen($matter, 'sits_on');
        if ($hearing->isRecorded()) {
            throw ValidationException::withMessages(['sits_on' => 'This sitting has taken place; record a new date instead.']);
        }
        $on = CarbonImmutable::parse($to);
        if ($on->lt(today()) || $on->equalTo($hearing->sits_on)) {
            throw ValidationException::withMessages(['sits_on' => 'Choose a new date from today.']);
        }
        $old = $hearing->sits_on;
        $hearing->forceFill(['sits_on' => $on])->save();
        $this->event($matter, 'moved', today(), $hearing->business.' moved from '.$old->format('j M Y').' to '.$on->format('j M Y').': '.$reason, $by);
        $this->refreshNextDate($matter);
        $this->tellCounsel($matter, 'Court date moved: '.$matter->title, $old->format('j M').' → '.$on->format('l j M Y').'. '.$reason, $by);
    }

    public function judgment(LegalMatter $matter, array $data, User $by): void
    {
        $this->mustBeOfficer($by);
        if (! in_array($matter->status, [MatterStatus::InCourt, MatterStatus::Appeal], true)) {
            throw ValidationException::withMessages(['judgment_on' => 'Judgment is recorded on a matter in court or on appeal.']);
        }
        $on = CarbonImmutable::parse($data['judgment_on']);
        if ($on->gt(today()) || ($matter->filed_on && $on->lt($matter->filed_on))) {
            throw ValidationException::withMessages(['judgment_on' => 'The date of judgment must be between the filing and today.']);
        }
        $appeal = $matter->status === MatterStatus::Appeal;
        $matter->forceFill([
            'status' => MatterStatus::Judgment, 'judgment_on' => $on, 'judgment_result' => $data['result'],
            'judgment_amount' => $data['amount'] ?? null, 'judgment_summary' => $data['summary'],
        ])->save();
        $amount = ($data['amount'] ?? null) !== null ? ' Sum: ₦'.number_format((float) $data['amount'], 2).'.' : '';
        $this->event($matter, 'judgment', $on, ($appeal ? 'Appeal decided: ' : '').LegalMatter::RESULTS[$data['result']].'.'.$amount.' '.$data['summary'], $by, $data['amount'] ?? null);
        activity('legal')->causedBy($by)->performedOn($matter)->event('judgment')->log('Judgment on '.$matter->number.': '.LegalMatter::RESULTS[$data['result']]);
        $to = LegalAccess::managers()->merge(array_filter([$matter->directorate?->head]))->filter(fn ($u) => $u->is_active)->unique('id')->reject(fn ($u) => $u->is($by));
        if ($to->isNotEmpty()) {
            Notification::send($to, $this->notice($matter, 'Judgment: '.$matter->title, LegalMatter::RESULTS[$data['result']].'.'.$amount));
        }
        if ($matter->fromReferral()) {
            $this->tellTaxAudit($matter, 'Judgment on your referral: '.$matter->other_party, LegalMatter::RESULTS[$data['result']].'.'.$amount, $by);
        }
    }

    public function appeal(LegalMatter $matter, array $data, User $by): void
    {
        $this->mustBeOfficer($by);
        if ($matter->status !== MatterStatus::Judgment) {
            throw ValidationException::withMessages(['court' => 'Only a matter with a judgment goes on appeal.']);
        }
        $on = CarbonImmutable::parse($data['filed_on']);
        if ($on->gt(today()) || $on->lt($matter->judgment_on)) {
            throw ValidationException::withMessages(['filed_on' => 'The appeal is filed after the judgment and not in the future.']);
        }
        $from = $matter->court.($matter->suit_number ? ' ('.$matter->suit_number.')' : '');
        $matter->forceFill(['status' => MatterStatus::Appeal, 'court' => $data['court'], 'suit_number' => $data['suit_number'], 'judge' => null])->save();
        $who = $data['by'] === 'us' ? 'KTIRS appealed' : $matter->other_party.' appealed';
        $this->event($matter, 'appeal', $on, $who.' from the '.$from.' to the '.$data['court'].' ('.$data['suit_number'].').'.(($data['note'] ?? null) ? ' '.$data['note'] : ''), $by);
        $this->tellCounsel($matter, 'Appeal: '.$matter->title, $who.' to the '.$data['court'].'.', $by);
    }

    /** Money paid to KTIRS on a matter it brought (not on Tax Audit referrals, whose payments go on the case). */
    public function recordRecovery(LegalMatter $matter, array $data, User $by): void
    {
        $this->mustBeOfficer($by);
        if ($matter->fromReferral()) {
            throw ValidationException::withMessages(['amount' => 'Payments on a case referred by Tax Audit are recorded by Tax Audit on the case.']);
        }
        if ($matter->our_side !== 'claimant') {
            throw ValidationException::withMessages(['amount' => 'Recoveries are recorded on matters KTIRS brought.']);
        }
        $on = CarbonImmutable::parse($data['received_on']);
        if ($on->gt(today())) {
            throw ValidationException::withMessages(['received_on' => 'The date received cannot be in the future.']);
        }
        $amount = round((float) $data['amount'], 2);
        $matter->forceFill(['amount_recovered' => round((float) $matter->amount_recovered + $amount, 2)])->save();
        $this->event($matter, 'recovery', $on, '₦'.number_format($amount, 2).' received ('.$data['reference'].').'.(($data['note'] ?? null) ? ' '.$data['note'] : '')
            .(($o = $matter->outstanding()) !== null ? ' Outstanding: ₦'.number_format($o, 2).'.' : ''), $by, $amount);
        activity('legal')->causedBy($by)->performedOn($matter)->event('recovery')->log('Recorded ₦'.number_format($amount, 2).' recovered on '.$matter->number);
    }

    /** A note, or court processes and filings (originating summons, briefs, rulings, certified copies). */
    public function addNote(LegalMatter $matter, string $note, ?array $files, User $by): void
    {
        $this->mustBeOfficer($by);
        DB::transaction(function () use ($matter, $note, $files, $by) {
            $this->event($matter, 'note', today(), $note.($files ? ' ('.count($files).' paper'.(count($files) === 1 ? '' : 's').' attached)' : ''), $by);
            Attachments::storeMany($files, $matter, $by, 'process');
        });
    }

    public function close(LegalMatter $matter, MatterOutcome $outcome, string $note, User $by): void
    {
        if (! LegalAccess::isManager($by)) {
            throw new AuthorizationException('A legal manager closes a matter.');
        }
        $this->mustBeOpen($matter, 'outcome');
        DB::transaction(function () use ($matter, $outcome, $note, $by) {
            $dropped = $matter->hearings()->whereNull('recorded_at')->where('sits_on', '>=', today()->toDateString())->delete();
            $matter->forceFill(['status' => MatterStatus::Closed, 'outcome' => $outcome, 'closed_on' => today(), 'closing_note' => $note, 'closed_by' => $by->id, 'next_hearing_on' => null])->save();
            $this->event($matter, 'closed', today(), $outcome->label().'. '.$note.($dropped ? ' '.$dropped.' date(s) in court taken off the diary.' : ''), $by);
        });
        activity('legal')->causedBy($by)->performedOn($matter)->event('matter_closed')->log('Closed '.$matter->number.': '.$outcome->label());
        $this->tellCounsel($matter, 'Matter closed: '.$matter->title, $outcome->label().'.', $by);
        if ($matter->fromReferral()) {
            $this->tellTaxAudit($matter, 'Legal has closed the matter on your referral: '.$matter->other_party, $outcome->label().'. Close the case if nothing more is to be done.', $by);
        }
    }

    public function reopen(LegalMatter $matter, string $reason, User $by): void
    {
        if (! LegalAccess::isManager($by)) {
            throw new AuthorizationException('A legal manager reopens a matter.');
        }
        if ($matter->status !== MatterStatus::Closed) {
            throw ValidationException::withMessages(['reason' => 'The matter is still open.']);
        }
        $status = $matter->judgment_on ? MatterStatus::Judgment : ($matter->filed_on ? MatterStatus::InCourt : MatterStatus::Preparing);
        $matter->forceFill(['status' => $status, 'outcome' => null, 'closed_on' => null, 'closing_note' => null, 'closed_by' => null])->save();
        $this->event($matter, 'reopened', today(), $reason, $by);
        activity('legal')->causedBy($by)->performedOn($matter)->event('matter_reopened')->log('Reopened '.$matter->number.': '.$reason);
        $this->tellCounsel($matter, 'Matter reopened: '.$matter->title, $reason, $by);
    }

    private function counselFor(mixed $id, User $by): ?User
    {
        if (! $id) {
            return LegalAccess::isOfficer($by) && ! $by->isEc() ? $by : null;
        }
        $counsel = User::active()->find($id);
        if (! $counsel || ! LegalAccess::isOfficer($counsel)) {
            throw ValidationException::withMessages(['counsel_id' => 'Choose a member of Legal Services.']);
        }
        if (! $counsel->is($by) && ! LegalAccess::isManager($by)) {
            throw new AuthorizationException('A legal manager assigns a matter to someone else.');
        }

        return $counsel;
    }

    private function refreshNextDate(LegalMatter $matter): void
    {
        $next = $matter->hearings()->whereNull('recorded_at')->where('sits_on', '>=', today()->toDateString())->min('sits_on');
        $matter->forceFill(['next_hearing_on' => $next])->save();
    }

    private function event(LegalMatter $matter, string $action, $on, ?string $note, User $by, $amount = null): void
    {
        $matter->events()->create(['action' => $action, 'happened_on' => $on, 'note' => $note, 'amount' => $amount, 'user_id' => $by->id]);
    }

    private function notice(LegalMatter $matter, string $headline, string $detail): OfficeNotice
    {
        return new OfficeNotice($headline, $detail, 'legal.matters.show', [$matter->id], $matter->number);
    }

    private function tellCounsel(LegalMatter $matter, string $headline, string $detail, User $by): void
    {
        if ($matter->counsel && $matter->counsel->is_active && ! $matter->counsel->is($by)) {
            $matter->counsel->notify($this->notice($matter, $headline, $detail));
        }
    }

    /** Tax Audit's managers (and the case lead or officer) hear how their referral goes. */
    private function tellTaxAudit(LegalMatter $matter, string $headline, string $detail, User $by): void
    {
        $to = User::active()->permission(Roles::MANAGE_TAX_AUDIT)->get()
            ->merge(array_filter([TaxAuditAccess::department()?->head, $matter->auditCase?->lead, $matter->enforcementCase?->officer]))
            ->filter(fn ($u) => $u->is_active && ! $u->isEc())->unique('id')->reject(fn ($u) => $u->is($by));
        [$route, $params] = $matter->audit_case_id ? ['tax-audit.cases.show', [$matter->audit_case_id]] : ['tax-audit.enforcement.show', [$matter->enforcement_case_id]];
        if ($to->isNotEmpty()) {
            Notification::send($to, new OfficeNotice($headline, $detail, $route, $params, $matter->number));
        }
    }

    private function mustBeOfficer(User $by): void
    {
        if (! LegalAccess::isOfficer($by)) {
            throw new AuthorizationException('Only Legal Services works on matters.');
        }
    }

    private function mustBeOpen(LegalMatter $matter, string $field): void
    {
        if (! $matter->status->isOpen()) {
            throw ValidationException::withMessages([$field => 'The matter is closed; a manager can reopen it.']);
        }
    }

    private function mustBeInCourt(LegalMatter $matter, string $field): void
    {
        $this->mustBeOpen($matter, $field);
        if (! $matter->status->inCourt()) {
            throw ValidationException::withMessages([$field => 'Record that the matter was filed before setting a date in court.']);
        }
    }
}
