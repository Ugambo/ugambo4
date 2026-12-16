<?php

namespace App\Http\Controllers;

use App\Enums\AppraisalStatus;
use App\Enums\AuditQueryStatus;
use App\Enums\AuditStatus;
use App\Enums\CircularStatus;
use App\Enums\DisciplineStatus;
use App\Enums\DispatchStatus;
use App\Enums\DisposalStatus;
use App\Enums\DocumentStatus;
use App\Enums\DocumentType;
use App\Enums\EngagementStatus;
use App\Enums\FileRequestStatus;
use App\Enums\FindingStatus;
use App\Enums\FleetStatus;
use App\Enums\GatePassStatus;
use App\Enums\IncidentStatus;
use App\Enums\MeetingStatus;
use App\Enums\NominationStatus;
use App\Enums\PrCampaignStatus;
use App\Enums\PressReleaseStatus;
use App\Enums\PrRequestStatus;
use App\Enums\PurchaseRequestStatus;
use App\Enums\ReturnStatus;
use App\Enums\RoadPaperKind;
use App\Enums\ServiceCategory;
use App\Enums\TrainingProgrammeStatus;
use App\Enums\TravelStatus;
use App\Enums\TripStatus;
use App\Models\AgendaItem;
use App\Models\AnnualPlan;
use App\Models\AppointmentRequest;
use App\Models\Appraisal;
use App\Models\AppraisalCycle;
use App\Models\Assessment;
use App\Models\Attachment;
use App\Models\AttendanceDay;
use App\Models\AttendanceException;
use App\Models\AttendanceOutsideDuty;
use App\Models\AuditCase;
use App\Models\AuditEngagement;
use App\Models\AuditQuery;
use App\Models\BankLine;
use App\Models\BudgetLine;
use App\Models\Circular;
use App\Models\DataRequest;
use App\Models\Delegation;
use App\Models\DiaryEntry;
use App\Models\DirectiveAssignment;
use App\Models\Directorate;
use App\Models\DisciplinaryCase;
use App\Models\Dispatch;
use App\Models\Disposal;
use App\Models\Document;
use App\Models\EnforcementCase;
use App\Models\FileRequest;
use App\Models\FixedAsset;
use App\Models\FleetVehicle;
use App\Models\GateEntry;
use App\Models\GatePass;
use App\Models\IctAsset;
use App\Models\IctLicence;
use App\Models\IctTicket;
use App\Models\IdCard;
use App\Models\IntelCase;
use App\Models\IntelTip;
use App\Models\InternalAuditFinding;
use App\Models\KeyIssue;
use App\Models\LegalAdviceRequest;
use App\Models\LegalAgreement;
use App\Models\LegalHearing;
use App\Models\LegalMatter;
use App\Models\MediaCoverage;
use App\Models\Meeting;
use App\Models\MeetingAction;
use App\Models\NtrFollowUp;
use App\Models\NtrMda;
use App\Models\NtrReturn;
use App\Models\Objection;
use App\Models\OffenceTicket;
use App\Models\OfficeFile;
use App\Models\Payment;
use App\Models\Plate;
use App\Models\PrCalendarItem;
use App\Models\PrCampaign;
use App\Models\PressRelease;
use App\Models\PromotionExercise;
use App\Models\PrRequest;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequest;
use App\Models\Refund;
use App\Models\RemittanceSchedule;
use App\Models\ReplyTracker;
use App\Models\RevenueCentre;
use App\Models\RevenueReturn;
use App\Models\RevenueTarget;
use App\Models\RoadPaper;
use App\Models\SecurityIncident;
use App\Models\ServiceCase;
use App\Models\Setting;
use App\Models\StockLevel;
use App\Models\StockVoucher;
use App\Models\Store;
use App\Models\Task;
use App\Models\TccApplication;
use App\Models\TinRegistration;
use App\Models\TrainingNomination;
use App\Models\TrainingProgramme;
use App\Models\TravelRequest;
use App\Models\TripRequest;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Visitor;
use App\Models\VoucherAuditCheck;
use App\Services\Diary\DiaryService;
use App\Services\Finance\BudgetService;
use App\Services\Finance\PaymentService;
use App\Services\Hr\AttendanceService;
use App\Services\Records\RetentionService;
use App\Services\Revenue\RemittanceService;
use App\Services\Revenue\ReturnService;
use App\Services\RoadTax\CollectionService;
use App\Support\AppraisalAccess;
use App\Support\AttendanceAccess;
use App\Support\CorrespondenceAccess;
use App\Support\DiaryAccess;
use App\Support\DisciplineAccess;
use App\Support\FinanceAccess;
use App\Support\HrAccess;
use App\Support\IctAccess;
use App\Support\IdCardAccess;
use App\Support\IntelAccess;
use App\Support\InternalAuditAccess;
use App\Support\LegalAccess;
use App\Support\MeetingAccess;
use App\Support\NtrAccess;
use App\Support\Office;
use App\Support\PlanningAccess;
use App\Support\PrAccess;
use App\Support\ProcurementAccess;
use App\Support\RecordsAccess;
use App\Support\RemittanceAccess;
use App\Support\RevenueAccess;
use App\Support\RoadTaxAccess;
use App\Support\SecurityAccess;
use App\Support\TaxAdminAccess;
use App\Support\TaxAuditAccess;
use App\Support\TaxpayerServiceAccess;
use App\Support\TrainingAccess;
use App\Support\TransportAccess;
use App\Support\TravelAccess;
use App\Support\WorkingDays;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $user = $request->user()->load('directorate', 'department');
        $sla = (int) Setting::get('sla_working_days', 3);

        $inbox = Document::inboxFor($user);
        $myWork = [
            ['label' => 'Awaiting my action', 'sub' => 'In my inbox', 'value' => (clone $inbox)->count(), 'route' => 'inbox.index', 'tone' => 'brand', 'icon' => 'inbox'],
            ['label' => 'Sent by me, still moving', 'sub' => 'With others now', 'value' => Document::open()
                ->where(fn ($q) => $q->where('created_by', $user->id)->orWhere('composed_by', $user->id))->count(), 'route' => 'sent.index', 'tone' => 'slate', 'icon' => 'send'],
            ['label' => 'Overdue with me', 'sub' => 'Over '.$sla.' working days', 'value' => (clone $inbox)->where('held_since', '<', WorkingDays::overdueCutoff($sla))->count(), 'route' => 'inbox.index', 'tone' => 'red', 'icon' => 'clock'],
            ['label' => 'Drafts', 'sub' => 'Not yet sent', 'value' => Document::where('status', DocumentStatus::Draft->value)
                ->where(fn ($q) => $q->where('created_by', $user->id)->orWhere('composed_by', $user->id))->count(), 'route' => 'drafts.index', 'tone' => 'gold', 'icon' => 'pencil'],
        ];

        // Quick actions, as on the earlier KTIRS-DAS dashboard: only what this person can do
        $quick = array_values(array_filter([
            ['label' => 'New memo', 'icon' => 'pencil', 'url' => route('documents.create')],
            $user->staffRecord ? ['label' => 'Apply for leave', 'icon' => 'calendar', 'url' => route('documents.create', ['type' => 'leave'])] : null,
            ['label' => 'Requisition', 'icon' => 'cube', 'url' => route('documents.create', ['type' => 'store_requisition'])],
            ['label' => 'Travel request', 'icon' => 'truck', 'url' => route('travel.create')],
            ['label' => 'New task', 'icon' => 'check', 'url' => route('tasks.create')],
            $user->staffRecord ? ['label' => 'My attendance', 'icon' => 'clock', 'url' => route('attendance.index')] : null,
            ['label' => 'My ID card', 'icon' => 'id-card', 'url' => route('hr.id-cards.index')],
            $user->staffRecord ? ['label' => 'My HR record', 'icon' => 'user', 'url' => route('hr.my-record')] : null,
            ['label' => 'My signature', 'icon' => 'key', 'url' => route('profile.signature.show')],
            ['label' => 'Search', 'icon' => 'search', 'url' => route('search.index')],
        ]));

        // Attendance: clocking in from the banner, and a panel for HR and heads
        $clock = $user->staffRecord ? ['day' => app(AttendanceService::class)->today($user->staffRecord), 'device' => app(AttendanceService::class)->deviceFor($user->staffRecord)] : null;
        $attendancePanel = null;
        if (AttendanceAccess::seesRegister($user)) {
            $people = AttendanceAccess::scopeStaff(AttendanceAccess::clockingStaff(), $user)->select('id');
            $today = AttendanceDay::whereIn('staff_record_id', $people)->whereDate('work_date', today()->toDateString())
                ->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
            $attendancePanel = [
                'expected' => (clone $people)->count(),
                'in' => (int) ($today['present'] ?? 0) + (int) ($today['late'] ?? 0),
                'late' => (int) ($today['late'] ?? 0),
                'away' => (int) ($today['on_leave'] ?? 0) + (int) ($today['outside_duty'] ?? 0),
                'to_decide' => AttendanceAccess::isManager($user) ? AttendanceException::where('status', 'explained')->count() : null,
                'to_confirm' => AttendanceOutsideDuty::where('status', 'pending')->where('confirmer_id', $user->id)->count(),
            ];
        }

        // Directives and tasks: what I still have to do, and what waits for me to accept
        $workPanel = [
            'parts' => DirectiveAssignment::where('user_id', $user->id)->whereIn('status', ['assigned', 'acknowledged', 'in_progress'])
                ->whereHas('directive', fn ($d) => $d->where('status', 'open'))->with('directive')->get()
                ->sortBy(fn ($a) => $a->directive->due_on)->take(5)->values(),
            'tasks' => Task::where('assigned_to', $user->id)->whereIn('status', ['todo', 'in_progress'])
                ->orderByRaw('case when due_on is null then 1 else 0 end')->orderBy('due_on')->limit(5)->get(),
            'reviewParts' => DirectiveAssignment::where('status', 'submitted')->whereHas('directive', fn ($d) => $d->where('status', 'open')->where('issued_by', $user->id))->count(),
            'reviewTasks' => Task::where('assigned_by', $user->id)->where('assigned_to', '!=', $user->id)->where('status', 'review')->count(),
        ];

        // Intelligence: numbers only, for the EC and the head of the unit (no titles on the dashboard)
        $intelPanel = null;
        if (IntelAccess::isManager($user)) {
            $seen = fn () => IntelAccess::scopeCases(IntelCase::query(), $user);
            $intelPanel = [
                'live' => $seen()->whereIn('status', ['open', 'investigating', 'review'])->count(),
                'review' => $seen()->where('status', 'review')->count(),
                'overdue' => $seen()->whereIn('status', ['open', 'investigating'])->whereDate('target_on', '<', today())->count(),
                'tips' => IntelTip::where('status', 'received')->count(),
            ];
        }

        $awaiting = (clone $inbox)->inboxOrder()->with('holder', 'creator', 'directorate', 'latestTransfer.from')->withCount('attachments')->limit(8)->get();

        $orgWide = null;
        $oldest = null;
        if ($user->isExecutive()) {
            $pending = Document::open()->whereNotNull('directorate_id')
                ->selectRaw('directorate_id, count(*) as n')->groupBy('directorate_id')->pluck('n', 'directorate_id');
            $overdue = Document::overdue($sla)->whereNotNull('directorate_id')
                ->selectRaw('directorate_id, count(*) as n')->groupBy('directorate_id')->pluck('n', 'directorate_id');

            $orgWide = Directorate::active()->ordered()->with('head')->get()
                ->map(fn ($d) => ['directorate' => $d, 'pending' => (int) ($pending[$d->id] ?? 0), 'overdue' => (int) ($overdue[$d->id] ?? 0)]);

            $oldest = Document::overdue($sla)->visibleTo($user)->with('holder', 'directorate')
                ->orderBy('held_since')->limit(8)->get();
        }

        $admin = null;
        if ($user->can('manage users')) {
            $admin = [
                'active_users' => User::active()->count(),
                'inactive_users' => User::where('is_active', false)->count(),
                'awaiting_first_sign_in' => User::active()->where('must_change_password', true)->count(),
                'directorates' => Directorate::count(),
                'current_delegations' => Delegation::current()->count(),
            ];
        }

        $registry = null;
        if ($user->canLogLetters()) {
            $incoming = Document::where('type', DocumentType::Incoming->value)->where('status', '!=', DocumentStatus::Draft->value)
                ->when($user->seesOnlyOwnOffice(), fn ($q) => $q->where(fn ($w) => $w->where('office_id', $user->pa_to_id)->orWhere('created_by', $user->id)));
            $registry = [
                'logged_today' => (clone $incoming)->whereDate('received_at', today())->count(),
                'incoming_overdue' => (clone $incoming)->overdue($sla)->count(),
                'unfiled' => (clone $incoming)->whereNull('file_id')->count(),
                'awaiting_dispatch' => Dispatch::inRegisterOf($user)->where('status', DispatchStatus::Pending->value)->count(),
                'awaiting_delivery' => Dispatch::inRegisterOf($user)->where('status', DispatchStatus::Dispatched->value)->count(),
                'office' => $user->seesOnlyOwnOffice() ? Office::label($user->paTo) : null,
            ];
        }

        // Files: what this person holds, and requests waiting for them as custodian (or Registry)
        $filesPanel = [
            'with_me' => OfficeFile::where('holder_id', $user->id)->orderBy('due_back_on')->limit(6)->get(),
            'to_decide' => FileRequest::where('status', FileRequestStatus::Pending->value)
                ->whereHas('file', fn ($f) => $user->isFileManager() ? $f : $f->where('custodian_id', $user->id))->count(),
            'overdue' => $user->isFileManager() ? OfficeFile::overdue()->count() : null,
        ];
        if ($filesPanel['with_me']->isEmpty() && ! $filesPanel['to_decide'] && ! $user->isFileManager()) {
            $filesPanel = null;
        }

        // Recent circulars to this person (current ones only)
        $circulars = Circular::forUser($user)->where('status', CircularStatus::Published->value)
            ->where(fn ($q) => $q->whereNull('expires_on')->orWhereDate('expires_on', '>=', today()))
            ->with(['issuer', 'reads' => fn ($r) => $r->where('user_id', $user->id)])
            ->orderByDesc('published_at')->limit(5)->get();

        // Stores: the keeper's queue, adjustments for the approver, and items issued to this person to confirm
        $storesPanel = null;
        if ($user->canSeeStores()) {
            $approves = $user->isEc() ? Store::pluck('id')->all() : $user->approvesStores();
            $storesPanel = [
                'awaiting' => Document::whereIn('store_status', ['awaiting', 'part_issued'])->count(),
                'low' => StockLevel::low()->count(),
                'to_approve' => StockVoucher::where('status', 'pending')->whereIn('store_id', $approves ?: [0])->where('recorded_by', '!=', $user->id)->count(),
                'unconfirmed' => StockVoucher::where('kind', 'issue')->where('status', 'posted')->whereNull('acknowledged_at')->count(),
            ];
        }
        $toConfirm = StockVoucher::where('kind', 'issue')->where('status', 'posted')->whereNull('acknowledged_at')
            ->where(fn ($q) => $q->where('party_user_id', $user->id)->orWhereHas('document', fn ($d) => $d->where('created_by', $user->id)))
            ->with('document')->latest('id')->limit(5)->get();

        // Revenue: last month's returns and the year to date against target, over the offices in view
        $revenuePanel = null;
        if ($user->canSeeRevenue()) {
            $last = now()->subMonthNoOverflow();
            $ids = RevenueAccess::centreIds($user) ?? RevenueCentre::active()->pluck('id')->all();
            $received = RevenueReturn::where('year', $last->year)->where('month', $last->month)->whereIn('revenue_centre_id', $ids ?: [0])
                ->whereNotIn('status', [ReturnStatus::Draft->value, ReturnStatus::Queried->value])->count();
            $year = now()->year;
            $toMonth = $last->year === $year ? $last->month : 0;
            $target = (float) RevenueTarget::where('year', $year)->where('month', '<=', $toMonth)->whereIn('revenue_centre_id', $ids ?: [0])->sum('amount');
            $collected = (float) RevenueReturn::accepted()->where('year', $year)->where('month', '<=', $toMonth)->whereIn('revenue_centre_id', $ids ?: [0])->sum('total_collected');
            $revenuePanel = [
                'month' => $last->format('F Y'), 'offices' => count($ids), 'received' => $received,
                'late' => now()->gt(RevenueReturn::dueDate($last->year, $last->month)) ? count($ids) - $received : 0,
                'waiting' => app(ReturnService::class)->waitingFor($user)->count(),
                'target' => $target, 'collected' => $collected, 'year' => $year, 'to' => $toMonth,
            ];
        }

        // Finance: approved vouchers waiting for payment, what was paid this month, and the budget used this year
        $financePanel = null;
        if ($user->canSeeFinance()) {
            $deptIds = FinanceAccess::directorateIds($user);
            $queue = app(PaymentService::class)->queue()->when($deptIds !== null, fn ($c) => $c->whereIn('directorate_id', $deptIds))->values();
            $lineIds = BudgetLine::when($deptIds !== null, fn ($q) => $q->whereIn('directorate_id', $deptIds ?: [0]))->pluck('id');
            $figures = collect(app(BudgetService::class)->figures($lineIds, now()->year));
            $financePanel = [
                'waiting' => $queue->count(),
                'outstanding' => $queue->sum(fn ($v) => (float) $v->total_amount - (float) $v->paid_sum),
                'paidMonth' => (float) Payment::standing()->whereBetween('paid_on', [now()->startOfMonth()->toDateString(), now()->toDateString()])
                    ->when($deptIds !== null, fn ($q) => $q->whereHas('voucher', fn ($v) => $v->whereIn('directorate_id', $deptIds ?: [0])))->sum('gross_amount'),
                'revised' => (float) $figures->sum('revised'), 'used' => (float) $figures->sum('paid') + (float) $figures->sum('committed'),
                'year' => now()->year, 'canRecord' => $user->canManageFinance(),
            ];
        }

        // Tax audit: open audits, what was assessed and collected this year, and what is overdue
        $taxAuditPanel = null;
        if ($user->canSeeTaxAudit()) {
            $cases = TaxAuditAccess::scopeCases(AuditCase::query(), $user);
            $issuedThisYear = (clone $cases)->withTotals()->whereNotNull('findings_issued_on')->whereYear('findings_issued_on', now()->year)->get();
            $taxAuditPanel = [
                'open' => (clone $cases)->open()->count(),
                'overdue' => (clone $cases)->where('status', AuditStatus::FindingsIssued->value)->whereNotNull('response_due_on')->whereDate('response_due_on', '<', today()->toDateString())->count(),
                'assessed' => (float) $issuedThisYear->sum('assessed_total'), 'collected' => (float) $issuedThisYear->sum('collected_total'),
                'followUps' => TaxAuditAccess::scopeEnforcement(EnforcementCase::query(), $user)->where('status', 'open')->whereNotNull('follow_up_on')->whereDate('follow_up_on', '<=', today()->toDateString())->count(),
                'year' => now()->year,
            ];
        }

        // Road taxes: collected this month, banking differences not explained, plates, licences expiring, fines unpaid
        $roadTaxPanel = null;
        if ($user->canSeeRoadTaxes()) {
            $ids = RoadTaxAccess::officeIds($user);
            $scope = fn ($q, string $col = 'revenue_centre_id') => $q->when($ids !== null, fn ($w) => $w->whereIn($col, $ids ?: [0]));
            $month = [today()->startOfMonth()->toDateString(), today()->toDateString()];
            $soon = today()->addDays((int) Setting::get('roadtax_expiry_notice_days', 30))->toDateString();
            $roadTaxPanel = [
                'collected' => (float) $scope(RoadPaper::standing())->whereBetween('issued_on', $month)->sum('amount')
                    + (float) $scope(OffenceTicket::query())->where('status', 'paid')->whereBetween('paid_on', $month)->sum('fine'),
                'unexplained' => app(CollectionService::class)->unexplained($ids)->count(),
                'plates' => $scope(Plate::inStock())->count(),
                'expiring' => $scope(Vehicle::query())->where('status', 'active')->whereHas('papers', fn ($p) => $p->standing()->where('kind', RoadPaperKind::VehicleLicence->value)
                    ->whereBetween('expires_on', [today()->toDateString(), $soon]))
                    ->whereDoesntHave('papers', fn ($p) => $p->standing()->where('kind', RoadPaperKind::VehicleLicence->value)->where('expires_on', '>', $soon))->count(),
                'unpaid' => $scope(OffenceTicket::query())->where('status', 'unpaid')->count(),
            ];
        }

        // Tax administration: what is owed on assessments, overdue, TCCs, objections, refunds; bank credits not matched
        $taxAdminPanel = null;
        if ($user->canSeeTaxAdmin()) {
            $ids = TaxAdminAccess::officeIds($user);
            $scope = fn ($q) => $q->when($ids !== null, fn ($w) => $w->whereIn('revenue_centre_id', $ids ?: [0]));
            $standing = $scope(Assessment::standing())->withSum('collections as paid_total', 'amount')->get(['id', 'amount', 'status', 'due_on', 'revenue_centre_id']);
            $tccs = $scope(TccApplication::open())->get(['id', 'received_on', 'status']);
            $taxAdminPanel = [
                'owed' => $standing->sum(fn ($a) => $a->balance()),
                'overdue' => $standing->filter(fn ($a) => $a->isOverdue())->count(),
                'tcc' => $tccs->count(), 'tcc_overdue' => $tccs->filter(fn ($a) => $a->isOverdue())->count(),
                'objections' => Objection::open()->when($ids !== null, fn ($q) => $q->whereHas('assessment', fn ($a) => $a->whereIn('revenue_centre_id', $ids ?: [0])))->count(),
                'refunds' => $scope(Refund::query())->whereIn('status', ['received', 'recommended'])->count(),
                'unmatched' => RevenueAccess::centreIds($user) === null ? BankLine::where('status', 'unmatched')->count() : null,
            ];
        }

        // Taxpayer service: open and overdue cases, complaints, registrations, taxpayers registered this month
        $servicePanel = null;
        if ($user->canSeeTaxpayerService()) {
            $cases = TaxpayerServiceAccess::scopeCases(ServiceCase::open(), $user)->get(['id', 'category', 'status', 'due_on', 'assigned_to']);
            $regs = TaxpayerServiceAccess::scope(TinRegistration::query(), $user);
            $servicePanel = [
                'open' => $cases->count(), 'overdue' => $cases->filter(fn ($c) => $c->isOverdue())->count(), 'mine' => $cases->where('assigned_to', $user->id)->count(),
                'complaints' => $cases->where('category', ServiceCategory::Complaint)->count(),
                'registrations' => (clone $regs)->open()->count(),
                'tins' => (clone $regs)->where('status', 'issued')->whereBetween('issued_on', [today()->startOfMonth()->toDateString(), today()->toDateString()])->count(),
            ];
        }

        $ictPanel = null;
        if ($user->canSeeIctRegister()) {
            $open = IctAccess::scopeTickets(IctTicket::open(), $user)->get(['id', 'assigned_to', 'due_on', 'status', 'priority']);
            $assets = IctAccess::scopeAssets(IctAsset::active(), $user);
            $ictPanel = [
                'open' => $open->count(), 'unassigned' => $open->whereNull('assigned_to')->count(), 'mine' => $open->where('assigned_to', $user->id)->count(),
                'overdue' => $open->filter(fn ($t) => $t->isOverdue())->count(),
                'assets' => (clone $assets)->count(), 'repair' => (clone $assets)->whereIn('status', ['under_repair', 'faulty'])->count(),
                'licences' => $user->canSeeAllIct() ? IctLicence::active()->where('expires_on', '<=', today()->addDays((int) Setting::get('ict_licence_notice_days', 30))->toDateString())->count() : null,
                'officer' => $user->isIctOfficer(),
            ];
        }

        // Transport: requests to approve, and for the transport unit what waits, what is out, papers and services
        $transportPanel = null;
        $toApproveTrips = TransportAccess::awaitingApproval(TripRequest::query(), $user)->count();
        if ($user->canSeeAllTransport() || $toApproveTrips) {
            $all = $user->canSeeAllTransport();
            $vehicles = $all ? FleetVehicle::active()->get() : collect();
            $transportPanel = [
                'approve' => $toApproveTrips, 'all' => $all, 'officer' => $user->isTransportOfficer(),
                'waiting' => $all ? TripRequest::where('status', TripStatus::Approved->value)->count() : null,
                'out' => $all ? TripRequest::where('status', TripStatus::Allocated->value)->where('departs_at', '<=', now())->count() : null,
                'overdue' => $all ? TripRequest::where('status', TripStatus::Allocated->value)->where('returns_at', '<', now())->count() : null,
                'fleet' => $vehicles->count(), 'onRoad' => $vehicles->where('status', FleetStatus::Active)->count(),
                'papers' => $vehicles->filter(fn ($v) => $v->papersToRenew() !== [])->count(), 'expired' => $vehicles->filter(fn ($v) => $v->expiredPapers() !== [])->count(),
                'service' => $vehicles->filter(fn ($v) => $v->serviceDue())->count(),
            ];
        }

        // Meetings: those coming up, action points, minutes to approve or write, proposals to decide
        $upcoming = MeetingAccess::scopeMeetings(Meeting::query(), $user)->upcoming()->where('status', MeetingStatus::Called->value)
            ->where('starts_at', '<=', now()->addDays(14))->with('committee')->orderBy('starts_at')->limit(4)->get();
        $myActions = MeetingAction::live()->open()->where('owner_id', $user->id)->get(['id', 'due_on', 'status']);
        $meetingsPanel = [
            'upcoming' => $upcoming, 'actions' => $myActions->count(), 'overdue' => $myActions->filter->isOverdue()->count(),
            'approve' => Meeting::where('status', MeetingStatus::WithChair->value)->where('chaired_by', $user->id)->count(),
            'write' => Meeting::where('status', MeetingStatus::Held->value)->whereHas('committee', fn ($c) => $c->where('secretary_id', $user->id))->count(),
            'proposals' => AgendaItem::where('status', AgendaItem::PROPOSED)->whereHas('meeting.committee', fn ($c) => $c->where('secretary_id', $user->id))->count(),
        ];
        if ($upcoming->isEmpty() && ! array_sum(array_slice($meetingsPanel, 1))) {
            $meetingsPanel = null;
        }

        // Diary: today in the office the person keeps; or the engagements they are expected at this week
        $diaryOffice = DiaryAccess::offices($user)[0] ?? null;
        if ($diaryOffice) {
            $diaryPanel = [
                'office' => User::find($diaryOffice), 'runs' => true,
                'today' => DiaryService::agenda($diaryOffice, today(), today()->addDay(), false),
                'requests' => AppointmentRequest::where('office_id', $diaryOffice)->pending()->count(),
                'waiting' => Visitor::where('office_id', $diaryOffice)->waiting()->whereDate('arrived_at', today())->count(),
            ];
        } else {
            $expected = DiaryEntry::active()->whereHas('attendees', fn ($a) => $a->whereKey($user->id))
                ->where('ends_at', '>=', now())->where('starts_at', '<', today()->addDays(7))->with('office')->orderBy('starts_at')->limit(5)->get();
            $diaryPanel = $expected->isEmpty() && ! AppointmentRequest::where('requested_by', $user->id)->pending()->exists() ? null : [
                'runs' => false, 'expected' => $expected, 'pending' => AppointmentRequest::where('requested_by', $user->id)->pending()->count(),
            ];
        }

        // Travel: requests to recommend or approve; the person's own travel still to retire; Finance's queue
        $myTravel = TravelRequest::live()->where('traveller_id', $user->id)->orderBy('departs_on')->get();
        $travelPanel = [
            'decide' => TravelAccess::awaiting(TravelRequest::query(), $user)->count(),
            'mine' => $myTravel->take(4), 'overdue' => $myTravel->filter->retirementOverdue()->count(),
            'finance' => TravelAccess::isFinance($user),
            'advance' => TravelAccess::isFinance($user) ? TravelRequest::where('status', TravelStatus::Approved->value)->where('advance_requested', '>', 0)->count() : 0,
            'check' => TravelAccess::isFinance($user) ? TravelRequest::where('status', TravelStatus::Retiring->value)->count() : 0,
            'outstanding' => TravelAccess::isFinance($user) ? TravelRequest::toRetire()->where('status', TravelStatus::Advanced->value)->get()->filter->retirementOverdue()->count() : 0,
        ];
        if ($myTravel->isEmpty() && ! $travelPanel['decide'] && ! $travelPanel['advance'] && ! $travelPanel['check'] && ! $travelPanel['outstanding']) {
            $travelPanel = null;
        }

        // Correspondence: replies the person owes, and their office's replies owed and awaited
        $runsOffice = CorrespondenceAccess::runsAny($user);
        $mineOwed = ReplyTracker::owed()->open()->where('officer_id', $user->id);
        $office = fn () => CorrespondenceAccess::scopeRun(ReplyTracker::open(), $user);
        $correspondencePanel = [
            'runs' => $runsOffice,
            'mine' => (clone $mineOwed)->count(),
            'mineOverdue' => (clone $mineOwed)->where('due_on', '<', today()->toDateString())->count(),
            'owed' => $runsOffice ? $office()->owed()->count() : 0,
            'owedOverdue' => $runsOffice ? $office()->owed()->where('due_on', '<', today()->toDateString())->count() : 0,
            'awaited' => $runsOffice ? $office()->awaited()->count() : 0,
            'awaitedOverdue' => $runsOffice ? $office()->awaited()->where('due_on', '<', today()->toDateString())->count() : 0,
            'next' => ($runsOffice ? $office() : ReplyTracker::open()->where('officer_id', $user->id))
                ->with('document', 'officer')->orderBy('due_on')->limit(5)->get(),
        ];
        if ($correspondencePanel['next']->isEmpty()) {
            $correspondencePanel = null;
        }

        // Legal: the court diary, advice to give, referrals, agreements ending (Legal staff and the ED over it)
        $legalPanel = null;
        if ($user->canSeeAllLegal()) {
            $openAdvice = LegalAdviceRequest::open()->get(['id', 'assigned_to', 'due_on', 'status']);
            $legalPanel = [
                'officer' => $user->isLegalOfficer(),
                'week' => LegalHearing::upcoming()->where('sits_on', '<=', today()->addDays(7)->toDateString())->whereHas('matter', fn ($q) => $q->open())->count(),
                'unrecorded' => LegalMatter::open()->whereHas('hearings', fn ($h) => $h->unrecorded())->count(),
                'matters' => LegalMatter::open()->count(), 'nodate' => LegalMatter::withoutDate()->count(),
                'mine' => LegalMatter::open()->where('counsel_id', $user->id)->count(),
                'advice' => $openAdvice->count(), 'adviceMine' => $openAdvice->where('assigned_to', $user->id)->count(),
                'unassigned' => $openAdvice->whereNull('assigned_to')->count(), 'overdue' => $openAdvice->filter(fn ($a) => $a->isOverdue())->count(),
                'referrals' => LegalAccess::auditReferrals()->count() + LegalAccess::enforcementReferrals()->count(),
                'agreements' => LegalAgreement::toRenew()->count(),
            ];
        }

        $auditPanel = null;
        if (InternalAuditAccess::seesAll($user)) {
            $auditPanel = [
                'all' => true,
                'fieldwork' => AuditEngagement::where('status', EngagementStatus::Fieldwork->value)->count(),
                'late' => AuditEngagement::open()->get(['id', 'status', 'starts_on', 'ends_on'])->filter->isLate()->count(),
                'queries' => AuditQuery::open()->count(), 'queriesOverdue' => AuditQuery::overdue()->count(),
                'toReview' => AuditQuery::where('status', AuditQueryStatus::Replied->value)->count(),
                'findings' => InternalAuditFinding::open()->count(), 'high' => InternalAuditFinding::open()->where('risk', 'high')->count(),
                'findingsOverdue' => InternalAuditFinding::overdue()->count(), 'toVerify' => InternalAuditFinding::where('status', FindingStatus::Implemented->value)->count(),
                'vouchers' => VoucherAuditCheck::whereIn('status', ['pending', 'queried'])->count(),
            ];
        } elseif ($iaUnits = InternalAuditAccess::unitIds($user)) {
            $queries = AuditQuery::where('status', AuditQueryStatus::Issued->value)->whereIn('directorate_id', $iaUnits)->get(['id', 'status', 'due_on']);
            $findings = InternalAuditFinding::open()->whereIn('directorate_id', $iaUnits)->get(['id', 'status', 'response_due_on', 'target_on']);
            if ($queries->isNotEmpty() || $findings->isNotEmpty()) {
                $auditPanel = [
                    'all' => false, 'queries' => $queries->count(), 'queriesOverdue' => $queries->filter->isOverdue()->count(),
                    'findings' => $findings->count(), 'findingsOverdue' => $findings->filter->isOverdue()->count(),
                    'toRespond' => $findings->where('status', FindingStatus::Open)->count(),
                ];
            }
        }

        $procurementPanel = null;
        $prDecide = ProcurementAccess::awaiting($user)->count();
        $prMine = PurchaseRequest::open()->where('requested_by', $user->id)->count();
        if (ProcurementAccess::seesAll($user)) {
            $procurementPanel = [
                'all' => true, 'decide' => $prDecide,
                'check' => PurchaseRequest::where('status', PurchaseRequestStatus::NeedsCheck->value)->count(),
                'sourcing' => PurchaseRequest::where('status', PurchaseRequestStatus::Sourcing->value)->count(),
                'outstanding' => PurchaseOrder::outstanding()->count(), 'late' => PurchaseOrder::late()->count(),
                'toPay' => PurchaseOrder::whereIn('status', ['delivered', 'completed'])->whereNull('voucher_document_id')->count(),
                'disposals' => FixedAsset::where('status', 'disposal_requested')->count(),
            ];
        } elseif ($prDecide || $prMine) {
            $procurementPanel = ['all' => false, 'decide' => $prDecide, 'mine' => $prMine];
        }

        $hrCasesPanel = $this->hrCasesPanel($user);
        $careerPanel = $this->careerPanel($user);
        $recordsPanel = $this->recordsPanel($user);
        $prPanel = $this->prPanel($user);
        $securityPanel = $this->securityPanel($user);
        $planningPanel = $this->planningPanel($user);
        $stateAccountPanel = $this->stateAccountPanel($user);

        return view('dashboard', [
            'recordsPanel' => $recordsPanel,
            'prPanel' => $prPanel,
            'securityPanel' => $securityPanel,
            'planningPanel' => $planningPanel,
            'stateAccountPanel' => $stateAccountPanel,
            'hrCasesPanel' => $hrCasesPanel,
            'careerPanel' => $careerPanel,
            'meetingsPanel' => $meetingsPanel,
            'correspondencePanel' => $correspondencePanel,
            'diaryPanel' => $diaryPanel,
            'travelPanel' => $travelPanel,
            'legalPanel' => $legalPanel,
            'auditPanel' => $auditPanel,
            'procurementPanel' => $procurementPanel,
            'transportPanel' => $transportPanel,
            'servicePanel' => $servicePanel,
            'ictPanel' => $ictPanel,
            'taxAdminPanel' => $taxAdminPanel,
            'financePanel' => $financePanel,
            'roadTaxPanel' => $roadTaxPanel,
            'taxAuditPanel' => $taxAuditPanel,
            'revenuePanel' => $revenuePanel,
            'storesPanel' => $storesPanel,
            'toConfirm' => $toConfirm,
            'circulars' => $circulars,
            'filesPanel' => $filesPanel,
            'registry' => $registry,
            'user' => $user,
            'myWork' => $myWork,
            'quick' => $quick,
            'clock' => $clock,
            'attendancePanel' => $attendancePanel,
            'workPanel' => $workPanel,
            'intelPanel' => $intelPanel,
            'awaiting' => $awaiting,
            'orgWide' => $orgWide,
            'oldest' => $oldest,
            'sla' => $sla,
            'admin' => $admin,
            'actingFor' => $user->currentPrincipals(),
        ]);
    }

    /** Discipline and training: what waits for HR, the discipline officers and heads, and for the officer themselves. */
    private function hrCasesPanel(User $user): ?array
    {
        $officer = DisciplineAccess::isOfficer($user);
        $manager = TrainingAccess::isManager($user);
        $panel = [
            'officer' => $officer, 'manager' => $manager,
            'casesToMe' => DisciplineAccess::awaiting(DisciplinaryCase::query(), $user)->count(),
            'myQuery' => DisciplinaryCase::where('user_id', $user->id)->where('status', DisciplineStatus::Query->value)->count(),
            'toRecommend' => TrainingNomination::where('status', NominationStatus::Requested->value)->where('recommender_id', $user->id)->count(),
            'myReports' => TrainingNomination::where('user_id', $user->id)->where('status', NominationStatus::Attended->value)->count(),
        ];
        if ($officer) {
            $panel += [
                'casesOpen' => DisciplinaryCase::open()->count(),
                'repliesLate' => DisciplinaryCase::where('status', DisciplineStatus::Query->value)->where('reply_due_on', '<', today()->toDateString())->count(),
            ];
        }
        if ($manager) {
            $panel += [
                'toApprove' => TrainingNomination::where('status', NominationStatus::Nominated->value)->count(),
                'toReview' => TrainingNomination::where('status', NominationStatus::Reported->value)->count(),
                'reportsLate' => TrainingNomination::where('status', NominationStatus::Attended->value)->where('report_due_on', '<', today()->toDateString())->count(),
                'soon' => TrainingProgramme::where('status', TrainingProgrammeStatus::Open->value)->whereBetween('starts_on', [today()->toDateString(), today()->addDays(30)->toDateString()])->count(),
            ];
        }

        return $officer || $manager || $panel['casesToMe'] || $panel['myQuery'] || $panel['toRecommend'] || $panel['myReports'] ? $panel : null;
    }

    /** Appraisal, promotion and ID cards: what waits for this user, and for HR. */
    private function careerPanel(User $user): ?array
    {
        $waiting = AppraisalAccess::waitingFor($user)->get(['id', 'user_id', 'status']);
        $mine = $waiting->firstWhere('user_id', $user->id);
        $manager = AppraisalAccess::isManager($user);
        $cards = IdCardAccess::isManager($user);
        $panel = [
            'mine' => $mine, 'toReview' => $waiting->where('user_id', '!=', $user->id)->count(), 'manager' => $manager, 'cards' => $cards,
            'promotions' => $user->isEc() ? PromotionExercise::where('status', 'submitted')->count() : 0,
        ];
        if ($manager) {
            $cycle = AppraisalCycle::where('status', 'open')->orderByDesc('year')->first();
            $panel += [
                'cycle' => $cycle,
                'open' => $cycle ? $cycle->appraisals()->whereIn('status', AppraisalStatus::openValues())->count() : 0,
                'done' => $cycle ? $cycle->appraisals()->where('status', AppraisalStatus::Completed->value)->count() : 0,
                'disputed' => Appraisal::where('status', AppraisalStatus::Disputed->value)->count(),
            ];
        }
        if ($cards) {
            $panel += [
                'cardRequests' => IdCard::where('status', 'requested')->count(), 'toPrint' => IdCard::where('status', 'approved')->count(),
                'toCollect' => IdCard::where('status', 'printed')->count(),
                'expiring' => IdCard::where('status', 'issued')->whereDate('expires_on', '<=', today()->addDays((int) Setting::get('id_card_notice_days', 30)))->count(),
            ];
        }

        return $mine || $panel['toReview'] || $manager || $cards || $panel['promotions'] ? $panel : null;
    }

    /** Registry: files due under the retention rules and disposals; the EC: disposal lists to approve. */
    private function recordsPanel(User $user): ?array
    {
        if (! RecordsAccess::manages($user) && ! $user->isEc()) {
            return null;
        }
        $retention = app(RetentionService::class);
        $panel = [
            'manages' => RecordsAccess::manages($user),
            'toApprove' => $user->isEc() ? Disposal::where('status', DisposalStatus::Proposed->value)->count() : 0,
        ];
        if ($panel['manages']) {
            $panel += [
                'dueNow' => $retention->dueQuery(false)->count(),
                'dueSoon' => $retention->dueQuery()->count(),
                'dormant' => $retention->dormantQuery()->count(),
                'toDestroy' => Disposal::where('status', DisposalStatus::Approved->value)->count(),
                'unread' => Attachment::whereIn('text_status', [Attachment::TEXT_EMPTY, Attachment::TEXT_FAILED])->count(),
            ];
        }

        return $panel['manages'] || $panel['toApprove'] ? $panel : null;
    }

    /** Public Relations: what waits for PR, and press releases and campaigns waiting for the EC. */
    private function prPanel(User $user): ?array
    {
        $officer = PrAccess::isOfficer($user);
        $panel = [
            'officer' => $officer,
            'toApprove' => PressRelease::where('status', PressReleaseStatus::Submitted->value)->where('approver_id', $user->id)->count(),
            'campaignsToApprove' => $user->isEc() ? PrCampaign::where('status', PrCampaignStatus::Submitted->value)->count() : 0,
            'negative' => PrAccess::seesAll($user) ? MediaCoverage::where('tone', 'negative')->where('published_on', '>=', today()->subDays(30)->toDateString())->count() : 0,
        ];
        if ($officer) {
            $panel += [
                'newRequests' => PrRequest::where('status', PrRequestStatus::New->value)->count(),
                'toIssue' => PressRelease::where('status', PressReleaseStatus::Approved->value)->count(),
                'returned' => PressRelease::where('status', PressReleaseStatus::Returned->value)->count(),
                'thisWeek' => PrCalendarItem::where('status', 'planned')->whereBetween('happens_on', [today()->toDateString(), today()->addDays(6)->toDateString()])->count(),
                'late' => PrCalendarItem::where('status', 'planned')->where('happens_on', '<', today()->toDateString())->count(),
                'respond' => MediaCoverage::where('response_status', 'needed')->count(),
            ];
        }

        return $officer || $panel['toApprove'] || $panel['campaignsToApprove'] || ($user->isEc() && $panel['negative']) ? $panel : null;
    }

    /** Security: who is on the premises, passes, incidents and keys; serious incidents for the EC; passes to approve for heads. */
    private function securityPanel(User $user): ?array
    {
        $officer = SecurityAccess::isOfficer($user);
        $panel = [
            'officer' => $officer,
            'passesToMe' => GatePass::where('status', GatePassStatus::Requested->value)->where('approver_id', $user->id)->count(),
            'serious' => SecurityAccess::seesAll($user) ? SecurityIncident::where('status', '!=', IncidentStatus::Closed->value)->whereIn('severity', ['high', 'critical'])->count() : 0,
        ];
        if ($officer) {
            $panel += [
                'inside' => GateEntry::onPremises()->count(),
                'toLetOut' => GatePass::where('status', GatePassStatus::Approved->value)->count(),
                'overdue' => GatePass::where('status', GatePassStatus::Out->value)->whereNotNull('expected_return_on')->where('expected_return_on', '<', today()->toDateString())->count(),
                'open' => SecurityIncident::where('status', '!=', IncidentStatus::Closed->value)->count(),
                'keysOut' => KeyIssue::out()->count(),
                'keysLate' => KeyIssue::out()->where('due_back_at', '<', now())->count(),
            ];
        }

        return $officer || $panel['passesToMe'] || ($user->isEc() && $panel['serious']) ? $panel : null;
    }

    /** Non-Tax Revenue and Planning: returns to check and MDAs behind; the plan, progress reports due and requests for data. */
    /** Revenue Accounting and its Director: last month in the State account, and schedules to certify. */
    private function stateAccountPanel(User $user): ?array
    {
        $officer = RemittanceAccess::isOfficer($user);
        $certifies = RemittanceAccess::canCertify($user);
        $toCertify = $certifies ? RemittanceSchedule::where('status', 'draft')->count() : 0;
        if (! $officer && ! $toCertify) {
            return null;
        }
        $last = today()->toImmutable()->startOfMonth()->subMonthNoOverflow();
        $figures = app(RemittanceService::class)->figures($last->year, $last->month);

        return [
            'month' => $last, 'collected' => $figures['collected'], 'remitted' => $figures['remitted'], 'toCertify' => $toCertify,
            'schedule' => RemittanceSchedule::firstWhere(['year' => $last->year, 'month' => $last->month]),
            'due' => RemittanceSchedule::dueDate($last->year, $last->month),
        ];
    }

    private function planningPanel(User $user): ?array
    {
        $ntr = NtrAccess::isOfficer($user);
        $plan = AnnualPlan::where('year', today()->year)->first();
        $quarterStart = today()->firstOfQuarter();
        $units = HrAccess::directorateIds($user);
        $panel = [
            'ntr' => $ntr,
            'planner' => PlanningAccess::isOfficer($user),
            'figures' => PlanningAccess::seesFigures($user),
            'plan' => $plan,
            'planToDecide' => $user->isEc() ? AnnualPlan::where('status', 'submitted')->count() : 0,
            'dataToApprove' => DataRequest::where('status', 'awaiting_approval')->where('approver_id', $user->id)->count(),
            // Activities of the units this person heads, running this quarter and not reported on since it began
            'toReport' => $plan && $plan->isApproved() && $units !== [] ? $plan->activities()->whereIn('directorate_id', $units)
                ->whereNotIn('status', ['done', 'dropped'])->where('starts_quarter', '<=', $plan->currentQuarter())
                ->where(fn ($q) => $q->whereNull('last_update_at')->orWhere('last_update_at', '<', $quarterStart))->count() : 0,
        ];
        if ($ntr) {
            $panel += [
                'returnsToCheck' => NtrReturn::where('status', 'received')->count(),
                'mdasBehind' => NtrMda::active()->with('returns')->get()->filter(fn ($m) => $m->outstandingPeriods() !== [])->count(),
                'followUpsDue' => NtrFollowUp::pending()->where('follow_up_on', '<', today()->addDay()->toDateString())->count(),
            ];
        }
        if ($panel['planner']) {
            $panel['dataOpen'] = DataRequest::whereNotIn('status', ['sent', 'declined'])->count();
        }

        return $ntr || $panel['planner'] || $panel['figures'] || $panel['planToDecide'] || $panel['dataToApprove'] || $panel['toReport'] ? $panel : null;
    }
}
