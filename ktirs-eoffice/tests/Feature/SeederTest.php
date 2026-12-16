<?php

namespace Tests\Feature;

use App\Enums\AuditOutcome;
use App\Enums\DataRequestStatus;
use App\Enums\NtrReturnStatus;
use App\Enums\PlanStatus;
use App\Enums\PressReleaseStatus;
use App\Enums\Rank;
use App\Enums\ReturnStatus;
use App\Models\AgendaItem;
use App\Models\AgentCommission;
use App\Models\AnnualPlan;
use App\Models\AppointmentRequest;
use App\Models\Appraisal;
use App\Models\AppraisalCycle;
use App\Models\Assessment;
use App\Models\AssetMaintenance;
use App\Models\Attachment;
use App\Models\AttendanceDay;
use App\Models\AttendanceDevice;
use App\Models\AttendanceException;
use App\Models\AttendanceOutsideDuty;
use App\Models\AttendancePunch;
use App\Models\AuditCase;
use App\Models\AuditCaseEvent;
use App\Models\AuditPlan;
use App\Models\AuditRisk;
use App\Models\BankLine;
use App\Models\BudgetAdjustment;
use App\Models\BudgetAllocation;
use App\Models\BudgetLine;
use App\Models\Circular;
use App\Models\Committee;
use App\Models\Confirmation;
use App\Models\DataRequest;
use App\Models\Delegation;
use App\Models\Department;
use App\Models\DiaryEntry;
use App\Models\Directive;
use App\Models\DirectiveAssignment;
use App\Models\Directorate;
use App\Models\DisciplinaryCase;
use App\Models\Dispatch;
use App\Models\Disposal;
use App\Models\Document;
use App\Models\EmployerReturn;
use App\Models\EnforcementCase;
use App\Models\ExecutiveDirectorate;
use App\Models\FileItem;
use App\Models\FileRequest;
use App\Models\FixedAsset;
use App\Models\FleetDriver;
use App\Models\FleetFuel;
use App\Models\FleetJob;
use App\Models\FleetVehicle;
use App\Models\GateEntry;
use App\Models\GatePass;
use App\Models\IctAsset;
use App\Models\IctLicence;
use App\Models\IctLicenceRenewal;
use App\Models\IctTicket;
use App\Models\IdCard;
use App\Models\IntelCase;
use App\Models\IntelTip;
use App\Models\KeyIssue;
use App\Models\LeaveRecord;
use App\Models\LeaveType;
use App\Models\LegalAdviceRequest;
use App\Models\LegalAgreement;
use App\Models\LegalHearing;
use App\Models\LegalMatter;
use App\Models\LetterTemplate;
use App\Models\MediaCoverage;
use App\Models\Meeting;
use App\Models\MeetingAction;
use App\Models\NtrFollowUp;
use App\Models\NtrMda;
use App\Models\NtrReturn;
use App\Models\Objection;
use App\Models\OffenceTicket;
use App\Models\OfficeFile;
use App\Models\OutreachEvent;
use App\Models\Payment;
use App\Models\PlanActivity;
use App\Models\PlanningKpi;
use App\Models\PlanningKpiReading;
use App\Models\Plate;
use App\Models\Posting;
use App\Models\PrCampaign;
use App\Models\PressRelease;
use App\Models\PromotionCandidate;
use App\Models\PromotionExercise;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequest;
use App\Models\Refund;
use App\Models\RemittanceSchedule;
use App\Models\ReplyTracker;
use App\Models\ResearchProject;
use App\Models\RevenueCentre;
use App\Models\RevenueForecast;
use App\Models\RevenueForecastLine;
use App\Models\RevenueReturn;
use App\Models\RevenueTarget;
use App\Models\RoadPaper;
use App\Models\RoadTaxDay;
use App\Models\SecurityIncident;
use App\Models\SecurityKey;
use App\Models\ServiceCase;
use App\Models\Setting;
use App\Models\SmsMessage;
use App\Models\StaffRecord;
use App\Models\StateRemittance;
use App\Models\StockItem;
use App\Models\StockLevel;
use App\Models\StockVoucher;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\Task;
use App\Models\TaxCollection;
use App\Models\TaxHead;
use App\Models\Taxpayer;
use App\Models\TccApplication;
use App\Models\TinRegistration;
use App\Models\TrainingNomination;
use App\Models\TrainingPlan;
use App\Models\TrainingProgramme;
use App\Models\TravelDayBand;
use App\Models\TravelRate;
use App\Models\TravelReason;
use App\Models\TravelRequest;
use App\Models\TripRequest;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Visitor;
use App\Models\WorkingPaper;
use App\Services\Finance\BudgetService;
use App\Services\Revenue\RemittanceService;
use App\Services\RoadTax\CollectionService;
use App\Support\AttendanceAccess;
use App\Support\IntelAccess;
use App\Support\LegalAccess;
use App\Support\RemittanceAccess;
use App\Support\RoadTaxAccess;
use App\Support\Roles;
use App\Support\TaxAdminAccess;
use App\Support\TaxpayerServiceAccess;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_builds_the_demo_organisation(): void
    {
        $this->travelTo('2026-12-06 09:00'); // the revenue samples run from January to last month
        $this->seed(DatabaseSeeder::class);

        // The KTIRS structure: 4 Directorates, 13 departments + 4 units of the EC's office, a Transport unit, 18 Area Revenue Offices with 5 desks each
        $this->assertSame(4, ExecutiveDirectorate::count());
        $this->assertSame(18, Directorate::count());
        $this->assertSame(5, Directorate::whereNull('executive_directorate_id')->whereNull('supervising_ed_id')->count());
        $this->assertSame(18, Department::where('type', 'area_office')->count());
        $this->assertSame(90, Department::where('type', 'desk')->count());
        $this->assertSame(0, Department::where('type', 'desk')->whereNull('parent_id')->count());
        $this->assertSame('AGSD', Department::where('abbreviation', 'AGSD-TRN')->sole()->directorate->abbreviation);
        $this->assertSame('FOD', Department::where('abbreviation', 'ARO-FUN')->sole()->directorate->abbreviation);
        foreach (ExecutiveDirectorate::with('departments')->get() as $ed) {
            $this->assertSame(Rank::ExecutiveDirector, $ed->ed->rank);
            $ed->departments->each(fn ($d) => $this->assertSame($ed->ed_user_id, $d->supervising_ed_id));
        }
        foreach (['FOD', 'PITD', 'AGSD', 'FAD'] as $code) {
            $this->assertSame(Rank::Director, Directorate::where('abbreviation', $code)->sole()->head->rank);
        }
        $this->assertSame('DEMO-0040', Department::where('abbreviation', 'ARO-FUN')->sole()->head->staff_id);

        $this->assertSame(1, User::ofRank(Rank::ExecutiveChairman)->count());
        $this->assertSame(4, User::ofRank(Rank::ExecutiveDirector)->count());
        $this->assertSame(17, User::ofRank(Rank::Director)->count(), 'four, plus Tax Audit & Compliance, Legal Services, Road Taxes, Taxpayer Service, ICT, the heads of Internal Audit, Human Capital Management, Public Relations and Security, Non-Tax Revenue, Planning, Revenue Accounting and Intelligence & Investigation');
        $this->assertSame(User::ofRank(Rank::Director)->count(), User::ofRank(Rank::Director)->distinct()->count('name'), 'no two Directors share a name');
        $this->assertSame('DEMO-0061', Directorate::where('abbreviation', 'IAU')->sole()->head->staff_id);
        $this->assertSame('DEMO-0068', Directorate::where('abbreviation', 'PRU')->sole()->head->staff_id);
        $this->assertSame('DEMO-0070', Directorate::where('abbreviation', 'SEU')->sole()->head->staff_id);
        $this->assertSame('DEMO-0073', Directorate::where('abbreviation', 'NTRD')->sole()->head->staff_id);
        $this->assertSame('DEMO-0075', Directorate::where('abbreviation', 'PRSD')->sole()->head->staff_id);
        $this->assertSame(2, User::role(Roles::AUDITOR)->count());
        $this->assertSame(1, User::role(Roles::HR)->count());
        $this->assertSame(1, User::role(Roles::REGISTRY)->count());
        $this->assertSame(1, User::role(Roles::SECRETARY)->count());
        $this->assertSame(14, User::where('staff_id', 'like', 'DEMO-%')->where('rank', 'staff')->whereDoesntHave('roles')->count());
        $this->assertSame(3, User::ofRank(Rank::HeadOfDepartment)->count(), 'the Area Revenue Controller, Funtua, the Head of Transport and the Head of Procurement');
        // A P.A. for the EC and for each ED
        $this->assertSame(3, User::whereNotNull('pa_to_id')->count());
        $this->assertSame(1, User::where('pa_to_id', User::ofRank(Rank::ExecutiveChairman)->value('id'))->count());

        $admin = User::role(Roles::SUPER_ADMIN)->sole();
        $this->assertTrue($admin->must_change_password);

        $ec = User::ofRank(Rank::ExecutiveChairman)->sole();
        $secretary = User::role(Roles::SECRETARY)->sole();
        $this->assertTrue($secretary->canActFor($ec));
        $this->assertSame(1, Delegation::count());

        // Every DEMO login has an HR record; six more staff wait for ICT
        $this->assertSame(0, User::where('staff_id', 'like', 'DEMO-%')->whereDoesntHave('staffRecord')->count());
        $this->assertSame(6, StaffRecord::whereNull('user_id')->count());
        $this->assertSame(8, LeaveType::count());
        $this->assertSame(1, LeaveRecord::where('note', 'not like', 'Absence on %')->orWhereNull('note')->count());
        $this->assertSame(1, Posting::where('status', 'scheduled')->count());
        $this->assertSame(1, Document::where('type', 'leave')->count());

        // Registry samples: letters in, letters out, and the dispatch register
        $this->assertSame(6, Document::where('type', 'incoming')->count(), 'three from Registry, three more for correspondence');
        $this->assertSame(1, Document::where('type', 'incoming')->where('is_confidential', true)->count());
        $this->assertSame(2, Dispatch::where('status', 'pending')->count());
        $this->assertSame(1, Dispatch::where('status', 'delivered')->count());

        // File registry samples
        $this->assertSame(16, OfficeFile::count(), 'seven from the file registry samples, two for the committees, seven old closed files for records');
        $this->assertSame(1, OfficeFile::overdue()->count());
        $this->assertSame(1, OfficeFile::where('category', 'personal')->whereNotNull('staff_record_id')->count());
        $this->assertSame(5, Document::whereNotNull('file_id')->count());
        $this->assertSame(0, Document::whereIn('type', ['incoming', 'outgoing'])->where('status', '!=', 'draft')->whereNull('office_id')->count(), 'Every letter belongs to an office');
        $this->assertSame(0, Dispatch::whereNull('office_id')->count());
        $this->assertSame(6, OfficeFile::whereHas('custodian', fn ($q) => $q->whereNotNull('pa_to_id'))->count(), 'with the EXCOM minutes file, kept by the P.A. to the EC');
        $this->assertSame(1, FileRequest::where('status', 'pending')->count());

        // Stores: two stores, a requisition issued in part and confirmed, one waiting, a write-off for approval
        $this->assertSame(1, User::role(Roles::STOREKEEPER)->count());
        $this->assertSame(2, Store::count());
        $this->assertSame(14, StockItem::count());
        $this->assertSame(1, Document::where('store_status', 'part_issued')->count());
        $this->assertSame(1, Document::where('store_status', 'awaiting')->count());
        $this->assertSame(1, StockVoucher::where('kind', 'issue')->whereNotNull('acknowledged_at')->count());
        $this->assertSame(1, StockVoucher::where('status', 'pending')->count());
        $this->assertSame(0, StockLevel::where('quantity', '<', 0)->count());
        $this->assertSame('130.00', StockLevel::whereHas('item', fn ($q) => $q->where('code', 'STN-001'))->value('quantity'), '60 + 40 received − 30 issued, then 60 delivered on an LPO');
        $this->assertTrue(User::where('staff_id', 'DEMO-0035')->sole()->canSeeStores());
        $this->assertTrue(User::where('staff_id', 'DEMO-0016')->sole()->canSeeStores(), 'The Director of Administration & General Services approves for the Main Store');

        // Circulars: two published and filed, one draft
        $this->assertSame(2, Circular::where('status', 'published')->whereNotNull('pdf_path')->count());
        $this->assertSame(1, Circular::where('status', 'draft')->count());
        $allStaff = Circular::where('audience', 'all')->where('status', 'published')->sole();
        $this->assertSame(User::where('is_active', true)->count() - 1, $allStaff->reads()->count(), 'everyone but the ICT admin login');
        $this->assertSame(9, $allStaff->reads()->whereNotNull('acknowledged_at')->count(), 'eight staff and the EC');
        $this->assertSame(2, FileItem::whereNotNull('circular_id')->count());

        // Revenue: 9 tax heads, 21 offices (3 at headquarters, 18 area offices), targets for the year, returns to November
        $this->assertSame(1, User::role(Roles::REVENUE_ACCOUNTING)->count());
        $this->assertSame(9, TaxHead::count());
        $this->assertSame(21, RevenueCentre::count());
        $this->assertSame(18, RevenueCentre::whereNotNull('department_id')->count());
        $this->assertSame(1836, RevenueTarget::where('year', 2026)->count());
        $this->assertSame(20, RevenueReturn::where('month', 10)->count(), 'one office never sent October');
        $this->assertSame(2, RevenueReturn::where('month', 10)->get()->filter(fn ($r) => $r->daysLate() > 0)->count());
        $november = RevenueReturn::where('month', 11)->get()->countBy(fn ($r) => $r->status->value)->all();
        $this->assertEquals(['accepted' => 9, 'verified' => 4, 'queried' => 3, 'submitted' => 1], $november);
        $funtua = RevenueReturn::where('reference', 'KTIRS/REV/ARO-FUN/2026-11')->sole();
        $this->assertSame([ReturnStatus::Submitted, 'DEMO-0041', 'DEMO-0040'], [$funtua->status, $funtua->preparer->staff_id, $funtua->submitter->staff_id]);
        $this->assertTrue(User::where('staff_id', 'DEMO-0010')->sole()->notifications()->where('data->headline', 'Collection return submitted: Funtua Area Revenue Office')->exists());
        $this->assertSame(0, RevenueReturn::whereColumn('total_collected', '!=', 'total_banked')->count());

        // Finance: 13 budget lines for this year and last (and four more from procurement, this year only), a supplementary budget and a virement, six approved vouchers
        $this->assertSame(1, User::role(Roles::ACCOUNTS)->count());
        $this->assertSame(17, BudgetLine::count());
        $this->assertSame(30, BudgetAllocation::count());
        $this->assertSame(3, BudgetAdjustment::count());
        $payStatus = Document::where('type', 'voucher')->whereNotNull('pay_status')->get()->countBy(fn ($d) => $d->pay_status->value)->all();
        $this->assertEquals(['paid' => 2, 'part_paid' => 1, 'awaiting' => 3], $payStatus);
        $this->assertSame([4, 1], [Payment::count(), Payment::whereNotNull('reversed_at')->count()]);
        $this->assertSame(0, Document::where('type', 'voucher')->whereNull('budget_line_id')->count(), 'every demo voucher is charged to a line');
        $agsdFurniture = BudgetLine::where('code', '23010112')->whereRelation('directorate', 'abbreviation', 'AGSD')->sole();
        $f = app(BudgetService::class)->line($agsdFurniture, 2026);
        $this->assertSame([2_250_000.0, 2_250_000.0], [$f['paid'], $f['committed']]);

        // Tax audit: this year's plan approved with cases at every stage, next year's in draft, enforcement and employers' returns
        $this->assertSame('DEMO-0038', Directorate::where('abbreviation', 'TACD')->sole()->head->staff_id);
        $this->assertSame('DEMO-0042', Directorate::where('abbreviation', 'LSD')->sole()->head->staff_id);
        $this->assertSame(1, User::role(Roles::TAX_AUDITOR)->count());
        $this->assertEquals(['approved', 'draft'], AuditPlan::orderBy('year')->get()->map(fn ($p) => $p->status->value)->all());
        $stages = AuditCase::get()->countBy(fn ($c) => $c->status->value)->all();
        $this->assertEquals(['closed' => 2, 'findings_issued' => 1, 'objected' => 1, 'instalments' => 1, 'in_progress' => 1, 'planned' => 2, 'legal' => 1, 'notified' => 1], $stages);
        $settled = AuditCase::where('taxpayer_name', 'Gamji Bottling Company Ltd')->sole();
        $this->assertSame([AuditOutcome::Settled, 4_270_500.0, 0.0], [$settled->outcome, $settled->assessed(), $settled->balance()]);
        $this->assertTrue(AuditCase::where('taxpayer_name', 'Kankia Agro Mills Ltd')->sole()->response_due_on->isPast(), 'one response is overdue');
        $this->assertSame(0, AuditCaseEvent::whereColumn('happened_on', '>', 'created_at')->count(), 'the case records read in order');
        $this->assertEquals(['open' => 2, 'complied' => 1, 'legal' => 1], EnforcementCase::get()->countBy(fn ($c) => $c->status->value)->all());
        $returns = EmployerReturn::where('year', now()->year - 1)->get()->countBy(fn ($r) => $r->state())->all();
        $this->assertEquals(['received' => 5, 'late' => 1, 'outstanding' => 2], $returns);
        $this->assertTrue(User::where('staff_id', 'DEMO-0039')->sole()->canSeeTaxAudit());
        $this->assertFalse(User::where('staff_id', 'DEMO-0011')->sole()->canSeeTaxAudit());

        // Road taxes: fee schedule, plates sent to two offices, vehicles and papers, offences, one banking difference unexplained, commission
        $this->assertSame('DEMO-0043', Directorate::where('abbreviation', 'RTD')->sole()->head->staff_id);
        $this->assertSame(2, User::role(Roles::ROAD_TAX_OFFICER)->count());
        $this->assertSame(28, Vehicle::count());
        $this->assertSame(20, Plate::where('status', 'issued')->count());
        $this->assertSame(1, RoadPaper::whereNotNull('cancelled_at')->count());
        $this->assertEquals(['paid' => 1, 'unpaid' => 2, 'waived' => 1, 'court' => 1], OffenceTicket::get()->countBy(fn ($t) => $t->status->value)->all());
        $this->assertCount(1, app(CollectionService::class)->unexplained());
        $this->assertSame(1, RoadTaxDay::count());
        // Last month's commission approved, this month's in draft (one sheet per agent with collections)
        $this->assertEquals(['approved'], AgentCommission::where('month', today()->subMonthNoOverflow()->format('Y-m'))->distinct()->pluck('status')->map->value->all());
        $this->assertEquals([], AgentCommission::where('month', today()->format('Y-m'))->where('status', '!=', 'draft')->pluck('id')->all());
        $funtua = User::where('staff_id', 'DEMO-0045')->sole();
        $this->assertSame([RevenueCentre::where('code', 'ARO-FUN')->value('id')], RoadTaxAccess::workOfficeIds($funtua));
        $this->assertFalse(User::where('staff_id', 'DEMO-0041')->sole()->canSeeRoadTaxes());

        // Tax administration: taxpayers, assessments at each stage, receipts and statements mostly matched, TCCs, objections, refunds
        $this->assertSame(2, User::role(Roles::TAX_OFFICER)->count());
        $this->assertSame([RevenueCentre::where('code', 'ARO-FUN')->value('id')], TaxAdminAccess::workOfficeIds(User::where('staff_id', 'DEMO-0047')->sole()));
        $this->assertTrue(TaxAdminAccess::isManager(User::where('staff_id', 'DEMO-0013')->sole()));
        $this->assertTrue(User::where('staff_id', 'DEMO-0036')->sole()->canSeeTaxAdmin());
        $this->assertFalse(User::where('staff_id', 'DEMO-0039')->sole()->canSeeTaxAdmin(), 'tax auditors do not see taxpayers\' affairs here');
        $this->assertSame(11, Taxpayer::count(), 'eight taxpayers, and three whose registration on TMS was recorded');
        $this->assertEquals(['draft' => 1, 'issued' => 6, 'objected' => 1, 'revised' => 1], Assessment::get()->countBy(fn ($a) => $a->status->value)->all());
        $this->assertSame(18, TaxCollection::count());
        $this->assertSame(1, TaxCollection::whereNull('bank_line_id')->count());
        $this->assertEquals(['matched' => 17, 'unmatched' => 1, 'excluded' => 1], BankLine::get()->countBy(fn ($l) => $l->status->value)->all());
        $this->assertEquals(['approved', 'issued', 'received', 'recommended', 'refused', 'under_review'], TccApplication::pluck('status')->map->value->sort()->values()->all());
        $this->assertEquals(['partly_upheld', 'received', 'refused'], Objection::pluck('status')->map->value->sort()->values()->all());
        $this->assertEquals(['approved', 'paid', 'received', 'recommended'], Refund::pluck('status')->map->value->sort()->values()->all());
        $this->assertSame(1, TccApplication::get()->filter->isValid()->count());
        $director = User::where('staff_id', 'DEMO-0013')->sole();
        $this->assertSame($director->id, TccApplication::where('status', 'recommended')->sole()->holder_id, 'the recommended file is with the Director');
        $this->assertSame(User::where('staff_id', 'DEMO-0046')->value('id'), TccApplication::where('status', 'approved')->sole()->holder_id, 'the approved file is back with the officer');
        $this->assertSame(3, TccApplication::where('status', 'recommended')->sole()->adjustments()->count());
        $this->assertNull(TccApplication::where('status', 'issued')->sole()->holder_id);
        $this->assertTrue(TccApplication::where('status', 'refused')->sole()->minutes()->where('action', 'sent')->where('to_user_id', $director->id)->exists());

        // Taxpayer service: the desk at headquarters sees every office, Funtua's desk its own; cases, TIN requests, outreach
        $this->assertTrue(TaxpayerServiceAccess::isManager(User::where('staff_id', 'DEMO-0048')->sole()));
        $this->assertNull(TaxpayerServiceAccess::officeIds(User::where('staff_id', 'DEMO-0049')->sole()));
        $this->assertSame([RevenueCentre::where('code', 'ARO-FUN')->value('id')], TaxpayerServiceAccess::workOfficeIds(User::where('staff_id', 'DEMO-0050')->sole()));
        $this->assertFalse(User::where('staff_id', 'DEMO-0046')->sole()->canSeeTaxpayerService(), 'tax officers only see the cases referred to them');
        $this->assertSame(14, ServiceCase::count());
        $this->assertEquals(['closed' => 6, 'in_progress' => 2, 'open' => 4, 'resolved' => 2], ServiceCase::get()->countBy(fn ($c) => $c->status->value)->sortKeys()->all());
        $this->assertEquals(['issued' => 3, 'query' => 1, 'received' => 2, 'rejected' => 1, 'submitted' => 1], TinRegistration::get()->countBy(fn ($r) => $r->status->value)->sortKeys()->all());
        $this->assertSame(6, OutreachEvent::count());

        // ICT: equipment at each stage, help desk requests at each stage, licences
        $this->assertSame(24, IctAsset::count());
        $this->assertEquals(['assigned' => 20, 'disposed' => 1, 'faulty' => 1, 'in_store' => 1, 'under_repair' => 1], IctAsset::get()->countBy(fn ($a) => $a->status->value)->sortKeys()->all());
        $this->assertSame(1, IctAsset::whereNotNull('disposal_requested_at')->whereNull('disposal_approved_at')->count(), 'one disposal waits for the EC');
        $this->assertNotNull(IctAsset::where('status', 'disposed')->sole()->disposal_approved_at);
        $this->assertEquals(['closed' => 5, 'in_progress' => 2, 'on_hold' => 1, 'open' => 2, 'resolved' => 1], IctTicket::get()->countBy(fn ($t) => $t->status->value)->sortKeys()->all());
        $this->assertSame(1, IctTicket::where('auto_closed', true)->count());
        $this->assertSame(6, IctLicence::count());
        $this->assertSame(1, IctLicence::where('is_active', false)->count());
        $this->assertSame(1, IctLicenceRenewal::count());

        // Transport: the fleet at each stage, drivers, requests at each stage, fuel and the workshop
        $this->assertEquals(['active' => 5, 'disposed' => 1, 'grounded' => 1, 'under_repair' => 1], FleetVehicle::get()->countBy(fn ($v) => $v->status->value)->sortKeys()->all());
        $this->assertSame(3, FleetDriver::count());
        $this->assertEquals(['allocated' => 2, 'approved' => 1, 'cancelled' => 1, 'completed' => 11, 'pending_approval' => 1, 'rejected' => 1],
            TripRequest::get()->countBy(fn ($t) => $t->status->value)->sortKeys()->all());
        $this->assertSame(22, FleetFuel::count());
        $this->assertSame([4, 1], [FleetJob::where('status', 'done')->count(), FleetJob::open()->count()]);
        $this->assertTrue(User::where('staff_id', 'DEMO-0054')->sole()->isTransportOfficer(), 'the head of the Transport unit manages it');
        $this->assertTrue(User::where('staff_id', 'DEMO-0016')->sole()->canSeeAllTransport(), 'so does the Director of Administration');
        $this->assertFalse(User::where('staff_id', 'DEMO-0017')->sole()->canSeeAllTransport());

        // Legal: matters at each stage (both Tax Audit referrals taken up), requests for advice, the agreements register
        $this->assertEquals(['appeal' => 1, 'closed' => 2, 'in_court' => 3, 'preparing' => 1], LegalMatter::get()->countBy(fn ($m) => $m->status->value)->sortKeys()->all());
        $this->assertSame([0, 0], [LegalAccess::auditReferrals()->count(), LegalAccess::enforcementReferrals()->count()]);
        $this->assertSame(2, LegalMatter::whereNotNull('audit_case_id')->orWhereNotNull('enforcement_case_id')->count());
        $this->assertSame([1, 1, 1], [LegalHearing::unrecorded()->count(), LegalMatter::withoutDate()->count(), LegalAdviceRequest::overdue()->count()]);
        $this->assertEquals(['answered' => 2, 'in_progress' => 2, 'open' => 1, 'withdrawn' => 1], LegalAdviceRequest::get()->countBy(fn ($a) => $a->status->value)->sortKeys()->all());
        $this->assertEquals(['current' => 2, 'expired' => 1, 'expiring' => 1, 'open' => 1, 'terminated' => 1], LegalAgreement::get()->countBy(fn ($a) => $a->state())->sortKeys()->all());
        $this->assertTrue(User::where('staff_id', 'DEMO-0042')->sole()->canSeeAllLegal(), 'the Director of Legal Services manages it');
        $this->assertTrue(LegalAccess::isOfficer(User::where('staff_id', 'DEMO-0059')->sole()));
        $this->assertFalse(User::where('staff_id', 'DEMO-0038')->sole()->canSeeAllLegal());

        // Meetings: two committees with files; meetings at each stage; approved minutes filed; action points done, overdue and open
        $this->assertSame(['AGSDM', 'EXCOM'], Committee::orderBy('code')->pluck('code')->all());
        $this->assertTrue(Committee::whereNull('file_id')->doesntExist());
        $this->assertEquals(['approved' => 2, 'called' => 1, 'draft' => 1, 'with_chair' => 1], Meeting::get()->countBy(fn ($m) => $m->status->value)->sortKeys()->all());
        $this->assertSame(2, Meeting::whereNotNull('file_item_id')->count());
        $this->assertSame([3, 1, 2], [MeetingAction::where('status', MeetingAction::DONE)->count(), MeetingAction::live()->overdue()->count(), MeetingAction::live()->open()->count()]);
        $this->assertSame(1, AgendaItem::where('status', AgendaItem::PROPOSED)->count());
        $this->assertSame(1, MeetingAction::whereHas('meeting', fn ($q) => $q->where('status', 'with_chair'))->count(), 'not live until the minutes are approved');

        // Correspondence: replies owed and awaited at each stage; those answered were linked by Registry's own steps
        $this->assertEquals(['answered' => 1, 'closed' => 1, 'open' => 2], ReplyTracker::owed()->get()->countBy('status')->sortKeys()->all());
        $this->assertEquals(['answered' => 1, 'open' => 1], ReplyTracker::awaited()->get()->countBy('status')->sortKeys()->all());
        $this->assertSame([1, 1], [ReplyTracker::owed()->overdue()->count(), ReplyTracker::awaited()->overdue()->count()]);
        $this->assertTrue(ReplyTracker::where('status', 'answered')->get()->every(fn ($t) => $t->answeredOnTime() && $t->answer->related_document_id === $t->document_id));

        // The office diaries: the EC's and the ED Revenue Operations'
        $ecId = User::where('staff_id', 'DEMO-0001')->value('id');
        $this->assertSame(7, DiaryEntry::where('office_id', $ecId)->count());
        $this->assertSame(2, DiaryEntry::where('office_id', User::where('staff_id', 'DEMO-0002')->value('id'))->count()); // with the travel to Abuja
        $this->assertEquals(['cancelled' => 1, 'held' => 1, 'scheduled' => 7], DiaryEntry::get()->countBy('status')->sortKeys()->all());
        $this->assertEquals(['booked' => 1, 'declined' => 1, 'pending' => 2], AppointmentRequest::get()->countBy('status')->sortKeys()->all());
        $this->assertSame(AppointmentRequest::BOOKED, AppointmentRequest::whereNotNull('diary_entry_id')->sole()->status);
        $this->assertEquals(['left' => 1, 'referred' => 1, 'seen' => 3, 'waiting' => 2], Visitor::get()->countBy('outcome')->sortKeys()->all());
        $this->assertSame('DEMO-0031', Visitor::where('name', 'Hassan Abdu')->sole()->logger->staff_id); // signed in at the front desk

        // Travel at every stage, at the sample rates
        $this->assertSame(4, TravelRate::count());
        $this->assertSame(4, TravelDayBand::count());
        $this->assertSame(5, TravelReason::count());
        $this->assertEquals(['advanced' => 2, 'approval' => 1, 'approved' => 2, 'cancelled' => 1, 'recommendation' => 1, 'rejected' => 1, 'retired' => 1, 'retiring' => 1],
            TravelRequest::get()->countBy(fn ($t) => $t->status->value)->sortKeys()->all());
        $this->assertSame(1, TravelRequest::get()->filter->retirementOverdue()->count());
        $this->assertSame(3, Attachment::where('attachable_type', (new TravelRequest)->getMorphClass())->where('category', 'receipt')->count());
        $this->assertNotNull(TravelRequest::whereHas('traveller', fn ($q) => $q->where('staff_id', 'DEMO-0002'))->value('diary_entry_id'));
        $dayTrip = TravelRequest::where('destination', 'Funtua')->sole(); // 320 km there and back for field work: 75% of the night rate
        $this->assertSame(0, $dayTrip->nights);
        $this->assertEquals(75, (float) $dayTrip->day_share);
        $this->assertEquals(round((float) $dayTrip->rate * 0.75, 2), (float) $dayTrip->allowance);
        $this->assertGreaterThan(0, (float) $dayTrip->allowance);
        $this->assertSame(0, TravelRequest::whereNull('travel_reason_id')->count());

        // Procurement and assets
        $this->assertSame('DEMO-0064', Department::where('abbreviation', 'AGSD-PRC')->sole()->head->staff_id);
        $this->assertTrue(User::where('staff_id', 'DEMO-0064')->sole()->hasRole(Roles::PROCUREMENT_MANAGER));
        $this->assertTrue(User::where('staff_id', 'DEMO-0065')->sole()->hasRole(Roles::PROCUREMENT_OFFICER));
        $this->assertSame(10, PurchaseRequest::count());
        $this->assertSame(4, PurchaseOrder::count());
        $this->assertSame(2, PurchaseOrder::late()->count());
        $this->assertSame(1, PurchaseOrder::whereNotNull('voucher_document_id')->count());
        $this->assertSame(0, PurchaseRequest::where('status', '!=', 'rejected')->whereNull('budget_line_id')->count());
        $this->assertSame(1, Supplier::where('status', 'blacklisted')->count());
        $this->assertSame(38, FixedAsset::count());
        $this->assertSame(0, FixedAsset::selectRaw('tag')->groupBy('tag')->havingRaw('count(*) > 1')->count());
        $this->assertSame(24, FixedAsset::whereNotNull('purchase_order_id')->count());
        $this->assertSame(1, FixedAsset::where('status', 'disposal_requested')->count());

        // Discipline and training
        $this->assertSame('DEMO-0066', Directorate::where('abbreviation', 'HCMD')->sole()->head->staff_id);
        $this->assertTrue(User::where('staff_id', 'DEMO-0067')->sole()->hasRole(Roles::DISCIPLINE_OFFICER));
        $this->assertSame(12, DisciplinaryCase::count());
        $this->assertSame(['2026' => 'approved', '2027' => 'submitted'], TrainingPlan::orderBy('year')->get()->mapWithKeys(fn ($p) => [(string) $p->year => $p->status->value])->all());
        $this->assertSame(9, TrainingProgramme::count());
        $this->assertSame(20, TrainingNomination::count());

        // Appraisal, promotion and ID cards
        $this->assertSame(['2025' => 'closed', '2026' => 'open'], AppraisalCycle::orderBy('year')->get()->mapWithKeys(fn ($c) => [(string) $c->year => $c->status->value])->all());
        $open = Appraisal::whereHas('cycle', fn ($q) => $q->where('status', 'open'))->distinct()->pluck('status')->map(fn ($v) => $v->value)->sort()->values()->all();
        $this->assertSame(['acknowledging', 'completed', 'countersigning', 'disputed', 'reporting', 'self'], $open);
        $this->assertSame(['2026' => 'implemented', '2027' => 'submitted'], PromotionExercise::orderBy('year')->get()->mapWithKeys(fn ($e) => [(string) $e->year => $e->status->value])->all());
        $this->assertGreaterThan(0, PromotionCandidate::where('status', 'promoted')->count());
        $this->assertSame(['approved', 'declined', 'issued', 'lost', 'printed', 'replaced', 'requested', 'returned'],
            IdCard::distinct()->pluck('status')->map(fn ($v) => $v->value)->sort()->values()->all());
        $this->assertSame(1, IdCard::where('status', 'issued')->whereDate('expires_on', '<=', today()->addDays(30))->count());

        // Letters and records
        $this->assertSame(6, LetterTemplate::count());
        $this->assertSame(['destroyed', 'proposed'], Disposal::orderBy('status')->pluck('status')->map(fn ($v) => $v->value)->all());
        $this->assertSame(1, OfficeFile::where('archive_status', OfficeFile::ARCHIVED)->count());
        $this->assertSame(1, OfficeFile::where('archive_status', OfficeFile::DESTROYED)->count());
        $this->assertSame(2, OfficeFile::whereNotNull('disposal_id')->whereNull('archive_status')->count());
        $this->assertGreaterThan(0, OfficeFile::whereNotNull('retention_due_on')->count());

        // Public Relations and Security
        $this->assertSame(3, PressRelease::count());
        $this->assertSame(PressReleaseStatus::Submitted, PressRelease::where('status', PressReleaseStatus::Submitted)->sole()->status);
        $this->assertSame('DEMO-0001', PressRelease::where('status', PressReleaseStatus::Submitted)->sole()->approver->staff_id);
        $this->assertSame(2, PrCampaign::count());
        $this->assertSame(3, MediaCoverage::count());
        $this->assertSame(1, User::role(Roles::PR_OFFICER)->count());
        $this->assertSame(2, User::role(Roles::SECURITY_OFFICER)->count());
        $this->assertSame(8, SecurityKey::count());
        $this->assertSame(2, KeyIssue::out()->count());
        $this->assertSame(2, GateEntry::onPremises()->count());
        $this->assertSame(1, GatePass::get()->filter->isOverdue()->count());
        $this->assertSame(3, SecurityIncident::count());

        // Non-Tax Revenue and Planning (returns and progress reports depend on the date the demo is seeded)
        $this->assertSame(1, User::role(Roles::NTR_OFFICER)->count());
        $this->assertSame(1, User::role(Roles::PLANNING_OFFICER)->count());
        $this->assertSame(6, NtrMda::count());
        $this->assertSame(1, NtrMda::where('is_active', false)->count());
        $this->assertSame(1, NtrReturn::where('status', NtrReturnStatus::Queried->value)->count());
        $this->assertSame(1, NtrReturn::where('status', NtrReturnStatus::Received->value)->count());
        $this->assertNotEmpty(NtrMda::where('abbreviation', 'MCTI')->sole()->outstandingPeriods());
        $this->assertSame(1, NtrFollowUp::whereNotNull('number')->count(), 'one reminder letter');
        $this->assertSame(PlanStatus::Approved, AnnualPlan::where('year', now()->year)->sole()->status);
        $this->assertSame(PlanStatus::Submitted, AnnualPlan::where('year', now()->year + 1)->sole()->status);

        // Payments into the State account: schedules acknowledged, one sent, one waiting for the Director to certify
        $this->assertSame(['acknowledged' => 3, 'draft' => 1, 'sent' => 1], RemittanceSchedule::get()->countBy('status')->sortKeys()->all());
        $this->assertSame('DEMO-0077', RemittanceAccess::certifier()->staff_id);
        $this->assertGreaterThan(40, StateRemittance::count());
        $this->assertCount(2, app(RemittanceService::class)->overdue());
        $this->assertSame(['DEMO-0001', 'DEMO-0032'], User::where('sms_alerts', true)->orderBy('staff_id')->pluck('staff_id')->all());
        $this->assertSame(0, SmsMessage::count(), 'seeding sends no text messages');

        // Attendance: two weeks of days, exceptions explained and decided, outside duty waiting for the head
        $this->assertGreaterThan(100, AttendanceDay::count());
        $this->assertTrue(AttendanceException::where('status', 'explained')->exists());
        $this->assertTrue(AttendanceException::where('status', 'resolved')->exists());
        $this->assertSame('DEMO-0010', AttendanceOutsideDuty::where('status', 'pending')->sole()->confirmer->staff_id);
        $this->assertNotNull(Setting::get('attendance_starts_on'));
        // Fingerprint clocks: two in use, one waiting; the last working day's headquarters clock-ins came from the clock
        $this->assertSame(['active' => 2, 'pending' => 1], AttendanceDevice::selectRaw('status, count(*) as n')->groupBy('status')->orderBy('status')->pluck('n', 'status')->map(fn ($n) => (int) $n)->all());
        $this->assertGreaterThan(5, AttendanceDay::whereNotNull('attendance_device_id')->count());
        $this->assertSame(2, AttendancePunch::whereNull('staff_record_id')->where('pin', '205')->count());
        $this->assertSame('11', StaffRecord::where('file_number', 'DEMO-0011')->value('attendance_pin'));
        $this->assertTrue(AttendanceAccess::managesDevices(User::where('staff_id', 'DEMO-0052')->first()));
        $this->assertSame(10, PlanActivity::count());
        $this->assertSame(5, DataRequest::count());
        $this->assertSame('DEMO-0075', DataRequest::where('status', DataRequestStatus::AwaitingApproval->value)->sole()->approver->staff_id);
        // Directives and tasks: parts in every state, one passed on as a task, boards with work
        $this->assertSame(4, Directive::count());
        $this->assertSame('completed', Directive::where('subject', 'Update the nominal roll')->sole()->status->value);
        $this->assertSame('DEMO-0013', DirectiveAssignment::where('status', 'submitted')->whereHas('directive', fn ($d) => $d->where('subject', 'like', 'Fourth-quarter%'))->sole()->user->staff_id);
        $this->assertSame('DEMO-0041', Task::whereNotNull('directive_assignment_id')->sole()->assignee->staff_id);
        $this->assertSame(11, Task::count());

        // Intelligence: a case of each kind of state, information waiting with the name kept back, a secret case for the EC
        $this->assertSame(4, IntelCase::count());
        $this->assertSame(['closed', 'investigating', 'investigating', 'review'], IntelCase::pluck('status')->map->value->sort()->values()->all());
        $this->assertSame('referred', IntelCase::where('status', 'closed')->sole()->outcome->value);
        $this->assertSame('secret', IntelCase::where('kind', 'staff_misconduct')->sole()->classification->value);

        // Phase 27: the risk register, working papers in both audits, confirmations at each stage
        $this->assertSame(7, AuditRisk::count());
        $this->assertSame(1, AuditRisk::where('status', 'closed')->count());
        $this->assertSame(['draft', 'for_review', 'returned', 'reviewed', 'reviewed'], WorkingPaper::pluck('status')->map->value->sort()->values()->all());
        $this->assertSame(['decided', 'decided', 'due', 'recommended', 'report_requested'], Confirmation::pluck('status')->map->value->sort()->values()->all());
        $this->assertTrue(IntelTip::where('status', 'received')->sole()->hide_name);
        $this->assertSame('DEMO-0078', IntelAccess::head()->staff_id);

        // Phase 28: indicators with readings, research at each stage, forecasts, maintenance, a revised memo
        $this->assertSame(6, PlanningKpi::count());
        $this->assertGreaterThan(20, PlanningKpiReading::count());
        $this->assertSame(['completed', 'in_progress', 'in_progress', 'proposed', 'report_submitted'], ResearchProject::pluck('status')->sort()->values()->all());
        $this->assertSame(['approved', 'draft'], RevenueForecast::orderBy('year')->pluck('status')->all());
        $this->assertGreaterThan(0, (float) RevenueForecastLine::sum('expected'));
        $this->assertSame(6, AssetMaintenance::count());
        $this->assertTrue(FixedAsset::where('serial_number', 'SP100-0001')->sole()->isServiceLate());
        $revised = Document::where('subject', 'like', 'Request for funds to repair the Funtua%')->sole();
        $this->assertSame(['sent', 'revised'], $revised->versions->pluck('stage')->all());
        $this->assertSame('DEMO-0010', $revised->holder?->staff_id);
    }

    public function test_seeder_can_run_twice_without_duplicates(): void
    {
        $this->seed(DatabaseSeeder::class);
        $users = User::count();
        $attendance = AttendanceDay::count();

        $this->seed(DatabaseSeeder::class);

        $this->assertSame($users, User::count());
        $this->assertSame(1, LeaveRecord::where('note', 'not like', 'Absence on %')->orWhereNull('note')->count());
        $this->assertSame($attendance, AttendanceDay::count());
        $this->assertSame(3, AttendanceDevice::count());
        $this->assertSame(4, Directive::count());
        $this->assertSame(4, IntelCase::count());
        $this->assertSame(5, Dispatch::count());
        $this->assertSame(9, DiaryEntry::count());
        $this->assertSame(10, TravelRequest::count());
        $this->assertSame(4, TravelRate::count());
        $this->assertSame(7, Visitor::count());
        $this->assertSame(16, OfficeFile::count());
        $this->assertSame(6, LetterTemplate::count());
        $this->assertSame(2, Disposal::count());
        $this->assertSame(18, Directorate::count());
        $this->assertSame(110, Department::count());
        $this->assertSame(10, Supplier::count());
        $this->assertSame(10, PurchaseRequest::count());
        $this->assertSame(38, FixedAsset::count());
        $this->assertSame(21, RevenueCentre::count());
        $this->assertSame(3, PressRelease::count());
        $this->assertSame(8, SecurityKey::count());
        $this->assertSame(3, SecurityIncident::count());
        $this->assertSame(6, NtrMda::count());
        $this->assertSame(2, AnnualPlan::count());
        $this->assertSame(5, DataRequest::count());
        $this->assertSame(5, RemittanceSchedule::count());
    }
}
