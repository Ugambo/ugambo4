<?php

namespace App\Services\TaxAdmin;

use App\Enums\AssessmentStatus;
use App\Enums\TccStatus;
use App\Models\Assessment;
use App\Models\Circular;
use App\Models\DocumentPdf;
use App\Models\TaxCollection;
use App\Models\Taxpayer;
use App\Models\TccApplication;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Services\DocumentPdfService;
use App\Support\ReferenceNumber;
use App\Support\TaxAdminAccess;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Tax clearance certificates: the application is received at an office; the officer records the
 * three years' income, tax assessed and paid, ticks the checks (or queries the taxpayer) and
 * recommends; the manager issues the certificate (valid to 31 December, with a code anyone can
 * check on the verification page) or refuses it.
 */
class TccService
{
    public function receive(array $data, User $by): TccApplication
    {
        $taxpayer = Taxpayer::findOrFail($data['taxpayer_id']);
        $this->mustWork($by, (int) $data['revenue_centre_id']);
        if (! TaxAdminAccess::canSeeOffice($by, $taxpayer->revenue_centre_id)) {
            throw new AuthorizationException('This taxpayer is kept by another office.');
        }
        $on = CarbonImmutable::parse($data['received_on']);
        if ($on->isAfter(today())) {
            throw ValidationException::withMessages(['received_on' => 'The date cannot be in the future.']);
        }
        if (TccApplication::open()->where('taxpayer_id', $taxpayer->id)->exists()) {
            throw ValidationException::withMessages(['taxpayer_id' => 'This taxpayer already has an application being processed.']);
        }

        $app = DB::transaction(function () use ($data, $by, $taxpayer, $on) {
            $app = TccApplication::create([
                'number' => ReferenceNumber::taxAdmin('TCA'), 'taxpayer_id' => $taxpayer->id, 'received_on' => $on, 'purpose' => $data['purpose'] ?? null,
                'revenue_centre_id' => (int) $data['revenue_centre_id'], 'status' => TccStatus::Received, 'checks' => [], 'created_by' => $by->id,
            ]);
            $last = (int) $on->year - 1;
            foreach ($this->suggestYears($taxpayer, [$last - 2, $last - 1, $last]) as $year) {
                $app->years()->create($year);
            }

            return $app;
        });
        activity('tax_admin')->causedBy($by)->performedOn($app)->event('tcc_received')->log('Received TCC application '.$app->number.' from '.$taxpayer->name);

        return $app;
    }

    /**
     * What the records show for each year: income and tax on the taxpayer's standing assessments
     * for the year, and the receipts linked to them or paid by the taxpayer in the year without one.
     *
     * @param  int[]  $years
     * @return array<int, array{year: int, income: float, tax_assessed: float, tax_paid: float, receipts: ?string}>
     */
    public function suggestYears(Taxpayer $taxpayer, array $years): array
    {
        $out = [];
        foreach ($years as $year) {
            $assessments = Assessment::where('taxpayer_id', $taxpayer->id)->where('year', $year)
                ->whereIn('status', [AssessmentStatus::Issued->value, AssessmentStatus::Objected->value])->get(['id', 'income', 'amount']);
            $receipts = TaxCollection::where(fn ($q) => $q->whereIn('assessment_id', $assessments->pluck('id')->all() ?: [0])
                ->orWhere(fn ($w) => $w->where('taxpayer_id', $taxpayer->id)->whereNull('assessment_id')->whereBetween('paid_on', ["{$year}-01-01", "{$year}-12-31"])))
                ->orderBy('paid_on')->get(['receipt_number', 'amount']);
            $out[] = [
                'year' => $year, 'income' => round((float) $assessments->sum('income'), 2), 'tax_assessed' => round((float) $assessments->sum('amount'), 2),
                'tax_paid' => round((float) $receipts->sum('amount'), 2), 'receipts' => $receipts->isEmpty() ? null : mb_substr($receipts->pluck('receipt_number')->join(', '), 0, 255),
            ];
        }

        return $out;
    }

    /** The officer's review: the years' figures and the checks. @param array<int, array{year:int,income:mixed,tax_assessed:mixed,tax_paid:mixed,receipts:?string}> $years */
    public function saveReview(TccApplication $app, array $years, array $checks, User $by): void
    {
        $this->mustWork($by, $app->revenue_centre_id);
        if (! in_array($app->status, [TccStatus::Received, TccStatus::UnderReview, TccStatus::Query], true)) {
            throw ValidationException::withMessages(['checks' => 'This application is '.mb_strtolower($app->status->label()).'; it is no longer reviewed.']);
        }
        DB::transaction(function () use ($app, $years, $checks) {
            $app->years()->delete();
            foreach ($years as $y) {
                $app->years()->create([
                    'year' => (int) $y['year'], 'income' => round((float) ($y['income'] ?? 0), 2), 'tax_assessed' => round((float) ($y['tax_assessed'] ?? 0), 2),
                    'tax_paid' => round((float) ($y['tax_paid'] ?? 0), 2), 'receipts' => $y['receipts'] ?? null,
                ]);
            }
            $app->forceFill([
                'checks' => collect(TccApplication::CHECKS)->keys()->mapWithKeys(fn ($k) => [$k => ! empty($checks[$k])])->all(),
                'status' => TccStatus::UnderReview,
            ])->save();
        });
    }

    public function query(TccApplication $app, string $note, User $by): void
    {
        $this->mustWork($by, $app->revenue_centre_id);
        if (! in_array($app->status, [TccStatus::Received, TccStatus::UnderReview], true)) {
            throw ValidationException::withMessages(['query_note' => 'Only an application under review is queried.']);
        }
        $app->forceFill(['status' => TccStatus::Query, 'query_note' => $note])->save();
        activity('tax_admin')->causedBy($by)->performedOn($app)->event('tcc_queried')->log('Queried TCC application '.$app->number.': '.$note);
    }

    public function recommend(TccApplication $app, User $by): void
    {
        $this->mustWork($by, $app->revenue_centre_id);
        if ($app->status !== TccStatus::UnderReview) {
            throw ValidationException::withMessages(['checks' => 'Save the review (and answer any query) before recommending.']);
        }
        if (! $app->allChecked() || $app->years()->count() === 0) {
            throw ValidationException::withMessages(['checks' => 'Record the years and tick every check before recommending a certificate. If a check fails, recommend refusal to the manager in a query or note.']);
        }
        $app->forceFill(['status' => TccStatus::Recommended, 'recommended_by' => $by->id, 'recommended_at' => now()])->save();
        activity('tax_admin')->causedBy($by)->performedOn($app)->event('tcc_recommended')->log('Recommended a TCC for '.$app->number);
        Notification::send(TaxAdminAccess::managers()->reject(fn ($u) => $u->is($by)), new OfficeNotice(
            'TCC to issue: '.$app->taxpayer->name, $app->number.' is recommended. Due by '.$app->dueOn()->format('j M Y').'.', 'tax-admin.tcc.show', [$app->id], 'Tax Administration',
        ));
    }

    public function issue(TccApplication $app, User $by): void
    {
        $this->mustManage($by);
        if ($app->status !== TccStatus::Recommended) {
            throw ValidationException::withMessages(['status' => 'Only a recommended application is issued.']);
        }
        $app->forceFill([
            'status' => TccStatus::Issued, 'tcc_number' => ReferenceNumber::taxAdmin('TCC'), 'issued_on' => today(), 'expires_on' => today()->endOfYear(),
            'verify_code' => $this->newCode(), 'decided_by' => $by->id, 'decided_at' => now(),
        ])->save();
        activity('tax_admin')->causedBy($by)->performedOn($app)->event('tcc_issued')->log('Issued TCC '.$app->tcc_number.' to '.$app->taxpayer->name);
        $this->tellOfficer($app, $by, 'TCC issued: '.$app->tcc_number, 'Print the certificate for '.$app->taxpayer->name.'.');
    }

    public function refuse(TccApplication $app, string $reason, User $by): void
    {
        $this->mustManage($by);
        if (! $app->status->isOpen()) {
            throw ValidationException::withMessages(['refusal_reason' => 'This application is already decided.']);
        }
        $app->forceFill(['status' => TccStatus::Refused, 'refusal_reason' => $reason, 'decided_by' => $by->id, 'decided_at' => now()])->save();
        activity('tax_admin')->causedBy($by)->performedOn($app)->event('tcc_refused')->withProperties(['reason' => $reason])->log('Refused TCC application '.$app->number.': '.$reason);
        $this->tellOfficer($app, $by, 'TCC refused: '.$app->number, 'Inform '.$app->taxpayer->name.': '.$reason);
    }

    private function tellOfficer(TccApplication $app, User $by, string $headline, string $detail): void
    {
        $people = collect([$app->creator, $app->recommender])->filter()->reject(fn ($u) => $u->is($by))->unique('id');
        Notification::send($people, new OfficeNotice($headline, $detail, 'tax-admin.tcc.show', [$app->id], 'Tax Administration'));
    }

    /** A code not used by any signed PDF, circular or certificate. */
    private function newCode(): string
    {
        $pdfs = app(DocumentPdfService::class);
        do {
            $code = $pdfs->newCode();
        } while (TccApplication::where('verify_code', $code)->exists() || DocumentPdf::where('verification_code', $code)->exists() || Circular::where('verification_code', $code)->exists());

        return $code;
    }

    private function mustWork(User $by, ?int $office): void
    {
        if (! TaxAdminAccess::canWorkAt($by, $office)) {
            throw new AuthorizationException('You do not work on tax administration at this office.');
        }
    }

    private function mustManage(User $by): void
    {
        if (! TaxAdminAccess::isManager($by)) {
            throw new AuthorizationException('Only a tax administration manager decides a TCC application.');
        }
    }
}
