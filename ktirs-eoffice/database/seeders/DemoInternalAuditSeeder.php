<?php

namespace Database\Seeders;

use App\Enums\DocumentType;
use App\Enums\PaymentStatus;
use App\Models\AuditProgramme;
use App\Models\Directorate;
use App\Models\Document;
use App\Models\Setting;
use App\Models\User;
use App\Models\VoucherAuditCheck;
use App\Services\InternalAudit\FindingService;
use App\Services\InternalAudit\ProgrammeService;
use App\Services\InternalAudit\QueryService;
use App\Services\InternalAudit\VoucherCheckService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Sample Internal Audit records for the DEMO users: this year's programme, approved by the EC,
 * with an audit closed (Stores), one reported with findings at each stage of follow-up (Finance &
 * Accounts), one in fieldwork with a query overdue and one replied (Funtua area office), and one
 * planned that has not started on time; next year's programme waiting for the EC's approval; and,
 * with the check of vouchers before payment switched on, an approved voucher waiting for the
 * check and another held on a query. Head of Internal Audit: DEMO-0061; auditors: DEMO-0062 and
 * DEMO-0063. Facts and amounts are fictitious.
 */
class DemoInternalAuditSeeder extends Seeder
{
    private CarbonImmutable $now;

    private mixed $previousTestNow = null;

    public function run(ProgrammeService $programmes, QueryService $queries, FindingService $findings, VoucherCheckService $vouchers): void
    {
        if (AuditProgramme::exists()) {
            return;
        }
        config(['queue.default' => 'sync', 'mail.default' => 'log']);
        $this->now = CarbonImmutable::now();
        $this->previousTestNow = Carbon::getTestNow();

        $ids = ['DEMO-0001', 'DEMO-0010', 'DEMO-0013', 'DEMO-0016', 'DEMO-0019', 'DEMO-0020', 'DEMO-0035', 'DEMO-0037', 'DEMO-0040', 'DEMO-0061', 'DEMO-0062', 'DEMO-0063'];
        $p = User::whereIn('staff_id', $ids)->get()->keyBy('staff_id');
        if ($p->count() < count($ids)) {
            return;
        }
        [$ec, $head, $fatima, $yahaya] = [$p['DEMO-0001'], $p['DEMO-0061'], $p['DEMO-0062'], $p['DEMO-0063']];
        $fadHead = $p['DEMO-0019'];
        $dir = fn (string $code) => Directorate::where('abbreviation', $code)->value('id');
        $year = (int) $this->now->format('Y');
        // Planned dates are given only when they fall in the programme's year.
        $on = fn (int $days) => ($d = $this->now->addDays($days))->year === $year ? $d->toDateString() : null;
        $quarter = fn (int $days) => ($d = $this->now->addDays($days))->year === $year ? $d->quarter : null;

        // ---- This year's programme, approved by the EC ----
        $programme = $this->at(330, fn () => $programmes->createProgramme([
            'year' => $year, 'title' => 'Internal audit programme '.$year,
            'notes' => "Risk-based programme. Priorities this year: control of stores, cash advances and imprest, and revenue collected at the area offices.\nEach audit ends with a report to the Executive Chairman; findings are followed up until closed.",
        ], $head));
        $plan = fn (array $data) => $programmes->saveEngagement(null, $data + ['audit_programme_id' => $programme->id], $head);
        $stores = $this->at(330, fn () => $plan([
            'kind' => 'stock', 'title' => 'Stock count and control of stores', 'directorate_id' => $dir('AGSD'), 'quarter' => $quarter(-300),
            'starts_on' => $on(-300), 'ends_on' => $on(-282), 'lead_id' => $fatima->id, 'team_ids' => [$yahaya->id],
            'objectives' => 'Count the stock in the central store, compare it with the ledger, and check issues against approved requisitions.',
        ]));
        $imprest = $this->at(330, fn () => $plan([
            'kind' => 'regular', 'title' => 'Cash advances, imprest and their retirement', 'directorate_id' => $dir('FAD'), 'quarter' => $quarter(-100),
            'starts_on' => $on(-100), 'ends_on' => $on(-70), 'lead_id' => $yahaya->id, 'team_ids' => [$fatima->id],
            'objectives' => 'Check that advances are approved, paid against vouchers, retired on time with receipts, and recovered when not retired.',
        ]));
        $funtua = $this->at(330, fn () => $plan([
            'kind' => 'revenue', 'title' => 'Revenue collected at the Funtua area office', 'directorate_id' => $dir('FOD'), 'quarter' => $quarter(-20),
            'starts_on' => $on(-20), 'ends_on' => $on(10), 'lead_id' => $fatima->id,
            'objectives' => 'Compare receipts issued at the office with bank lodgements and the monthly returns; check the custody of receipt booklets.',
        ]));
        $assess = $this->at(330, fn () => $plan([
            'kind' => 'regular', 'title' => 'Assessments raised and objections handled', 'directorate_id' => $dir('PITD'), 'quarter' => $quarter(-6),
            'starts_on' => $on(-6), 'ends_on' => $on(20), 'lead_id' => $yahaya->id,
            'objectives' => 'Check that assessments are raised on time, approved at the right level, and that objections are decided within the period allowed.',
        ]));
        $this->at(327, fn () => $programmes->submit($programme, $head));
        $this->at(324, fn () => $programmes->decide($programme, true, 'Approved. Report on stores to me as soon as it is done.', $ec));

        // ---- Stores: done and closed ----
        $this->at(300, fn () => $programmes->start($stores, $fatima));
        $f = $this->at(290, fn () => $findings->record([
            'audit_engagement_id' => $stores->id, 'directorate_id' => $dir('AGSD'), 'title' => 'Bin cards not kept up to date for stationery', 'risk' => 'medium',
            'observation' => 'For 6 of 20 stationery items counted, the bin card balance differed from the physical count; issues of the last two weeks had not been posted.',
            'recommendation' => 'Post every issue to the bin card the same day, and reconcile bin cards with the ledger monthly.', 'amount_involved' => null,
        ], $fatima));
        $this->at(282, fn () => $programmes->report($stores, "Stock agreed with the ledger for 94% of items by value. One finding on the posting of bin cards.\nOverall: controls over stores are adequate, with one improvement needed.", null, $fatima));
        $this->at(278, fn () => $findings->respond($f, ['management_response' => 'Accepted.', 'agreed_action' => 'Storekeeper to post issues daily; monthly reconciliation signed by the head of stores.', 'owner_id' => $p['DEMO-0035']->id, 'target_on' => $this->now->subDays(245)->toDateString()], $p['DEMO-0016']));
        $this->at(250, fn () => $findings->reportDone($f, 'Bin cards brought up to date; March reconciliation done and signed.', null, $p['DEMO-0035']));
        $this->at(243, fn () => $findings->verify($f, true, 'Checked 10 items at random: bin cards agree with the count and the ledger.', $fatima));
        $this->at(240, fn () => $programmes->close($stores, 'All findings closed.', $head));

        // ---- Cash advances: reported, findings at each stage ----
        $this->at(100, fn () => $programmes->start($imprest, $yahaya));
        $q = $this->at(93, fn () => $queries->issue([
            'audit_engagement_id' => $imprest->id, 'directorate_id' => $dir('FAD'), 'subject' => 'Advances not retired after the trip',
            'details' => 'Our sample of 25 cash advances shows 7 not retired within 10 working days of the officer\'s return. Please explain, and say what has been done to recover them.',
        ], $yahaya));
        $this->at(85, fn () => $queries->reply($q, 'Five of the seven have since been retired (copies attached in the file). The other two officers have been written to and the amounts will be deducted from salary if not retired this month.', null, $fadHead));
        $this->at(83, fn () => $queries->close($q, 'unsatisfactory', 'Recovery was started only after our query. Raised as a finding.', $yahaya));
        $late = $this->at(83, fn () => $findings->record([
            'audit_engagement_id' => $imprest->id, 'audit_query_id' => $q->id, 'directorate_id' => $dir('FAD'), 'title' => 'Cash advances retired late, recovery not started', 'risk' => 'high',
            'observation' => '7 of 25 advances were not retired within 10 working days; no reminder or recovery had been started before the audit.',
            'recommendation' => 'Use the system\'s retirement reminders, and start recovery from salary 10 working days after the deadline.', 'amount_involved' => 1185000,
        ], $yahaya));
        $receipts = $this->at(79, fn () => $findings->record([
            'audit_engagement_id' => $imprest->id, 'directorate_id' => $dir('FAD'), 'title' => 'Imprest retired without original receipts', 'risk' => 'medium',
            'observation' => 'Three imprest retirements were supported by photocopies only.', 'recommendation' => 'Accept originals only; where lost, a signed loss declaration approved by the Director.', 'amount_involved' => 236500,
        ], $fatima));
        $split = $this->at(77, fn () => $findings->record([
            'audit_engagement_id' => $imprest->id, 'directorate_id' => $dir('FAD'), 'title' => 'Purchases split to stay under the approval limit', 'risk' => 'high',
            'observation' => 'Two purchases of fuel for generators were split into vouchers just under the Director\'s limit on the same day.',
            'recommendation' => 'Group purchases of the same item in a week; Accounts to reject split vouchers.', 'amount_involved' => 780000,
        ], $yahaya));
        $register = $this->at(75, fn () => $findings->record([
            'audit_engagement_id' => $imprest->id, 'directorate_id' => $dir('FAD'), 'title' => 'Register of advances not reconciled to the ledger', 'risk' => 'low',
            'observation' => 'The register of advances outstanding had not been reconciled to the ledger since June.', 'recommendation' => 'Reconcile monthly and file the signed reconciliation.',
        ], $fatima));
        $this->at(70, fn () => $programmes->report($imprest, "Advances are approved properly, but retirement and recovery are weak.\nFour findings: two high risk (late retirement without recovery; split purchases), one medium, one low.", null, $yahaya));
        // Responded, action past its date; responded and reported done (to verify); one still waiting for a response (overdue)
        $this->at(64, fn () => $findings->respond($late, ['management_response' => 'Accepted. Recovery letters issued.', 'agreed_action' => 'Recover the two outstanding advances from salary, and set the retirement reminder for every advance.', 'owner_id' => $p['DEMO-0037']->id, 'target_on' => $this->now->subDays(12)->toDateString()], $fadHead));
        $this->at(64, fn () => $findings->respond($receipts, ['management_response' => 'Accepted.', 'agreed_action' => 'Circular to all units: originals only for retirements.', 'owner_id' => $p['DEMO-0020']->id, 'target_on' => $this->now->subDays(20)->toDateString()], $fadHead));
        $this->at(9, fn () => $findings->reportDone($receipts, 'Circular issued to all units; Accounts now returns retirements with photocopies.', null, $p['DEMO-0020']));
        $this->at(62, fn () => $findings->respond($register, ['management_response' => 'Accepted.', 'agreed_action' => 'Monthly reconciliation from October.', 'owner_id' => $p['DEMO-0037']->id, 'target_on' => $this->now->addDays(25)->toDateString()], $fadHead));
        unset($split); // left open: its response is overdue

        // ---- Funtua: in fieldwork, one query overdue and one replied ----
        $this->at(20, fn () => $programmes->start($funtua, $fatima));
        $this->at(18, fn () => $queries->issue([
            'audit_engagement_id' => $funtua->id, 'directorate_id' => $dir('FOD'), 'addressed_to' => $p['DEMO-0040']->id, 'subject' => 'Receipt booklets not accounted for',
            'details' => 'The register of receipt booklets shows booklets 0451 to 0460 issued to the office in July. Booklets 0457 and 0458 were not presented. Please produce them, or explain.',
        ], $fatima));
        $q2 = $this->at(15, fn () => $queries->issue([
            'audit_engagement_id' => $funtua->id, 'directorate_id' => $dir('FOD'), 'addressed_to' => $p['DEMO-0040']->id, 'subject' => 'Lodgements made after two days',
            'details' => 'In October, 9 of 22 days\' collections were lodged in the bank two or more days after collection. Please explain the delay.',
        ], $fatima));
        $this->at(4, fn () => $queries->reply($q2, 'The bank branch in Funtua was closed for repairs for a week in October; collections were kept in the safe and lodged when it reopened. A letter from the bank is attached in the file.', null, $p['DEMO-0040']));

        // ---- Next year's programme, waiting for the EC ----
        $next = $this->at(12, fn () => $programmes->createProgramme(['year' => $year + 1, 'title' => 'Internal audit programme '.($year + 1),
            'notes' => 'Priorities: payroll and personnel records, fleet and fuel, and two area offices.'], $head));
        $this->at(12, fn () => $programmes->saveEngagement(null, ['audit_programme_id' => $next->id, 'kind' => 'regular', 'title' => 'Payroll and personnel records', 'directorate_id' => $dir('HCMD'), 'quarter' => 1,
            'starts_on' => ($year + 1).'-02-02', 'ends_on' => ($year + 1).'-02-27', 'lead_id' => $yahaya->id, 'objectives' => 'Check that everyone paid is in post, and that changes to pay are approved.'], $head));
        $this->at(12, fn () => $programmes->saveEngagement(null, ['audit_programme_id' => $next->id, 'kind' => 'regular', 'title' => 'Fleet, fuel and vehicle maintenance', 'directorate_id' => $dir('AGSD'), 'quarter' => 2,
            'objectives' => 'Fuel issued against trips and log books; maintenance approved and done.', 'lead_id' => $fatima->id], $head));
        $this->at(5, fn () => $programmes->submit($next, $head));

        // ---- Vouchers: the check before payment switched on; one waiting, one held on a query ----
        Setting::put('internal_audit_voucher_check', '1');
        $waiting = Document::where('type', DocumentType::Voucher->value)->where('pay_status', PaymentStatus::Awaiting->value)
            ->whereNotIn('created_by', [$fatima->id, $yahaya->id, $head->id])->orderBy('approved_at')->take(2)->get();
        if ($first = $waiting->get(0)) {
            $this->at(2, fn () => VoucherAuditCheck::create(['document_id' => $first->id, 'status' => 'pending']));
        }
        if ($second = $waiting->get(1)) {
            $check = $this->at(3, fn () => VoucherAuditCheck::create(['document_id' => $second->id, 'status' => 'pending']));
            $this->at(2, fn () => $vouchers->query($check, 'Payment voucher '.$second->reference, 'The voucher has no invoice or delivery note attached. Please attach them, or explain, before it is paid.', $yahaya));
        }
        unset($assess); // planned: its start date has passed, so it shows as late
    }

    private function at(int $daysAgo, callable $fn): mixed
    {
        Carbon::setTestNow($this->now->subDays($daysAgo)->setTime(10, 0));
        try {
            return $fn();
        } finally {
            Carbon::setTestNow($this->previousTestNow);
        }
    }
}
