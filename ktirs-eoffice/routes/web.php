<?php

use App\Http\Controllers\Admin\AccountController;
use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\BroadcastController;
use App\Http\Controllers\Admin\DelegationController;
use App\Http\Controllers\Admin\DepartmentController;
use App\Http\Controllers\Admin\DirectorateController;
use App\Http\Controllers\Admin\ExecutiveDirectorateController;
use App\Http\Controllers\Admin\LeadershipController;
use App\Http\Controllers\Admin\OnlineServiceController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\StructureImportController;
use App\Http\Controllers\Admin\SystemController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\AppManifestController;
use App\Http\Controllers\Assets\MaintenanceController;
use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\Audit\WorkingPaperController;
use App\Http\Controllers\BrandingController;
use App\Http\Controllers\Circulars\CircularController;
use App\Http\Controllers\Correspondence\ReplyController;
use App\Http\Controllers\Correspondence\ReplyReportController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Diary\AppointmentRequestController;
use App\Http\Controllers\Diary\DiaryController;
use App\Http\Controllers\Diary\DiaryReportController;
use App\Http\Controllers\Diary\FrontDeskController;
use App\Http\Controllers\Diary\VisitorController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\DocumentPdfController;
use App\Http\Controllers\DocumentVersionController;
use App\Http\Controllers\Files\FileActionController;
use App\Http\Controllers\Files\FileController;
use App\Http\Controllers\Finance\BudgetController;
use App\Http\Controllers\Finance\FinanceReportController;
use App\Http\Controllers\Finance\PaymentController;
use App\Http\Controllers\Hr\AppraisalController;
use App\Http\Controllers\Hr\AttendanceController;
use App\Http\Controllers\Hr\AttendanceDeviceController;
use App\Http\Controllers\Hr\ConfirmationController;
use App\Http\Controllers\Hr\DisciplineController;
use App\Http\Controllers\Hr\HrCareerReportController;
use App\Http\Controllers\Hr\HrCasesReportController;
use App\Http\Controllers\Hr\HrController;
use App\Http\Controllers\Hr\IdCardController;
use App\Http\Controllers\Hr\LeaveController;
use App\Http\Controllers\Hr\LeaveTypeController;
use App\Http\Controllers\Hr\MyRecordController;
use App\Http\Controllers\Hr\PostingController;
use App\Http\Controllers\Hr\PromotionController;
use App\Http\Controllers\Hr\StaffController;
use App\Http\Controllers\Hr\StaffDetailsController;
use App\Http\Controllers\Hr\StaffImportController;
use App\Http\Controllers\Hr\TrainingController;
use App\Http\Controllers\Ict\AssetController as IctAssetController;
use App\Http\Controllers\Ict\IctReportController;
use App\Http\Controllers\Ict\LicenceController;
use App\Http\Controllers\Ict\TicketController as IctTicketController;
use App\Http\Controllers\IdCardVerifyController;
use App\Http\Controllers\Intelligence\CaseController as IntelCaseController;
use App\Http\Controllers\Intelligence\CaseWorkController as IntelWorkController;
use App\Http\Controllers\Intelligence\IntelReportController;
use App\Http\Controllers\Intelligence\TipController as IntelTipController;
use App\Http\Controllers\InternalAudit\EngagementController as AuditEngagementController;
use App\Http\Controllers\InternalAudit\FindingController as InternalAuditFindingController;
use App\Http\Controllers\InternalAudit\InternalAuditReportController;
use App\Http\Controllers\InternalAudit\ProgrammeController as AuditProgrammeController;
use App\Http\Controllers\InternalAudit\QueryController as AuditQueryController;
use App\Http\Controllers\InternalAudit\RiskController as AuditRiskController;
use App\Http\Controllers\InternalAudit\VoucherCheckController;
use App\Http\Controllers\LandingController;
use App\Http\Controllers\Legal\AdviceController as LegalAdviceController;
use App\Http\Controllers\Legal\AgreementController as LegalAgreementController;
use App\Http\Controllers\Legal\LegalReportController;
use App\Http\Controllers\Legal\MatterController as LegalMatterController;
use App\Http\Controllers\Meetings\CommitteeController;
use App\Http\Controllers\Meetings\MeetingActionController;
use App\Http\Controllers\Meetings\MeetingController;
use App\Http\Controllers\Meetings\MeetingReportController;
use App\Http\Controllers\NonTaxRevenue\FollowUpController as NtrFollowUpController;
use App\Http\Controllers\NonTaxRevenue\MdaController as NtrMdaController;
use App\Http\Controllers\NonTaxRevenue\ReturnController as NtrReturnController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OrganisationController;
use App\Http\Controllers\Planning\DataRequestController;
use App\Http\Controllers\Planning\FiguresController as PlanningFiguresController;
use App\Http\Controllers\Planning\ForecastController;
use App\Http\Controllers\Planning\KpiController;
use App\Http\Controllers\Planning\PlanController as AnnualPlanController;
use App\Http\Controllers\Planning\ReportController as PlanningReportController;
use App\Http\Controllers\Planning\ResearchController;
use App\Http\Controllers\Procurement\FixedAssetController;
use App\Http\Controllers\Procurement\ProcurementReportController;
use App\Http\Controllers\Procurement\PurchaseOrderController;
use App\Http\Controllers\Procurement\PurchaseRequestController;
use App\Http\Controllers\Procurement\SupplierController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PublicRelations\CalendarController as PrCalendarController;
use App\Http\Controllers\PublicRelations\CampaignController as PrCampaignController;
use App\Http\Controllers\PublicRelations\CoverageController as PrCoverageController;
use App\Http\Controllers\PublicRelations\PrReportController;
use App\Http\Controllers\PublicRelations\ReleaseController as PressReleaseController;
use App\Http\Controllers\PublicRelations\RequestController as PrRequestController;
use App\Http\Controllers\Records\DisposalController;
use App\Http\Controllers\Records\RetentionController;
use App\Http\Controllers\Records\SearchController;
use App\Http\Controllers\Records\TemplateController;
use App\Http\Controllers\Registry\DispatchController;
use App\Http\Controllers\Registry\IncomingController;
use App\Http\Controllers\Reports\ReportController;
use App\Http\Controllers\Revenue\BankController;
use App\Http\Controllers\Revenue\CollectionController as RevenueCollectionController;
use App\Http\Controllers\Revenue\RemittanceController;
use App\Http\Controllers\Revenue\ReturnController;
use App\Http\Controllers\Revenue\RevenueReportController;
use App\Http\Controllers\Revenue\RevenueSetupController;
use App\Http\Controllers\Revenue\TargetController;
use App\Http\Controllers\RoadTax\OffenceController;
use App\Http\Controllers\RoadTax\PlateController;
use App\Http\Controllers\RoadTax\RoadAgentController;
use App\Http\Controllers\RoadTax\RoadCollectionController;
use App\Http\Controllers\RoadTax\RoadFeeController;
use App\Http\Controllers\RoadTax\RoadListController;
use App\Http\Controllers\RoadTax\RoadPaperController;
use App\Http\Controllers\RoadTax\RoadTaxReportController;
use App\Http\Controllers\RoadTax\VehicleController;
use App\Http\Controllers\Security\GateController;
use App\Http\Controllers\Security\GatePassController;
use App\Http\Controllers\Security\IncidentController as SecurityIncidentController;
use App\Http\Controllers\Security\KeyController as SecurityKeyController;
use App\Http\Controllers\SignatureController;
use App\Http\Controllers\Stores\RequisitionController;
use App\Http\Controllers\Stores\StockCountController;
use App\Http\Controllers\Stores\StockItemController;
use App\Http\Controllers\Stores\StoreController;
use App\Http\Controllers\Stores\StoreReportController;
use App\Http\Controllers\Stores\VoucherController;
use App\Http\Controllers\TaxAdmin\AssessmentController;
use App\Http\Controllers\TaxAdmin\ObjectionController;
use App\Http\Controllers\TaxAdmin\RefundController;
use App\Http\Controllers\TaxAdmin\TaxAdminReportController;
use App\Http\Controllers\TaxAdmin\TaxpayerController;
use App\Http\Controllers\TaxAdmin\TccController;
use App\Http\Controllers\TaxAudit\AuditCaseController;
use App\Http\Controllers\TaxAudit\AuditPlanController;
use App\Http\Controllers\TaxAudit\EmployerReturnController;
use App\Http\Controllers\TaxAudit\EnforcementController;
use App\Http\Controllers\TaxAudit\TaxAuditReportController;
use App\Http\Controllers\TaxpayerServices\CaseController as ServiceCaseController;
use App\Http\Controllers\TaxpayerServices\OutreachController;
use App\Http\Controllers\TaxpayerServices\RegistrationController as TinRegistrationController;
use App\Http\Controllers\TaxpayerServices\TaxpayerServiceReportController;
use App\Http\Controllers\Transport\DriverController as TransportDriverController;
use App\Http\Controllers\Transport\FleetController;
use App\Http\Controllers\Transport\FuelController;
use App\Http\Controllers\Transport\JobController as TransportJobController;
use App\Http\Controllers\Transport\TransportReportController;
use App\Http\Controllers\Transport\TripController;
use App\Http\Controllers\Travel\TravelController;
use App\Http\Controllers\Travel\TravelDayRuleController;
use App\Http\Controllers\Travel\TravelRateController;
use App\Http\Controllers\Travel\TravelReportController;
use App\Http\Controllers\TwoFactorController;
use App\Http\Controllers\VerifyController;
use App\Http\Controllers\Work\DirectiveController;
use App\Http\Controllers\Work\TaskController;
use App\Http\Controllers\Work\WorkReportController;
use App\Services\Diary\DiaryReportService;
use App\Services\Finance\FinanceReportService;
use App\Services\Ict\IctReportService;
use App\Services\InternalAudit\InternalAuditReportService;
use App\Services\Legal\LegalReportService;
use App\Services\Meetings\MeetingReportService;
use App\Services\NonTaxRevenue\NtrReportService;
use App\Services\Planning\PlanningReportService;
use App\Services\PublicRelations\PrReportService;
use App\Services\Revenue\RevenueReportService;
use App\Services\Security\SecurityReportService;
use App\Services\Stores\StoreReportService;
use App\Services\TaxAdmin\TaxAdminReportService;
use App\Services\TaxAudit\TaxAuditReportService;
use App\Services\TaxpayerServices\TaxpayerServiceReportService;
use App\Services\Transport\TransportReportService;
use App\Services\Travel\TravelReportService;
use App\Support\Roles;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

// The public landing page (Admin → Settings → Landing page), or straight to sign-in when it is turned off
Route::get('/', LandingController::class)->name('home');

// The web app manifest, so the e-Office can be installed as an app (public/sw.js, public/icons)
Route::get('/manifest.webmanifest', AppManifestController::class)->name('app.manifest')
    ->withoutMiddleware([StartSession::class, ShareErrorsFromSession::class, ValidateCsrfToken::class, AddQueuedCookiesToResponse::class]);

// Organisation logo (uploaded under Admin → Settings, or the bundled placeholder). Not sensitive.
Route::get('/branding/logo', [BrandingController::class, 'logo'])->name('branding.logo');
// Pictures for the landing and sign-in pages, and published leadership photos
Route::controller(BrandingController::class)->name('branding.')->group(function () {
    Route::get('/branding/government-logo', 'governmentLogo')->name('government-logo');
    Route::get('/branding/hero', 'hero')->name('hero');
    Route::get('/branding/login-background', 'loginBackground')->name('login-background');
    Route::get('/branding/leader/{slot}', 'leaderPhoto')->where('slot', '[a-z0-9\-]{3,40}')->name('leader');
});

// Verification of signed PDFs (public or login-only, per Settings; checked in the controller)
Route::middleware('throttle:30,1')->group(function () {
    Route::get('/verify', [VerifyController::class, 'index'])->name('verify.index');
    Route::get('/verify/{code}', [VerifyController::class, 'show'])->where('code', '[A-Za-z0-9\-]{4,30}')->name('verify.show');
});
// Staff ID card check from the QR code on the card (public or login-only, as for documents)
Route::get('/id/{code}', IdCardVerifyController::class)->where('code', '[A-Za-z0-9]{6,20}')->middleware('throttle:30,1')->name('id-cards.verify');
Route::get('/id_verify.php', [IdCardVerifyController::class, 'legacy'])->middleware('throttle:30,1')->name('id-cards.verify.legacy');
Route::get('/id/{code}/photo', [IdCardVerifyController::class, 'photo'])->where('code', '[A-Za-z0-9]{6,20}')->middleware(['auth', 'throttle:30,1'])->name('id-cards.verify.photo');
Route::post('/verify/{code}', [VerifyController::class, 'check'])->where('code', '[A-Za-z0-9\-]{4,30}')
    ->middleware('throttle:10,1')->name('verify.check');

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::get('/organisation', OrganisationController::class)->name('organisation');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::post('/profile/signature', [SignatureController::class, 'update'])->middleware('throttle:10,1')->name('profile.signature.update');
    Route::get('/profile/signature', [SignatureController::class, 'show'])->name('profile.signature.show');
    Route::put('/profile/pin', [SignatureController::class, 'updatePin'])->middleware('throttle:10,1')->name('profile.pin.update');
    Route::get('/profile/two-factor', [TwoFactorController::class, 'show'])->name('profile.two-factor');
    Route::post('/profile/two-factor', [TwoFactorController::class, 'store'])->middleware('throttle:10,1')->name('profile.two-factor.store');
    Route::post('/profile/two-factor/recovery-codes', [TwoFactorController::class, 'regenerate'])->middleware('password.confirm')->name('profile.two-factor.codes');
    Route::delete('/profile/two-factor', [TwoFactorController::class, 'destroy'])->middleware('password.confirm')->name('profile.two-factor.destroy');

    // Modules delivered in later phases: named now so the navigation is complete.
    // e-Memo and other directorate activities (memo, letter, report, voucher, store requisition)
    Route::get('/inbox', [DocumentController::class, 'inbox'])->name('inbox.index');
    Route::get('/sent', [DocumentController::class, 'sent'])->name('sent.index');
    Route::get('/drafts', [DocumentController::class, 'drafts'])->name('drafts.index');
    Route::get('/copied', [DocumentController::class, 'copied'])->name('copied.index');
    Route::get('/directorate-register', [DocumentController::class, 'register'])->name('register.index');
    Route::get('/search', [SearchController::class, 'index'])->middleware('throttle:60,1')->name('search.index');
    Route::get('/search/documents', [DocumentController::class, 'search'])->name('search.documents');
    Route::get('/documents/lookup', [DocumentController::class, 'lookup'])->middleware('throttle:60,1')->name('documents.lookup');
    Route::resource('documents', DocumentController::class)->except(['index']);
    Route::post('/documents/{document}/act', [DocumentController::class, 'act'])->name('documents.act');
    Route::post('/documents/{document}/recall', [DocumentController::class, 'recall'])->name('documents.recall');
    Route::post('/documents/{document}/comment', [DocumentController::class, 'comment'])->name('documents.comment');
    Route::post('/documents/{document}/copies', [DocumentController::class, 'addCopies'])->name('documents.copies');
    Route::get('/documents/{document}/versions', [DocumentVersionController::class, 'index'])->name('documents.versions');
    Route::get('/documents/{document}/versions/{version}', [DocumentVersionController::class, 'show'])->name('documents.versions.show');
    Route::post('/documents/{document}/versions/{version}/restore', [DocumentVersionController::class, 'restore'])->name('documents.versions.restore');
    Route::get('/documents/{document}/revise', [DocumentVersionController::class, 'edit'])->name('documents.revise');
    Route::put('/documents/{document}/revise', [DocumentVersionController::class, 'update'])->middleware('throttle:30,1')->name('documents.revise.update');
    Route::get('/documents/{document}/pdf', [DocumentPdfController::class, 'show'])->middleware('throttle:30,1')->name('documents.pdf');
    Route::get('/attachments/{attachment}', [AttachmentController::class, 'show'])->name('attachments.show');

    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('/notifications/{id}', [NotificationController::class, 'open'])->name('notifications.open');
    Route::post('/notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');

    // HR department: personnel records, postings, leave (access checked by StaffRecordPolicy)
    Route::get('/my-hr-record', MyRecordController::class)->name('hr.my-record');

    // Directives and tasks (access in DirectiveAccess)
    Route::prefix('directives')->name('directives.')->controller(DirectiveController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('create', 'create')->name('create');
        Route::post('/', 'store')->middleware('throttle:20,1')->name('store');
        Route::get('report', WorkReportController::class)->name('report');
        Route::get('{directive}', 'show')->name('show');
        Route::post('{directive}/note', 'note')->name('note');
        Route::post('{directive}/officers', 'officers')->name('officers');
        Route::post('{directive}/due', 'due')->name('due');
        Route::post('{directive}/close', 'close')->name('close');
        Route::get('{directive}/papers/{attachment}', 'paper')->name('paper');
        Route::post('parts/{assignment}/report', 'report')->name('parts.report');
        Route::post('parts/{assignment}/review', 'review')->name('parts.review');
        Route::post('parts/{assignment}/task', 'delegate')->name('parts.task');
    });
    Route::prefix('tasks')->name('tasks.')->controller(TaskController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('create', 'create')->name('create');
        Route::post('/', 'store')->middleware('throttle:30,1')->name('store');
        Route::get('{task}', 'show')->name('show');
        Route::put('{task}', 'update')->name('update');
        Route::post('{task}/progress', 'progress')->name('progress');
        Route::post('{task}/review', 'review')->name('review');
        Route::post('{task}/comment', 'comment')->name('comment');
        Route::post('{task}/cancel', 'cancel')->name('cancel');
        Route::post('{task}/reopen', 'reopen')->name('reopen');
        Route::get('{task}/papers/{attachment}', 'paper')->name('paper');
    });

    // Intelligence & Investigation: information from staff, restricted cases (access in IntelAccess)
    Route::prefix('intelligence')->name('intelligence.')->group(function () {
        Route::controller(IntelTipController::class)->prefix('information')->name('tips.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('give', 'create')->name('create');
            Route::post('/', 'store')->middleware('throttle:10,1')->name('store');
            Route::get('{tip}', 'show')->name('show');
            Route::post('{tip}/file', 'file')->name('file');
            Route::get('{tip}/papers/{attachment}', 'paper')->name('paper');
        });
        Route::get('report', IntelReportController::class)->name('report');
        Route::controller(IntelCaseController::class)->prefix('cases')->name('cases.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('create', 'create')->name('create');
            Route::post('/', 'store')->middleware('throttle:20,1')->name('store');
            Route::get('{case}', 'show')->name('show');
            Route::get('{case}/edit', 'edit')->name('edit');
            Route::put('{case}', 'update')->name('update');
            Route::post('{case}/step', 'step')->name('step');
            Route::post('{case}/lead', 'lead')->name('lead');
            Route::post('{case}/access', 'grant')->name('grant');
            Route::delete('{case}/access/{member}', 'revoke')->name('revoke');
            Route::post('{case}/note', 'note')->name('note');
            Route::get('{case}/brief', 'brief')->name('brief');
            Route::get('{case}/papers/{attachment}', 'paper')->name('paper');
        });
        Route::controller(IntelWorkController::class)->prefix('cases/{case}')->group(function () {
            Route::post('evidence', 'storeEvidence')->name('evidence.store');
            Route::get('evidence/{evidence}', 'evidence')->name('evidence.show');
            Route::post('evidence/{evidence}/custody', 'custody')->name('evidence.custody');
            Route::post('reports', 'storeReport')->name('reports.store');
            Route::post('reports/{report}/review', 'reviewReport')->name('reports.review');
            Route::post('findings', 'storeFinding')->name('findings.store');
            Route::post('findings/{finding}/decide', 'decideFinding')->name('findings.decide');
            Route::post('escalations', 'escalate')->name('escalations.store');
            Route::post('escalations/{escalation}', 'answer')->name('escalations.answer');
        });
    });

    // Attendance: clocking in and out, exceptions, official duty outside, registers (access in AttendanceAccess)
    Route::prefix('attendance')->name('attendance.')->controller(AttendanceController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('clock-in', 'clockIn')->middleware('throttle:10,1')->name('clock-in');
        Route::post('clock-out', 'clockOut')->middleware('throttle:10,1')->name('clock-out');
        Route::post('exceptions/{exception}/explain', 'explain')->name('explain');
        Route::get('exceptions', 'exceptions')->name('exceptions');
        Route::post('exceptions/{exception}/resolve', 'resolve')->name('resolve');
        Route::get('outside', 'outside')->name('outside');
        Route::post('outside', 'askOutside')->middleware('throttle:20,1')->name('outside.store');
        Route::post('outside/{duty}/decide', 'decideOutside')->name('outside.decide');
        Route::post('outside/{duty}/cancel', 'cancelOutside')->name('outside.cancel');
        Route::get('register', 'register')->name('register');
        Route::get('month', 'month')->name('month');
        Route::get('summary', 'summary')->name('summary');
        Route::get('devices', [AttendanceDeviceController::class, 'index'])->name('devices.index');
        Route::post('devices', [AttendanceDeviceController::class, 'store'])->name('devices.store');
        Route::post('devices/ids', [AttendanceDeviceController::class, 'assign'])->name('devices.assign');
        Route::post('devices/{device}', [AttendanceDeviceController::class, 'update'])->name('devices.update');
        Route::post('devices/{device}/upload', [AttendanceDeviceController::class, 'upload'])->middleware('throttle:20,1')->name('devices.upload');
        Route::get('record', 'createRecord')->name('record');
        Route::post('record', 'storeRecord')->name('record.store');
    });
    Route::post('/documents/{document}/grant-leave', [LeaveController::class, 'grant'])->middleware('throttle:10,1')->name('documents.grant-leave');
    Route::prefix('hr')->name('hr.')->group(function () {
        Route::get('/', [HrController::class, 'dashboard'])->name('dashboard');
        Route::get('staff/import', [StaffImportController::class, 'create'])->name('staff.import');
        Route::post('staff/import', [StaffImportController::class, 'store'])->name('staff.import.store');
        Route::get('staff/import/template', [StaffImportController::class, 'template'])->name('staff.import.template');
        Route::resource('staff', StaffController::class)->except(['destroy'])->parameters(['staff' => 'staff']);
        Route::get('staff/{staff}/photo', [StaffController::class, 'photo'])->name('staff.photo');
        Route::patch('staff/{staff}/status', [StaffController::class, 'updateStatus'])->name('staff.status');
        Route::post('staff/{staff}/kin', [StaffDetailsController::class, 'storeKin'])->name('staff.kin.store');
        Route::delete('staff/{staff}/kin/{kin}', [StaffDetailsController::class, 'destroyKin'])->name('staff.kin.destroy');
        Route::post('staff/{staff}/qualifications', [StaffDetailsController::class, 'storeQualification'])->name('staff.qualifications.store');
        Route::delete('staff/{staff}/qualifications/{qualification}', [StaffDetailsController::class, 'destroyQualification'])->name('staff.qualifications.destroy');
        Route::post('staff/{staff}/history', [StaffDetailsController::class, 'storeHistory'])->name('staff.history.store');
        Route::delete('staff/{staff}/history/{history}', [StaffDetailsController::class, 'destroyHistory'])->name('staff.history.destroy');
        Route::post('staff/{staff}/documents', [StaffDetailsController::class, 'storeDocument'])->name('staff.documents.store');
        Route::get('staff/{staff}/documents/{attachment}', [StaffDetailsController::class, 'showDocument'])->name('staff.documents.show');
        Route::delete('staff/{staff}/documents/{attachment}', [StaffDetailsController::class, 'destroyDocument'])->name('staff.documents.destroy');
        Route::post('staff/{staff}/postings', [PostingController::class, 'store'])->name('staff.postings.store');
        Route::post('staff/{staff}/leave', [LeaveController::class, 'store'])->name('staff.leave.store');

        Route::get('postings', [PostingController::class, 'index'])->name('postings.index');
        Route::post('postings/{posting}/apply', [PostingController::class, 'apply'])->name('postings.apply');
        Route::post('postings/{posting}/cancel', [PostingController::class, 'cancel'])->name('postings.cancel');

        Route::get('leave', [LeaveController::class, 'index'])->name('leave.index');
        Route::get('leave/calendar', [LeaveController::class, 'calendar'])->name('leave.calendar');
        Route::post('leave/{leave}/cancel', [LeaveController::class, 'cancel'])->name('leave.cancel');
        Route::get('leave-types', [LeaveTypeController::class, 'index'])->name('leave-types.index');
        Route::post('leave-types', [LeaveTypeController::class, 'store'])->name('leave-types.store');
        Route::put('leave-types/{leaveType}', [LeaveTypeController::class, 'update'])->name('leave-types.update');

        Route::get('reports/strength', [HrController::class, 'strength'])->name('reports.strength');
        Route::get('reports/retirements', [HrController::class, 'retirementsReport'])->name('reports.retirements');

        // Discipline (confidential; access checked in the controller) and training
        Route::get('discipline', [DisciplineController::class, 'index'])->name('discipline.index');
        Route::get('discipline/create', [DisciplineController::class, 'create'])->name('discipline.create');
        Route::post('discipline', [DisciplineController::class, 'store'])->middleware('throttle:20,1')->name('discipline.store');
        Route::get('discipline/{case}', [DisciplineController::class, 'show'])->name('discipline.show');
        Route::post('discipline/{case}/reply', [DisciplineController::class, 'reply'])->name('discipline.reply');
        Route::post('discipline/{case}/consider', [DisciplineController::class, 'consider'])->name('discipline.consider');
        Route::post('discipline/{case}/panel', [DisciplineController::class, 'panel'])->name('discipline.panel');
        Route::post('discipline/{case}/panel-report', [DisciplineController::class, 'panelReport'])->name('discipline.panel-report');
        Route::post('discipline/{case}/decide', [DisciplineController::class, 'decide'])->name('discipline.decide');
        Route::post('discipline/{case}/appeal', [DisciplineController::class, 'appeal'])->name('discipline.appeal');
        Route::post('discipline/{case}/appeal-decision', [DisciplineController::class, 'appealDecision'])->name('discipline.appeal-decision');
        Route::post('discipline/{case}/withdraw', [DisciplineController::class, 'withdraw'])->name('discipline.withdraw');
        Route::post('discipline/{case}/comment', [DisciplineController::class, 'comment'])->name('discipline.comment');
        Route::get('discipline/{case}/letter/{kind}', [DisciplineController::class, 'letter'])->middleware('throttle:30,1')->name('discipline.letter');
        Route::get('discipline/{case}/papers/{attachment}', [DisciplineController::class, 'attachment'])->name('discipline.attachment');

        Route::get('training', [TrainingController::class, 'index'])->name('training.index');
        Route::post('training/plans', [TrainingController::class, 'storePlan'])->name('training.plans.store');
        Route::get('training/plans/{plan}', [TrainingController::class, 'plan'])->name('training.plans.show');
        Route::post('training/plans/{plan}/submit', [TrainingController::class, 'submitPlan'])->name('training.plans.submit');
        Route::post('training/plans/{plan}/decide', [TrainingController::class, 'decidePlan'])->name('training.plans.decide');
        Route::get('training/programmes/create', [TrainingController::class, 'create'])->name('training.programmes.create');
        Route::post('training/programmes', [TrainingController::class, 'store'])->name('training.programmes.store');
        Route::get('training/programmes/{programme}', [TrainingController::class, 'show'])->name('training.programmes.show');
        Route::get('training/programmes/{programme}/edit', [TrainingController::class, 'edit'])->name('training.programmes.edit');
        Route::put('training/programmes/{programme}', [TrainingController::class, 'update'])->name('training.programmes.update');
        Route::delete('training/programmes/{programme}', [TrainingController::class, 'destroy'])->name('training.programmes.destroy');
        Route::post('training/programmes/{programme}/cancel', [TrainingController::class, 'cancel'])->name('training.programmes.cancel');
        Route::post('training/programmes/{programme}/ask', [TrainingController::class, 'ask'])->name('training.programmes.ask');
        Route::post('training/programmes/{programme}/nominate', [TrainingController::class, 'nominate'])->name('training.programmes.nominate');
        Route::post('training/programmes/{programme}/attendance', [TrainingController::class, 'attendance'])->name('training.programmes.attendance');
        Route::get('training/nominations', [TrainingController::class, 'nominations'])->name('training.nominations.index');
        Route::get('training/nominations/{nomination}', [TrainingController::class, 'nomination'])->name('training.nominations.show');
        Route::post('training/nominations/{nomination}/recommend', [TrainingController::class, 'recommend'])->name('training.nominations.recommend');
        Route::post('training/nominations/{nomination}/decide', [TrainingController::class, 'decide'])->name('training.nominations.decide');
        Route::post('training/nominations/{nomination}/withdraw', [TrainingController::class, 'withdraw'])->name('training.nominations.withdraw');
        Route::post('training/nominations/{nomination}/report', [TrainingController::class, 'report'])->name('training.nominations.report');
        Route::post('training/nominations/{nomination}/review', [TrainingController::class, 'review'])->name('training.nominations.review');
        Route::get('training/nominations/{nomination}/papers/{attachment}', [TrainingController::class, 'attachment'])->name('training.nominations.attachment');

        Route::get('discipline-training-reports/{report?}', [HrCasesReportController::class, 'show'])->name('cases-reports');

        Route::get('appraisals', [AppraisalController::class, 'index'])->name('appraisals.index');
        Route::post('appraisals/years', [AppraisalController::class, 'storeCycle'])->name('appraisals.cycles.store');
        Route::put('appraisals/years/{cycle}', [AppraisalController::class, 'updateCycle'])->name('appraisals.cycles.update');
        Route::post('appraisals/years/{cycle}/open', [AppraisalController::class, 'openCycle'])->name('appraisals.cycles.open');
        Route::post('appraisals/years/{cycle}/add-missing', [AppraisalController::class, 'addMissing'])->name('appraisals.cycles.add-missing');
        Route::post('appraisals/years/{cycle}/close', [AppraisalController::class, 'closeCycle'])->name('appraisals.cycles.close');
        Route::get('appraisals/{appraisal}', [AppraisalController::class, 'show'])->name('appraisals.show');
        Route::post('appraisals/{appraisal}/self', [AppraisalController::class, 'saveSelf'])->name('appraisals.self');
        Route::post('appraisals/{appraisal}/report', [AppraisalController::class, 'report'])->name('appraisals.report');
        Route::post('appraisals/{appraisal}/return', [AppraisalController::class, 'returnToOfficer'])->name('appraisals.return');
        Route::post('appraisals/{appraisal}/countersign', [AppraisalController::class, 'countersign'])->name('appraisals.countersign');
        Route::post('appraisals/{appraisal}/acknowledge', [AppraisalController::class, 'acknowledge'])->name('appraisals.acknowledge');
        Route::post('appraisals/{appraisal}/settle', [AppraisalController::class, 'settle'])->name('appraisals.settle');
        Route::post('appraisals/{appraisal}/officers', [AppraisalController::class, 'reassign'])->name('appraisals.reassign');
        Route::post('appraisals/{appraisal}/cancel', [AppraisalController::class, 'cancel'])->name('appraisals.cancel');
        Route::get('appraisals/{appraisal}/pdf', [AppraisalController::class, 'pdf'])->middleware('throttle:30,1')->name('appraisals.pdf');

        Route::get('confirmations', [ConfirmationController::class, 'index'])->name('confirmations.index');
        Route::post('confirmations', [ConfirmationController::class, 'store'])->name('confirmations.store');
        Route::post('confirmations/open-all', [ConfirmationController::class, 'openAll'])->middleware('throttle:10,1')->name('confirmations.open-all');
        Route::get('confirmations/{confirmation}', [ConfirmationController::class, 'show'])->name('confirmations.show');
        Route::post('confirmations/{confirmation}/request-report', [ConfirmationController::class, 'requestReport'])->name('confirmations.request-report');
        Route::post('confirmations/{confirmation}/report', [ConfirmationController::class, 'report'])->name('confirmations.report');
        Route::post('confirmations/{confirmation}/recommend', [ConfirmationController::class, 'recommend'])->name('confirmations.recommend');
        Route::post('confirmations/{confirmation}/decide', [ConfirmationController::class, 'decide'])->name('confirmations.decide');
        Route::post('confirmations/{confirmation}/cancel', [ConfirmationController::class, 'cancel'])->name('confirmations.cancel');
        Route::get('confirmations/{confirmation}/letter', [ConfirmationController::class, 'letter'])->middleware('throttle:30,1')->name('confirmations.letter');

        Route::get('promotions', [PromotionController::class, 'index'])->name('promotions.index');
        Route::post('promotions', [PromotionController::class, 'store'])->name('promotions.store');
        Route::get('promotions/candidates/{candidate}', [PromotionController::class, 'candidate'])->name('promotions.candidates.show');
        Route::post('promotions/candidates/{candidate}/recommend', [PromotionController::class, 'recommend'])->name('promotions.candidates.recommend');
        Route::delete('promotions/candidates/{candidate}', [PromotionController::class, 'remove'])->name('promotions.candidates.remove');
        Route::get('promotions/candidates/{candidate}/letter', [PromotionController::class, 'letter'])->middleware('throttle:30,1')->name('promotions.letter');
        Route::get('promotions/{exercise}', [PromotionController::class, 'show'])->name('promotions.show');
        Route::put('promotions/{exercise}', [PromotionController::class, 'update'])->name('promotions.update');
        Route::post('promotions/{exercise}/find', [PromotionController::class, 'findDue'])->name('promotions.find');
        Route::post('promotions/{exercise}/refresh', [PromotionController::class, 'refresh'])->name('promotions.refresh');
        Route::post('promotions/{exercise}/add', [PromotionController::class, 'add'])->name('promotions.add');
        Route::post('promotions/{exercise}/submit', [PromotionController::class, 'submit'])->name('promotions.submit');
        Route::post('promotions/{exercise}/decide', [PromotionController::class, 'decide'])->name('promotions.decide');
        Route::post('promotions/{exercise}/implement', [PromotionController::class, 'implement'])->name('promotions.implement');

        Route::get('id-cards', [IdCardController::class, 'index'])->name('id-cards.index');
        Route::post('id-cards', [IdCardController::class, 'store'])->name('id-cards.store');
        Route::post('id-cards/approve-all', [IdCardController::class, 'approveAll'])->name('id-cards.approve-all');
        Route::post('id-cards/print', [IdCardController::class, 'print'])->middleware('throttle:20,1')->name('id-cards.print');
        Route::get('id-cards/{card}', [IdCardController::class, 'show'])->name('id-cards.show');
        Route::get('id-cards/{card}/card.pdf', [IdCardController::class, 'view'])->middleware('throttle:30,1')->name('id-cards.view');
        Route::post('id-cards/{card}/decide', [IdCardController::class, 'decide'])->name('id-cards.decide');
        Route::post('id-cards/{card}/hand-over', [IdCardController::class, 'handOver'])->name('id-cards.hand-over');
        Route::post('id-cards/{card}/end', [IdCardController::class, 'end'])->name('id-cards.end');

        Route::get('appraisal-promotion-reports/{report?}', [HrCareerReportController::class, 'show'])->name('career-reports');
    });

    // Registry: incoming correspondence and the outgoing dispatch register (access checked in the controllers)
    Route::get('incoming', [IncomingController::class, 'index'])->name('incoming.index');
    Route::get('incoming/create', [IncomingController::class, 'create'])->name('incoming.create');
    Route::post('incoming', [IncomingController::class, 'store'])->name('incoming.store');
    Route::get('incoming/{document}/slip', [IncomingController::class, 'slip'])->middleware('throttle:30,1')->name('incoming.slip');
    Route::post('documents/{document}/send-for-dispatch', [DispatchController::class, 'request'])->name('documents.send-for-dispatch');
    Route::get('dispatch', [DispatchController::class, 'index'])->name('dispatch.index');
    Route::get('dispatch/create', [DispatchController::class, 'create'])->name('dispatch.create');
    Route::post('dispatch', [DispatchController::class, 'store'])->name('dispatch.store');
    Route::get('dispatch/{dispatch}', [DispatchController::class, 'show'])->name('dispatch.show');
    Route::post('dispatch/{dispatch}/dispatched', [DispatchController::class, 'markDispatched'])->middleware('throttle:20,1')->name('dispatch.dispatched');
    Route::post('dispatch/{dispatch}/resend', [DispatchController::class, 'resend'])->middleware('throttle:10,1')->name('dispatch.resend');
    Route::post('dispatch/{dispatch}/confirm', [DispatchController::class, 'confirm'])->name('dispatch.confirm');
    Route::post('dispatch/{dispatch}/files', [DispatchController::class, 'addFiles'])->name('dispatch.files.store');
    Route::get('dispatch/{dispatch}/files/{attachment}', [DispatchController::class, 'file'])->name('dispatch.files.show');

    // File registry (access checked by OfficeFilePolicy)
    Route::get('files', [FileController::class, 'index'])->name('files.index');
    Route::get('files/create', [FileController::class, 'create'])->name('files.create');
    Route::get('files/lookup', [FileController::class, 'lookup'])->middleware('throttle:120,1')->name('files.lookup');
    Route::post('files', [FileController::class, 'store'])->name('files.store');
    Route::get('files/{file}', [FileController::class, 'show'])->name('files.show');
    Route::get('files/{file}/edit', [FileController::class, 'edit'])->name('files.edit');
    Route::put('files/{file}', [FileController::class, 'update'])->name('files.update');
    Route::get('files/{file}/index.pdf', [FileController::class, 'indexPdf'])->middleware('throttle:30,1')->name('files.index-pdf');
    Route::post('files/{file}/papers', [FileActionController::class, 'storePaper'])->name('files.papers.store');
    Route::delete('files/{file}/items/{item}', [FileActionController::class, 'destroyItem'])->name('files.items.destroy');
    Route::get('files/{file}/items/{item}/pages/{attachment}', [FileActionController::class, 'attachment'])->name('files.items.attachment');
    Route::post('files/{file}/requests', [FileActionController::class, 'request'])->middleware('throttle:20,1')->name('files.request');
    Route::post('files/{file}/requests/{fileRequest}/decide', [FileActionController::class, 'decide'])->name('files.requests.decide');
    Route::post('files/{file}/requests/{fileRequest}/cancel', [FileActionController::class, 'cancel'])->name('files.requests.cancel');
    Route::post('files/{file}/issue', [FileActionController::class, 'issue'])->name('files.issue');
    Route::post('files/{file}/return', [FileActionController::class, 'returnFile'])->name('files.return');
    Route::post('files/{file}/custodian', [FileActionController::class, 'custodian'])->name('files.custodian');
    Route::post('files/{file}/close', [FileActionController::class, 'close'])->name('files.close');
    Route::post('documents/{document}/file', [FileActionController::class, 'fileDocument'])->name('documents.file');

    // Letters and records: templates, retention, archive and disposal (access checked in the controllers)
    Route::prefix('records')->name('records.')->group(function () {
        Route::get('templates', [TemplateController::class, 'index'])->name('templates.index');
        Route::get('templates/create', [TemplateController::class, 'create'])->name('templates.create');
        Route::post('templates', [TemplateController::class, 'store'])->name('templates.store');
        Route::get('templates/{template}/edit', [TemplateController::class, 'edit'])->name('templates.edit');
        Route::put('templates/{template}', [TemplateController::class, 'update'])->name('templates.update');
        Route::delete('templates/{template}', [TemplateController::class, 'destroy'])->name('templates.destroy');

        Route::get('retention', [RetentionController::class, 'index'])->name('retention.index');
        Route::put('retention/rules', [RetentionController::class, 'updateRules'])->name('retention.rules');
        Route::post('retention/files/{file}/archive', [RetentionController::class, 'archive'])->name('retention.archive');
        Route::post('retention/files/{file}/keep', [RetentionController::class, 'keep'])->name('retention.keep');

        Route::get('disposals', [DisposalController::class, 'index'])->name('disposals.index');
        Route::get('disposals/create', [DisposalController::class, 'create'])->name('disposals.create');
        Route::post('disposals', [DisposalController::class, 'store'])->name('disposals.store');
        Route::get('disposals/{disposal}', [DisposalController::class, 'show'])->name('disposals.show');
        Route::post('disposals/{disposal}/decide', [DisposalController::class, 'decide'])->name('disposals.decide');
        Route::post('disposals/{disposal}/destroyed', [DisposalController::class, 'destroyed'])->name('disposals.destroyed');
        Route::get('disposals/{disposal}/certificate.pdf', [DisposalController::class, 'certificate'])->middleware('throttle:30,1')->name('disposals.certificate');

    });

    // Circulars (access checked in the policy)
    Route::get('circulars', [CircularController::class, 'index'])->name('circulars.index');
    Route::get('circulars/create', [CircularController::class, 'create'])->name('circulars.create');
    Route::post('circulars', [CircularController::class, 'store'])->name('circulars.store');
    Route::get('circulars/{circular}', [CircularController::class, 'show'])->name('circulars.show');
    Route::get('circulars/{circular}/edit', [CircularController::class, 'edit'])->name('circulars.edit');
    Route::put('circulars/{circular}', [CircularController::class, 'update'])->name('circulars.update');
    Route::delete('circulars/{circular}', [CircularController::class, 'destroy'])->name('circulars.destroy');
    Route::post('circulars/{circular}/publish', [CircularController::class, 'publish'])->middleware('throttle:10,1')->name('circulars.publish');
    Route::post('circulars/{circular}/acknowledge', [CircularController::class, 'acknowledge'])->name('circulars.acknowledge');
    Route::post('circulars/{circular}/remind', [CircularController::class, 'remind'])->middleware('throttle:10,1')->name('circulars.remind');
    Route::post('circulars/{circular}/withdraw', [CircularController::class, 'withdraw'])->name('circulars.withdraw');
    Route::get('circulars/{circular}/pdf', [CircularController::class, 'pdf'])->name('circulars.pdf');
    Route::get('circulars/{circular}/readers', [CircularController::class, 'readers'])->name('circulars.readers');
    Route::get('circulars/{circular}/attachments/{attachment}', [CircularController::class, 'attachment'])->name('circulars.attachment');

    // Management reports (scope checked in the controller)
    Route::get('reports', [ReportController::class, 'index'])->name('reports.index');
    Route::get('reports/{report}', [ReportController::class, 'show'])->middleware('throttle:60,1')
        ->whereIn('report', ['status', 'turnaround', 'overdue', 'volumes'])->name('reports.show');

    // Stores (access checked in the controllers: storekeepers, stores auditors, the EC, approving Directors)
    Route::prefix('stores')->name('stores.')->group(function () {
        Route::get('/', [StoreController::class, 'index'])->name('index');
        Route::get('setup', [StoreController::class, 'setup'])->name('setup');
        Route::get('setup/create', [StoreController::class, 'create'])->name('create');
        Route::post('setup', [StoreController::class, 'store'])->name('store');
        Route::get('setup/{store}/edit', [StoreController::class, 'edit'])->name('edit');
        Route::put('setup/{store}', [StoreController::class, 'update'])->name('update');

        Route::get('items', [StockItemController::class, 'index'])->name('items.index');
        Route::get('items/create', [StockItemController::class, 'create'])->name('items.create');
        Route::post('items', [StockItemController::class, 'store'])->name('items.store');
        Route::get('items/import', [StockItemController::class, 'importForm'])->name('items.import');
        Route::get('items/import/template', [StockItemController::class, 'template'])->name('items.template');
        Route::post('items/import', [StockItemController::class, 'import'])->middleware('throttle:10,1')->name('items.import.store');
        Route::get('items/{item}', [StockItemController::class, 'show'])->name('items.show');
        Route::get('items/{item}/edit', [StockItemController::class, 'edit'])->name('items.edit');
        Route::put('items/{item}', [StockItemController::class, 'update'])->name('items.update');
        Route::put('items/{item}/levels/{level}', [StockItemController::class, 'bin'])->name('items.bin');
        Route::get('items/{item}/bin-card', [StoreReportController::class, 'binCard'])->middleware('throttle:60,1')->name('items.bin-card');

        Route::get('requisitions', [RequisitionController::class, 'index'])->name('requisitions.index');
        Route::get('requisitions/{document}/issue', [RequisitionController::class, 'issueForm'])->name('requisitions.issue');
        Route::post('requisitions/{document}/issue', [RequisitionController::class, 'issue'])->name('requisitions.issue.store');
        Route::post('requisitions/{document}/close', [RequisitionController::class, 'close'])->name('requisitions.close');

        Route::get('vouchers', [VoucherController::class, 'index'])->name('vouchers.index');
        Route::get('vouchers/new/{kind}', [VoucherController::class, 'create'])->name('vouchers.create');
        Route::post('vouchers/new/{kind}', [VoucherController::class, 'store'])->name('vouchers.store');
        Route::get('vouchers/{voucher}', [VoucherController::class, 'show'])->name('vouchers.show');
        Route::get('vouchers/{voucher}/pdf', [VoucherController::class, 'pdf'])->name('vouchers.pdf');
        Route::get('vouchers/{voucher}/attachments/{attachment}', [VoucherController::class, 'attachment'])->name('vouchers.attachment');
        Route::post('vouchers/{voucher}/approve', [VoucherController::class, 'approve'])->name('vouchers.approve');
        Route::post('vouchers/{voucher}/reject', [VoucherController::class, 'reject'])->name('vouchers.reject');
        Route::post('vouchers/{voucher}/acknowledge', [VoucherController::class, 'acknowledge'])->name('vouchers.acknowledge');

        Route::get('count', [StockCountController::class, 'create'])->name('count.create');
        Route::post('count', [StockCountController::class, 'store'])->name('count.store');

        Route::get('reports/{report?}', [StoreReportController::class, 'show'])->middleware('throttle:60,1')
            ->whereIn('report', array_keys(StoreReportService::REPORTS))->name('reports');
    });

    // Revenue: monthly collection returns, targets and performance (access checked in the controllers)
    Route::prefix('revenue')->name('revenue.')->group(function () {
        Route::get('/', [ReturnController::class, 'index'])->name('index');
        Route::post('returns', [ReturnController::class, 'store'])->name('returns.store');
        Route::get('returns/{revenueReturn}', [ReturnController::class, 'show'])->name('returns.show');
        Route::get('returns/{revenueReturn}/edit', [ReturnController::class, 'edit'])->name('returns.edit');
        Route::put('returns/{revenueReturn}', [ReturnController::class, 'update'])->name('returns.update');
        Route::post('returns/{revenueReturn}/submit', [ReturnController::class, 'submit'])->name('returns.submit');
        Route::post('returns/{revenueReturn}/verify', [ReturnController::class, 'verify'])->name('returns.verify');
        Route::post('returns/{revenueReturn}/query', [ReturnController::class, 'query'])->name('returns.query');
        Route::post('returns/{revenueReturn}/accept', [ReturnController::class, 'accept'])->name('returns.accept');
        Route::post('returns/{revenueReturn}/reopen', [ReturnController::class, 'reopen'])->name('returns.reopen');
        Route::get('returns/{revenueReturn}/pdf', [ReturnController::class, 'pdf'])->middleware('throttle:60,1')->name('returns.pdf');
        Route::get('returns/{revenueReturn}/attachments/{attachment}', [ReturnController::class, 'attachment'])->name('returns.attachment');

        Route::get('targets', [TargetController::class, 'index'])->name('targets.index');
        Route::put('targets', [TargetController::class, 'update'])->name('targets.update');
        Route::get('targets/import', [TargetController::class, 'importForm'])->name('targets.import');
        Route::get('targets/import/template', [TargetController::class, 'template'])->name('targets.template');
        Route::post('targets/import', [TargetController::class, 'import'])->middleware('throttle:10,1')->name('targets.import.store');

        Route::get('reports/{report?}', [RevenueReportController::class, 'show'])->middleware('throttle:60,1')
            ->whereIn('report', array_keys(RevenueReportService::REPORTS))->name('reports');

        Route::get('collections', [RevenueCollectionController::class, 'index'])->name('collections.index');
        Route::get('collections/import', [RevenueCollectionController::class, 'importForm'])->name('collections.import');
        Route::get('collections/template', [RevenueCollectionController::class, 'template'])->name('collections.template');
        Route::post('collections/import', [RevenueCollectionController::class, 'import'])->middleware('throttle:10,1')->name('collections.import.store');

        Route::get('remittances', [RemittanceController::class, 'index'])->name('remittances.index');
        Route::post('remittances', [RemittanceController::class, 'store'])->name('remittances.store');
        Route::delete('remittances/{remittance}', [RemittanceController::class, 'destroy'])->name('remittances.destroy');
        Route::post('remittances/schedule', [RemittanceController::class, 'prepare'])->name('remittances.prepare');
        Route::post('remittances/schedules/{schedule}/certify', [RemittanceController::class, 'certify'])->name('remittances.certify');
        Route::post('remittances/schedules/{schedule}/reopen', [RemittanceController::class, 'reopen'])->name('remittances.reopen');
        Route::post('remittances/schedules/{schedule}/sent', [RemittanceController::class, 'sent'])->name('remittances.sent');
        Route::post('remittances/schedules/{schedule}/acknowledged', [RemittanceController::class, 'acknowledged'])->name('remittances.acknowledged');
        Route::get('remittances/schedules/{schedule}/pdf', [RemittanceController::class, 'pdf'])->middleware('throttle:60,1')->name('remittances.pdf');

        Route::get('bank', [BankController::class, 'index'])->name('bank.index');
        Route::get('bank/import', [BankController::class, 'importForm'])->name('bank.import');
        Route::get('bank/template', [BankController::class, 'template'])->name('bank.template');
        Route::post('bank/import', [BankController::class, 'import'])->middleware('throttle:10,1')->name('bank.import.store');
        Route::post('bank/auto-match', [BankController::class, 'autoMatch'])->middleware('throttle:10,1')->name('bank.auto-match');
        Route::get('bank/lines/{line}', [BankController::class, 'show'])->name('bank.show');
        Route::post('bank/lines/{line}/match', [BankController::class, 'match'])->name('bank.match');
        Route::post('bank/lines/{line}/unmatch', [BankController::class, 'unmatch'])->name('bank.unmatch');
        Route::post('bank/lines/{line}/exclude', [BankController::class, 'exclude'])->name('bank.exclude');

        Route::get('setup', [RevenueSetupController::class, 'index'])->name('setup');
        Route::post('setup/tax-heads', [RevenueSetupController::class, 'storeHead'])->name('setup.heads.store');
        Route::put('setup/tax-heads/{taxHead}', [RevenueSetupController::class, 'updateHead'])->name('setup.heads.update');
        Route::post('setup/offices', [RevenueSetupController::class, 'storeCentre'])->name('setup.centres.store');
        Route::put('setup/offices/{centre}', [RevenueSetupController::class, 'updateCentre'])->name('setup.centres.update');
    });

    // Finance & Accounts: the budget, payment of approved vouchers, finance reports (access checked in the controllers)
    Route::prefix('finance')->name('finance.')->group(function () {
        Route::get('payments', [PaymentController::class, 'index'])->name('payments.index');
        Route::get('payments/new/{document}', [PaymentController::class, 'create'])->name('payments.create');
        Route::post('payments/new/{document}', [PaymentController::class, 'store'])->name('payments.store');
        Route::post('vouchers/{document}/close', [PaymentController::class, 'close'])->name('payments.close');
        Route::get('payments/{payment}', [PaymentController::class, 'show'])->name('payments.show');
        Route::get('payments/{payment}/pdf', [PaymentController::class, 'pdf'])->middleware('throttle:60,1')->name('payments.pdf');
        Route::get('payments/{payment}/attachments/{attachment}', [PaymentController::class, 'attachment'])->name('payments.attachment');
        Route::post('payments/{payment}/reverse', [PaymentController::class, 'reverse'])->name('payments.reverse');

        Route::get('budget', [BudgetController::class, 'index'])->name('budget.index');
        Route::post('budget/lines', [BudgetController::class, 'storeLine'])->name('budget.lines.store');
        Route::get('budget/import', [BudgetController::class, 'importForm'])->name('budget.import');
        Route::get('budget/import/template', [BudgetController::class, 'template'])->name('budget.template');
        Route::post('budget/import', [BudgetController::class, 'import'])->middleware('throttle:10,1')->name('budget.import.store');
        Route::get('budget/lines/{line}', [BudgetController::class, 'show'])->name('budget.show');
        Route::put('budget/lines/{line}', [BudgetController::class, 'updateLine'])->name('budget.lines.update');
        Route::put('budget/lines/{line}/allocation', [BudgetController::class, 'allocate'])->name('budget.allocate');
        Route::post('budget/lines/{line}/adjustments', [BudgetController::class, 'adjust'])->name('budget.adjust');

        Route::get('reports/{report?}', [FinanceReportController::class, 'show'])->middleware('throttle:60,1')
            ->whereIn('report', array_keys(FinanceReportService::REPORTS))->name('reports');
    });

    // Road Taxes
    Route::prefix('road-taxes')->name('road-taxes.')->group(function () {
        Route::get('vehicles', [VehicleController::class, 'index'])->name('vehicles.index');
        Route::get('vehicles/new', [VehicleController::class, 'create'])->name('vehicles.create');
        Route::post('vehicles', [VehicleController::class, 'store'])->name('vehicles.store');
        Route::get('vehicles/{vehicle}', [VehicleController::class, 'show'])->name('vehicles.show');
        Route::get('vehicles/{vehicle}/edit', [VehicleController::class, 'edit'])->name('vehicles.edit');
        Route::put('vehicles/{vehicle}', [VehicleController::class, 'update'])->name('vehicles.update');
        Route::post('vehicles/{vehicle}/papers', [VehicleController::class, 'paper'])->name('vehicles.papers');
        Route::post('vehicles/{vehicle}/status', [VehicleController::class, 'status'])->name('vehicles.status');

        Route::get('papers', [RoadPaperController::class, 'index'])->name('papers.index');
        Route::get('papers/licence', [RoadPaperController::class, 'createPerson'])->name('papers.person');
        Route::post('papers/licence', [RoadPaperController::class, 'storePerson'])->name('papers.person.store');
        Route::get('papers/import', [RoadPaperController::class, 'importForm'])->name('papers.import');
        Route::post('papers/import', [RoadPaperController::class, 'import'])->name('papers.import.store');
        Route::get('papers/template', [RoadPaperController::class, 'template'])->name('papers.template');
        Route::post('papers/{paper}/cancel', [RoadPaperController::class, 'cancel'])->name('papers.cancel');

        Route::get('plates', [PlateController::class, 'index'])->name('plates.index');
        Route::post('plates/batches', [PlateController::class, 'receive'])->name('plates.receive');
        Route::post('plates/send', [PlateController::class, 'send'])->name('plates.send');
        Route::post('plates/{plate}/write-off', [PlateController::class, 'writeOff'])->name('plates.write-off');

        Route::get('collections', [RoadCollectionController::class, 'index'])->name('collections.index');
        Route::post('collections/lodgements', [RoadCollectionController::class, 'store'])->name('collections.lodgements.store');
        Route::delete('collections/lodgements/{lodgement}', [RoadCollectionController::class, 'destroy'])->name('collections.lodgements.destroy');
        Route::post('collections/explain', [RoadCollectionController::class, 'explain'])->name('collections.explain');
        Route::get('collections/import', [RoadCollectionController::class, 'importForm'])->name('collections.import');
        Route::post('collections/import', [RoadCollectionController::class, 'import'])->name('collections.import.store');
        Route::get('collections/template', [RoadCollectionController::class, 'template'])->name('collections.template');

        Route::get('offences', [OffenceController::class, 'index'])->name('offences.index');
        Route::get('offences/new', [OffenceController::class, 'create'])->name('offences.create');
        Route::post('offences', [OffenceController::class, 'store'])->name('offences.store');
        Route::get('offences/{ticket}', [OffenceController::class, 'show'])->name('offences.show');
        Route::post('offences/{ticket}/pay', [OffenceController::class, 'pay'])->name('offences.pay');
        Route::post('offences/{ticket}/resolve', [OffenceController::class, 'resolve'])->name('offences.resolve');
        Route::post('offences/{ticket}/release', [OffenceController::class, 'release'])->name('offences.release');

        Route::get('agents', [RoadAgentController::class, 'index'])->name('agents.index');
        Route::post('agents', [RoadAgentController::class, 'store'])->name('agents.store');
        Route::get('agents/{agent}', [RoadAgentController::class, 'show'])->name('agents.show');
        Route::put('agents/{agent}', [RoadAgentController::class, 'update'])->name('agents.update');
        Route::post('commission', [RoadAgentController::class, 'generate'])->name('commission.generate');
        Route::post('commission/{statement}/approve', [RoadAgentController::class, 'approve'])->name('commission.approve');
        Route::post('commission/{statement}/paid', [RoadAgentController::class, 'paid'])->name('commission.paid');

        Route::get('fees', [RoadFeeController::class, 'index'])->name('fees.index');
        Route::post('fees', [RoadFeeController::class, 'store'])->name('fees.store');
        Route::put('fees/{fee}', [RoadFeeController::class, 'update'])->name('fees.update');
        Route::delete('fees/{fee}', [RoadFeeController::class, 'destroy'])->name('fees.destroy');
        Route::get('lists', [RoadListController::class, 'index'])->name('lists.index');
        Route::post('lists', [RoadListController::class, 'store'])->name('lists.store');
        Route::put('lists/{entry}', [RoadListController::class, 'update'])->name('lists.update');
        Route::delete('lists/{entry}', [RoadListController::class, 'destroy'])->name('lists.destroy');

        Route::get('reports/{report?}', [RoadTaxReportController::class, 'show'])->name('reports');
    });

    // Tax administration: taxpayers, assessments, objections, TCCs, refunds (access checked in the controllers and services)
    Route::prefix('tax-admin')->name('tax-admin.')->group(function () {
        Route::get('taxpayers', [TaxpayerController::class, 'index'])->name('taxpayers.index');
        Route::get('taxpayers/new', [TaxpayerController::class, 'create'])->name('taxpayers.create');
        Route::post('taxpayers', [TaxpayerController::class, 'store'])->name('taxpayers.store');
        Route::get('taxpayers/{taxpayer}', [TaxpayerController::class, 'show'])->name('taxpayers.show');
        Route::get('taxpayers/{taxpayer}/edit', [TaxpayerController::class, 'edit'])->name('taxpayers.edit');
        Route::put('taxpayers/{taxpayer}', [TaxpayerController::class, 'update'])->name('taxpayers.update');

        Route::get('assessments', [AssessmentController::class, 'index'])->name('assessments.index');
        Route::get('assessments/new', [AssessmentController::class, 'create'])->name('assessments.create');
        Route::post('assessments', [AssessmentController::class, 'store'])->name('assessments.store');
        Route::get('assessments/{assessment}', [AssessmentController::class, 'show'])->name('assessments.show');
        Route::get('assessments/{assessment}/edit', [AssessmentController::class, 'edit'])->name('assessments.edit');
        Route::put('assessments/{assessment}', [AssessmentController::class, 'update'])->name('assessments.update');
        Route::post('assessments/{assessment}/issue', [AssessmentController::class, 'issue'])->name('assessments.issue');
        Route::post('assessments/{assessment}/withdraw', [AssessmentController::class, 'withdraw'])->name('assessments.withdraw');
        Route::post('assessments/{assessment}/receipts', [AssessmentController::class, 'link'])->name('assessments.link');
        Route::delete('assessments/{assessment}/receipts/{receipt}', [AssessmentController::class, 'unlink'])->name('assessments.unlink');
        Route::get('assessments/{assessment}/notice', [AssessmentController::class, 'notice'])->middleware('throttle:60,1')->name('assessments.notice');
        Route::post('assessments/{assessment}/objections', [ObjectionController::class, 'store'])->name('objections.store');

        Route::get('objections', [ObjectionController::class, 'index'])->name('objections.index');
        Route::get('objections/{objection}', [ObjectionController::class, 'show'])->name('objections.show');
        Route::post('objections/{objection}/review', [ObjectionController::class, 'review'])->name('objections.review');
        Route::post('objections/{objection}/decide', [ObjectionController::class, 'decide'])->name('objections.decide');
        Route::post('objections/{objection}/withdraw', [ObjectionController::class, 'withdraw'])->name('objections.withdraw');
        Route::post('objections/{objection}/appeal', [ObjectionController::class, 'appeal'])->name('objections.appeal');

        Route::get('tcc', [TccController::class, 'index'])->name('tcc.index');
        Route::get('tcc/new', [TccController::class, 'create'])->name('tcc.create');
        Route::post('tcc', [TccController::class, 'store'])->name('tcc.store');
        Route::get('tcc/{tcc}', [TccController::class, 'show'])->name('tcc.show');
        Route::post('tcc/{tcc}/review', [TccController::class, 'review'])->name('tcc.review');
        Route::post('tcc/{tcc}/query', [TccController::class, 'query'])->name('tcc.query');
        Route::post('tcc/{tcc}/recommend', [TccController::class, 'recommend'])->name('tcc.recommend');
        Route::post('tcc/{tcc}/adjust', [TccController::class, 'adjust'])->name('tcc.adjust');
        Route::post('tcc/{tcc}/papers', [TccController::class, 'papers'])->name('tcc.papers');
        Route::get('tcc/{tcc}/papers/{attachment}', [TccController::class, 'attachment'])->name('tcc.attachment');
        Route::post('tcc/{tcc}/note', [TccController::class, 'note'])->name('tcc.note');
        Route::post('tcc/{tcc}/send', [TccController::class, 'send'])->name('tcc.send');
        Route::post('tcc/{tcc}/call-for', [TccController::class, 'callFor'])->name('tcc.call-for');
        Route::post('tcc/{tcc}/approve', [TccController::class, 'approve'])->name('tcc.approve');
        Route::post('tcc/{tcc}/send-back', [TccController::class, 'sendBack'])->name('tcc.send-back');
        Route::post('tcc/{tcc}/refuse', [TccController::class, 'refuse'])->name('tcc.refuse');
        Route::post('tcc/{tcc}/record', [TccController::class, 'record'])->name('tcc.record');

        Route::get('refunds', [RefundController::class, 'index'])->name('refunds.index');
        Route::get('refunds/new', [RefundController::class, 'create'])->name('refunds.create');
        Route::post('refunds', [RefundController::class, 'store'])->name('refunds.store');
        Route::get('refunds/{refund}', [RefundController::class, 'show'])->name('refunds.show');
        Route::post('refunds/{refund}/recommend', [RefundController::class, 'recommend'])->name('refunds.recommend');
        Route::post('refunds/{refund}/approve', [RefundController::class, 'approve'])->name('refunds.approve');
        Route::post('refunds/{refund}/reject', [RefundController::class, 'reject'])->name('refunds.reject');
        Route::post('refunds/{refund}/paid', [RefundController::class, 'pay'])->name('refunds.pay');

        Route::get('reports/{report?}', [TaxAdminReportController::class, 'show'])->middleware('throttle:60,1')
            ->whereIn('report', array_keys(TaxAdminReportService::REPORTS))->name('reports');
    });

    Route::prefix('taxpayer-service')->name('taxpayer-service.')->group(function () {
        Route::get('cases', [ServiceCaseController::class, 'index'])->name('cases.index');
        Route::get('cases/new', [ServiceCaseController::class, 'create'])->name('cases.create');
        Route::post('cases', [ServiceCaseController::class, 'store'])->name('cases.store');
        Route::get('cases/{case}', [ServiceCaseController::class, 'show'])->name('cases.show');
        Route::post('cases/{case}/assign', [ServiceCaseController::class, 'assign'])->name('cases.assign');
        Route::post('cases/{case}/notes', [ServiceCaseController::class, 'note'])->name('cases.note');
        Route::post('cases/{case}/resolve', [ServiceCaseController::class, 'resolve'])->name('cases.resolve');
        Route::post('cases/{case}/close', [ServiceCaseController::class, 'close'])->name('cases.close');
        Route::post('cases/{case}/reopen', [ServiceCaseController::class, 'reopen'])->name('cases.reopen');
        Route::get('cases/{case}/slip', [ServiceCaseController::class, 'slip'])->middleware('throttle:60,1')->name('cases.slip');

        Route::get('registrations', [TinRegistrationController::class, 'index'])->name('registrations.index');
        Route::get('registrations/new', [TinRegistrationController::class, 'create'])->name('registrations.create');
        Route::post('registrations', [TinRegistrationController::class, 'store'])->name('registrations.store');
        Route::get('registrations/{registration}', [TinRegistrationController::class, 'show'])->name('registrations.show');
        Route::post('registrations/{registration}/checks', [TinRegistrationController::class, 'checks'])->name('registrations.checks');
        Route::post('registrations/{registration}/query', [TinRegistrationController::class, 'query'])->name('registrations.query');
        Route::post('registrations/{registration}/submit', [TinRegistrationController::class, 'submit'])->name('registrations.submit');
        Route::post('registrations/{registration}/issue', [TinRegistrationController::class, 'issue'])->name('registrations.issue');
        Route::post('registrations/{registration}/reject', [TinRegistrationController::class, 'reject'])->name('registrations.reject');
        Route::post('registrations/{registration}/papers', [TinRegistrationController::class, 'papers'])->name('registrations.papers');
        Route::get('registrations/{registration}/papers/{attachment}', [TinRegistrationController::class, 'attachment'])->name('registrations.attachment');
        Route::get('registrations/{registration}/slip', [TinRegistrationController::class, 'slip'])->middleware('throttle:60,1')->name('registrations.slip');
        Route::get('registrations/{registration}/notice', [TinRegistrationController::class, 'notice'])->middleware('throttle:60,1')->name('registrations.notice');

        Route::get('outreach', [OutreachController::class, 'index'])->name('outreach.index');
        Route::get('outreach/new', [OutreachController::class, 'create'])->name('outreach.create');
        Route::post('outreach', [OutreachController::class, 'store'])->name('outreach.store');
        Route::get('outreach/{outreach}/edit', [OutreachController::class, 'edit'])->name('outreach.edit');
        Route::put('outreach/{outreach}', [OutreachController::class, 'update'])->name('outreach.update');
        Route::delete('outreach/{outreach}', [OutreachController::class, 'destroy'])->name('outreach.destroy');

        Route::get('reports/{report?}', [TaxpayerServiceReportController::class, 'show'])->middleware('throttle:60,1')
            ->whereIn('report', array_keys(TaxpayerServiceReportService::REPORTS))->name('reports');
    });

    Route::prefix('ict')->name('ict.')->group(function () {
        Route::get('help-desk', [IctTicketController::class, 'index'])->name('tickets.index');
        Route::get('help-desk/new', [IctTicketController::class, 'create'])->name('tickets.create');
        Route::post('help-desk', [IctTicketController::class, 'store'])->middleware('throttle:30,1')->name('tickets.store');
        Route::get('help-desk/{ticket}', [IctTicketController::class, 'show'])->name('tickets.show');
        Route::post('help-desk/{ticket}/assign', [IctTicketController::class, 'assign'])->name('tickets.assign');
        Route::post('help-desk/{ticket}/comments', [IctTicketController::class, 'comment'])->name('tickets.comment');
        Route::post('help-desk/{ticket}/priority', [IctTicketController::class, 'priority'])->name('tickets.priority');
        Route::post('help-desk/{ticket}/resolve', [IctTicketController::class, 'resolve'])->name('tickets.resolve');
        Route::post('help-desk/{ticket}/close', [IctTicketController::class, 'close'])->name('tickets.close');
        Route::post('help-desk/{ticket}/reopen', [IctTicketController::class, 'reopen'])->name('tickets.reopen');

        Route::get('my-equipment', [IctAssetController::class, 'mine'])->name('assets.mine');
        Route::get('assets', [IctAssetController::class, 'index'])->name('assets.index');
        Route::get('assets/new', [IctAssetController::class, 'create'])->name('assets.create');
        Route::post('assets', [IctAssetController::class, 'store'])->name('assets.store');
        Route::get('assets/{asset}', [IctAssetController::class, 'show'])->name('assets.show');
        Route::get('assets/{asset}/edit', [IctAssetController::class, 'edit'])->name('assets.edit');
        Route::put('assets/{asset}', [IctAssetController::class, 'update'])->name('assets.update');
        Route::post('assets/{asset}/assign', [IctAssetController::class, 'assign'])->name('assets.assign');
        Route::post('assets/{asset}/move', [IctAssetController::class, 'move'])->name('assets.move');
        Route::post('assets/{asset}/action', [IctAssetController::class, 'action'])->name('assets.action');
        Route::post('assets/{asset}/disposal/propose', [IctAssetController::class, 'proposeDisposal'])->name('assets.disposal.propose');
        Route::post('assets/{asset}/disposal/decide', [IctAssetController::class, 'decideDisposal'])->name('assets.disposal.decide');
        Route::post('assets/{asset}/dispose', [IctAssetController::class, 'dispose'])->name('assets.dispose');
        Route::get('assets/{asset}/handover', [IctAssetController::class, 'handover'])->middleware('throttle:60,1')->name('assets.handover');
        Route::post('assets/{asset}/maintenance', [MaintenanceController::class, 'storeIct'])->middleware('throttle:30,1')->name('assets.maintenance');
        Route::post('assets/{asset}/service-schedule', [MaintenanceController::class, 'scheduleIct'])->name('assets.schedule');
        Route::get('maintenance', [MaintenanceController::class, 'ict'])->name('maintenance');

        Route::get('licences', [LicenceController::class, 'index'])->name('licences.index');
        Route::get('licences/new', [LicenceController::class, 'create'])->name('licences.create');
        Route::post('licences', [LicenceController::class, 'store'])->name('licences.store');
        Route::get('licences/{licence}', [LicenceController::class, 'show'])->name('licences.show');
        Route::get('licences/{licence}/edit', [LicenceController::class, 'edit'])->name('licences.edit');
        Route::put('licences/{licence}', [LicenceController::class, 'update'])->name('licences.update');
        Route::post('licences/{licence}/renew', [LicenceController::class, 'renew'])->name('licences.renew');
        Route::post('licences/{licence}/lapse', [LicenceController::class, 'lapse'])->name('licences.lapse');
        Route::delete('licences/{licence}', [LicenceController::class, 'destroy'])->name('licences.destroy');

        Route::get('reports/{report?}', [IctReportController::class, 'show'])->middleware('throttle:60,1')
            ->whereIn('report', array_keys(IctReportService::REPORTS))->name('reports');
    });

    Route::prefix('transport')->name('transport.')->group(function () {
        Route::get('requests', [TripController::class, 'index'])->name('trips.index');
        Route::get('requests/new', [TripController::class, 'create'])->name('trips.create');
        Route::post('requests', [TripController::class, 'store'])->middleware('throttle:30,1')->name('trips.store');
        Route::get('requests/{trip}', [TripController::class, 'show'])->name('trips.show');
        Route::post('requests/{trip}/approve', [TripController::class, 'approve'])->name('trips.approve');
        Route::post('requests/{trip}/reject', [TripController::class, 'reject'])->name('trips.reject');
        Route::post('requests/{trip}/allocate', [TripController::class, 'allocate'])->name('trips.allocate');
        Route::post('requests/{trip}/complete', [TripController::class, 'complete'])->name('trips.complete');
        Route::post('requests/{trip}/cancel', [TripController::class, 'cancel'])->name('trips.cancel');
        Route::get('requests/{trip}/authority', [TripController::class, 'authority'])->middleware('throttle:60,1')->name('trips.authority');

        Route::get('fleet', [FleetController::class, 'index'])->name('fleet.index');
        Route::get('fleet/new', [FleetController::class, 'create'])->name('fleet.create');
        Route::post('fleet', [FleetController::class, 'store'])->name('fleet.store');
        Route::get('fleet/{vehicle}', [FleetController::class, 'show'])->name('fleet.show');
        Route::get('fleet/{vehicle}/edit', [FleetController::class, 'edit'])->name('fleet.edit');
        Route::put('fleet/{vehicle}', [FleetController::class, 'update'])->name('fleet.update');
        Route::post('fleet/{vehicle}/attach', [FleetController::class, 'attach'])->name('fleet.attach');
        Route::post('fleet/{vehicle}/papers', [FleetController::class, 'papers'])->name('fleet.papers');
        Route::post('fleet/{vehicle}/odometer', [FleetController::class, 'odometer'])->name('fleet.odometer');
        Route::post('fleet/{vehicle}/status', [FleetController::class, 'status'])->name('fleet.status');
        Route::post('fleet/{vehicle}/dispose', [FleetController::class, 'dispose'])->name('fleet.dispose');

        Route::get('drivers', [TransportDriverController::class, 'index'])->name('drivers.index');
        Route::post('drivers', [TransportDriverController::class, 'store'])->name('drivers.store');
        Route::put('drivers/{driver}', [TransportDriverController::class, 'update'])->name('drivers.update');

        Route::get('fuel', [FuelController::class, 'index'])->name('fuel.index');
        Route::post('fuel', [FuelController::class, 'store'])->name('fuel.store');
        Route::delete('fuel/{fill}', [FuelController::class, 'destroy'])->name('fuel.destroy');

        Route::get('maintenance', [TransportJobController::class, 'index'])->name('jobs.index');
        Route::post('maintenance', [TransportJobController::class, 'store'])->name('jobs.store');
        Route::get('maintenance/{job}', [TransportJobController::class, 'show'])->name('jobs.show');
        Route::post('maintenance/{job}/close', [TransportJobController::class, 'close'])->name('jobs.close');

        Route::get('reports/{report?}', [TransportReportController::class, 'show'])->middleware('throttle:60,1')
            ->whereIn('report', array_keys(TransportReportService::REPORTS))->name('reports');
    });

    Route::prefix('legal')->name('legal.')->group(function () {
        Route::get('advice', [LegalAdviceController::class, 'index'])->name('advice.index');
        Route::get('advice/new', [LegalAdviceController::class, 'create'])->name('advice.create');
        Route::post('advice', [LegalAdviceController::class, 'store'])->middleware('throttle:30,1')->name('advice.store');
        Route::get('advice/{advice}', [LegalAdviceController::class, 'show'])->name('advice.show');
        Route::post('advice/{advice}/assign', [LegalAdviceController::class, 'assign'])->name('advice.assign');
        Route::post('advice/{advice}/comment', [LegalAdviceController::class, 'comment'])->name('advice.comment');
        Route::post('advice/{advice}/answer', [LegalAdviceController::class, 'answer'])->name('advice.answer');
        Route::post('advice/{advice}/reopen', [LegalAdviceController::class, 'reopen'])->name('advice.reopen');
        Route::post('advice/{advice}/withdraw', [LegalAdviceController::class, 'withdraw'])->name('advice.withdraw');
        Route::get('advice/{advice}/pdf', [LegalAdviceController::class, 'pdf'])->middleware('throttle:60,1')->name('advice.pdf');
        Route::get('advice/{advice}/attachments/{attachment}', [LegalAdviceController::class, 'attachment'])->name('advice.attachment');

        Route::get('matters', [LegalMatterController::class, 'index'])->name('matters.index');
        Route::get('referrals', [LegalMatterController::class, 'referrals'])->name('referrals');
        Route::get('matters/new', [LegalMatterController::class, 'create'])->name('matters.create');
        Route::post('matters', [LegalMatterController::class, 'store'])->name('matters.store');
        Route::get('matters/{matter}', [LegalMatterController::class, 'show'])->name('matters.show');
        Route::get('matters/{matter}/edit', [LegalMatterController::class, 'edit'])->name('matters.edit');
        Route::put('matters/{matter}', [LegalMatterController::class, 'update'])->name('matters.update');
        Route::post('matters/{matter}/assign', [LegalMatterController::class, 'assign'])->name('matters.assign');
        Route::post('matters/{matter}/file', [LegalMatterController::class, 'file'])->name('matters.file');
        Route::post('matters/{matter}/hearings', [LegalMatterController::class, 'schedule'])->name('matters.schedule');
        Route::post('matters/{matter}/hearings/{hearing}/record', [LegalMatterController::class, 'record'])->name('matters.record');
        Route::post('matters/{matter}/hearings/{hearing}/move', [LegalMatterController::class, 'move'])->name('matters.move');
        Route::post('matters/{matter}/judgment', [LegalMatterController::class, 'judgment'])->name('matters.judgment');
        Route::post('matters/{matter}/appeal', [LegalMatterController::class, 'appeal'])->name('matters.appeal');
        Route::post('matters/{matter}/recovery', [LegalMatterController::class, 'recovery'])->name('matters.recovery');
        Route::post('matters/{matter}/note', [LegalMatterController::class, 'note'])->name('matters.note');
        Route::post('matters/{matter}/close', [LegalMatterController::class, 'close'])->name('matters.close');
        Route::post('matters/{matter}/reopen', [LegalMatterController::class, 'reopen'])->name('matters.reopen');
        Route::get('matters/{matter}/attachments/{attachment}', [LegalMatterController::class, 'attachment'])->name('matters.attachment');

        Route::get('agreements', [LegalAgreementController::class, 'index'])->name('agreements.index');
        Route::get('agreements/new', [LegalAgreementController::class, 'create'])->name('agreements.create');
        Route::post('agreements', [LegalAgreementController::class, 'store'])->name('agreements.store');
        Route::get('agreements/{agreement}', [LegalAgreementController::class, 'show'])->name('agreements.show');
        Route::get('agreements/{agreement}/edit', [LegalAgreementController::class, 'edit'])->name('agreements.edit');
        Route::put('agreements/{agreement}', [LegalAgreementController::class, 'update'])->name('agreements.update');
        Route::post('agreements/{agreement}/renew', [LegalAgreementController::class, 'renew'])->name('agreements.renew');
        Route::post('agreements/{agreement}/terminate', [LegalAgreementController::class, 'terminate'])->name('agreements.terminate');
        Route::post('agreements/{agreement}/note', [LegalAgreementController::class, 'note'])->name('agreements.note');
        Route::get('agreements/{agreement}/attachments/{attachment}', [LegalAgreementController::class, 'attachment'])->name('agreements.attachment');

        Route::get('reports/{report?}', [LegalReportController::class, 'show'])->middleware('throttle:60,1')
            ->whereIn('report', array_keys(LegalReportService::REPORTS))->name('reports');
    });

    Route::prefix('procurement')->name('procurement.')->group(function () {
        Route::get('requests', [PurchaseRequestController::class, 'index'])->name('requests.index');
        Route::get('requests/new', [PurchaseRequestController::class, 'create'])->name('requests.create');
        Route::post('requests', [PurchaseRequestController::class, 'store'])->middleware('throttle:30,1')->name('requests.store');
        Route::get('requests/{purchaseRequest}', [PurchaseRequestController::class, 'show'])->name('requests.show');
        Route::post('requests/{purchaseRequest}/recommend', [PurchaseRequestController::class, 'recommend'])->name('requests.recommend');
        Route::post('requests/{purchaseRequest}/approve', [PurchaseRequestController::class, 'approve'])->name('requests.approve');
        Route::post('requests/{purchaseRequest}/reject', [PurchaseRequestController::class, 'reject'])->name('requests.reject');
        Route::post('requests/{purchaseRequest}/cancel', [PurchaseRequestController::class, 'cancel'])->name('requests.cancel');
        Route::post('requests/{purchaseRequest}/comment', [PurchaseRequestController::class, 'comment'])->name('requests.comment');
        Route::post('requests/{purchaseRequest}/check', [PurchaseRequestController::class, 'check'])->name('requests.check');
        Route::post('requests/{purchaseRequest}/quotations', [PurchaseRequestController::class, 'storeQuotation'])->name('requests.quotations.store');
        Route::delete('requests/{purchaseRequest}/quotations/{quotation}', [PurchaseRequestController::class, 'destroyQuotation'])->name('requests.quotations.destroy');
        Route::post('requests/{purchaseRequest}/award', [PurchaseRequestController::class, 'award'])->name('requests.award');
        Route::get('requests/{purchaseRequest}/papers/{attachment}', [PurchaseRequestController::class, 'attachment'])->name('requests.attachment');

        Route::get('orders', [PurchaseOrderController::class, 'index'])->name('orders.index');
        Route::get('orders/{order}', [PurchaseOrderController::class, 'show'])->name('orders.show');
        Route::get('orders/{order}/pdf', [PurchaseOrderController::class, 'pdf'])->middleware('throttle:60,1')->name('orders.pdf');
        Route::post('orders/{order}/receive', [PurchaseOrderController::class, 'receive'])->name('orders.receive');
        Route::post('orders/{order}/certify', [PurchaseOrderController::class, 'certify'])->name('orders.certify');
        Route::post('orders/{order}/voucher', [PurchaseOrderController::class, 'voucher'])->name('orders.voucher');
        Route::post('orders/{order}/cancel', [PurchaseOrderController::class, 'cancel'])->name('orders.cancel');
        Route::post('orders/{order}/comment', [PurchaseOrderController::class, 'comment'])->name('orders.comment');
        Route::get('orders/{order}/papers/{attachment}', [PurchaseOrderController::class, 'attachment'])->name('orders.attachment');

        Route::get('suppliers', [SupplierController::class, 'index'])->name('suppliers.index');
        Route::get('suppliers/new', [SupplierController::class, 'create'])->name('suppliers.create');
        Route::post('suppliers', [SupplierController::class, 'store'])->name('suppliers.store');
        Route::get('suppliers/{supplier}', [SupplierController::class, 'show'])->name('suppliers.show');
        Route::get('suppliers/{supplier}/edit', [SupplierController::class, 'edit'])->name('suppliers.edit');
        Route::put('suppliers/{supplier}', [SupplierController::class, 'update'])->name('suppliers.update');
        Route::post('suppliers/{supplier}/status', [SupplierController::class, 'status'])->name('suppliers.status');
        Route::get('suppliers/{supplier}/papers/{attachment}', [SupplierController::class, 'attachment'])->name('suppliers.attachment');

        Route::get('assets', [FixedAssetController::class, 'index'])->name('assets.index');
        Route::get('assets/new', [FixedAssetController::class, 'create'])->name('assets.create');
        Route::post('assets', [FixedAssetController::class, 'store'])->name('assets.store');
        Route::get('assets/{asset}', [FixedAssetController::class, 'show'])->name('assets.show');
        Route::get('assets/{asset}/edit', [FixedAssetController::class, 'edit'])->name('assets.edit');
        Route::put('assets/{asset}', [FixedAssetController::class, 'update'])->name('assets.update');
        Route::post('assets/{asset}/maintenance', [MaintenanceController::class, 'storeFixed'])->middleware('throttle:30,1')->name('assets.maintenance');
        Route::post('assets/{asset}/service-schedule', [MaintenanceController::class, 'scheduleFixed'])->name('assets.schedule');
        Route::get('maintenance', [MaintenanceController::class, 'fixed'])->name('maintenance');
        Route::post('assets/{asset}/transfer', [FixedAssetController::class, 'transfer'])->name('assets.transfer');
        Route::post('assets/{asset}/repair', [FixedAssetController::class, 'repair'])->name('assets.repair');
        Route::post('assets/{asset}/disposal', [FixedAssetController::class, 'disposal'])->name('assets.disposal');
        Route::post('assets/{asset}/comment', [FixedAssetController::class, 'comment'])->name('assets.comment');
        Route::get('assets/{asset}/papers/{attachment}', [FixedAssetController::class, 'attachment'])->name('assets.attachment');

        Route::get('reports/{report?}', [ProcurementReportController::class, 'show'])->name('reports');
    });

    Route::get('maintenance/{entry}/papers/{attachment}', [MaintenanceController::class, 'attachment'])->name('maintenance.attachment');

    Route::prefix('working-papers')->name('working-papers.')->group(function () {
        Route::get('{paper}', [WorkingPaperController::class, 'show'])->name('show');
        Route::put('{paper}', [WorkingPaperController::class, 'update'])->name('update');
        Route::post('{paper}/submit', [WorkingPaperController::class, 'submit'])->name('submit');
        Route::post('{paper}/review', [WorkingPaperController::class, 'review'])->name('review');
        Route::get('{paper}/attachments/{attachment}', [WorkingPaperController::class, 'attachment'])->name('attachment');
    });

    Route::prefix('internal-audit')->name('internal-audit.')->group(function () {
        Route::get('programmes', [AuditProgrammeController::class, 'index'])->name('programmes.index');
        Route::post('programmes', [AuditProgrammeController::class, 'store'])->name('programmes.store');
        Route::get('programmes/{programme}', [AuditProgrammeController::class, 'show'])->name('programmes.show');
        Route::post('programmes/{programme}/submit', [AuditProgrammeController::class, 'submit'])->name('programmes.submit');
        Route::post('programmes/{programme}/decide', [AuditProgrammeController::class, 'decide'])->name('programmes.decide');
        Route::get('programmes/{programme}/pdf', [AuditProgrammeController::class, 'pdf'])->middleware('throttle:60,1')->name('programmes.pdf');

        Route::get('audits', [AuditEngagementController::class, 'index'])->name('engagements.index');
        Route::get('audits/new', [AuditEngagementController::class, 'create'])->name('engagements.create');
        Route::post('audits', [AuditEngagementController::class, 'store'])->name('engagements.store');
        Route::get('audits/{engagement}', [AuditEngagementController::class, 'show'])->name('engagements.show');
        Route::get('audits/{engagement}/edit', [AuditEngagementController::class, 'edit'])->name('engagements.edit');
        Route::put('audits/{engagement}', [AuditEngagementController::class, 'update'])->name('engagements.update');
        Route::post('audits/{engagement}/start', [AuditEngagementController::class, 'start'])->name('engagements.start');
        Route::post('audits/{engagement}/report', [AuditEngagementController::class, 'report'])->name('engagements.report');
        Route::post('audits/{engagement}/close', [AuditEngagementController::class, 'close'])->name('engagements.close');
        Route::post('audits/{engagement}/cancel', [AuditEngagementController::class, 'cancel'])->name('engagements.cancel');
        Route::get('audits/{engagement}/pdf', [AuditEngagementController::class, 'pdf'])->middleware('throttle:60,1')->name('engagements.pdf');
        Route::get('audits/{engagement}/attachments/{attachment}', [AuditEngagementController::class, 'attachment'])->name('engagements.attachment');

        Route::get('queries', [AuditQueryController::class, 'index'])->name('queries.index');
        Route::get('queries/new', [AuditQueryController::class, 'create'])->name('queries.create');
        Route::post('queries', [AuditQueryController::class, 'store'])->middleware('throttle:30,1')->name('queries.store');
        Route::get('queries/{query}', [AuditQueryController::class, 'show'])->name('queries.show');
        Route::post('queries/{query}/reply', [AuditQueryController::class, 'reply'])->name('queries.reply');
        Route::post('queries/{query}/comment', [AuditQueryController::class, 'comment'])->name('queries.comment');
        Route::post('queries/{query}/requery', [AuditQueryController::class, 'requery'])->name('queries.requery');
        Route::post('queries/{query}/escalate', [AuditQueryController::class, 'escalate'])->name('queries.escalate');
        Route::post('queries/{query}/close', [AuditQueryController::class, 'close'])->name('queries.close');
        Route::get('queries/{query}/pdf', [AuditQueryController::class, 'pdf'])->middleware('throttle:60,1')->name('queries.pdf');
        Route::get('queries/{query}/attachments/{attachment}', [AuditQueryController::class, 'attachment'])->name('queries.attachment');

        Route::get('findings', [InternalAuditFindingController::class, 'index'])->name('findings.index');
        Route::get('findings/new', [InternalAuditFindingController::class, 'create'])->name('findings.create');
        Route::post('findings', [InternalAuditFindingController::class, 'store'])->middleware('throttle:30,1')->name('findings.store');
        Route::get('findings/{finding}', [InternalAuditFindingController::class, 'show'])->name('findings.show');
        Route::post('findings/{finding}/respond', [InternalAuditFindingController::class, 'respond'])->name('findings.respond');
        Route::post('findings/{finding}/done', [InternalAuditFindingController::class, 'done'])->name('findings.done');
        Route::post('findings/{finding}/verify', [InternalAuditFindingController::class, 'verify'])->name('findings.verify');
        Route::post('findings/{finding}/accept-risk', [InternalAuditFindingController::class, 'acceptRisk'])->name('findings.accept-risk');
        Route::post('findings/{finding}/comment', [InternalAuditFindingController::class, 'comment'])->name('findings.comment');
        Route::get('findings/{finding}/attachments/{attachment}', [InternalAuditFindingController::class, 'attachment'])->name('findings.attachment');

        Route::get('risks', [AuditRiskController::class, 'index'])->name('risks.index');
        Route::get('risks/new', [AuditRiskController::class, 'create'])->name('risks.create');
        Route::post('risks', [AuditRiskController::class, 'store'])->middleware('throttle:30,1')->name('risks.store');
        Route::get('risks/{risk}', [AuditRiskController::class, 'show'])->name('risks.show');
        Route::get('risks/{risk}/edit', [AuditRiskController::class, 'edit'])->name('risks.edit');
        Route::put('risks/{risk}', [AuditRiskController::class, 'update'])->name('risks.update');
        Route::post('risks/{risk}/review', [AuditRiskController::class, 'review'])->name('risks.review');
        Route::post('risks/{risk}/progress', [AuditRiskController::class, 'progress'])->name('risks.progress');
        Route::post('risks/{risk}/close', [AuditRiskController::class, 'close'])->name('risks.close');
        Route::post('risks/{risk}/reopen', [AuditRiskController::class, 'reopen'])->name('risks.reopen');
        Route::post('audits/{engagement}/risks', [AuditRiskController::class, 'link'])->name('engagements.risks');
        Route::post('audits/{engagement}/papers', [WorkingPaperController::class, 'storeForEngagement'])->middleware('throttle:30,1')->name('engagements.papers.store');

        Route::get('vouchers', [VoucherCheckController::class, 'index'])->name('vouchers.index');
        Route::post('vouchers/{check}/pass', [VoucherCheckController::class, 'pass'])->name('vouchers.pass');
        Route::post('vouchers/{check}/query', [VoucherCheckController::class, 'query'])->name('vouchers.query');

        Route::get('reports/{report?}', [InternalAuditReportController::class, 'show'])->middleware('throttle:60,1')
            ->whereIn('report', array_keys(InternalAuditReportService::REPORTS))->name('reports');
    });

    Route::prefix('public-relations')->name('pr.')->group(function () {
        Route::get('requests', [PrRequestController::class, 'index'])->name('requests.index');
        Route::get('requests/new', [PrRequestController::class, 'create'])->name('requests.create');
        Route::post('requests', [PrRequestController::class, 'store'])->middleware('throttle:30,1')->name('requests.store');
        Route::get('requests/{prRequest}', [PrRequestController::class, 'show'])->name('requests.show');
        Route::post('requests/{prRequest}/take-up', [PrRequestController::class, 'takeUp'])->name('requests.take-up');
        Route::post('requests/{prRequest}/close', [PrRequestController::class, 'close'])->name('requests.close');
        Route::post('requests/{prRequest}/comment', [PrRequestController::class, 'comment'])->name('requests.comment');
        Route::get('requests/{prRequest}/papers/{attachment}', [PrRequestController::class, 'attachment'])->name('requests.attachment');

        Route::get('press-releases', [PressReleaseController::class, 'index'])->name('releases.index');
        Route::get('press-releases/new', [PressReleaseController::class, 'create'])->name('releases.create');
        Route::post('press-releases', [PressReleaseController::class, 'store'])->name('releases.store');
        Route::get('press-releases/{release}', [PressReleaseController::class, 'show'])->name('releases.show');
        Route::get('press-releases/{release}/edit', [PressReleaseController::class, 'edit'])->name('releases.edit');
        Route::put('press-releases/{release}', [PressReleaseController::class, 'update'])->name('releases.update');
        Route::post('press-releases/{release}/submit', [PressReleaseController::class, 'submit'])->name('releases.submit');
        Route::post('press-releases/{release}/decide', [PressReleaseController::class, 'decide'])->name('releases.decide');
        Route::post('press-releases/{release}/issue', [PressReleaseController::class, 'issue'])->name('releases.issue');
        Route::post('press-releases/{release}/withdraw', [PressReleaseController::class, 'withdraw'])->name('releases.withdraw');
        Route::post('press-releases/{release}/comment', [PressReleaseController::class, 'comment'])->name('releases.comment');
        Route::get('press-releases/{release}/pdf', [PressReleaseController::class, 'pdf'])->middleware('throttle:60,1')->name('releases.pdf');
        Route::get('press-releases/{release}/papers/{attachment}', [PressReleaseController::class, 'attachment'])->name('releases.attachment');

        Route::get('campaigns', [PrCampaignController::class, 'index'])->name('campaigns.index');
        Route::get('campaigns/new', [PrCampaignController::class, 'create'])->name('campaigns.create');
        Route::post('campaigns', [PrCampaignController::class, 'store'])->name('campaigns.store');
        Route::get('campaigns/{campaign}', [PrCampaignController::class, 'show'])->name('campaigns.show');
        Route::get('campaigns/{campaign}/edit', [PrCampaignController::class, 'edit'])->name('campaigns.edit');
        Route::put('campaigns/{campaign}', [PrCampaignController::class, 'update'])->name('campaigns.update');
        Route::post('campaigns/{campaign}/submit', [PrCampaignController::class, 'submit'])->name('campaigns.submit');
        Route::post('campaigns/{campaign}/decide', [PrCampaignController::class, 'decide'])->name('campaigns.decide');
        Route::post('campaigns/{campaign}/complete', [PrCampaignController::class, 'complete'])->name('campaigns.complete');
        Route::post('campaigns/{campaign}/cancel', [PrCampaignController::class, 'cancel'])->name('campaigns.cancel');
        Route::post('campaigns/{campaign}/comment', [PrCampaignController::class, 'comment'])->name('campaigns.comment');
        Route::get('campaigns/{campaign}/papers/{attachment}', [PrCampaignController::class, 'attachment'])->name('campaigns.attachment');

        Route::get('calendar', [PrCalendarController::class, 'index'])->name('calendar.index');
        Route::post('calendar', [PrCalendarController::class, 'store'])->name('calendar.store');
        Route::put('calendar/{item}', [PrCalendarController::class, 'update'])->name('calendar.update');
        Route::post('calendar/{item}/record', [PrCalendarController::class, 'record'])->name('calendar.record');

        Route::get('coverage', [PrCoverageController::class, 'index'])->name('coverage.index');
        Route::get('coverage/new', [PrCoverageController::class, 'create'])->name('coverage.create');
        Route::post('coverage', [PrCoverageController::class, 'store'])->name('coverage.store');
        Route::get('coverage/{coverage}', [PrCoverageController::class, 'show'])->name('coverage.show');
        Route::get('coverage/{coverage}/edit', [PrCoverageController::class, 'edit'])->name('coverage.edit');
        Route::put('coverage/{coverage}', [PrCoverageController::class, 'update'])->name('coverage.update');
        Route::post('coverage/{coverage}/respond', [PrCoverageController::class, 'respond'])->name('coverage.respond');
        Route::post('coverage/{coverage}/comment', [PrCoverageController::class, 'comment'])->name('coverage.comment');
        Route::get('coverage/{coverage}/papers/{attachment}', [PrCoverageController::class, 'attachment'])->name('coverage.attachment');

        Route::get('reports/{report?}', [PrReportController::class, 'pr'])->middleware('throttle:60,1')
            ->whereIn('report', array_keys(PrReportService::REPORTS))->name('reports');
    });

    Route::prefix('security')->name('security.')->group(function () {
        Route::get('gate', [GateController::class, 'index'])->name('gate.index');
        Route::post('gate', [GateController::class, 'store'])->name('gate.store');
        Route::post('gate/{entry}/out', [GateController::class, 'signOut'])->name('gate.out');

        Route::get('gate-passes', [GatePassController::class, 'index'])->name('passes.index');
        Route::get('gate-passes/new', [GatePassController::class, 'create'])->name('passes.create');
        Route::post('gate-passes', [GatePassController::class, 'store'])->middleware('throttle:30,1')->name('passes.store');
        Route::get('gate-passes/{pass}', [GatePassController::class, 'show'])->name('passes.show');
        Route::post('gate-passes/{pass}/decide', [GatePassController::class, 'decide'])->name('passes.decide');
        Route::post('gate-passes/{pass}/cancel', [GatePassController::class, 'cancel'])->name('passes.cancel');
        Route::post('gate-passes/{pass}/out', [GatePassController::class, 'out'])->name('passes.out');
        Route::post('gate-passes/{pass}/returned', [GatePassController::class, 'returned'])->name('passes.returned');
        Route::get('gate-passes/{pass}/pdf', [GatePassController::class, 'pdf'])->middleware('throttle:60,1')->name('passes.pdf');

        Route::get('incidents', [SecurityIncidentController::class, 'index'])->name('incidents.index');
        Route::get('incidents/new', [SecurityIncidentController::class, 'create'])->name('incidents.create');
        Route::post('incidents', [SecurityIncidentController::class, 'store'])->middleware('throttle:30,1')->name('incidents.store');
        Route::get('incidents/{incident}', [SecurityIncidentController::class, 'show'])->name('incidents.show');
        Route::post('incidents/{incident}/assign', [SecurityIncidentController::class, 'assign'])->name('incidents.assign');
        Route::post('incidents/{incident}/comment', [SecurityIncidentController::class, 'comment'])->name('incidents.comment');
        Route::post('incidents/{incident}/police', [SecurityIncidentController::class, 'police'])->name('incidents.police');
        Route::post('incidents/{incident}/close', [SecurityIncidentController::class, 'close'])->name('incidents.close');
        Route::post('incidents/{incident}/reopen', [SecurityIncidentController::class, 'reopen'])->name('incidents.reopen');
        Route::get('incidents/{incident}/pdf', [SecurityIncidentController::class, 'pdf'])->middleware('throttle:60,1')->name('incidents.pdf');
        Route::get('incidents/{incident}/papers/{attachment}', [SecurityIncidentController::class, 'attachment'])->name('incidents.attachment');

        Route::get('keys', [SecurityKeyController::class, 'index'])->name('keys.index');
        Route::post('keys', [SecurityKeyController::class, 'store'])->name('keys.store');
        Route::put('keys/{key}', [SecurityKeyController::class, 'update'])->name('keys.update');
        Route::post('keys/{key}/issue', [SecurityKeyController::class, 'issue'])->name('keys.issue');
        Route::post('key-issues/{issue}/returned', [SecurityKeyController::class, 'returned'])->name('keys.returned');
        Route::post('key-issues/{issue}/lost', [SecurityKeyController::class, 'lost'])->name('keys.lost');

        Route::get('reports/{report?}', [PrReportController::class, 'security'])->middleware('throttle:60,1')
            ->whereIn('report', array_keys(SecurityReportService::REPORTS))->name('reports');
    });

    // Non-Tax Revenue: the register of MDAs, their returns and follow-up (access checked in the controllers)
    Route::prefix('non-tax-revenue')->name('ntr.')->group(function () {
        Route::get('mdas', [NtrMdaController::class, 'index'])->name('mdas.index');
        Route::get('mdas/create', [NtrMdaController::class, 'create'])->name('mdas.create');
        Route::post('mdas', [NtrMdaController::class, 'store'])->name('mdas.store');
        Route::get('mdas/{mda}', [NtrMdaController::class, 'show'])->name('mdas.show');
        Route::get('mdas/{mda}/edit', [NtrMdaController::class, 'edit'])->name('mdas.edit');
        Route::put('mdas/{mda}', [NtrMdaController::class, 'update'])->name('mdas.update');
        Route::post('mdas/{mda}/returns', [NtrReturnController::class, 'store'])->name('returns.store');
        Route::post('mdas/{mda}/follow-ups', [NtrFollowUpController::class, 'store'])->name('follow-ups.store');
        Route::post('mdas/{mda}/reminder', [NtrFollowUpController::class, 'reminder'])->name('follow-ups.reminder');

        Route::get('returns', [NtrReturnController::class, 'index'])->name('returns.index');
        Route::post('returns/{return}/accept', [NtrReturnController::class, 'accept'])->name('returns.accept');
        Route::post('returns/{return}/query', [NtrReturnController::class, 'query'])->name('returns.query');
        Route::put('returns/{return}', [NtrReturnController::class, 'update'])->name('returns.update');
        Route::get('returns/{return}/papers/{attachment}', [NtrReturnController::class, 'attachment'])->name('returns.attachment');

        Route::get('follow-ups', [NtrFollowUpController::class, 'index'])->name('follow-ups.index');
        Route::get('follow-ups/{followUp}/letter', [NtrFollowUpController::class, 'pdf'])->name('follow-ups.pdf');
        Route::post('follow-ups/{followUp}/done', [NtrFollowUpController::class, 'close'])->name('follow-ups.close');
        Route::get('follow-ups/{followUp}/papers/{attachment}', [NtrFollowUpController::class, 'attachment'])->name('follow-ups.attachment');

        Route::get('reports/{report?}', [PlanningReportController::class, 'ntr'])->middleware('throttle:60,1')
            ->whereIn('report', array_keys(NtrReportService::REPORTS))->name('reports');
    });

    // Planning, Research & Statistics: the annual plan and requests for data; the EC's figures
    Route::get('figures', PlanningFiguresController::class)->middleware('throttle:60,1')->name('figures');
    Route::prefix('planning')->name('planning.')->group(function () {
        Route::get('plans', [AnnualPlanController::class, 'index'])->name('plans.index');
        Route::post('plans', [AnnualPlanController::class, 'store'])->name('plans.store');
        Route::get('plans/{plan}', [AnnualPlanController::class, 'show'])->name('plans.show');
        Route::put('plans/{plan}', [AnnualPlanController::class, 'update'])->name('plans.update');
        Route::post('plans/{plan}/submit', [AnnualPlanController::class, 'submit'])->name('plans.submit');
        Route::post('plans/{plan}/decide', [AnnualPlanController::class, 'decide'])->name('plans.decide');
        Route::get('plans/{plan}/pdf', [AnnualPlanController::class, 'pdf'])->name('plans.pdf');
        Route::post('plans/{plan}/activities', [AnnualPlanController::class, 'storeActivity'])->name('activities.store');
        Route::put('activities/{activity}', [AnnualPlanController::class, 'updateActivity'])->name('activities.update');
        Route::delete('activities/{activity}', [AnnualPlanController::class, 'destroyActivity'])->name('activities.destroy');
        Route::post('activities/{activity}/progress', [AnnualPlanController::class, 'progress'])->name('activities.progress');
        Route::get('progress/{update}/papers/{attachment}', [AnnualPlanController::class, 'attachment'])->name('progress.attachment');

        Route::get('data-requests', [DataRequestController::class, 'index'])->name('requests.index');
        Route::get('data-requests/new', [DataRequestController::class, 'create'])->name('requests.create');
        Route::post('data-requests', [DataRequestController::class, 'store'])->name('requests.store');
        Route::get('data-requests/{dataRequest}', [DataRequestController::class, 'show'])->name('requests.show');
        Route::post('data-requests/{dataRequest}/assign', [DataRequestController::class, 'assign'])->name('requests.assign');
        Route::post('data-requests/{dataRequest}/submit', [DataRequestController::class, 'submit'])->name('requests.submit');
        Route::post('data-requests/{dataRequest}/decide', [DataRequestController::class, 'decide'])->name('requests.decide');
        Route::post('data-requests/{dataRequest}/close', [DataRequestController::class, 'close'])->name('requests.close');
        Route::post('data-requests/{dataRequest}/comment', [DataRequestController::class, 'comment'])->name('requests.comment');
        Route::get('data-requests/{dataRequest}/papers/{attachment}', [DataRequestController::class, 'attachment'])->name('requests.attachment');

        Route::get('kpis', [KpiController::class, 'index'])->name('kpis.index');
        Route::get('kpis/new', [KpiController::class, 'create'])->name('kpis.create');
        Route::post('kpis', [KpiController::class, 'store'])->name('kpis.store');
        Route::get('kpis/{kpi}', [KpiController::class, 'show'])->name('kpis.show');
        Route::get('kpis/{kpi}/edit', [KpiController::class, 'edit'])->name('kpis.edit');
        Route::put('kpis/{kpi}', [KpiController::class, 'update'])->name('kpis.update');
        Route::post('kpis/{kpi}/readings', [KpiController::class, 'record'])->middleware('throttle:60,1')->name('kpis.record');

        Route::get('research', [ResearchController::class, 'index'])->name('research.index');
        Route::get('research/new', [ResearchController::class, 'create'])->name('research.create');
        Route::post('research', [ResearchController::class, 'store'])->name('research.store');
        Route::get('research/{project}', [ResearchController::class, 'show'])->name('research.show');
        Route::get('research/{project}/edit', [ResearchController::class, 'edit'])->name('research.edit');
        Route::put('research/{project}', [ResearchController::class, 'update'])->name('research.update');
        Route::post('research/{project}/decide', [ResearchController::class, 'decide'])->name('research.decide');
        Route::post('research/{project}/start', [ResearchController::class, 'start'])->name('research.start');
        Route::post('research/{project}/report', [ResearchController::class, 'report'])->name('research.report');
        Route::post('research/{project}/review', [ResearchController::class, 'review'])->name('research.review');
        Route::post('research/{project}/cancel', [ResearchController::class, 'cancel'])->name('research.cancel');
        Route::post('research/{project}/comment', [ResearchController::class, 'comment'])->name('research.comment');
        Route::get('research/{project}/papers/{attachment}', [ResearchController::class, 'attachment'])->name('research.attachment');

        Route::get('forecasts', [ForecastController::class, 'index'])->name('forecasts.index');
        Route::post('forecasts', [ForecastController::class, 'store'])->name('forecasts.store');
        Route::get('forecasts/{forecast}', [ForecastController::class, 'show'])->name('forecasts.show');
        Route::put('forecasts/{forecast}', [ForecastController::class, 'update'])->name('forecasts.update');
        Route::post('forecasts/{forecast}/submit', [ForecastController::class, 'submit'])->name('forecasts.submit');
        Route::post('forecasts/{forecast}/decide', [ForecastController::class, 'decide'])->name('forecasts.decide');
        Route::post('forecasts/{forecast}/comment', [ForecastController::class, 'comment'])->name('forecasts.comment');

        Route::get('reports/{report?}', [PlanningReportController::class, 'planning'])->middleware('throttle:60,1')
            ->whereIn('report', array_keys(PlanningReportService::REPORTS))->name('reports');
    });

    Route::prefix('correspondence')->name('correspondence.')->group(function () {
        Route::get('/', [ReplyController::class, 'index'])->name('index');
        Route::get('reports/{report?}', [ReplyReportController::class, 'show'])->name('reports');
        Route::post('letters/{document}/follow-up', [ReplyController::class, 'store'])->name('store');
        Route::post('{tracker}/chase', [ReplyController::class, 'chase'])->name('chase');
        Route::post('{tracker}/note', [ReplyController::class, 'note'])->name('note');
        Route::post('{tracker}/due', [ReplyController::class, 'due'])->name('due');
        Route::post('{tracker}/reassign', [ReplyController::class, 'reassign'])->name('reassign');
        Route::post('{tracker}/attach', [ReplyController::class, 'attach'])->name('attach');
        Route::post('{tracker}/close', [ReplyController::class, 'close'])->name('close');
        Route::post('{tracker}/reopen', [ReplyController::class, 'reopen'])->name('reopen');
    });

    Route::prefix('diary')->name('diary.')->group(function () {
        Route::get('/', [DiaryController::class, 'index'])->name('index');
        Route::get('mine', [DiaryController::class, 'mine'])->name('mine');
        Route::get('new', [DiaryController::class, 'create'])->name('create');
        Route::post('/', [DiaryController::class, 'store'])->name('store');
        Route::get('programme', [DiaryController::class, 'programme'])->middleware('throttle:60,1')->name('programme');
        Route::get('reports/{report?}', [DiaryReportController::class, 'show'])->middleware('throttle:60,1')
            ->whereIn('report', array_keys(DiaryReportService::REPORTS))->name('reports');
        Route::get('entries/{entry}', [DiaryController::class, 'show'])->name('entries.show');
        Route::get('entries/{entry}/edit', [DiaryController::class, 'edit'])->name('entries.edit');
        Route::put('entries/{entry}', [DiaryController::class, 'update'])->name('entries.update');
        Route::post('entries/{entry}/held', [DiaryController::class, 'held'])->name('entries.held');
        Route::post('entries/{entry}/cancel', [DiaryController::class, 'cancel'])->name('entries.cancel');
        Route::get('requests', [AppointmentRequestController::class, 'index'])->name('requests.index');
        Route::post('requests', [AppointmentRequestController::class, 'store'])->middleware('throttle:20,1')->name('requests.store');
        Route::post('requests/{appointmentRequest}/book', [AppointmentRequestController::class, 'book'])->name('requests.book');
        Route::post('requests/{appointmentRequest}/decline', [AppointmentRequestController::class, 'decline'])->name('requests.decline');
        Route::post('requests/{appointmentRequest}/withdraw', [AppointmentRequestController::class, 'withdraw'])->name('requests.withdraw');
        Route::get('visitors', [VisitorController::class, 'index'])->name('visitors.index');
        Route::post('visitors', [VisitorController::class, 'store'])->name('visitors.store');
        Route::post('visitors/{visitor}/outcome', [VisitorController::class, 'outcome'])->name('visitors.outcome');
        Route::post('visitors/{visitor}/out', [VisitorController::class, 'signOut'])->name('visitors.out');
        Route::get('front-desk', [FrontDeskController::class, 'index'])->name('front-desk');
        Route::post('front-desk', [FrontDeskController::class, 'store'])->middleware('throttle:60,1')->name('front-desk.store');
    });

    Route::prefix('travel')->name('travel.')->group(function () {
        Route::get('/', [TravelController::class, 'index'])->name('index');
        Route::get('new', [TravelController::class, 'create'])->name('create');
        Route::post('/', [TravelController::class, 'store'])->middleware('throttle:20,1')->name('store');
        Route::get('rates', [TravelRateController::class, 'index'])->name('rates.index');
        Route::post('rates', [TravelRateController::class, 'store'])->name('rates.store');
        Route::put('settings', [TravelRateController::class, 'settings'])->name('settings.update');
        Route::put('rates/{rate}', [TravelRateController::class, 'update'])->name('rates.update');
        Route::delete('rates/{rate}', [TravelRateController::class, 'destroy'])->name('rates.destroy');
        Route::post('day-bands', [TravelDayRuleController::class, 'storeBand'])->name('day-bands.store');
        Route::put('day-bands/{band}', [TravelDayRuleController::class, 'updateBand'])->name('day-bands.update');
        Route::delete('day-bands/{band}', [TravelDayRuleController::class, 'destroyBand'])->name('day-bands.destroy');
        Route::post('reasons', [TravelDayRuleController::class, 'storeReason'])->name('reasons.store');
        Route::put('reasons/{reason}', [TravelDayRuleController::class, 'updateReason'])->name('reasons.update');
        Route::get('reports/{report?}', [TravelReportController::class, 'show'])->middleware('throttle:60,1')
            ->whereIn('report', array_keys(TravelReportService::REPORTS))->name('reports');
        Route::get('{travel}', [TravelController::class, 'show'])->whereNumber('travel')->name('show');
        Route::post('{travel}/recommend', [TravelController::class, 'recommend'])->name('recommend');
        Route::post('{travel}/approve', [TravelController::class, 'approve'])->name('approve');
        Route::post('{travel}/reject', [TravelController::class, 'reject'])->name('reject');
        Route::post('{travel}/cancel', [TravelController::class, 'cancel'])->name('cancel');
        Route::post('{travel}/advance', [TravelController::class, 'advance'])->name('advance');
        Route::post('{travel}/retire', [TravelController::class, 'retire'])->middleware('throttle:20,1')->name('retire');
        Route::post('{travel}/query', [TravelController::class, 'query'])->name('query');
        Route::post('{travel}/settle', [TravelController::class, 'settle'])->name('settle');
        Route::get('{travel}/approval', [TravelController::class, 'approval'])->middleware('throttle:60,1')->name('approval');
        Route::get('{travel}/statement', [TravelController::class, 'statement'])->middleware('throttle:60,1')->name('statement');
        Route::get('{travel}/papers/{attachment}', [TravelController::class, 'attachment'])->middleware('throttle:60,1')->name('attachment');
    });

    Route::prefix('meetings')->name('meetings.')->group(function () {
        Route::get('committees', [CommitteeController::class, 'index'])->name('committees.index');
        Route::get('committees/new', [CommitteeController::class, 'create'])->name('committees.create');
        Route::post('committees', [CommitteeController::class, 'store'])->name('committees.store');
        Route::get('committees/{committee}/edit', [CommitteeController::class, 'edit'])->name('committees.edit');
        Route::put('committees/{committee}', [CommitteeController::class, 'update'])->name('committees.update');

        Route::get('actions', [MeetingActionController::class, 'index'])->name('actions.index');
        Route::get('actions/{action}', [MeetingActionController::class, 'show'])->name('actions.show');
        Route::post('actions/{action}/progress', [MeetingActionController::class, 'progress'])->name('actions.progress');
        Route::post('actions/{action}/done', [MeetingActionController::class, 'done'])->name('actions.done');
        Route::post('actions/{action}/reopen', [MeetingActionController::class, 'reopen'])->name('actions.reopen');
        Route::post('actions/{action}/reassign', [MeetingActionController::class, 'reassign'])->name('actions.reassign');

        Route::get('reports/{report?}', [MeetingReportController::class, 'show'])->middleware('throttle:60,1')
            ->whereIn('report', array_keys(MeetingReportService::REPORTS))->name('reports');

        Route::get('/', [MeetingController::class, 'index'])->name('index');
        Route::get('new', [MeetingController::class, 'create'])->name('create');
        Route::post('/', [MeetingController::class, 'store'])->name('store');
        Route::get('{meeting}', [MeetingController::class, 'show'])->whereNumber('meeting')->name('show');
        Route::get('{meeting}/edit', [MeetingController::class, 'edit'])->name('edit');
        Route::put('{meeting}', [MeetingController::class, 'update'])->name('update');
        Route::post('{meeting}/notice', [MeetingController::class, 'notice'])->name('notice');
        Route::post('{meeting}/cancel', [MeetingController::class, 'cancel'])->name('cancel');
        Route::post('{meeting}/held', [MeetingController::class, 'held'])->name('held');
        Route::post('{meeting}/attendance', [MeetingController::class, 'attendance'])->name('attendance');
        Route::post('{meeting}/invite', [MeetingController::class, 'invite'])->name('invite');
        Route::post('{meeting}/minutes', [MeetingController::class, 'minutes'])->name('minutes');
        Route::post('{meeting}/send', [MeetingController::class, 'send'])->name('send');
        Route::post('{meeting}/return', [MeetingController::class, 'returnMinutes'])->name('return');
        Route::post('{meeting}/approve', [MeetingController::class, 'approve'])->name('approve');
        Route::post('{meeting}/items', [MeetingController::class, 'storeItem'])->middleware('throttle:30,1')->name('items.store');
        Route::put('{meeting}/items/{item}', [MeetingController::class, 'updateItem'])->name('items.update');
        Route::post('{meeting}/items/{item}/decide', [MeetingController::class, 'decideItem'])->name('items.decide');
        Route::delete('{meeting}/items/{item}', [MeetingController::class, 'destroyItem'])->name('items.destroy');
        Route::post('{meeting}/items/{item}/papers', [MeetingController::class, 'itemPapers'])->name('items.papers');
        Route::get('{meeting}/items/{item}/papers/{attachment}', [MeetingController::class, 'attachment'])->name('items.attachment');
        Route::post('{meeting}/actions', [MeetingController::class, 'storeAction'])->name('actions.store');
        Route::delete('{meeting}/actions/{action}', [MeetingController::class, 'destroyAction'])->name('actions.destroy');
        Route::get('{meeting}/notice.pdf', [MeetingController::class, 'noticePdf'])->middleware('throttle:60,1')->name('notice-pdf');
        Route::get('{meeting}/minutes.pdf', [MeetingController::class, 'minutesPdf'])->middleware('throttle:60,1')->name('minutes-pdf');
    });

    Route::prefix('tax-audit')->name('tax-audit.')->group(function () {
        Route::get('plans', [AuditPlanController::class, 'index'])->name('plans.index');
        Route::post('plans', [AuditPlanController::class, 'store'])->name('plans.store');
        Route::get('plans/{plan}', [AuditPlanController::class, 'show'])->name('plans.show');
        Route::put('plans/{plan}', [AuditPlanController::class, 'update'])->name('plans.update');
        Route::post('plans/{plan}/submit', [AuditPlanController::class, 'submit'])->name('plans.submit');
        Route::post('plans/{plan}/decide', [AuditPlanController::class, 'decide'])->name('plans.decide');

        Route::get('cases', [AuditCaseController::class, 'index'])->name('cases.index');
        Route::get('cases/new', [AuditCaseController::class, 'create'])->name('cases.create');
        Route::post('cases', [AuditCaseController::class, 'store'])->name('cases.store');
        Route::get('cases/{case}', [AuditCaseController::class, 'show'])->name('cases.show');
        Route::get('cases/{case}/edit', [AuditCaseController::class, 'edit'])->name('cases.edit');
        Route::put('cases/{case}', [AuditCaseController::class, 'update'])->name('cases.update');
        Route::post('cases/{case}/team', [AuditCaseController::class, 'team'])->name('cases.team');
        Route::post('cases/{case}/notice', [AuditCaseController::class, 'notice'])->name('cases.notice');
        Route::post('cases/{case}/start', [AuditCaseController::class, 'start'])->name('cases.start');
        Route::post('cases/{case}/documents', [AuditCaseController::class, 'requestDocuments'])->name('cases.documents');
        Route::post('cases/{case}/documents/{document}/received', [AuditCaseController::class, 'receiveDocument'])->name('cases.documents.received');
        Route::post('cases/{case}/findings', [AuditCaseController::class, 'storeFinding'])->name('cases.findings.store');
        Route::put('cases/{case}/findings/{finding}', [AuditCaseController::class, 'updateFinding'])->name('cases.findings.update');
        Route::delete('cases/{case}/findings/{finding}', [AuditCaseController::class, 'destroyFinding'])->name('cases.findings.destroy');
        Route::post('cases/{case}/issue-findings', [AuditCaseController::class, 'issueFindings'])->name('cases.issue-findings');
        Route::post('cases/{case}/response', [AuditCaseController::class, 'response'])->name('cases.response');
        Route::post('cases/{case}/instalments', [AuditCaseController::class, 'instalments'])->name('cases.instalments');
        Route::post('cases/{case}/collections', [AuditCaseController::class, 'collection'])->name('cases.collections');
        Route::post('cases/{case}/legal', [AuditCaseController::class, 'legal'])->name('cases.legal');
        Route::post('cases/{case}/close', [AuditCaseController::class, 'close'])->name('cases.close');
        Route::post('cases/{case}/reopen', [AuditCaseController::class, 'reopen'])->name('cases.reopen');
        Route::post('cases/{case}/events', [AuditCaseController::class, 'event'])->name('cases.events');
        Route::post('cases/{case}/papers', [WorkingPaperController::class, 'storeForCase'])->middleware('throttle:30,1')->name('cases.papers.store');
        Route::get('cases/{case}/letters/{kind}', [AuditCaseController::class, 'letter'])->middleware('throttle:60,1')->whereIn('kind', ['notice', 'findings'])->name('cases.letter');
        Route::get('cases/{case}/attachments/{attachment}', [AuditCaseController::class, 'attachment'])->name('cases.attachment');

        Route::get('enforcement', [EnforcementController::class, 'index'])->name('enforcement.index');
        Route::get('enforcement/new', [EnforcementController::class, 'create'])->name('enforcement.create');
        Route::post('enforcement', [EnforcementController::class, 'store'])->name('enforcement.store');
        Route::get('enforcement/{case}', [EnforcementController::class, 'show'])->name('enforcement.show');
        Route::post('enforcement/{case}/steps', [EnforcementController::class, 'step'])->name('enforcement.steps');
        Route::post('enforcement/{case}/resolve', [EnforcementController::class, 'resolve'])->name('enforcement.resolve');
        Route::get('enforcement/{case}/demand-notice', [EnforcementController::class, 'demand'])->middleware('throttle:60,1')->name('enforcement.demand');
        Route::get('enforcement/{case}/attachments/{attachment}', [EnforcementController::class, 'attachment'])->name('enforcement.attachment');

        Route::get('employers', [EmployerReturnController::class, 'index'])->name('employers.index');
        Route::post('employers', [EmployerReturnController::class, 'store'])->name('employers.store');
        Route::get('employers/import', [EmployerReturnController::class, 'importForm'])->name('employers.import');
        Route::post('employers/import', [EmployerReturnController::class, 'import'])->name('employers.import.store');
        Route::get('employers/template', [EmployerReturnController::class, 'template'])->name('employers.template');
        Route::post('employers/copy', [EmployerReturnController::class, 'copy'])->name('employers.copy');
        Route::post('employers/remind', [EmployerReturnController::class, 'remind'])->middleware('throttle:20,1')->name('employers.remind');
        Route::put('employers/{employerReturn}', [EmployerReturnController::class, 'update'])->name('employers.update');

        Route::get('reports/{report?}', [TaxAuditReportController::class, 'show'])->middleware('throttle:60,1')
            ->whereIn('report', array_keys(TaxAuditReportService::REPORTS))->name('reports');
    });

    Route::prefix('admin')->name('admin.')->group(function () {
        Route::middleware('permission:'.Roles::MANAGE_USERS)->group(function () {
            Route::get('accounts', [AccountController::class, 'index'])->name('accounts.index');
            Route::post('accounts', [AccountController::class, 'store'])->name('accounts.store');
            Route::post('users/{user}/link-staff', [UserController::class, 'linkStaff'])->name('users.link-staff');
            Route::patch('users/{user}/toggle-active', [UserController::class, 'toggleActive'])->name('users.toggle-active');
            Route::post('users/{user}/reset-password', [UserController::class, 'resetPassword'])->name('users.reset-password');
            Route::post('users/{user}/reset-two-factor', [TwoFactorController::class, 'reset'])->name('users.reset-two-factor');
            Route::resource('users', UserController::class)->except(['destroy']);
        });

        Route::middleware('permission:'.Roles::MANAGE_ORG)->group(function () {
            Route::resource('executive-directorates', ExecutiveDirectorateController::class)->except(['show']);
            Route::resource('directorates', DirectorateController::class)->except(['show']);
            Route::get('structure/import', [StructureImportController::class, 'create'])->name('structure.import');
            Route::post('structure/import', [StructureImportController::class, 'store'])->name('structure.import.store');
            Route::get('structure/export', [StructureImportController::class, 'export'])->name('structure.export');
            Route::resource('departments', DepartmentController::class)->except(['show']);
        });

        Route::middleware('permission:'.Roles::MANAGE_DELEGATIONS)->group(function () {
            Route::get('delegations', [DelegationController::class, 'index'])->name('delegations.index');
            Route::get('delegations/create', [DelegationController::class, 'create'])->name('delegations.create');
            Route::post('delegations', [DelegationController::class, 'store'])->name('delegations.store');
            Route::patch('delegations/{delegation}/revoke', [DelegationController::class, 'revoke'])->name('delegations.revoke');
        });

        Route::middleware('permission:'.Roles::MANAGE_SETTINGS)->group(function () {
            Route::get('settings', [SettingsController::class, 'edit'])->name('settings.edit');
            Route::put('settings', [SettingsController::class, 'update'])->name('settings.update');
            Route::get('settings/stamp', [SettingsController::class, 'stamp'])->name('settings.stamp');
            Route::get('settings/id-card-signature', [SettingsController::class, 'cardSignature'])->name('settings.card-signature');
            Route::get('backups', [SystemController::class, 'backups'])->name('backups.index');
            Route::post('backups', [SystemController::class, 'requestBackup'])->middleware('throttle:5,10')->name('backups.store');
            Route::get('backups/{name}', [SystemController::class, 'download'])->where('name', 'ktirs-eoffice-[0-9-]+\.zip')
                ->middleware(['password.confirm', 'throttle:10,1'])->name('backups.download');
            Route::get('health', [SystemController::class, 'health'])->name('health');
            Route::post('health/sms-test', [SystemController::class, 'testSms'])->middleware('throttle:3,10')->name('health.sms-test');

            // Landing page content (Phase 31)
            Route::get('leadership', [LeadershipController::class, 'index'])->name('leadership.index');
            Route::get('leadership/{slot}/edit', [LeadershipController::class, 'edit'])->where('slot', '[a-z0-9\-]{3,40}')->name('leadership.edit');
            Route::put('leadership/{slot}', [LeadershipController::class, 'update'])->where('slot', '[a-z0-9\-]{3,40}')->name('leadership.update');
            Route::get('leadership/{slot}/photo', [LeadershipController::class, 'photo'])->where('slot', '[a-z0-9\-]{3,40}')->name('leadership.photo');
            Route::resource('online-services', OnlineServiceController::class)->except(['show']);
            Route::get('broadcasts', [BroadcastController::class, 'index'])->name('broadcasts.index');
            Route::post('broadcasts', [BroadcastController::class, 'store'])->middleware('throttle:10,10')->name('broadcasts.store');
        });

        // Admins with audit rights and the Executive Chairman
        Route::get('audit-log', [AuditLogController::class, 'index'])->name('audit-log.index');
    });
});

require __DIR__.'/auth.php';
