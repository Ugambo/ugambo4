<?php

namespace App\Services\TaxAdmin;

use App\Enums\AssessmentStatus;
use App\Enums\ObjectionStatus;
use App\Models\Assessment;
use App\Models\Objection;
use App\Models\Setting;
use App\Models\TaxCollection;
use App\Models\Taxpayer;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Support\ReferenceNumber;
use App\Support\TaxAdminAccess;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Taxpayers, assessments and objections. Officers prepare assessments at their office; a manager
 * or a head over the office issues them (the notice gives the date to pay). A taxpayer may object
 * within the objection period; the manager decides: upheld (assessment withdrawn), partly upheld
 * (a revised assessment replaces it), or refused (it stands; the taxpayer may appeal to the Tax
 * Appeal Tribunal).
 */
class AssessmentService
{
    // ---- Taxpayers -----------------------------------------------------------------------

    public function saveTaxpayer(?Taxpayer $taxpayer, array $data, User $by): Taxpayer
    {
        $office = (int) $data['revenue_centre_id'];
        if (! TaxAdminAccess::canWorkAt($by, $office) || ($taxpayer && ! TaxAdminAccess::canWorkAt($by, $taxpayer->revenue_centre_id))) {
            throw new AuthorizationException('You do not work on tax administration at this office.');
        }
        $data['tin'] = isset($data['tin']) && trim((string) $data['tin']) !== '' ? strtoupper(trim((string) $data['tin'])) : null;
        $fields = collect($data)->only(['tin', 'name', 'type', 'phone', 'email', 'address', 'rc_number', 'revenue_centre_id', 'note'])->all();
        if ($taxpayer) {
            $taxpayer->update($fields + ['is_active' => (bool) ($data['is_active'] ?? true)]);

            return $taxpayer;
        }

        return Taxpayer::create($fields + ['created_by' => $by->id]);
    }

    // ---- Assessments ---------------------------------------------------------------------

    public function create(array $data, User $by): Assessment
    {
        $taxpayer = Taxpayer::findOrFail($data['taxpayer_id']);
        $this->mustWork($by, (int) $data['revenue_centre_id']);
        if (! TaxAdminAccess::canSeeOffice($by, $taxpayer->revenue_centre_id)) {
            throw new AuthorizationException('This taxpayer is kept by another office.');
        }
        $this->checkPeriod($data);
        $assessment = Assessment::create([
            ...$this->fields($data), 'number' => ReferenceNumber::taxAdmin('ASM'), 'taxpayer_id' => $taxpayer->id,
            'status' => AssessmentStatus::Draft, 'created_by' => $by->id,
        ]);
        activity('tax_admin')->causedBy($by)->performedOn($assessment)->event('assessment_drafted')
            ->log('Drafted assessment '.$assessment->number.' on '.$taxpayer->name.': ₦'.number_format((float) $assessment->amount, 2));

        return $assessment;
    }

    public function update(Assessment $assessment, array $data, User $by): void
    {
        if ($assessment->status !== AssessmentStatus::Draft) {
            throw ValidationException::withMessages(['amount' => 'Only a draft assessment is changed. An issued one is revised through an objection, or withdrawn.']);
        }
        $this->mustWork($by, $assessment->revenue_centre_id);
        $this->mustWork($by, (int) $data['revenue_centre_id']);
        $this->checkPeriod($data);
        $assessment->update($this->fields($data));
    }

    /** A manager or a head over the office issues the assessment: the notice can then be printed and served. */
    public function issue(Assessment $assessment, User $by): void
    {
        if (! TaxAdminAccess::canExplain($by, $assessment->revenue_centre_id)) {
            throw new AuthorizationException('A tax administration manager or a head over the office issues assessments.');
        }
        if ($assessment->status !== AssessmentStatus::Draft) {
            throw ValidationException::withMessages(['status' => 'This assessment is already '.mb_strtolower($assessment->status->label()).'.']);
        }
        $assessment->forceFill([
            'status' => AssessmentStatus::Issued, 'issued_on' => today(), 'due_on' => today()->addDays((int) Setting::get('assessment_due_days', 30)), 'issued_by' => $by->id,
        ])->save();
        activity('tax_admin')->causedBy($by)->performedOn($assessment)->event('assessment_issued')->log('Issued assessment '.$assessment->number);
    }

    public function withdraw(Assessment $assessment, string $reason, User $by): void
    {
        if (! TaxAdminAccess::isManager($by)) {
            throw new AuthorizationException('Only a tax administration manager withdraws an assessment.');
        }
        if (! in_array($assessment->status, [AssessmentStatus::Draft, AssessmentStatus::Issued], true)) {
            throw ValidationException::withMessages(['reason' => 'Only a draft or issued assessment (with no open objection) is withdrawn.']);
        }
        $assessment->forceFill(['status' => AssessmentStatus::Withdrawn, 'note' => trim(($assessment->note ? $assessment->note."\n" : '').'Withdrawn: '.$reason)])->save();
        activity('tax_admin')->causedBy($by)->performedOn($assessment)->event('assessment_withdrawn')->withProperties(['reason' => $reason])
            ->log('Withdrew assessment '.$assessment->number.': '.$reason);
    }

    /** Links receipts (not yet linked to an assessment) to an issued assessment. @param int[] $ids */
    public function linkReceipts(Assessment $assessment, array $ids, User $by): int
    {
        if (! TaxAdminAccess::canWorkAt($by, $assessment->revenue_centre_id) && ! $by->canManageRevenue()) {
            throw new AuthorizationException;
        }
        if (! $assessment->status->isStanding()) {
            throw ValidationException::withMessages(['receipts' => 'Receipts are linked to an issued assessment.']);
        }
        $receipts = TaxCollection::whereIn('id', $ids)->whereNull('assessment_id')->where('tax_head_id', $assessment->tax_head_id)->get();
        if ($receipts->count() !== count(array_unique($ids))) {
            throw ValidationException::withMessages(['receipts' => 'Choose receipts for the same tax that are not linked to another assessment.']);
        }
        TaxCollection::whereIn('id', $receipts->pluck('id'))->update(['assessment_id' => $assessment->id, 'updated_at' => now()]);
        TaxCollection::whereIn('id', $receipts->pluck('id'))->whereNull('taxpayer_id')->update(['taxpayer_id' => $assessment->taxpayer_id]);
        activity('tax_admin')->causedBy($by)->performedOn($assessment)->event('receipts_linked')
            ->withProperties(['receipts' => $receipts->pluck('receipt_number')])->log('Linked '.$receipts->count().' receipt(s) to '.$assessment->number);

        return $receipts->count();
    }

    public function unlinkReceipt(TaxCollection $receipt, User $by): void
    {
        $assessment = $receipt->assessment;
        if (! $assessment || (! TaxAdminAccess::canWorkAt($by, $assessment->revenue_centre_id) && ! $by->canManageRevenue())) {
            throw new AuthorizationException;
        }
        $receipt->forceFill(['assessment_id' => null])->save();
        activity('tax_admin')->causedBy($by)->performedOn($assessment)->event('receipt_unlinked')->log('Unlinked receipt '.$receipt->receipt_number.' from '.$assessment->number);
    }

    // ---- Objections ----------------------------------------------------------------------

    public function receiveObjection(Assessment $assessment, array $data, User $by): Objection
    {
        $this->mustWork($by, $assessment->revenue_centre_id);
        if ($assessment->status !== AssessmentStatus::Issued) {
            throw ValidationException::withMessages(['grounds' => 'An objection is received against an issued assessment with no open objection.']);
        }
        $on = CarbonImmutable::parse($data['received_on']);
        if ($on->isAfter(today()) || $on->lt($assessment->issued_on)) {
            throw ValidationException::withMessages(['received_on' => 'The date must be between the date of issue and today.']);
        }
        $late = $on->gt($assessment->issued_on->copy()->addDays((int) Setting::get('objection_days', 30)));

        $objection = DB::transaction(function () use ($assessment, $data, $by, $on, $late) {
            $objection = Objection::create([
                'number' => ReferenceNumber::taxAdmin('OBJ'), 'assessment_id' => $assessment->id, 'received_on' => $on, 'grounds' => $data['grounds'],
                'amount_disputed' => $data['amount_disputed'] ?? null, 'late' => $late, 'status' => ObjectionStatus::Received, 'created_by' => $by->id,
            ]);
            $assessment->forceFill(['status' => AssessmentStatus::Objected])->save();

            return $objection;
        });
        activity('tax_admin')->causedBy($by)->performedOn($objection)->event('objection_received')
            ->log('Received objection '.$objection->number.' to '.$assessment->number.($late ? ' (late)' : ''));
        Notification::send(TaxAdminAccess::managers()->reject(fn ($u) => $u->is($by)), new OfficeNotice(
            'Objection to decide: '.$assessment->taxpayer->name, $objection->number.' against '.$assessment->number.($late ? ' — received late.' : '.'),
            'tax-admin.objections.show', [$objection->id], 'Tax Administration',
        ));

        return $objection;
    }

    public function startReview(Objection $objection, User $by): void
    {
        $this->mustWork($by, $objection->assessment->revenue_centre_id);
        if ($objection->status !== ObjectionStatus::Received) {
            throw ValidationException::withMessages(['status' => 'This objection is already '.mb_strtolower($objection->status->label()).'.']);
        }
        $objection->forceFill(['status' => ObjectionStatus::UnderReview])->save();
    }

    /** The manager's decision. A partly upheld objection needs the revised amount. */
    public function decideObjection(Objection $objection, ObjectionStatus $outcome, array $data, User $by): void
    {
        if (! TaxAdminAccess::isManager($by)) {
            throw new AuthorizationException('Only a tax administration manager decides an objection.');
        }
        if (! $objection->status->isOpen() || ! in_array($outcome, [ObjectionStatus::Upheld, ObjectionStatus::PartlyUpheld, ObjectionStatus::Refused], true)) {
            throw ValidationException::withMessages(['outcome' => 'Choose upheld, partly upheld or refused for an open objection.']);
        }
        $assessment = $objection->assessment;
        $revisedAmount = round((float) ($data['revised_amount'] ?? 0), 2);
        if ($outcome === ObjectionStatus::PartlyUpheld && ($revisedAmount <= 0 || $revisedAmount >= (float) $assessment->amount)) {
            throw ValidationException::withMessages(['revised_amount' => 'Give the revised amount: above zero and below the assessed ₦'.number_format((float) $assessment->amount, 2).'.']);
        }

        DB::transaction(function () use ($objection, $outcome, $data, $by, $assessment, $revisedAmount) {
            $revised = null;
            if ($outcome === ObjectionStatus::PartlyUpheld) {
                $revised = $assessment->replicate(['number', 'status', 'issued_on', 'due_on', 'issued_by', 'note', 'created_by', 'supersedes_id']);
                $revised->forceFill([
                    'number' => ReferenceNumber::taxAdmin('ASM'), 'amount' => $revisedAmount, 'status' => AssessmentStatus::Issued, 'issued_on' => today(),
                    'due_on' => today()->addDays((int) Setting::get('assessment_due_days', 30)), 'issued_by' => $by->id, 'created_by' => $by->id,
                    'supersedes_id' => $assessment->id, 'basis' => trim('Revised after objection '.$objection->number.'. '.($assessment->basis ?? '')),
                ])->save();
                // Payments made on the original count against the revision
                TaxCollection::where('assessment_id', $assessment->id)->update(['assessment_id' => $revised->id]);
            }
            $assessment->forceFill(['status' => match ($outcome) {
                ObjectionStatus::Upheld => AssessmentStatus::Withdrawn,
                ObjectionStatus::PartlyUpheld => AssessmentStatus::Revised,
                default => AssessmentStatus::Issued,
            }])->save();
            $objection->forceFill([
                'status' => $outcome, 'decision' => $data['decision'], 'decided_on' => today(), 'decided_by' => $by->id, 'revised_assessment_id' => $revised?->id,
            ])->save();
        });
        activity('tax_admin')->causedBy($by)->performedOn($objection)->event('objection_decided')
            ->withProperties(['outcome' => $outcome->value, 'revised_amount' => $revisedAmount ?: null])
            ->log('Decided objection '.$objection->number.': '.mb_strtolower($outcome->label()));
        if (! $objection->creator->is($by)) {
            $objection->creator->notify(new OfficeNotice(
                'Objection decided: '.$objection->number, $outcome->label().'. Inform the taxpayer.', 'tax-admin.objections.show', [$objection->id], 'Tax Administration',
            ));
        }
    }

    public function withdrawObjection(Objection $objection, string $note, User $by): void
    {
        $this->mustWork($by, $objection->assessment->revenue_centre_id);
        if (! $objection->status->isOpen()) {
            throw ValidationException::withMessages(['note' => 'Only an open objection is withdrawn.']);
        }
        DB::transaction(function () use ($objection, $note, $by) {
            $objection->forceFill(['status' => ObjectionStatus::Withdrawn, 'decision' => 'Withdrawn by the taxpayer: '.$note, 'decided_on' => today(), 'decided_by' => $by->id])->save();
            $objection->assessment->forceFill(['status' => AssessmentStatus::Issued])->save();
        });
        activity('tax_admin')->causedBy($by)->performedOn($objection)->event('objection_withdrawn')->log('Objection '.$objection->number.' withdrawn: '.$note);
    }

    /** The taxpayer appealed a refused objection to the Tax Appeal Tribunal. The assessment stands meanwhile. */
    public function markAppealed(Objection $objection, string $note, User $by): void
    {
        if (! TaxAdminAccess::isManager($by)) {
            throw new AuthorizationException('Only a tax administration manager records an appeal.');
        }
        if ($objection->status !== ObjectionStatus::Refused) {
            throw ValidationException::withMessages(['note' => 'Only a refused objection is appealed.']);
        }
        $objection->forceFill(['status' => ObjectionStatus::Appealed, 'decision' => trim($objection->decision."\nAppealed: ".$note)])->save();
        activity('tax_admin')->causedBy($by)->performedOn($objection)->event('objection_appealed')->log('Objection '.$objection->number.' appealed: '.$note);
    }

    // ---- Helpers -------------------------------------------------------------------------

    private function fields(array $data): array
    {
        return [
            'tax_head_id' => $data['tax_head_id'], 'kind' => $data['kind'], 'year' => (int) $data['year'], 'period_from' => $data['period_from'] ?? null,
            'period_to' => $data['period_to'] ?? null, 'income' => isset($data['income']) && $data['income'] !== '' ? round((float) $data['income'], 2) : null,
            'amount' => round((float) $data['amount'], 2), 'revenue_centre_id' => (int) $data['revenue_centre_id'], 'basis' => $data['basis'] ?? null, 'note' => $data['note'] ?? null,
        ];
    }

    private function checkPeriod(array $data): void
    {
        if (! empty($data['period_from']) && ! empty($data['period_to']) && CarbonImmutable::parse($data['period_to'])->lt(CarbonImmutable::parse($data['period_from']))) {
            throw ValidationException::withMessages(['period_to' => 'The period ends before it starts.']);
        }
    }

    private function mustWork(User $by, ?int $office): void
    {
        if (! TaxAdminAccess::canWorkAt($by, $office)) {
            throw new AuthorizationException('You do not work on tax administration at this office.');
        }
    }
}
