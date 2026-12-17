@php
    $user = auth()->user();
    $orgShort = \App\Models\Setting::get('org_short_name');
    $inboxCount = \App\Models\Document::inboxFor($user)->count();
    $unreadNotifications = $user->unreadNotifications()->latest()->limit(8)->get();
    $unreadCount = $user->unreadNotifications()->count();
    $hrRoll = $user->can('viewAny', \App\Models\StaffRecord::class);
    $hrManage = $user->can('manage staff records');
    $isAdmin = $user->can('manage users') || $user->can('manage organisation') || $user->can('manage delegations') || $user->can('manage settings') || $user->canViewAuditLog();
    $crumbs = \App\Support\Breadcrumbs::for(request()->route()?->getName());
    $firstName = \Illuminate\Support\Str::of($user->name)->explode(' ')->first();
@endphp
<!DOCTYPE html>
<html lang="en" class="h-full bg-gray-100">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ isset($title) ? $title.' · ' : '' }}{{ $orgShort }} e-Office</title>
    <link rel="icon" type="image/png" href="{{ route('branding.logo') }}">
    @include('partials.app-install-head')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('head')
</head>
<body class="h-full font-sans text-gray-900 antialiased" x-data="{ sidebarOpen: false }" @keydown.escape="sidebarOpen = false">

{{-- Sidebar: fixed on large screens, slide-in on phones --}}
<div x-cloak x-show="sidebarOpen" x-transition.opacity class="fixed inset-0 z-40 bg-gray-900/60 lg:hidden" @click="sidebarOpen = false"></div>

<aside :class="{ '!translate-x-0': sidebarOpen }"
       class="fixed inset-y-0 left-0 z-50 flex w-64 -translate-x-full flex-col bg-gradient-to-b from-brand-800 via-brand-900 to-brand-950 transition-transform duration-200 lg:translate-x-0"
       aria-label="Main navigation">
    <div class="flex h-16 shrink-0 items-center gap-3 border-b border-white/10 px-4">
        <img src="{{ route('branding.logo') }}" alt="" class="h-10 w-10 rounded-lg bg-white object-contain p-0.5 shadow">
        <div class="leading-tight">
            <div class="text-sm font-bold tracking-wide text-white">{{ $orgShort }} e-Office</div>
            <div class="text-[11px] text-brand-300">Paperless Office System</div>
        </div>
        <button type="button" class="ml-auto rounded p-1 text-brand-200 hover:text-white lg:hidden" @click="sidebarOpen = false">
            <span class="sr-only">Close menu</span><x-icon name="x" />
        </button>
    </div>

    {{-- The signed-in person, as on the earlier KTIRS-DAS sidebar --}}
    <a href="{{ route('profile.edit') }}" class="mx-3 mt-3 block rounded-lg bg-white/10 p-3 ring-1 ring-white/10 transition hover:bg-white/15">
        <span class="flex items-center gap-3">
            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-gold-400 text-sm font-bold text-brand-950">{{ $user->initials() }}</span>
            <span class="min-w-0 leading-tight">
                <span class="block truncate text-sm font-semibold text-white">{{ $user->name }}</span>
                <span class="block truncate text-[11px] text-brand-200">{{ $user->designation ?: $user->rank->label() }}</span>
            </span>
        </span>
        <span class="mt-2 inline-block max-w-full truncate rounded bg-gold-400 px-1.5 py-0.5 text-[10px] font-bold uppercase tracking-wide text-brand-950">{{ $user->scopeLabel() }}</span>
    </a>

    <nav class="flex-1 space-y-4 overflow-y-auto px-3 py-3">
        <div class="space-y-1">
            <a href="{{ route('documents.create') }}" class="mb-2 flex items-center justify-center gap-2 rounded-md bg-gold-500 px-3 py-2 text-sm font-semibold text-brand-950 hover:bg-gold-400">
                <x-icon name="plus" class="h-5 w-5" /> New document
            </a>
            <x-sidebar-link route="dashboard" icon="home" label="Dashboard" />
            <x-sidebar-link route="inbox.index" icon="inbox" label="Inbox" :count="$inboxCount" />
            <x-sidebar-link route="sent.index" icon="send" label="Sent" />
            <x-sidebar-link route="drafts.index" icon="pencil" label="Drafts" />
            <x-sidebar-link route="copied.index" icon="copy" label="Copied to me" />
            <x-sidebar-link route="directives.index" :match="['directives.*']" icon="megaphone" label="Directives"
                            :count="(\App\Models\DirectiveAssignment::where('user_id', $user->id)->whereIn('status', ['assigned', 'acknowledged', 'in_progress'])->whereHas('directive', fn ($d) => $d->where('status', 'open'))->count()
                                + \App\Models\DirectiveAssignment::where('status', 'submitted')->whereHas('directive', fn ($d) => $d->where('status', 'open')->where('issued_by', $user->id))->count()) ?: null" />
            <x-sidebar-link route="tasks.index" match="tasks.*" icon="check" label="Tasks"
                            :count="(\App\Models\Task::where('assigned_to', $user->id)->whereIn('status', ['todo', 'in_progress'])->count()
                                + \App\Models\Task::where('assigned_by', $user->id)->where('assigned_to', '!=', $user->id)->where('status', 'review')->count()) ?: null" />
            @if(\App\Support\IntelAccess::usesModule($user))
                @php
                    $intelManager = \App\Support\IntelAccess::isManager($user);
                    $intelCount = \App\Models\IntelEscalation::where('to_user_id', $user->id)->where('status', 'sent')->count()
                        + ($intelManager ? \App\Models\IntelTip::where('status', 'received')->count() + \App\Support\IntelAccess::scopeCases(\App\Models\IntelCase::where('status', 'review'), $user)->count() : 0);
                @endphp
                <x-sidebar-link route="intelligence.cases.index" :match="['intelligence.cases.*', 'intelligence.evidence.*', 'intelligence.report']" icon="shield" label="Intelligence" :count="$intelCount ?: null" />
            @endif
            @if(\App\Models\Document::canOpenRegister($user))
                <x-sidebar-link route="register.index" icon="book" label="Department register" />
            @endif
            <x-sidebar-link route="search.index" icon="search" label="Search" />
            <x-sidebar-link route="organisation" icon="building" label="Organisation" />
        </div>

        <div class="space-y-1">
            <p class="px-3 text-[11px] font-semibold uppercase tracking-wider text-brand-300/80">Records</p>
            @if($user->canSeeRegistry())
                <x-sidebar-link route="incoming.index" match="incoming.*" icon="envelope" label="Incoming letters" />
                <x-sidebar-link route="dispatch.index" match="dispatch.*" icon="truck" label="Dispatch"
                                :count="$user->canLogLetters() ? \App\Models\Dispatch::inRegisterOf($user)->where('status', 'pending')->count() : null" />
            @endif
            @php
                $runsOffice = \App\Support\CorrespondenceAccess::runsAny($user);
                $repliesMine = \App\Models\ReplyTracker::owed()->dueBy(\App\Support\WorkingDays::add(today(), 2)->toDateString())->where('officer_id', $user->id);
            @endphp
            @if($runsOffice || \App\Models\ReplyTracker::where('officer_id', $user->id)->exists())
                <x-sidebar-link route="correspondence.index" match="correspondence.*" icon="clock" label="Correspondence"
                                :count="((clone $repliesMine)->count() + ($runsOffice ? \App\Support\CorrespondenceAccess::scopeRun(\App\Models\ReplyTracker::overdue(), $user)->where('officer_id', '!=', $user->id)->count() : 0)) ?: null" />
            @endif
            @if(\App\Support\DiaryAccess::isFrontDesk($user))
                <x-sidebar-link route="diary.front-desk" match="diary.front-desk*" icon="users" label="Visitors (front desk)"
                                :count="\App\Models\Visitor::whereNull('left_at')->whereDate('arrived_at', today())->count() ?: null" />
            @endif
            @if(\App\Support\DiaryAccess::runsAny($user))
                @php $diaryOffice = \App\Support\DiaryAccess::offices($user)[0]; @endphp
                <x-sidebar-link route="diary.index" match="diary.*" icon="calendar" label="Diary"
                                :count="(\App\Models\AppointmentRequest::where('office_id', $diaryOffice)->pending()->count() + \App\Models\Visitor::where('office_id', $diaryOffice)->waiting()->whereDate('arrived_at', today())->count()) ?: null" />
            @endif
            <x-sidebar-link route="files.index" match="files.*" icon="folder" label="Files"
                            :count="\App\Models\FileRequest::where('status', 'pending')->whereHas('file', fn ($f) => $user->isFileManager() ? $f : $f->where('custodian_id', $user->id))->count() ?: null" />
            <x-sidebar-link route="records.templates.index" match="records.templates.*" icon="copy" label="Letter templates" />
            @if(\App\Support\RecordsAccess::sees($user))
                <x-sidebar-link route="records.retention.index" :match="['records.retention.*', 'records.disposals.*']" icon="book" label="Retention and archive"
                                :count="($user->isEc() ? \App\Models\Disposal::where('status', 'proposed')->count() : (\App\Support\RecordsAccess::manages($user) ? app(\App\Services\Records\RetentionService::class)->dueQuery(false)->count() + \App\Models\Disposal::where('status', 'approved')->count() : 0)) ?: null" />
            @endif
        </div>

        <div class="space-y-1">
            <p class="px-3 text-[11px] font-semibold uppercase tracking-wider text-brand-300/80">Staff</p>
            <x-sidebar-link route="hr.my-record" icon="id-card" label="My HR record" />
            @if($user->staffRecord || \App\Support\AttendanceAccess::seesRegister($user))
                <x-sidebar-link route="attendance.index" match="attendance.*" icon="clock" label="Attendance"
                                :count="((\App\Support\AttendanceAccess::isManager($user) ? \App\Models\AttendanceException::where('status', 'explained')->count() : 0)
                                    + \App\Models\AttendanceOutsideDuty::where('status', 'pending')->where('confirmer_id', $user->id)->count()
                                    + ($user->staffRecord ? \App\Models\AttendanceException::where('staff_record_id', $user->staffRecord->id)->where('status', 'open')->count() : 0)) ?: null" />
            @endif
            @php
                $trainingManager = \App\Support\TrainingAccess::isManager($user);
                $trainingCount = \App\Models\TrainingNomination::query()->where(fn ($q) => $q
                    ->where(fn ($r) => $r->where('status', 'requested')->where('recommender_id', $user->id))
                    ->orWhere(fn ($r) => $r->where('user_id', $user->id)->where('status', 'attended'))
                    ->when($trainingManager, fn ($m) => $m->orWhereIn('status', ['nominated', 'reported'])))->count();
            @endphp
            <x-sidebar-link route="hr.training.index" match="hr.training.*" icon="book" label="Training" :count="$trainingCount ?: null" />
            <x-sidebar-link route="hr.appraisals.index" match="hr.appraisals.*" icon="star" label="Appraisal"
                            :count="\App\Support\AppraisalAccess::waitingFor($user)->count() ?: null" />
            @if(\App\Support\AppraisalAccess::seesPromotions($user))
                <x-sidebar-link route="hr.promotions.index" match="hr.promotions.*" icon="chart" label="Promotions"
                                :count="($user->isEc() ? \App\Models\PromotionExercise::where('status', 'submitted')->count() : 0) ?: null" />
            @endif
            <x-sidebar-link route="hr.id-cards.index" match="hr.id-cards.*" icon="id-card" label="ID cards"
                            :count="(\App\Support\IdCardAccess::isManager($user) ? \App\Models\IdCard::whereIn('status', ['requested', 'approved', 'printed'])->count() : 0) ?: null" />
            @if(\App\Support\DisciplineAccess::seesAny($user))
                <x-sidebar-link route="hr.discipline.index" match="hr.discipline.*" icon="shield" label="Discipline"
                                :count="(\App\Support\DisciplineAccess::awaiting(\App\Models\DisciplinaryCase::query(), $user)->count() + \App\Models\DisciplinaryCase::where('user_id', $user->id)->where('status', 'query')->count()) ?: null" />
            @endif
            @unless(\App\Support\DiaryAccess::runsAny($user))
                <x-sidebar-link route="diary.mine" match="diary.*" icon="clock" label="Appointments"
                                :count="\App\Models\DiaryEntry::active()->onDay(today())->whereHas('attendees', fn ($a) => $a->whereKey($user->id))->count() ?: null" />
            @endunless
            <x-sidebar-link route="circulars.index" match="circulars.*" icon="megaphone" label="Circulars"
                            :count="\App\Models\Circular::waitingFor($user)->count() ?: null" />
            @php
                $meetingCount = \App\Models\MeetingAction::live()->open()->where('owner_id', $user->id)->where('due_on', '<=', today()->addDays(7)->toDateString())->count()
                    + \App\Models\Meeting::where('status', 'with_chair')->where('chaired_by', $user->id)->count()
                    + \App\Models\AgendaItem::where('status', 'proposed')->whereHas('meeting.committee', fn ($c) => $c->where('secretary_id', $user->id))->count();
            @endphp
            <x-sidebar-link route="meetings.index" match="meetings.*" icon="calendar" label="Meetings" :count="$meetingCount ?: null" />
            @php
                $travelCount = \App\Support\TravelAccess::awaiting(\App\Models\TravelRequest::query(), $user)->count()
                    + (\App\Support\TravelAccess::isFinance($user) ? \App\Models\TravelRequest::where(fn ($q) => $q->where('status', 'retiring')->orWhere(fn ($w) => $w->where('status', 'approved')->where('advance_requested', '>', 0)))->count() : 0)
                    + \App\Models\TravelRequest::toRetire()->where('traveller_id', $user->id)->count();
            @endphp
            <x-sidebar-link route="travel.index" match="travel.*" icon="briefcase" label="Travel" :count="$travelCount ?: null" />
            @php
                $prAll = \App\Support\PrAccess::seesAll($user);
                $secAll = \App\Support\SecurityAccess::seesAll($user);
                $passesToMe = \App\Models\GatePass::where('status', 'requested')->where('approver_id', $user->id)->count();
            @endphp
            @unless($prAll)
                <x-sidebar-link route="pr.requests.index" match="pr.requests.*" icon="megaphone" label="Ask Public Relations" />
                <x-sidebar-link route="pr.releases.index" match="pr.releases.*" icon="document" label="Press releases"
                                :count="\App\Models\PressRelease::where('status', 'submitted')->where('approver_id', $user->id)->count() ?: null" />
                @if(\App\Support\PrAccess::seesCoverage($user))
                    <x-sidebar-link route="pr.coverage.index" match="pr.coverage.*" icon="search" label="Media coverage" />
                @endif
            @endunless
            @unless($secAll)
                <x-sidebar-link route="security.passes.index" match="security.passes.*" icon="key" label="Gate passes" :count="$passesToMe ?: null" />
                <x-sidebar-link route="security.incidents.create" match="security.incidents.*" icon="exclamation" label="Report an incident" />
            @endunless
            <x-sidebar-link route="intelligence.tips.create" match="intelligence.tips.*" icon="shield" label="Give information" />
            @php
                $ntrAll = \App\Support\NtrAccess::seesAll($user);
                $planAll = \App\Support\PlanningAccess::seesAll($user);
            @endphp
            @unless($planAll)
                <x-sidebar-link route="planning.requests.index" match="planning.requests.*" icon="chart" label="Ask for data" />
                @if(\App\Support\PlanningAccess::seesPlan($user))
                    <x-sidebar-link route="planning.plans.index" match="planning.plans.*" icon="check" label="Annual plan" />
                @endif
            @endunless
            @if(\App\Support\ReportScope::for($user))
                <x-sidebar-link route="reports.index" match="reports.*" icon="chart" label="Reports" />
            @endif
        </div>

        @php
            $ictOfficer = $user->isIctOfficer();
            $ictCount = $ictOfficer
                ? \App\Models\IctTicket::open()->where(fn ($q) => $q->where('assigned_to', $user->id)->orWhereNull('assigned_to'))->count()
                : \App\Models\IctTicket::where('requester_id', $user->id)->where('status', 'resolved')->count();
        @endphp
        <div class="space-y-1">
            <p class="px-3 text-[11px] font-semibold uppercase tracking-wider text-brand-300/80">ICT</p>
            <x-sidebar-link route="ict.tickets.index" match="ict.tickets.*" icon="cog" :label="$ictOfficer ? 'Help desk' : 'My ICT requests'" :count="$ictCount ?: null" />
            <x-sidebar-link route="ict.assets.mine" match="ict.assets.mine" icon="cube" label="My equipment" />
            @if($user->canSeeIctRegister())
                <x-sidebar-link route="ict.assets.index" :match="['ict.assets.index', 'ict.assets.show', 'ict.assets.create', 'ict.assets.edit']" icon="squares" label="Asset register" />
                @if($user->canSeeAllIct())
                    @php $licencesDue = \App\Models\IctLicence::active()->where('expires_on', '<=', today()->addDays((int) \App\Models\Setting::get('ict_licence_notice_days', 30))->toDateString())->count(); @endphp
                    <x-sidebar-link route="ict.licences.index" match="ict.licences.*" icon="id-card" label="Licences" :count="$licencesDue ?: null" />
                @endif
                <x-sidebar-link route="ict.reports" match="ict.reports" icon="chart" label="ICT reports" />
            @endif
        </div>

        @php
            $transportOfficer = $user->isTransportOfficer();
            $tripCount = $transportOfficer
                ? \App\Models\TripRequest::where('status', 'approved')->count() + \App\Models\TripRequest::where('status', 'allocated')->where('returns_at', '<', now())->count()
                : \App\Support\TransportAccess::awaitingApproval(\App\Models\TripRequest::query(), $user)->count();
        @endphp
        <div class="space-y-1">
            <p class="px-3 text-[11px] font-semibold uppercase tracking-wider text-brand-300/80">Transport</p>
            <x-sidebar-link route="transport.trips.index" match="transport.trips.*" icon="truck" :label="$transportOfficer ? 'Vehicle requests' : 'My vehicle requests'" :count="$tripCount ?: null" />
            @if($user->canSeeAllTransport())
                @php $papersDue = \App\Models\FleetVehicle::active()->where(fn ($q) => $q->where('insurance_expires_on', '<', today()->toDateString())->orWhere('licence_expires_on', '<', today()->toDateString())->orWhere('roadworthiness_expires_on', '<', today()->toDateString()))->count(); @endphp
                <x-sidebar-link route="transport.fleet.index" :match="['transport.fleet.*', 'transport.drivers.*', 'transport.fuel.*', 'transport.jobs.*']" icon="squares" label="Fleet" :count="$papersDue ?: null" />
            @endif
            @if($user->canSeeUnitTrips())
                <x-sidebar-link route="transport.reports" match="transport.reports" icon="chart" label="Transport reports" />
            @endif
        </div>

        @php
            $prcAll = \App\Support\ProcurementAccess::seesAll($user);
            $prcOfficer = \App\Support\ProcurementAccess::isOfficer($user);
            $prcCount = \App\Support\ProcurementAccess::awaiting($user)->count()
                + ($prcOfficer ? \App\Models\PurchaseRequest::whereIn('status', ['needs_check', 'sourcing'])->count() : 0);
            $prcOrders = $prcAll || \App\Support\ProcurementAccess::receivesGoods($user) || \App\Support\ProcurementAccess::directorateIds($user) !== [] || \App\Support\ProcurementAccess::unitIds($user) !== [];
            $prcLate = $prcOfficer ? \App\Models\PurchaseOrder::late()->count() : 0;
        @endphp
        <div class="space-y-1">
            <p class="px-3 text-[11px] font-semibold uppercase tracking-wider text-brand-300/80">Procurement</p>
            <x-sidebar-link route="procurement.requests.index" match="procurement.requests.*" icon="briefcase" label="Purchase requests" :count="$prcCount ?: null" />
            @if($prcOrders)
                <x-sidebar-link route="procurement.orders.index" match="procurement.orders.*" icon="document" label="Orders and contracts" :count="$prcLate ?: null" />
            @endif
            @if($prcAll)
                <x-sidebar-link route="procurement.suppliers.index" match="procurement.suppliers.*" icon="building" label="Suppliers" />
            @endif
            @if(\App\Support\ProcurementAccess::seesAssets($user))
                <x-sidebar-link route="procurement.assets.index" match="procurement.assets.*" icon="cube" label="Fixed assets" />
            @endif
            @if($prcAll || \App\Support\ProcurementAccess::directorateIds($user) !== [])
                <x-sidebar-link route="procurement.reports" match="procurement.reports" icon="chart" label="Procurement reports" />
            @endif
        </div>

        @php
            $legalOfficer = $user->isLegalOfficer();
            $adviceCount = $legalOfficer
                ? \App\Models\LegalAdviceRequest::open()->where(fn ($q) => $q->whereNull('assigned_to')->orWhere('assigned_to', $user->id))->count()
                : \App\Models\LegalAdviceRequest::where('requester_id', $user->id)->where('status', 'answered')->where('answered_at', '>=', now()->subDays(7))->count();
        @endphp
        <div class="space-y-1">
            <p class="px-3 text-[11px] font-semibold uppercase tracking-wider text-brand-300/80">Legal</p>
            <x-sidebar-link route="legal.advice.index" match="legal.advice.*" icon="book" :label="$legalOfficer ? 'Requests for advice' : 'Ask Legal'" :count="$adviceCount ?: null" />
            @if($user->canSeeLegalMatters())
                @php $courtSoon = \App\Support\LegalAccess::scopeMatters(\App\Models\LegalMatter::open(), $user)->whereBetween('next_hearing_on', [today()->toDateString(), today()->addDays(7)->toDateString()])->count(); @endphp
                <x-sidebar-link route="legal.matters.index" :match="['legal.matters.*', 'legal.referrals']" icon="briefcase" label="Matters" :count="$courtSoon ?: null" />
            @endif
            @if(\App\Support\LegalAccess::seesAgreements($user))
                @php $agreementsDue = \App\Support\LegalAccess::scopeAgreements(\App\Models\LegalAgreement::toRenew(), $user)->count(); @endphp
                <x-sidebar-link route="legal.agreements.index" match="legal.agreements.*" icon="document" label="Agreements" :count="$agreementsDue ?: null" />
            @endif
            @if(\App\Support\LegalAccess::seesUnitAdvice($user))
                <x-sidebar-link route="legal.reports" match="legal.reports" icon="chart" :label="$user->canSeeAllLegal() ? 'Court diary and reports' : 'Legal report'" />
            @endif
        </div>

        @if($prAll)
            @php
                $prOfficer = \App\Support\PrAccess::isOfficer($user);
                $prRequests = $prOfficer ? \App\Models\PrRequest::where('status', 'new')->count() : 0;
                $prReleases = \App\Models\PressRelease::where('status', 'submitted')->where('approver_id', $user->id)->count()
                    + ($prOfficer ? \App\Models\PressRelease::whereIn('status', ['approved', 'returned'])->count() : 0);
                $prCampaigns = ($user->isEc() ? \App\Models\PrCampaign::where('status', 'submitted')->count() : 0)
                    + ($prOfficer ? \App\Models\PrCampaign::where('status', 'approved')->where('ends_on', '<', today()->toDateString())->count() : 0);
                $prLate = $prOfficer ? \App\Models\PrCalendarItem::where('status', 'planned')->where('happens_on', '<', today()->toDateString())->count() : 0;
                $prCoverage = \App\Models\MediaCoverage::where('response_status', 'needed')->count();
            @endphp
            <div class="space-y-1">
                <p class="px-3 text-[11px] font-semibold uppercase tracking-wider text-brand-300/80">Public Relations</p>
                <x-sidebar-link route="pr.requests.index" match="pr.requests.*" icon="inbox" label="Requests" :count="$prRequests ?: null" />
                <x-sidebar-link route="pr.releases.index" match="pr.releases.*" icon="megaphone" label="Press releases" :count="$prReleases ?: null" />
                <x-sidebar-link route="pr.campaigns.index" match="pr.campaigns.*" icon="star" label="Campaigns" :count="$prCampaigns ?: null" />
                <x-sidebar-link route="pr.calendar.index" match="pr.calendar.*" icon="calendar" label="Publication calendar" :count="$prLate ?: null" />
                <x-sidebar-link route="pr.coverage.index" match="pr.coverage.*" icon="search" label="Media coverage" :count="$prCoverage ?: null" />
                <x-sidebar-link route="pr.reports" match="pr.reports" icon="chart" label="PR reports" />
            </div>
        @endif

        @if($secAll)
            @php
                $secOfficer = \App\Support\SecurityAccess::isOfficer($user);
                $secInside = \App\Models\GateEntry::onPremises()->count();
                $secPasses = $passesToMe + ($secOfficer ? \App\Models\GatePass::where('status', 'out')->whereNotNull('expected_return_on')->where('expected_return_on', '<', today()->toDateString())->count() : 0);
                $secIncidents = \App\Models\SecurityIncident::where('status', 'reported')->count();
                $secKeys = \App\Models\KeyIssue::out()->where('due_back_at', '<', now())->count();
            @endphp
            <div class="space-y-1">
                <p class="px-3 text-[11px] font-semibold uppercase tracking-wider text-brand-300/80">Security</p>
                <x-sidebar-link route="security.gate.index" match="security.gate.*" icon="building" label="Gate log" :count="$secInside ?: null" />
                <x-sidebar-link route="security.passes.index" match="security.passes.*" icon="key" label="Gate passes" :count="$secPasses ?: null" />
                <x-sidebar-link route="security.incidents.index" match="security.incidents.*" icon="exclamation" label="Incidents" :count="$secIncidents ?: null" />
                <x-sidebar-link route="security.keys.index" match="security.keys.*" icon="key" label="Keys" :count="$secKeys ?: null" />
                <x-sidebar-link route="security.reports" match="security.reports" icon="chart" label="Security reports" />
            </div>
        @endif

        @if($ntrAll)
            @php
                $ntrOfficer = \App\Support\NtrAccess::isOfficer($user);
                $ntrToCheck = $ntrOfficer ? \App\Models\NtrReturn::where('status', 'received')->where('recorded_by', '!=', $user->id)->count() : 0;
                $ntrDue = $ntrOfficer ? \App\Models\NtrFollowUp::pending()->where('follow_up_on', '<', today()->addDay()->toDateString())->count() : 0;
            @endphp
            <div class="space-y-1">
                <p class="px-3 text-[11px] font-semibold uppercase tracking-wider text-brand-300/80">Non-Tax Revenue</p>
                <x-sidebar-link route="ntr.mdas.index" match="ntr.mdas.*" icon="building" label="MDAs" />
                <x-sidebar-link route="ntr.returns.index" match="ntr.returns.*" icon="inbox" label="Returns" :count="$ntrToCheck ?: null" />
                <x-sidebar-link route="ntr.follow-ups.index" match="ntr.follow-ups.*" icon="envelope" label="Follow-up" :count="$ntrDue ?: null" />
                <x-sidebar-link route="ntr.reports" match="ntr.reports" icon="chart" label="NTR reports" />
            </div>
        @endif

        @if($planAll)
            @php
                $planOfficer = \App\Support\PlanningAccess::isOfficer($user);
                $planToDecide = $user->isEc() ? \App\Models\AnnualPlan::where('status', 'submitted')->count() : 0;
                $dataOpen = \App\Models\DataRequest::where('status', 'awaiting_approval')->where('approver_id', $user->id)->count()
                    + ($planOfficer ? \App\Models\DataRequest::where('status', 'new')->count() : 0);
            @endphp
            <div class="space-y-1">
                <p class="px-3 text-[11px] font-semibold uppercase tracking-wider text-brand-300/80">Planning</p>
                @if(\App\Support\PlanningAccess::seesFigures($user))
                    <x-sidebar-link route="figures" match="figures" icon="chart" label="Figures for the EC" />
                @endif
                <x-sidebar-link route="planning.plans.index" match="planning.plans.*" icon="check" label="Annual plan" :count="$planToDecide ?: null" />
                <x-sidebar-link route="planning.requests.index" match="planning.requests.*" icon="inbox" label="Requests for data" :count="$dataOpen ?: null" />
                <x-sidebar-link route="planning.reports" match="planning.reports" icon="chart" label="Planning reports" />
            </div>
        @endif

        @if(\App\Support\InternalAuditAccess::seesMenu($user))
            @php
                $iaAuditor = \App\Support\InternalAuditAccess::isAuditor($user);
                $iaAll = \App\Support\InternalAuditAccess::seesAll($user);
                $iaHeaded = \App\Support\InternalAuditAccess::headedIds($user) ?: [0];
                $iaQueries = $iaAuditor
                    ? \App\Models\AuditQuery::where('status', 'replied')->where('raised_by', $user->id)->count()
                    : \App\Models\AuditQuery::where('status', 'issued')->where(fn ($q) => $q->where('addressed_to', $user->id)->orWhereIn('directorate_id', $iaHeaded))->count();
                $iaFindings = $iaAuditor
                    ? \App\Models\InternalAuditFinding::where('status', 'implemented')->count()
                    : \App\Models\InternalAuditFinding::where(fn ($q) => $q->where('status', 'open')->whereIn('directorate_id', $iaHeaded))
                        ->orWhere(fn ($q) => $q->where('status', 'responded')->where('owner_id', $user->id))->count();
                $iaVouchers = $iaAuditor ? \App\Models\VoucherAuditCheck::where('status', 'pending')->count() : 0;
            @endphp
            <div class="space-y-1">
                <p class="px-3 text-[11px] font-semibold uppercase tracking-wider text-brand-300/80">Internal audit</p>
                @if($iaAll)
                    <x-sidebar-link route="internal-audit.programmes.index" match="internal-audit.programmes.*" icon="calendar" label="Audit programme" />
                @endif
                <x-sidebar-link route="internal-audit.engagements.index" match="internal-audit.engagements.*" icon="shield" label="Audits" />
                <x-sidebar-link route="internal-audit.queries.index" match="internal-audit.queries.*" icon="inbox" label="Audit queries" :count="$iaQueries ?: null" />
                <x-sidebar-link route="internal-audit.findings.index" match="internal-audit.findings.*" icon="check" label="Audit findings" :count="$iaFindings ?: null" />
                @if($iaAll && ($iaVouchers || \App\Services\InternalAudit\VoucherCheckService::enabled()))
                    <x-sidebar-link route="internal-audit.vouchers.index" match="internal-audit.vouchers.*" icon="banknotes" label="Voucher checks" :count="$iaVouchers ?: null" />
                @endif
                @if($iaAll || \App\Support\InternalAuditAccess::unitIds($user) !== [])
                    <x-sidebar-link route="internal-audit.reports" match="internal-audit.reports" icon="chart" label="Audit reports" />
                @endif
            </div>
        @endif

        @if($user->canSeeRevenue())
            @php $revenueWaiting = app(\App\Services\Revenue\ReturnService::class)->waitingFor($user)->count(); @endphp
            <div class="space-y-1">
                <p class="px-3 text-[11px] font-semibold uppercase tracking-wider text-brand-300/80">Revenue</p>
                <x-sidebar-link route="revenue.index" :match="['revenue.index', 'revenue.returns.*']" icon="banknotes" label="Monthly returns" :count="$revenueWaiting ?: null" />
                <x-sidebar-link route="revenue.targets.index" match="revenue.targets.*" icon="calendar" label="Targets" />
                <x-sidebar-link route="revenue.collections.index" match="revenue.collections.*" icon="document" label="Receipts" />
                @if(\App\Support\RevenueAccess::centreIds($user) === null)
                    @php $bankUnmatched = \App\Models\BankLine::where('status', 'unmatched')->count(); @endphp
                    <x-sidebar-link route="revenue.bank.index" match="revenue.bank.*" icon="arrows" label="Bank reconciliation" :count="$bankUnmatched ?: null" />
                @endif
                @if(\App\Support\RemittanceAccess::seesAll($user))
                    @php $toCertify = \App\Support\RemittanceAccess::canCertify($user) ? \App\Models\RemittanceSchedule::where('status', 'draft')->count() : 0; @endphp
                    <x-sidebar-link route="revenue.remittances.index" match="revenue.remittances.*" icon="building" label="State account" :count="$toCertify ?: null" />
                @endif
                <x-sidebar-link route="revenue.reports" match="revenue.reports" icon="chart" label="Revenue reports" />
            </div>
        @endif

        @if($user->canSeeFinance())
            @php
                $toPay = $user->canManageFinance() ? \App\Models\Document::where('type', 'voucher')->whereIn('pay_status', ['awaiting', 'part_paid'])->where('created_by', '!=', $user->id)->count() : 0;
            @endphp
            <div class="space-y-1">
                <p class="px-3 text-[11px] font-semibold uppercase tracking-wider text-brand-300/80">Finance</p>
                <x-sidebar-link route="finance.payments.index" match="finance.payments.*" icon="banknotes" label="Payments" :count="$toPay ?: null" />
                <x-sidebar-link route="finance.budget.index" match="finance.budget.*" icon="book" label="Budget" />
                <x-sidebar-link route="finance.reports" match="finance.reports" icon="chart" label="Finance reports" />
                @if($user->canManageFinance() && ! $user->canSeeTaxAdmin())
                    @php $refundsToPay = \App\Models\Refund::where('status', 'approved')->count(); @endphp
                    <x-sidebar-link route="tax-admin.refunds.index" match="tax-admin.refunds.*" icon="banknotes" label="Tax refunds to pay" :count="$refundsToPay ?: null" />
                @endif
                @if($user->canManageFinance() && ! $user->canSeeRoadTaxes())
                    @php $commissionToPay = \App\Models\AgentCommission::where('status', 'approved')->count(); @endphp
                    <x-sidebar-link route="road-taxes.agents.index" match="road-taxes.agents.*" icon="user-group" label="Agents' commission" :count="$commissionToPay ?: null" />
                @endif
            </div>
        @endif

        @if($user->canSeeTaxAudit())
            @php
                $auditDue = \App\Models\EnforcementCase::where('status', 'open')->where(fn ($q) => $q->where('officer_id', $user->id)->orWhere(fn ($w) => $w->whereNull('officer_id')->where('created_by', $user->id)))
                    ->whereNotNull('follow_up_on')->whereDate('follow_up_on', '<=', today()->toDateString())->count()
                    + \App\Models\AuditCase::where('lead_id', $user->id)->where('status', 'findings_issued')->whereNotNull('response_due_on')->whereDate('response_due_on', '<', today()->toDateString())->count();
                $taxAuditAll = \App\Support\TaxAuditAccess::seesAll($user);
            @endphp
            <div class="space-y-1">
                <p class="px-3 text-[11px] font-semibold uppercase tracking-wider text-brand-300/80">Tax audit</p>
                <x-sidebar-link route="tax-audit.cases.index" match="tax-audit.cases.*" icon="search" label="Audit cases" :count="$auditDue ?: null" />
                @if($taxAuditAll)<x-sidebar-link route="tax-audit.plans.index" match="tax-audit.plans.*" icon="calendar" label="Audit plans" />@endif
                <x-sidebar-link route="tax-audit.enforcement.index" match="tax-audit.enforcement.*" icon="shield" label="Enforcement" />
                @if(! $user->canSeeTaxAdmin() && $user->readsAllTaxpayers())<x-sidebar-link route="tax-admin.taxpayers.index" match="tax-admin.taxpayers.*" icon="users" label="Taxpayers" />@endif
                @if($taxAuditAll)
                    <x-sidebar-link route="tax-audit.employers.index" match="tax-audit.employers.*" icon="document" label="Employers' returns" />
                    <x-sidebar-link route="tax-audit.reports" match="tax-audit.reports" icon="chart" label="Tax audit reports" />
                @endif
            </div>
        @endif

        @if($user->canSeeTaxAdmin())
            @php
                $taIds = \App\Support\TaxAdminAccess::officeIds($user);
                $taManager = \App\Support\TaxAdminAccess::isManager($user);
                $tccWaiting = \App\Models\TccApplication::open()->where('holder_id', $user->id)->count(); // TCC files with them
                $objectionsOpen = $taManager ? \App\Models\Objection::open()->count() : 0;
                $refundsWaiting = \App\Models\Refund::where('status', 'recommended')->get()->filter(fn ($r) => \App\Services\TaxAdmin\RefundService::canApprove($r, $user))->count();
            @endphp
            <div class="space-y-1">
                <p class="px-3 text-[11px] font-semibold uppercase tracking-wider text-brand-300/80">Tax administration</p>
                <x-sidebar-link route="tax-admin.taxpayers.index" match="tax-admin.taxpayers.*" icon="users" label="Taxpayers" />
                <x-sidebar-link route="tax-admin.assessments.index" match="tax-admin.assessments.*" icon="document" label="Assessments" />
                <x-sidebar-link route="tax-admin.objections.index" match="tax-admin.objections.*" icon="exclamation" label="Objections" :count="$objectionsOpen ?: null" />
                <x-sidebar-link route="tax-admin.tcc.index" match="tax-admin.tcc.*" icon="check" label="Clearance certificates" :count="$tccWaiting ?: null" />
                <x-sidebar-link route="tax-admin.refunds.index" match="tax-admin.refunds.*" icon="banknotes" label="Refunds" :count="$refundsWaiting ?: null" />
                <x-sidebar-link route="tax-admin.reports" match="tax-admin.reports" icon="chart" label="Tax administration reports" />
            </div>
        @endif

        @if($user->canSeeTaxpayerService())
            @php
                $tsMine = \App\Models\ServiceCase::open()->where('assigned_to', $user->id)->count();
                $tsRegs = \App\Support\TaxpayerServiceAccess::scope(\App\Models\TinRegistration::open(), $user)->count();
            @endphp
            <div class="space-y-1">
                <p class="px-3 text-[11px] font-semibold uppercase tracking-wider text-brand-300/80">Taxpayer service</p>
                <x-sidebar-link route="taxpayer-service.cases.index" match="taxpayer-service.cases.*" icon="inbox" label="Service desk" :count="$tsMine ?: null" />
                <x-sidebar-link route="taxpayer-service.registrations.index" match="taxpayer-service.registrations.*" icon="id-card" label="Registration (TMS)" :count="$tsRegs ?: null" />
                <x-sidebar-link route="taxpayer-service.outreach.index" match="taxpayer-service.outreach.*" icon="megaphone" label="Outreach" />
                <x-sidebar-link route="taxpayer-service.reports" match="taxpayer-service.reports" icon="chart" label="Taxpayer service reports" />
            </div>
        @elseif($tsReferred = \App\Models\ServiceCase::open()->where('assigned_to', $user->id)->count())
            <div class="space-y-1">
                <p class="px-3 text-[11px] font-semibold uppercase tracking-wider text-brand-300/80">Taxpayer service</p>
                <x-sidebar-link route="taxpayer-service.cases.index" match="taxpayer-service.cases.*" icon="inbox" label="Cases referred to me" :count="$tsReferred" />
            </div>
        @endif

        @if($user->canSeeRoadTaxes())
            @php
                $roadIds = \App\Support\RoadTaxAccess::officeIds($user);
                $roadHeld = \App\Models\OffenceTicket::where('impounded', true)->whereNull('released_on')->when($roadIds !== null, fn ($q) => $q->whereIn('revenue_centre_id', $roadIds ?: [0]))->count();
            @endphp
            <div class="space-y-1">
                <p class="px-3 text-[11px] font-semibold uppercase tracking-wider text-brand-300/80">Road taxes</p>
                <x-sidebar-link route="road-taxes.vehicles.index" match="road-taxes.vehicles.*" icon="truck" label="Vehicles" />
                <x-sidebar-link route="road-taxes.papers.index" match="road-taxes.papers.*" icon="id-card" label="Papers issued" />
                <x-sidebar-link route="road-taxes.plates.index" match="road-taxes.plates.*" icon="cube" label="Number plates" />
                <x-sidebar-link route="road-taxes.collections.index" match="road-taxes.collections.*" icon="banknotes" label="Collections & banking" />
                <x-sidebar-link route="road-taxes.offences.index" match="road-taxes.offences.*" icon="shield" label="Offences" :count="$roadHeld ?: null" />
                <x-sidebar-link route="road-taxes.agents.index" match="road-taxes.agents.*" icon="user-group" label="Agents" />
                <x-sidebar-link route="road-taxes.reports" match="road-taxes.reports" icon="chart" label="Road taxes reports" />
            </div>
        @endif

        @if($user->canSeeStores())
            @php
                $storePending = \App\Models\StockVoucher::where('status', 'pending')->whereIn('store_id', $user->isEc() ? \App\Models\Store::pluck('id') : $user->approvesStores())->where('recorded_by', '!=', $user->id)->count();
                $storeOpen = $user->canManageStores() ? \App\Models\Document::whereIn('store_status', ['awaiting', 'part_issued'])->count() : 0;
            @endphp
            <div class="space-y-1">
                <p class="px-3 text-[11px] font-semibold uppercase tracking-wider text-brand-300/80">Stores</p>
                <x-sidebar-link route="stores.index" icon="cube" label="Stores overview" :count="$storePending ?: null" />
                <x-sidebar-link route="stores.requisitions.index" match="stores.requisitions.*" icon="inbox" label="Requisitions" :count="$storeOpen ?: null" />
                <x-sidebar-link route="stores.items.index" match="stores.items.*" icon="squares" label="Items and stock" />
                <x-sidebar-link route="stores.vouchers.index" match="stores.vouchers.*" icon="book" label="Vouchers" />
                <x-sidebar-link route="stores.reports" match="stores.reports" icon="chart" label="Stores reports" />
            </div>
        @endif

        @if($hrRoll)
            <div class="space-y-1">
                <p class="px-3 text-[11px] font-semibold uppercase tracking-wider text-brand-300/80">Human Resources</p>
                <x-sidebar-link route="hr.dashboard" icon="briefcase" label="HR overview" />
                <x-sidebar-link route="hr.staff.index" match="hr.staff.*" icon="user-group" label="Nominal roll" />
                <x-sidebar-link route="hr.postings.index" icon="arrows" label="Postings" />
                <x-sidebar-link route="hr.leave.index" match="hr.leave.*" icon="calendar" label="Leave" />
                <x-sidebar-link route="hr.reports.strength" match="hr.reports.*" icon="chart" label="HR reports" />
                @if(\App\Support\TrainingAccess::seesAll($user))
                    <x-sidebar-link route="hr.cases-reports" match="hr.cases-reports" icon="chart" label="Training and discipline reports" />
                @endif
                @if(\App\Support\AppraisalAccess::seesAll($user) || \App\Support\IdCardAccess::seesRegister($user))
                    <x-sidebar-link route="hr.career-reports" match="hr.career-reports" icon="chart" label="Appraisal, promotion and ID card reports" />
                @endif
                @if($hrManage)
                    <x-sidebar-link route="hr.leave-types.index" icon="cog" label="Leave types" />
                @endif
            </div>
        @endif

        @if($isAdmin)
            <div class="space-y-1">
                <p class="px-3 text-[11px] font-semibold uppercase tracking-wider text-brand-300/80">Admin</p>
                @can('manage users')
                    <x-sidebar-link route="admin.users.index" match="admin.users.*" icon="users" label="Users" />
                    <x-sidebar-link route="admin.accounts.index" icon="id-card" label="Staff without accounts"
                                    :count="\App\Models\StaffRecord::inService()->whereNull('user_id')->count()" />
                @endcan
                @can('manage organisation')
                    <x-sidebar-link route="admin.executive-directorates.index" match="admin.executive-directorates.*" icon="building" label="Directorates" />
                    <x-sidebar-link route="admin.directorates.index" match="admin.directorates.*" icon="squares" label="Departments" />
                    <x-sidebar-link route="admin.departments.index" match="admin.departments.*" icon="squares" label="Units & Area Offices" />
                    <x-sidebar-link route="admin.structure.import" match="admin.structure.*" icon="upload" label="Import structure" />
                @endcan
                @can('manage delegations')
                    <x-sidebar-link route="admin.delegations.index" match="admin.delegations.*" icon="arrows" label="Delegations" />
                @endcan
                @can('manage settings')
                    <x-sidebar-link route="admin.settings.edit" match="admin.settings.*" icon="cog" label="Settings" />
                    <x-sidebar-link route="admin.broadcasts.index" match="admin.broadcasts.*" icon="megaphone" label="Broadcast a notice" />
                    <x-sidebar-link route="admin.leadership.index" match="admin.leadership.*" icon="user-group" label="Landing page: leadership" />
                    <x-sidebar-link route="admin.online-services.index" match="admin.online-services.*" icon="globe" label="Landing page: online services" />
                    <x-sidebar-link route="admin.backups.index" match="admin.backups.*" icon="folder" label="Backups" />
                    <x-sidebar-link route="admin.health" icon="check" label="System health" />
                @endcan
                @if($user->canViewAuditLog())
                    <x-sidebar-link route="admin.audit-log.index" icon="shield" label="Audit Log" />
                @endif
            </div>
        @endif
    </nav>

    <div class="border-t border-white/10 px-3 py-2">
        <x-install-app tone="dark" class="flex w-full gap-3" />
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" class="flex w-full items-center gap-3 rounded-md px-3 py-1.5 text-sm font-medium text-brand-100 hover:bg-white/10 hover:text-white">
                <x-icon name="logout" class="h-5 w-5 text-brand-300" /> Sign out
            </button>
        </form>
    </div>
</aside>

<div class="flex min-h-full flex-col lg:pl-64">
    {{-- Top bar --}}
    <header class="sticky top-0 z-30 flex h-16 shrink-0 items-center gap-3 border-b border-gray-200 bg-white px-4 shadow-sm sm:px-6">
        <button type="button" class="-ml-1 rounded p-1.5 text-gray-600 hover:bg-gray-100 lg:hidden" @click="sidebarOpen = true">
            <span class="sr-only">Open menu</span><x-icon name="menu" class="h-6 w-6" />
        </button>

        <div class="min-w-0 flex-1 leading-tight">
            <div class="truncate text-sm font-bold text-brand-900 sm:text-base">{{ $crumbs[0]['label'] ?? (isset($header) ? $header : 'Dashboard') }}</div>
            <div class="truncate text-xs text-gray-500">Welcome back, {{ $firstName }}</div>
        </div>

        @unless(request()->routeIs('search.index'))
            <form method="GET" action="{{ route('search.index') }}" class="hidden md:block" role="search">
                <label for="top-search" class="sr-only">Search the e-Office</label>
                <div class="relative">
                    <x-icon name="search" class="pointer-events-none absolute left-2.5 top-2.5 h-4 w-4 text-gray-400" />
                    <input id="top-search" name="q" maxlength="100" placeholder="Search documents, files, staff…" class="w-56 rounded-lg border border-gray-200 bg-gray-50 py-1.5 pl-8 pr-2 text-sm focus:border-brand-600 focus:bg-white focus:ring-brand-600 lg:w-80">
                </div>
            </form>
        @endunless

        <div class="relative" x-data="{ open: false }" @click.outside="open = false">
            <button type="button" @click="open = !open" class="relative rounded-full p-1.5 text-gray-500 hover:bg-gray-100 hover:text-gray-700">
                <span class="sr-only">Notifications</span><x-icon name="bell" class="h-6 w-6" />
                @if($unreadCount)
                    <span class="absolute -right-0.5 -top-0.5 flex h-5 min-w-5 items-center justify-center rounded-full bg-red-600 px-1 text-[10px] font-bold text-white">{{ $unreadCount > 99 ? '99+' : $unreadCount }}</span>
                @endif
            </button>
            <div x-cloak x-show="open" x-transition class="fixed inset-x-2 top-16 z-50 rounded-md border border-gray-200 bg-white shadow-lg sm:absolute sm:inset-x-auto sm:right-0 sm:top-auto sm:mt-2 sm:w-96">
                <div class="flex items-center justify-between border-b border-gray-100 px-4 py-2">
                    <span class="text-sm font-semibold">Notifications</span>
                    @if($unreadCount)
                        <form method="POST" action="{{ route('notifications.read-all') }}">@csrf<button class="text-xs text-brand-700 hover:underline">Mark all read</button></form>
                    @endif
                </div>
                <div class="max-h-96 divide-y divide-gray-100 overflow-y-auto">
                    @forelse($unreadNotifications as $n)
                        <a href="{{ route('notifications.open', $n->id) }}" class="block px-4 py-2.5 hover:bg-gray-50">
                            <span class="block text-sm font-medium text-gray-900">{{ $n->data['headline'] ?? 'Update' }}</span>
                            <span class="block truncate text-xs text-gray-500">{{ $n->data['reference'] ?? '' }} · {{ $n->data['subject'] ?? '' }}</span>
                            <span class="block text-[11px] text-gray-400">{{ $n->created_at->diffForHumans() }}</span>
                        </a>
                    @empty
                        <p class="px-4 py-6 text-center text-sm text-gray-500">You are all caught up.</p>
                    @endforelse
                </div>
                <a href="{{ route('notifications.index') }}" class="block border-t border-gray-100 px-4 py-2 text-center text-xs font-medium text-brand-700 hover:bg-gray-50">See all notifications</a>
            </div>
        </div>

        <div class="relative" x-data="{ open: false }" @click.outside="open = false">
            <button type="button" @click="open = !open" class="flex items-center gap-2 rounded-full border border-gray-200 bg-white p-0.5 pr-3 hover:bg-gray-50">
                <span class="flex h-8 w-8 items-center justify-center rounded-full bg-brand-700 text-xs font-bold text-white">{{ $user->initials() }}</span>
                <span class="hidden text-left leading-tight sm:block">
                    <span class="block text-sm font-medium text-gray-800">{{ $user->name }}</span>
                    <span class="block text-xs text-gray-500">{{ $user->designation ?: $user->rank->label() }}</span>
                </span>
            </button>
            <div x-cloak x-show="open" x-transition class="absolute right-0 mt-2 w-56 rounded-md border border-gray-200 bg-white py-1 shadow-lg">
                <div class="border-b border-gray-100 px-4 py-2 text-xs text-gray-500">
                    {{ $user->staff_id }} · {{ $user->rank->label() }}
                    @if($user->directorate)<br>{{ $user->directorate->name }}@endif
                </div>
                <a href="{{ route('profile.edit') }}" class="flex items-center gap-2 px-4 py-2 text-sm text-gray-700 hover:bg-gray-50"><x-icon name="user" class="h-4 w-4" /> My profile</a>
                <div class="px-1"><x-install-app class="flex w-full" /></div>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="flex w-full items-center gap-2 px-4 py-2 text-left text-sm text-gray-700 hover:bg-gray-50"><x-icon name="logout" class="h-4 w-4" /> Sign out</button>
                </form>
            </div>
        </div>
    </header>

    <main class="flex-1 px-4 py-6 sm:px-6 lg:px-8">
        @if (session('status'))
            <div class="mb-4 flex items-start gap-2 rounded-md border border-brand-200 bg-brand-50 px-4 py-3 text-sm text-brand-800" role="status">
                <x-icon name="check" class="h-5 w-5 shrink-0" /> <span>{{ session('status') }}</span>
            </div>
        @endif
        @if (session('warning'))
            <div class="mb-4 rounded-md border border-gold-400 bg-gold-50 px-4 py-3 text-sm text-gold-900" role="status">{{ session('warning') }}</div>
        @endif
        @if ($errors->any() && ! ($hideErrorSummary ?? false))
            <div class="mb-4 rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700" role="alert">
                <p class="font-semibold">Please correct the following:</p>
                <ul class="mt-1 list-inside list-disc">
                    @foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach
                </ul>
            </div>
        @endif

        @isset($header)
            @unless($plain)
                <div class="mb-5 flex flex-wrap items-end justify-between gap-3">
                    <div class="min-w-0">
                        <nav aria-label="Breadcrumb">
                            <ol class="flex flex-wrap items-center gap-1 text-xs text-gray-500">
                                <li><a href="{{ route('dashboard') }}" class="hover:text-brand-700 hover:underline">Home</a></li>
                                @foreach($crumbs as $crumb)
                                    <li aria-hidden="true" class="text-gray-300">/</li>
                                    <li>@if($crumb['url'])<a href="{{ $crumb['url'] }}" class="hover:text-brand-700 hover:underline">{{ $crumb['label'] }}</a>@else{{ $crumb['label'] }}@endif</li>
                                @endforeach
                            </ol>
                        </nav>
                        <h1 class="mt-1 text-2xl font-bold tracking-tight text-brand-800">{{ $header }}</h1>
                    </div>
                    @isset($actions)<div class="flex flex-wrap items-center gap-2">{{ $actions }}</div>@endisset
                </div>
            @endunless
        @endisset

        {{ $slot }}
    </main>

    <footer class="flex flex-wrap items-center justify-between gap-2 border-t border-gray-200 bg-white px-6 py-3 text-xs text-gray-500">
        <span>© {{ now()->year }} {{ \App\Models\Setting::get('org_name') }} — {{ \App\Models\Setting::get('state_name') ?: 'Katsina State Government' }}</span>
        <span>{{ $orgShort }} e-Office · Internal use only · Every action is recorded.</span>
    </footer>
</div>
</body>
</html>
