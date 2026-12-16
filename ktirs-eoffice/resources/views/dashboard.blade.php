<x-app-layout title="Dashboard" plain>
    <x-slot name="header">Dashboard</x-slot>

    @php
        $tones = [
            'brand' => 'bg-brand-50 text-brand-700',
            'slate' => 'bg-slate-100 text-slate-700',
            'red' => 'bg-red-50 text-red-600',
            'gold' => 'bg-gold-50 text-gold-700',
        ];
        $hour = (int) now()->format('G');
        $greeting = $hour < 12 ? 'Good morning' : ($hour < 16 ? 'Good afternoon' : 'Good evening');
    @endphp

    {{-- Banner, as on the earlier KTIRS-DAS dashboard --}}
    <section class="relative mb-6 overflow-hidden rounded-2xl bg-gradient-to-br from-brand-700 via-brand-800 to-brand-950 px-6 py-6 text-white shadow-md">
        <div aria-hidden="true" class="pointer-events-none absolute -right-16 -top-20 h-64 w-64 rounded-full bg-white/5"></div>
        <div aria-hidden="true" class="pointer-events-none absolute -bottom-24 right-24 h-56 w-56 rounded-full bg-gold-400/10"></div>
        <h1 class="relative text-xl font-bold tracking-tight sm:text-2xl">{{ \App\Models\Setting::get('org_name') }}</h1>
        <p class="relative mt-1 text-sm text-brand-100">{{ $greeting }}, {{ $user->name }}</p>
        <dl class="relative mt-5 grid grid-cols-2 gap-x-8 gap-y-3 text-sm sm:flex sm:flex-wrap">
            <div><dt class="sr-only">Role</dt><dd class="font-semibold">{{ $user->designation ?: $user->rank->label() }}</dd><dd class="text-xs text-brand-200">Your role</dd></div>
            <div><dt class="sr-only">Scope</dt><dd class="font-semibold">{{ $user->scopeLabel() }}</dd><dd class="text-xs text-brand-200">Your office</dd></div>
            <div><dt class="sr-only">Today</dt><dd class="font-semibold">{{ now()->format('l, j F Y') }}</dd><dd class="text-xs text-brand-200">Today</dd></div>
            <div><dt class="sr-only">System</dt><dd class="font-semibold">{{ \App\Models\Setting::get('org_short_name') }} e-Office</dd><dd class="text-xs text-brand-200">System</dd></div>
        </dl>
        @if($clock)
            @php $cd = $clock['day']; @endphp
            <div class="relative mt-5 flex flex-wrap items-center gap-3 border-t border-white/15 pt-4 text-sm sm:absolute sm:right-6 sm:top-6 sm:mt-0 sm:border-0 sm:pt-0" aria-label="Attendance">
                <span class="text-brand-100">
                    @if($cd?->clock_in_at) In {{ $cd->clock_in_at->format('H:i') }}@if($cd->clock_out_at) · out {{ $cd->clock_out_at->format('H:i') }}@endif
                    @elseif($cd) {{ $cd->status->label() }}
                    @else Not clocked in @endif
                </span>
                @if($clock['device'])
                    <span class="rounded-lg border border-white/30 px-3 py-1.5 text-brand-50"><x-icon name="clock" class="inline h-4 w-4" /> Use the fingerprint clock at the gate</span>
                @elseif(! $cd?->clock_in_at)
                    <form method="POST" action="{{ route('attendance.clock-in') }}">@csrf<button class="inline-flex items-center gap-1.5 rounded-lg bg-gold-400 px-4 py-2 font-semibold text-brand-950 shadow hover:bg-gold-300"><x-icon name="clock" class="h-4 w-4" /> Clock in</button></form>
                @elseif(! $cd->clock_out_at)
                    <form method="POST" action="{{ route('attendance.clock-out') }}">@csrf<button class="inline-flex items-center gap-1.5 rounded-lg border border-white/40 px-4 py-2 font-semibold text-white hover:bg-white/10"><x-icon name="logout" class="h-4 w-4" /> Clock out</button></form>
                @endif
            </div>
        @endif
    </section>
    @error('clock')<p class="form-error -mt-4 mb-4">{{ $message }}</p>@enderror

    @if($actingFor->isNotEmpty())
        <div class="mb-6 rounded-md border border-gold-300 bg-gold-50 px-4 py-3 text-sm text-gold-800">
            You can currently act on behalf of
            <strong>{{ $actingFor->map(fn ($p) => $p->name.' ('.($p->designation ?: $p->rank->label()).')')->join(', ', ' and ') }}</strong>.
            Anything you do for them is recorded as "by {{ $user->name }} on behalf of …".
        </div>
    @endif

    @if($toConfirm->isNotEmpty())
        <div class="mb-6 rounded-md border border-gold-300 bg-gold-50 px-4 py-3 text-sm text-gold-900">
            <p class="font-medium">Store items issued to you: please confirm you received them.</p>
            <ul class="mt-1 space-y-0.5">
                @foreach($toConfirm as $v)
                    <li><a href="{{ route('stores.vouchers.show', $v) }}" class="font-mono text-xs text-brand-800 underline">{{ $v->number }}</a>
                        {{ $v->document ? 'for '.$v->document->reference : '' }} · {{ $v->occurred_at->format('j M') }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <section aria-label="My work" class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
        @foreach($myWork as $item)
            <a href="{{ route($item['route']) }}" class="card flex items-center gap-4 p-4 transition hover:-translate-y-0.5 hover:shadow-md">
                <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl {{ $tones[$item['tone']] }}"><x-icon :name="$item['icon']" class="h-6 w-6" /></span>
                <span class="min-w-0">
                    <span class="block font-mono text-2xl font-bold leading-none text-gray-900">{{ $item['value'] }}</span>
                    <span class="mt-1 block text-[11px] font-semibold uppercase tracking-wide text-gray-600">{{ $item['label'] }}</span>
                    <span class="block text-xs text-gray-400">{{ $item['sub'] }}</span>
                </span>
            </a>
        @endforeach
    </section>

    <div class="mt-6 grid grid-cols-1 gap-6 xl:grid-cols-3">
        <section class="card xl:col-span-2">
            <div class="card-header"><h3 class="flex items-center gap-2 font-semibold"><x-icon name="inbox" class="h-4 w-4 text-brand-600" /> Awaiting my action</h3><a href="{{ route('inbox.index') }}" class="text-sm text-brand-700 hover:underline">Open inbox</a></div>
            <div class="card-body space-y-2">
                @forelse($awaiting as $doc)
                    <x-doc.card :document="$doc" mode="inbox" :sla="$sla" />
                @empty
                    <p class="text-sm text-gray-500">Nothing is waiting for you. <a href="{{ route('documents.create') }}" class="text-brand-700 underline">Write a memo</a>.</p>
                @endforelse
            </div>
        </section>

        <div class="space-y-6">
        <section class="card">
            <div class="card-header"><h3 class="flex items-center gap-2 font-semibold"><x-icon name="squares" class="h-4 w-4 text-brand-600" /> Quick actions</h3></div>
            <div class="card-body grid grid-cols-2 gap-2">
                @foreach($quick as $q)
                    <a href="{{ $q['url'] }}" class="flex items-center gap-2 rounded-lg border border-brand-200 px-3 py-2 text-sm font-medium text-brand-800 transition hover:border-brand-400 hover:bg-brand-50">
                        <x-icon :name="$q['icon']" class="h-4 w-4 shrink-0 text-brand-600" /> <span class="truncate">{{ $q['label'] }}</span>
                    </a>
                @endforeach
            </div>
        </section>

        @if($workPanel['parts']->isNotEmpty() || $workPanel['tasks']->isNotEmpty() || $workPanel['reviewParts'] || $workPanel['reviewTasks'])
            <section class="card">
                <div class="card-header"><h3 class="flex items-center gap-2 font-semibold"><x-icon name="megaphone" class="h-4 w-4 text-brand-600" /> Directives and tasks</h3><a href="{{ route('tasks.index') }}" class="text-sm text-brand-700 hover:underline">My tasks</a></div>
                <ul class="divide-y divide-gray-100 text-sm">
                    @foreach($workPanel['parts'] as $a)
                        <li class="px-4 py-2">
                            <a href="{{ route('directives.show', $a->directive) }}" class="block truncate font-medium text-gray-900 hover:underline">{{ $a->directive->subject }}</a>
                            <span class="text-xs text-gray-500">Directive · {{ $a->status->label() }} · <span @class(['font-semibold text-red-700' => $a->directive->isOverdue()])>due {{ $a->directive->due_on->format('j M') }}</span></span>
                        </li>
                    @endforeach
                    @foreach($workPanel['tasks'] as $t)
                        <li class="px-4 py-2">
                            <a href="{{ route('tasks.show', $t) }}" class="block truncate text-gray-800 hover:underline">{{ $t->title }}</a>
                            <span class="text-xs text-gray-500">Task · {{ $t->status->label() }}@if($t->due_on) · <span @class(['font-semibold text-red-700' => $t->isOverdue()])>due {{ $t->due_on->format('j M') }}</span>@endif</span>
                        </li>
                    @endforeach
                </ul>
                @if($workPanel['reviewParts'] || $workPanel['reviewTasks'])
                    <div class="flex flex-wrap gap-3 border-t border-gray-100 px-4 py-2 text-xs">
                        @if($workPanel['reviewParts'])<a href="{{ route('directives.index', ['view' => 'given', 'status' => 'review']) }}" class="text-brand-700 hover:underline">{{ $workPanel['reviewParts'] }} directive {{ Str::plural('part', $workPanel['reviewParts']) }} to accept</a>@endif
                        @if($workPanel['reviewTasks'])<a href="{{ route('tasks.index', ['view' => 'given']) }}" class="text-brand-700 hover:underline">{{ $workPanel['reviewTasks'] }} {{ Str::plural('task', $workPanel['reviewTasks']) }} to accept</a>@endif
                    </div>
                @endif
            </section>
        @endif

        @if($intelPanel)
            <section class="card">
                <div class="card-header"><h3 class="flex items-center gap-2 font-semibold"><x-icon name="shield" class="h-4 w-4 text-brand-600" /> Intelligence</h3><a href="{{ route('intelligence.cases.index') }}" class="text-sm text-brand-700 hover:underline">Cases</a></div>
                <dl class="grid grid-cols-4 gap-2 px-4 py-3 text-center text-sm">
                    <div><dt class="text-xs text-gray-500">Live</dt><dd class="text-xl font-bold">{{ $intelPanel['live'] }}</dd></div>
                    <div><dt class="text-xs text-gray-500"><a href="{{ route('intelligence.cases.index', ['status' => 'review']) }}" class="hover:underline">For review</a></dt><dd class="text-xl font-bold text-violet-700">{{ $intelPanel['review'] }}</dd></div>
                    <div><dt class="text-xs text-gray-500"><a href="{{ route('intelligence.cases.index', ['status' => 'overdue']) }}" class="hover:underline">Late</a></dt><dd @class(['text-xl font-bold', 'text-red-700' => $intelPanel['overdue']])>{{ $intelPanel['overdue'] }}</dd></div>
                    <div><dt class="text-xs text-gray-500"><a href="{{ route('intelligence.tips.index') }}" class="hover:underline">Information</a></dt><dd class="text-xl font-bold text-gold-700">{{ $intelPanel['tips'] }}</dd></div>
                </dl>
            </section>
        @endif

        @if($attendancePanel)
            <section class="card">
                <div class="card-header"><h3 class="flex items-center gap-2 font-semibold"><x-icon name="clock" class="h-4 w-4 text-brand-600" /> Attendance today</h3><a href="{{ route('attendance.register') }}" class="text-sm text-brand-700 hover:underline">Register</a></div>
                <dl class="grid grid-cols-3 gap-2 px-4 py-3 text-center text-sm">
                    <div><dt class="text-xs text-gray-500">In</dt><dd class="text-xl font-bold">{{ $attendancePanel['in'] }}<span class="text-xs font-normal text-gray-400">/{{ $attendancePanel['expected'] }}</span></dd></div>
                    <div><dt class="text-xs text-gray-500">Late</dt><dd class="text-xl font-bold text-gold-700">{{ $attendancePanel['late'] }}</dd></div>
                    <div><dt class="text-xs text-gray-500">Away</dt><dd class="text-xl font-bold">{{ $attendancePanel['away'] }}</dd></div>
                </dl>
                @if($attendancePanel['to_decide'] || $attendancePanel['to_confirm'])
                    <div class="flex flex-wrap gap-3 border-t border-gray-100 px-4 py-2 text-xs">
                        @if($attendancePanel['to_decide'])<a href="{{ route('attendance.exceptions') }}" class="text-brand-700 hover:underline">{{ $attendancePanel['to_decide'] }} explained, to decide</a>@endif
                        @if($attendancePanel['to_confirm'])<a href="{{ route('attendance.outside') }}" class="text-brand-700 hover:underline">{{ $attendancePanel['to_confirm'] }} outside duty to confirm</a>@endif
                    </div>
                @endif
            </section>
        @endif

        <section class="card">
            <div class="card-header"><h3 class="font-semibold">Recent circulars</h3><a href="{{ route('circulars.index') }}" class="text-sm text-brand-700 hover:underline">All circulars</a></div>
            <ul class="divide-y divide-gray-100 text-sm">
                @forelse($circulars as $c)
                    @php $mine = $c->reads->first(); $todo = ! $mine?->read_at || ($c->requires_ack && ! $mine?->acknowledged_at); @endphp
                    <li class="px-4 py-2">
                        <a href="{{ route('circulars.show', $c) }}" @class(['block truncate hover:underline', 'font-semibold text-gray-900' => $todo, 'text-gray-700' => ! $todo])>{{ $c->title }}</a>
                        <span class="text-xs text-gray-500">
                            {{ $c->published_at->format('j M Y') }} · {{ $c->issuer?->designation ?: $c->issuer?->name }}
                            @if(! $mine?->read_at)<span class="badge ml-1 bg-gold-100 text-gold-900">New</span>
                            @elseif($c->requires_ack && ! $mine?->acknowledged_at)<span class="badge ml-1 bg-gold-100 text-gold-900">Please acknowledge</span>@endif
                        </span>
                    </li>
                @empty
                    <li class="px-4 py-3 text-gray-500">No circulars yet.</li>
                @endforelse
            </ul>
        </section>
        </div>
    </div>

    @if($orgWide)
        <section class="card mt-6">
            <div class="card-header">
                <h3 class="font-semibold">Organisation-wide: pending by department</h3>
                <span class="text-xs text-gray-500">Overdue = with one person over {{ $sla }} working days</span>
            </div>
            <div class="overflow-x-auto">
                <table class="table">
                    <thead><tr><th>Department</th><th>Director</th><th class="text-right">Pending</th><th class="text-right">Overdue</th></tr></thead>
                    <tbody>
                    @foreach($orgWide as $row)
                        <tr>
                            <td class="font-medium">{{ $row['directorate']->name }} <span class="text-gray-400">({{ $row['directorate']->abbreviation }})</span></td>
                            <td>{{ $row['directorate']->head?->name ?? '—' }}</td>
                            <td class="text-right">{{ $row['pending'] }}</td>
                            <td @class(['text-right', 'font-bold text-red-600' => $row['overdue']])>{{ $row['overdue'] }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif

    @if($oldest && $oldest->isNotEmpty())
        <section class="card mt-6">
            <div class="card-header"><h3 class="font-semibold">Longest overdue</h3></div>
            <div class="overflow-x-auto">
                <table class="table">
                    <thead><tr><th>Reference</th><th>Subject</th><th>With</th><th class="text-right">Working days</th></tr></thead>
                    <tbody>
                    @foreach($oldest as $doc)
                        <tr>
                            <td class="font-mono text-xs"><a href="{{ route('documents.show', $doc) }}" class="text-brand-700 hover:underline">{{ $doc->reference }}</a></td>
                            <td class="max-w-xs truncate">{{ $doc->subject }}</td>
                            <td>{{ $doc->holder?->name }}</td>
                            <td class="text-right font-bold text-red-600">{{ $doc->daysPending() }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif

    @if($filesPanel)
        <section class="card mt-6">
            <div class="card-header"><h3 class="font-semibold">Files</h3><a href="{{ route('files.index') }}" class="text-sm text-brand-700 hover:underline">File registry</a></div>
            <div class="grid grid-cols-1 gap-4 p-4 text-sm sm:grid-cols-3">
                <div class="sm:col-span-2">
                    <p class="mb-2 text-gray-500">Files with you</p>
                    @forelse($filesPanel['with_me'] as $f)
                        <a href="{{ route('files.show', $f) }}" class="flex items-baseline justify-between gap-3 border-b border-gray-100 py-1.5 hover:bg-gray-50">
                            <span class="min-w-0 truncate"><span class="font-mono text-xs font-semibold text-brand-800">{{ $f->file_number }}</span> {{ $f->title }}</span>
                            <span @class(['shrink-0 text-xs', 'font-semibold text-red-700' => $f->isOverdue(), 'text-gray-500' => ! $f->isOverdue()])>{{ $f->isOverdue() ? 'Overdue since' : 'Return by' }} {{ $f->due_back_on?->format('j M') }}</span>
                        </a>
                    @empty
                        <p class="text-gray-500">None.</p>
                    @endforelse
                </div>
                <dl class="space-y-3">
                    <div><dt class="text-gray-500">Requests for you to decide</dt><dd class="text-2xl font-bold {{ $filesPanel['to_decide'] ? 'text-gold-800' : '' }}"><a href="{{ route('files.index', ['mine' => 'custody']) }}" class="hover:underline">{{ $filesPanel['to_decide'] }}</a></dd></div>
                    @if($filesPanel['overdue'] !== null)
                        <div><dt class="text-gray-500">Files overdue for return</dt><dd class="text-2xl font-bold {{ $filesPanel['overdue'] ? 'text-red-700' : '' }}"><a href="{{ route('files.index', ['where' => 'overdue']) }}" class="hover:underline">{{ $filesPanel['overdue'] }}</a></dd></div>
                    @endif
                </dl>
            </div>
        </section>
    @endif

    @if($registry)
        <section class="card mt-6">
            <div class="card-header"><h3 class="font-semibold">{{ $registry['office'] ? $registry['office'].": letters" : 'Registry' }}</h3>
                <span class="flex gap-3 text-sm"><a href="{{ route('incoming.create') }}" class="text-brand-700 hover:underline">Log a letter</a><a href="{{ route('dispatch.index') }}" class="text-brand-700 hover:underline">Dispatch</a></span></div>
            <dl class="grid grid-cols-2 gap-4 p-4 text-sm sm:grid-cols-5">
                <div><dt class="text-gray-500">Letters logged today</dt><dd class="text-2xl font-bold">{{ $registry['logged_today'] }}</dd></div>
                <div><dt class="text-gray-500">Incoming letters overdue</dt><dd class="text-2xl font-bold {{ $registry['incoming_overdue'] ? 'text-red-700' : '' }}"><a href="{{ route('incoming.index', ['state' => 'overdue']) }}" class="hover:underline">{{ $registry['incoming_overdue'] }}</a></dd></div>
                <div><dt class="text-gray-500">Letters not yet filed</dt><dd class="text-2xl font-bold {{ $registry['unfiled'] ? 'text-purple-700' : '' }}"><a href="{{ route('incoming.index', ['state' => 'unfiled']) }}" class="hover:underline">{{ $registry['unfiled'] }}</a></dd></div>
                <div><dt class="text-gray-500">Waiting for dispatch</dt><dd class="text-2xl font-bold {{ $registry['awaiting_dispatch'] ? 'text-gold-800' : '' }}"><a href="{{ route('dispatch.index', ['status' => 'pending']) }}" class="hover:underline">{{ $registry['awaiting_dispatch'] }}</a></dd></div>
                <div><dt class="text-gray-500">Dispatched, delivery not confirmed</dt><dd class="text-2xl font-bold"><a href="{{ route('dispatch.index', ['status' => 'dispatched']) }}" class="hover:underline">{{ $registry['awaiting_delivery'] }}</a></dd></div>
            </dl>
        </section>
    @endif

    @if($revenuePanel)
        @php $rp = $revenuePanel; @endphp
        <section class="card mt-6">
            <div class="card-header"><h3 class="font-semibold">Revenue</h3><a href="{{ route('revenue.index') }}" class="text-sm text-brand-700 hover:underline">Monthly returns</a></div>
            <dl class="grid grid-cols-2 gap-4 p-4 text-sm sm:grid-cols-4">
                <div><dt class="text-gray-500">Returns for {{ $rp['month'] }} received</dt><dd class="text-2xl font-bold"><a href="{{ route('revenue.index') }}" class="hover:underline">{{ $rp['received'] }} <span class="text-base font-normal text-gray-500">of {{ $rp['offices'] }}</span></a></dd></div>
                <div><dt class="text-gray-500">Late, not yet sent</dt><dd class="text-2xl font-bold {{ $rp['late'] ? 'text-red-700' : '' }}"><a href="{{ route('revenue.reports', ['report' => 'status']) }}" class="hover:underline">{{ $rp['late'] }}</a></dd></div>
                <div><dt class="text-gray-500">Waiting for you</dt><dd class="text-2xl font-bold {{ $rp['waiting'] ? 'text-gold-800' : '' }}"><a href="{{ route('revenue.index') }}" class="hover:underline">{{ $rp['waiting'] }}</a></dd></div>
                <div><dt class="text-gray-500">{{ $rp['year'] }} to date against target</dt>
                    <dd class="text-2xl font-bold"><a href="{{ route('revenue.reports') }}" class="hover:underline">{{ \App\Services\Revenue\RevenueReportService::percent($rp['collected'], $rp['target']) }}</a></dd>
                    <dd class="text-xs text-gray-500">₦{{ number_format($rp['collected']) }} of ₦{{ number_format($rp['target']) }} (accepted returns)</dd></div>
            </dl>
        </section>
    @endif

    @if($financePanel)
        @php $fp = $financePanel; @endphp
        <section class="card mt-6">
            <div class="card-header"><h3 class="font-semibold">Finance &amp; Accounts</h3><a href="{{ route('finance.payments.index') }}" class="text-sm text-brand-700 hover:underline">Payments</a></div>
            <dl class="grid grid-cols-2 gap-4 p-4 text-sm sm:grid-cols-4">
                <div><dt class="text-gray-500">Approved vouchers waiting for payment</dt><dd class="text-2xl font-bold {{ $fp['waiting'] && $fp['canRecord'] ? 'text-gold-800' : '' }}"><a href="{{ route('finance.payments.index') }}" class="hover:underline">{{ $fp['waiting'] }}</a></dd></div>
                <div><dt class="text-gray-500">Still to pay on them</dt><dd class="text-2xl font-bold"><a href="{{ route('finance.reports', ['report' => 'outstanding']) }}" class="hover:underline">₦{{ number_format($fp['outstanding']) }}</a></dd></div>
                <div><dt class="text-gray-500">Paid this month</dt><dd class="text-2xl font-bold"><a href="{{ route('finance.reports', ['report' => 'payments', 'from' => now()->startOfMonth()->toDateString()]) }}" class="hover:underline">₦{{ number_format($fp['paidMonth']) }}</a></dd></div>
                <div><dt class="text-gray-500">{{ $fp['year'] }} budget used</dt>
                    <dd class="text-2xl font-bold"><a href="{{ route('finance.budget.index') }}" class="hover:underline">{{ $fp['revised'] > 0 ? number_format($fp['used'] / $fp['revised'] * 100, 1).'%' : '—' }}</a></dd>
                    <dd class="text-xs text-gray-500">₦{{ number_format($fp['used']) }} paid and committed of ₦{{ number_format($fp['revised']) }}</dd></div>
            </dl>
        </section>
    @endif

    @if($taxAuditPanel)
        @php $tp = $taxAuditPanel; @endphp
        <section class="card mt-6">
            <div class="card-header"><h3 class="font-semibold">Tax audit</h3><a href="{{ route('tax-audit.cases.index') }}" class="text-sm text-brand-700 hover:underline">Audit cases</a></div>
            <dl class="grid grid-cols-2 gap-4 p-4 text-sm sm:grid-cols-4">
                <div><dt class="text-gray-500">Open audits</dt><dd class="text-2xl font-bold"><a href="{{ route('tax-audit.cases.index', ['status' => 'open']) }}" class="hover:underline">{{ $tp['open'] }}</a></dd>
                    @if($tp['overdue'])<dd class="text-xs text-red-700">{{ $tp['overdue'] }} with the taxpayer's response overdue</dd>@endif</div>
                <div><dt class="text-gray-500">Assessed by audit in {{ $tp['year'] }}</dt><dd class="text-2xl font-bold">₦{{ number_format($tp['assessed']) }}</dd></div>
                <div><dt class="text-gray-500">Collected on those assessments</dt><dd class="text-2xl font-bold">₦{{ number_format($tp['collected']) }}</dd>
                    @if($tp['assessed'] > 0)<dd class="text-xs text-gray-500">{{ number_format($tp['collected'] / $tp['assessed'] * 100, 1) }}% of what was assessed</dd>@endif</div>
                <div><dt class="text-gray-500">Enforcement follow-ups due</dt><dd class="text-2xl font-bold {{ $tp['followUps'] ? 'text-gold-800' : '' }}"><a href="{{ route('tax-audit.enforcement.index', ['due' => 1]) }}" class="hover:underline">{{ $tp['followUps'] }}</a></dd></div>
            </dl>
        </section>
    @endif

    @if($taxAdminPanel)
        @php $ta = $taxAdminPanel; @endphp
        <section class="card mt-6">
            <div class="card-header"><h3 class="font-semibold">Tax administration</h3><a href="{{ route('tax-admin.reports') }}" class="text-sm text-brand-700 hover:underline">Reports</a></div>
            <dl @class(['grid grid-cols-2 gap-4 p-4 text-sm', 'sm:grid-cols-5' => $ta['unmatched'] === null, 'sm:grid-cols-6' => $ta['unmatched'] !== null])>
                <div><dt class="text-gray-500">Owed on assessments</dt><dd class="text-2xl font-bold">₦{{ number_format($ta['owed']) }}</dd></div>
                <div><dt class="text-gray-500">Assessments overdue</dt><dd class="text-2xl font-bold {{ $ta['overdue'] ? 'text-red-700' : '' }}"><a href="{{ route('tax-admin.assessments.index', ['overdue' => 1]) }}" class="hover:underline">{{ $ta['overdue'] }}</a></dd></div>
                <div><dt class="text-gray-500">TCC applications being processed</dt><dd class="text-2xl font-bold {{ $ta['tcc_overdue'] ? 'text-red-700' : '' }}"><a href="{{ route('tax-admin.tcc.index') }}" class="hover:underline">{{ $ta['tcc'] }}</a>@if($ta['tcc_overdue'])<span class="ml-1 text-sm font-normal">({{ $ta['tcc_overdue'] }} overdue)</span>@endif</dd></div>
                <div><dt class="text-gray-500">Objections open</dt><dd class="text-2xl font-bold {{ $ta['objections'] ? 'text-gold-800' : '' }}"><a href="{{ route('tax-admin.objections.index') }}" class="hover:underline">{{ $ta['objections'] }}</a></dd></div>
                <div><dt class="text-gray-500">Refund claims to decide</dt><dd class="text-2xl font-bold"><a href="{{ route('tax-admin.refunds.index') }}" class="hover:underline">{{ $ta['refunds'] }}</a></dd></div>
                @if($ta['unmatched'] !== null)<div><dt class="text-gray-500">Bank credits not matched</dt><dd class="text-2xl font-bold {{ $ta['unmatched'] ? 'text-gold-800' : '' }}"><a href="{{ route('revenue.bank.index', ['status' => 'unmatched', 'from' => today()->subYear()->toDateString()]) }}" class="hover:underline">{{ $ta['unmatched'] }}</a></dd></div>@endif
            </dl>
        </section>
    @endif

    @if($diaryPanel)
        @php $dp = $diaryPanel; @endphp
        <section class="card mt-6">
            <div class="card-header"><h3 class="font-semibold">{{ $dp['runs'] ? 'Today in the '.\App\Support\Office::label($dp['office']) : 'Your appointments' }}</h3>
                <a href="{{ route($dp['runs'] ? 'diary.index' : 'diary.mine') }}" class="text-sm text-brand-700 hover:underline">{{ $dp['runs'] ? 'The diary' : 'My appointments' }}</a></div>
            <div class="grid grid-cols-1 gap-4 p-4 text-sm lg:grid-cols-3">
                <div class="lg:col-span-2">
                    @if($dp['runs'])
                        <ul class="space-y-2">
                            @forelse($dp['today'] as $row)
                                @php $e = $row['entry']; $m = $row['meeting']; @endphp
                                <li class="flex gap-3">
                                    <span class="w-24 shrink-0 font-mono text-xs text-gray-600">{{ $e ? ($e->isAway() || $e->spansDays() ? 'All day' : $e->timeRange()) : $m->starts_at->format('H:i') }}</span>
                                    <span class="min-w-0">@if($e)<a href="{{ route('diary.entries.show', $e) }}" class="font-medium text-brand-700 hover:underline">{{ $e->title }}</a>
                                        <span class="block text-xs text-gray-500">{{ collect([$e->kindLabel(), $e->with_whom, $e->location])->filter()->implode(' · ') }}</span>
                                        @else<a href="{{ route('meetings.show', $m) }}" class="font-medium text-brand-700 hover:underline">{{ $m->title }}</a>
                                        <span class="block text-xs text-gray-500">Committee meeting · {{ $m->venue }}</span>@endif</span>
                                </li>
                            @empty
                                <li class="text-gray-500">Nothing booked today.</li>
                            @endforelse
                        </ul>
                    @else
                        <ul class="space-y-2">
                            @forelse($dp['expected'] as $e)
                                <li><a href="{{ route('diary.entries.show', $e) }}" class="font-medium text-brand-700 hover:underline">{{ $e->title }}</a>
                                    <span class="block text-xs text-gray-500">{{ $e->when() }}@if($e->location) · {{ $e->location }}@endif · {{ \App\Support\Office::label($e->office) }}</span></li>
                            @empty
                                <li class="text-gray-500">Nothing in the next seven days.</li>
                            @endforelse
                        </ul>
                    @endif
                </div>
                <dl class="grid grid-cols-2 gap-4">
                    @if($dp['runs'])
                        <div><dt class="text-gray-500">Requests to answer</dt><dd class="text-2xl font-bold"><a href="{{ route('diary.requests.index') }}" class="hover:underline">{{ $dp['requests'] }}</a></dd></div>
                        <div><dt class="text-gray-500">Visitors waiting</dt><dd class="text-2xl font-bold"><a href="{{ route('diary.visitors.index') }}" class="hover:underline">{{ $dp['waiting'] }}</a></dd></div>
                    @else
                        <div><dt class="text-gray-500">Requests waiting</dt><dd class="text-2xl font-bold"><a href="{{ route('diary.mine') }}" class="hover:underline">{{ $dp['pending'] }}</a></dd></div>
                    @endif
                </dl>
            </div>
        </section>
    @endif

    @if($travelPanel)
        @php $tp = $travelPanel; @endphp
        <section class="card mt-6">
            <div class="card-header"><h3 class="font-semibold">Travel</h3><a href="{{ route('travel.index') }}" class="text-sm text-brand-700 hover:underline">Travel requests</a></div>
            <div class="grid grid-cols-1 gap-4 p-4 text-sm lg:grid-cols-3">
                <div class="lg:col-span-2">
                    <ul class="space-y-2">
                        @forelse($tp['mine'] as $t)
                            <li><a href="{{ route('travel.show', $t) }}" class="font-medium text-brand-700 hover:underline">{{ $t->destination }}</a>
                                <span class="badge {{ $t->stateClasses() }}">{{ $t->stateLabel() }}</span>
                                <span class="block text-xs text-gray-500">{{ $t->period() }} · {{ $t->number }}</span></li>
                        @empty
                            <li class="text-gray-500">No travel of your own to report or retire.</li>
                        @endforelse
                    </ul>
                </div>
                <dl class="grid grid-cols-2 gap-4">
                    @if($tp['decide'])<div><dt class="text-gray-500">To recommend or approve</dt><dd class="text-2xl font-bold"><a href="{{ route('travel.index', ['status' => 'decide']) }}" class="hover:underline">{{ $tp['decide'] }}</a></dd></div>@endif
                    @if($tp['overdue'])<div><dt class="text-gray-500">Your retirements overdue</dt><dd class="text-2xl font-bold text-red-700"><a href="{{ route('travel.index', ['status' => 'mine']) }}" class="hover:underline">{{ $tp['overdue'] }}</a></dd></div>@endif
                    @if($tp['finance'])
                        <div><dt class="text-gray-500">Advances to pay</dt><dd class="text-2xl font-bold"><a href="{{ route('travel.index', ['status' => 'advance']) }}" class="hover:underline">{{ $tp['advance'] }}</a></dd></div>
                        <div><dt class="text-gray-500">Retirements to check</dt><dd class="text-2xl font-bold"><a href="{{ route('travel.index', ['status' => 'retiring']) }}" class="hover:underline">{{ $tp['check'] }}</a></dd></div>
                        <div><dt class="text-gray-500">Advances overdue</dt><dd class="text-2xl font-bold {{ $tp['outstanding'] ? 'text-red-700' : '' }}"><a href="{{ route('travel.index', ['status' => 'overdue']) }}" class="hover:underline">{{ $tp['outstanding'] }}</a></dd></div>
                    @endif
                </dl>
            </div>
        </section>
    @endif

    @if($correspondencePanel)
        @php $cp = $correspondencePanel; @endphp
        <section class="card mt-6">
            <div class="card-header"><h3 class="font-semibold">Correspondence</h3><a href="{{ route('correspondence.index') }}" class="text-sm text-brand-700 hover:underline">Replies we owe</a></div>
            <div class="grid grid-cols-1 gap-4 p-4 text-sm lg:grid-cols-3">
                <div class="lg:col-span-2">
                    <p class="mb-2 text-gray-500">{{ $cp['runs'] ? 'Due next in your office' : 'Replies you are preparing' }}</p>
                    <ul class="space-y-2">
                        @foreach($cp['next'] as $t)
                            <li class="flex flex-wrap items-start justify-between gap-2">
                                <span><a href="{{ route('documents.show', $t->document) }}#reply" class="font-medium text-brand-700 hover:underline">{{ \Illuminate\Support\Str::limit($t->document->subject, 70) }}</a>
                                    <span class="block text-xs text-gray-500">{{ $t->isOwed() ? 'From' : 'Awaited from' }} {{ $t->party() }} · {{ $t->officer?->name }}</span></span>
                                <span class="badge {{ $t->stateClasses() }}">{{ $t->stateLabel() }}</span>
                            </li>
                        @endforeach
                    </ul>
                </div>
                <dl class="grid grid-cols-2 gap-4">
                    @if($cp['mine'])<div><dt class="text-gray-500">Replies you owe</dt><dd class="text-2xl font-bold"><a href="{{ route('correspondence.index', ['mine' => 1]) }}" class="hover:underline">{{ $cp['mine'] }}</a>
                        @if($cp['mineOverdue'])<div class="text-xs font-normal text-red-700">{{ $cp['mineOverdue'] }} overdue</div>@endif</dd></div>@endif
                    @if($cp['runs'])
                        <div><dt class="text-gray-500">Replies we owe</dt><dd class="text-2xl font-bold"><a href="{{ route('correspondence.index') }}" class="hover:underline">{{ $cp['owed'] }}</a>
                            @if($cp['owedOverdue'])<div class="text-xs font-normal text-red-700">{{ $cp['owedOverdue'] }} overdue</div>@endif</dd></div>
                        <div><dt class="text-gray-500">Replies we await</dt><dd class="text-2xl font-bold"><a href="{{ route('correspondence.index', ['direction' => 'awaited']) }}" class="hover:underline">{{ $cp['awaited'] }}</a>
                            @if($cp['awaitedOverdue'])<div class="text-xs font-normal text-red-700">{{ $cp['awaitedOverdue'] }} past their date</div>@endif</dd></div>
                    @endif
                </dl>
            </div>
        </section>
    @endif

    @if($meetingsPanel)
        @php $mp = $meetingsPanel; @endphp
        <section class="card mt-6">
            <div class="card-header"><h3 class="font-semibold">Meetings</h3><a href="{{ route('meetings.index') }}" class="text-sm text-brand-700 hover:underline">All meetings</a></div>
            <div class="grid grid-cols-1 gap-4 p-4 text-sm lg:grid-cols-3">
                <div class="lg:col-span-2">
                    <p class="mb-2 text-gray-500">Coming up in the next 14 days</p>
                    <ul class="space-y-2">
                        @forelse($mp['upcoming'] as $m)
                            <li><a href="{{ route('meetings.show', $m) }}" class="font-medium text-brand-700 hover:underline">{{ $m->title }}</a>
                                <div class="text-xs text-gray-500">{{ $m->starts_at->format('D j M, H:i') }} · {{ $m->venue }}</div></li>
                        @empty
                            <li class="text-gray-500">No meeting for you.</li>
                        @endforelse
                    </ul>
                </div>
                <dl class="grid grid-cols-2 gap-4">
                    <div><dt class="text-gray-500">Your action points</dt><dd class="text-2xl font-bold"><a href="{{ route('meetings.actions.index') }}" class="hover:underline">{{ $mp['actions'] }}</a>
                        @if($mp['overdue'])<div class="text-xs font-normal text-red-700">{{ $mp['overdue'] }} overdue</div>@endif</dd></div>
                    @if($mp['approve'])<div><dt class="text-gray-500">Minutes to approve</dt><dd class="text-2xl font-bold text-gold-800"><a href="{{ route('meetings.index', ['status' => 'minutes']) }}" class="hover:underline">{{ $mp['approve'] }}</a></dd></div>@endif
                    @if($mp['write'])<div><dt class="text-gray-500">Minutes to write</dt><dd class="text-2xl font-bold text-gold-800"><a href="{{ route('meetings.index', ['status' => 'minutes']) }}" class="hover:underline">{{ $mp['write'] }}</a></dd></div>@endif
                    @if($mp['proposals'])<div><dt class="text-gray-500">Items proposed</dt><dd class="text-2xl font-bold text-gold-800"><a href="{{ route('meetings.index') }}" class="hover:underline">{{ $mp['proposals'] }}</a></dd></div>@endif
                </dl>
            </div>
        </section>
    @endif

    @if($legalPanel)
        @php $lp = $legalPanel; @endphp
        <section class="card mt-6">
            <div class="card-header"><h3 class="font-semibold">Legal Services</h3><a href="{{ route('legal.reports', ['report' => 'diary']) }}" class="text-sm text-brand-700 hover:underline">Court diary</a></div>
            <dl class="grid grid-cols-2 gap-4 p-4 text-sm sm:grid-cols-6">
                <div><dt class="text-gray-500">In court in the next 7 days</dt><dd class="text-2xl font-bold {{ $lp['week'] ? 'text-gold-800' : '' }}"><a href="{{ route('legal.matters.index', ['status' => 'week']) }}" class="hover:underline">{{ $lp['week'] }}</a>
                    @if($lp['unrecorded'])<div class="text-xs font-normal text-red-700">{{ $lp['unrecorded'] }} past sitting(s) not recorded</div>@endif</dd></div>
                <div><dt class="text-gray-500">Open matters</dt><dd class="text-2xl font-bold"><a href="{{ route('legal.matters.index', ['status' => 'open']) }}" class="hover:underline">{{ $lp['matters'] }}</a>
                    @if($lp['officer'] && $lp['mine'])<div class="text-xs font-normal text-gray-500">{{ $lp['mine'] }} with you</div>@endif
                    @if($lp['nodate'])<div class="text-xs font-normal text-red-700">{{ $lp['nodate'] }} in court with no date</div>@endif</dd></div>
                <div><dt class="text-gray-500">Requests for advice open</dt><dd class="text-2xl font-bold"><a href="{{ route('legal.advice.index', ['status' => 'open']) }}" class="hover:underline">{{ $lp['advice'] }}</a>
                    @if($lp['officer'] && $lp['adviceMine'])<div class="text-xs font-normal text-gray-500">{{ $lp['adviceMine'] }} with you</div>@endif</dd></div>
                <div><dt class="text-gray-500">Not yet assigned</dt><dd class="text-2xl font-bold {{ $lp['unassigned'] ? 'text-gold-800' : '' }}"><a href="{{ route('legal.advice.index', ['status' => 'unassigned']) }}" class="hover:underline">{{ $lp['unassigned'] }}</a>
                    @if($lp['overdue'])<div class="text-xs font-normal text-red-700">{{ $lp['overdue'] }} overdue</div>@endif</dd></div>
                <div><dt class="text-gray-500">Referrals from Tax Audit</dt><dd class="text-2xl font-bold {{ $lp['referrals'] ? 'text-gold-800' : '' }}">@if($lp['officer'])<a href="{{ route('legal.referrals') }}" class="hover:underline">{{ $lp['referrals'] }}</a>@else{{ $lp['referrals'] }}@endif</dd></div>
                <div><dt class="text-gray-500">Agreements ending</dt><dd class="text-2xl font-bold {{ $lp['agreements'] ? 'text-gold-800' : '' }}"><a href="{{ route('legal.agreements.index', ['status' => 'renew']) }}" class="hover:underline">{{ $lp['agreements'] }}</a></dd></div>
            </dl>
        </section>
    @endif

    @if($auditPanel)
        @php $ap = $auditPanel; @endphp
        <section class="card mt-6">
            <div class="card-header"><h3 class="font-semibold">Internal audit</h3>@if($ap['all'])<a href="{{ route('internal-audit.reports') }}" class="text-sm text-brand-700 hover:underline">Programme coverage</a>@endif</div>
            <dl class="grid grid-cols-2 gap-4 p-4 text-sm sm:grid-cols-5">
                @if($ap['all'])
                    <div><dt class="text-gray-500">Audits in fieldwork</dt><dd class="text-2xl font-bold"><a href="{{ route('internal-audit.engagements.index', ['status' => 'fieldwork']) }}" class="hover:underline">{{ $ap['fieldwork'] }}</a>
                        @if($ap['late'])<div class="text-xs font-normal text-red-700"><a href="{{ route('internal-audit.engagements.index', ['status' => 'late']) }}" class="hover:underline">{{ $ap['late'] }} running late</a></div>@endif</dd></div>
                    <div><dt class="text-gray-500">Queries open</dt><dd class="text-2xl font-bold"><a href="{{ route('internal-audit.queries.index', ['status' => 'open']) }}" class="hover:underline">{{ $ap['queries'] }}</a>
                        @if($ap['toReview'])<div class="text-xs font-normal text-gray-500">{{ $ap['toReview'] }} replied, to review</div>@endif
                        @if($ap['queriesOverdue'])<div class="text-xs font-normal text-red-700">{{ $ap['queriesOverdue'] }} reply overdue</div>@endif</dd></div>
                    <div><dt class="text-gray-500">Findings open</dt><dd class="text-2xl font-bold"><a href="{{ route('internal-audit.findings.index', ['status' => 'open']) }}" class="hover:underline">{{ $ap['findings'] }}</a>
                        @if($ap['high'])<div class="text-xs font-normal text-gold-800">{{ $ap['high'] }} high risk</div>@endif
                        @if($ap['findingsOverdue'])<div class="text-xs font-normal text-red-700">{{ $ap['findingsOverdue'] }} overdue</div>@endif</dd></div>
                    <div><dt class="text-gray-500">Reported done, to verify</dt><dd class="text-2xl font-bold {{ $ap['toVerify'] ? 'text-gold-800' : '' }}"><a href="{{ route('internal-audit.findings.index', ['status' => 'to_verify']) }}" class="hover:underline">{{ $ap['toVerify'] }}</a></dd></div>
                    <div><dt class="text-gray-500">Vouchers waiting for a check</dt><dd class="text-2xl font-bold {{ $ap['vouchers'] ? 'text-gold-800' : '' }}"><a href="{{ route('internal-audit.vouchers.index') }}" class="hover:underline">{{ $ap['vouchers'] }}</a></dd></div>
                @else
                    <div><dt class="text-gray-500">Audit queries waiting for a reply</dt><dd class="text-2xl font-bold {{ $ap['queries'] ? 'text-gold-800' : '' }}"><a href="{{ route('internal-audit.queries.index', ['status' => 'to_me']) }}" class="hover:underline">{{ $ap['queries'] }}</a>
                        @if($ap['queriesOverdue'])<div class="text-xs font-normal text-red-700">{{ $ap['queriesOverdue'] }} overdue</div>@endif</dd></div>
                    <div><dt class="text-gray-500">Findings open</dt><dd class="text-2xl font-bold"><a href="{{ route('internal-audit.findings.index', ['status' => 'mine']) }}" class="hover:underline">{{ $ap['findings'] }}</a>
                        @if($ap['toRespond'])<div class="text-xs font-normal text-gold-800">{{ $ap['toRespond'] }} need your response</div>@endif
                        @if($ap['findingsOverdue'])<div class="text-xs font-normal text-red-700">{{ $ap['findingsOverdue'] }} overdue</div>@endif</dd></div>
                @endif
            </dl>
        </section>
    @endif

    @if($hrCasesPanel)
        @php $hc = $hrCasesPanel; $tile = fn ($label, $n, $url, $warn = false) => ['label' => $label, 'n' => $n, 'url' => $url, 'warn' => $warn && $n]; @endphp
        <section class="card mt-6">
            <div class="card-header"><h3 class="font-semibold">Discipline and training</h3><a href="{{ route('hr.training.index') }}" class="text-sm text-brand-700 hover:underline">Training plan</a></div>
            <dl class="grid grid-cols-2 gap-4 p-4 text-sm sm:grid-cols-6">
                @foreach(array_filter([
                    $hc['myQuery'] ? $tile('Query waiting for your reply', $hc['myQuery'], route('hr.discipline.index', ['status' => 'query']), true) : null,
                    $hc['myReports'] ? $tile('Training reports to send', $hc['myReports'], route('hr.training.nominations.index', ['status' => 'mine']), true) : null,
                    $hc['officer'] || $hc['casesToMe'] ? $tile('Cases waiting for me', $hc['casesToMe'], route('hr.discipline.index', ['status' => 'to_me']), true) : null,
                    $hc['officer'] ? $tile('Cases open', $hc['casesOpen'], route('hr.discipline.index', ['status' => 'open'])) : null,
                    $hc['officer'] ? $tile('Replies overdue', $hc['repliesLate'], route('hr.discipline.index', ['status' => 'query']), true) : null,
                    $hc['toRecommend'] ? $tile('Training requests to recommend', $hc['toRecommend'], route('hr.training.nominations.index', ['status' => 'to_me']), true) : null,
                    $hc['manager'] ? $tile('Nominations to approve', $hc['toApprove'], route('hr.training.nominations.index', ['status' => 'nominated']), true) : null,
                    $hc['manager'] ? $tile('Reports back to review', $hc['toReview'], route('hr.training.nominations.index', ['status' => 'reported']), true) : null,
                    $hc['manager'] ? $tile('Reports back overdue', $hc['reportsLate'], route('hr.cases-reports', ['report' => 'reports-back']), true) : null,
                    $hc['manager'] ? $tile('Programmes in the next 30 days', $hc['soon'], route('hr.training.index')) : null,
                ]) as $t)
                    <div><dt class="text-gray-500">{{ $t['label'] }}</dt><dd class="text-2xl font-bold {{ $t['warn'] ? 'text-gold-800' : '' }}"><a href="{{ $t['url'] }}" class="hover:underline">{{ $t['n'] }}</a></dd></div>
                @endforeach
            </dl>
        </section>
    @endif

    @if($careerPanel)
        @php $cp = $careerPanel; $tile = fn ($label, $n, $url, $warn = false) => ['label' => $label, 'n' => $n, 'url' => $url, 'warn' => $warn && $n]; @endphp
        <section class="card mt-6">
            <div class="card-header"><h3 class="font-semibold">Appraisal, promotion and ID cards</h3><a href="{{ route('hr.appraisals.index') }}" class="text-sm text-brand-700 hover:underline">Appraisal</a></div>
            @if($cp['mine'])
                <p class="border-b border-gray-100 px-4 py-3 text-sm"><a href="{{ route('hr.appraisals.show', $cp['mine']->id) }}" class="font-medium text-brand-700 hover:underline">{{ $cp['mine']->status->value === 'self' ? 'Fill in your self-assessment for this year’s appraisal' : 'Your appraisal is ready: read it and sign it as seen' }}</a></p>
            @endif
            <dl class="grid grid-cols-2 gap-4 p-4 text-sm sm:grid-cols-6">
                @foreach(array_filter([
                    $cp['toReview'] || $cp['manager'] ? $tile('Appraisals waiting for me', $cp['toReview'], route('hr.appraisals.index'), true) : null,
                    $cp['promotions'] ? $tile('Promotion lists to approve', $cp['promotions'], route('hr.promotions.index'), true) : null,
                    $cp['manager'] && $cp['cycle'] ? $tile($cp['cycle']->year.' appraisals still open', $cp['open'], route('hr.appraisals.index', ['year' => $cp['cycle']->year])) : null,
                    $cp['manager'] && $cp['cycle'] ? $tile($cp['cycle']->year.' appraisals completed', $cp['done'], route('hr.appraisals.index', ['year' => $cp['cycle']->year, 'status' => 'completed'])) : null,
                    $cp['manager'] ? $tile('Disagreements to settle', $cp['disputed'], route('hr.appraisals.index', ['status' => 'disputed']), true) : null,
                    $cp['cards'] ? $tile('ID cards asked for', $cp['cardRequests'], route('hr.id-cards.index', ['view' => 'requested']), true) : null,
                    $cp['cards'] ? $tile('ID cards to print', $cp['toPrint'], route('hr.id-cards.index', ['view' => 'approved']), true) : null,
                    $cp['cards'] ? $tile('ID cards to hand over', $cp['toCollect'], route('hr.id-cards.index', ['view' => 'printed'])) : null,
                    $cp['cards'] ? $tile('ID cards expiring soon', $cp['expiring'], route('hr.id-cards.index', ['view' => 'expiring']), true) : null,
                ]) as $t)
                    <div><dt class="text-gray-500">{{ $t['label'] }}</dt><dd class="text-2xl font-bold {{ $t['warn'] ? 'text-gold-800' : '' }}"><a href="{{ $t['url'] }}" class="hover:underline">{{ $t['n'] }}</a></dd></div>
                @endforeach
            </dl>
        </section>
    @endif

    @if($prPanel)
        @php $pp20 = $prPanel; @endphp
        <section class="card mt-6">
            <div class="card-header"><h3 class="font-semibold">Public Relations</h3>@if($pp20['officer'])<a href="{{ route('pr.calendar.index') }}" class="text-sm text-brand-700 hover:underline">Publication calendar</a>@endif</div>
            <dl class="grid grid-cols-2 gap-4 p-4 text-sm sm:grid-cols-6">
                @if($pp20['toApprove'] || ! $pp20['officer'])
                    <div><dt class="text-gray-500">Press releases to approve</dt><dd class="text-2xl font-bold {{ $pp20['toApprove'] ? 'text-gold-800' : '' }}"><a href="{{ route('pr.releases.index', ['status' => 'to_me']) }}" class="hover:underline">{{ $pp20['toApprove'] }}</a></dd></div>
                @endif
                @if($user->isEc())
                    <div><dt class="text-gray-500">Campaigns to approve</dt><dd class="text-2xl font-bold {{ $pp20['campaignsToApprove'] ? 'text-gold-800' : '' }}"><a href="{{ route('pr.campaigns.index', ['status' => 'submitted']) }}" class="hover:underline">{{ $pp20['campaignsToApprove'] }}</a></dd></div>
                    <div><dt class="text-gray-500">Negative stories, last 30 days</dt><dd class="text-2xl font-bold {{ $pp20['negative'] ? 'text-red-700' : '' }}"><a href="{{ route('pr.coverage.index', ['tone' => 'negative', 'from' => today()->subDays(30)->toDateString()]) }}" class="hover:underline">{{ $pp20['negative'] }}</a></dd></div>
                @endif
                @if($pp20['officer'])
                    <div><dt class="text-gray-500">New requests</dt><dd class="text-2xl font-bold {{ $pp20['newRequests'] ? 'text-gold-800' : '' }}"><a href="{{ route('pr.requests.index', ['status' => 'new']) }}" class="hover:underline">{{ $pp20['newRequests'] }}</a></dd></div>
                    <div><dt class="text-gray-500">Approved, to issue</dt><dd class="text-2xl font-bold {{ $pp20['toIssue'] ? 'text-gold-800' : '' }}"><a href="{{ route('pr.releases.index', ['status' => 'approved']) }}" class="hover:underline">{{ $pp20['toIssue'] }}</a>
                        @if($pp20['returned'])<div class="text-xs font-normal text-gray-600"><a href="{{ route('pr.releases.index', ['status' => 'returned']) }}" class="hover:underline">{{ $pp20['returned'] }} returned for changes</a></div>@endif</dd></div>
                    <div><dt class="text-gray-500">On the calendar this week</dt><dd class="text-2xl font-bold"><a href="{{ route('pr.calendar.index') }}" class="hover:underline">{{ $pp20['thisWeek'] }}</a>
                        @if($pp20['late'])<div class="text-xs font-normal text-red-700">{{ $pp20['late'] }} past, not recorded</div>@endif</dd></div>
                    <div><dt class="text-gray-500">Stories needing a response</dt><dd class="text-2xl font-bold {{ $pp20['respond'] ? 'text-red-700' : '' }}"><a href="{{ route('pr.coverage.index', ['response' => 'needed']) }}" class="hover:underline">{{ $pp20['respond'] }}</a></dd></div>
                @endif
            </dl>
        </section>
    @endif

    @if($securityPanel)
        @php $sp20 = $securityPanel; @endphp
        <section class="card mt-6">
            <div class="card-header"><h3 class="font-semibold">Security</h3>@if($sp20['officer'])<a href="{{ route('security.gate.index') }}" class="text-sm text-brand-700 hover:underline">Gate log</a>@endif</div>
            <dl class="grid grid-cols-2 gap-4 p-4 text-sm sm:grid-cols-6">
                @if($sp20['passesToMe'] || ! $sp20['officer'])
                    <div><dt class="text-gray-500">Gate passes to approve</dt><dd class="text-2xl font-bold {{ $sp20['passesToMe'] ? 'text-gold-800' : '' }}"><a href="{{ route('security.passes.index', ['status' => 'to_me']) }}" class="hover:underline">{{ $sp20['passesToMe'] }}</a></dd></div>
                @endif
                @if($user->isEc() || $sp20['officer'])
                    <div><dt class="text-gray-500">Serious incidents open</dt><dd class="text-2xl font-bold {{ $sp20['serious'] ? 'text-red-700' : '' }}"><a href="{{ route('security.incidents.index', ['status' => 'open']) }}" class="hover:underline">{{ $sp20['serious'] }}</a></dd></div>
                @endif
                @if($sp20['officer'])
                    <div><dt class="text-gray-500">On the premises now</dt><dd class="text-2xl font-bold"><a href="{{ route('security.gate.index') }}" class="hover:underline">{{ $sp20['inside'] }}</a></dd></div>
                    <div><dt class="text-gray-500">Approved passes, not out yet</dt><dd class="text-2xl font-bold"><a href="{{ route('security.passes.index', ['status' => 'approved']) }}" class="hover:underline">{{ $sp20['toLetOut'] }}</a>
                        @if($sp20['overdue'])<div class="text-xs font-normal text-red-700"><a href="{{ route('security.passes.index', ['status' => 'overdue']) }}" class="hover:underline">{{ $sp20['overdue'] }} not back on time</a></div>@endif</dd></div>
                    <div><dt class="text-gray-500">Incidents open</dt><dd class="text-2xl font-bold"><a href="{{ route('security.incidents.index') }}" class="hover:underline">{{ $sp20['open'] }}</a></dd></div>
                    <div><dt class="text-gray-500">Keys signed out</dt><dd class="text-2xl font-bold"><a href="{{ route('security.keys.index', ['show' => 'out']) }}" class="hover:underline">{{ $sp20['keysOut'] }}</a>
                        @if($sp20['keysLate'])<div class="text-xs font-normal text-red-700"><a href="{{ route('security.keys.index', ['show' => 'late']) }}" class="hover:underline">{{ $sp20['keysLate'] }} past the time</a></div>@endif</dd></div>
                @endif
            </dl>
        </section>
    @endif

    @if($stateAccountPanel)
        @php $sa = $stateAccountPanel; $short = round($sa['collected'] - $sa['remitted'], 2); @endphp
        <section class="card mt-6">
            <div class="card-header"><h3 class="font-semibold">State account</h3>
                <a href="{{ route('revenue.remittances.index', ['month' => $sa['month']->format('Y-m')]) }}" class="text-sm text-brand-700 hover:underline">{{ $sa['month']->format('F Y') }}</a></div>
            <dl class="grid grid-cols-2 gap-4 p-4 text-sm sm:grid-cols-4">
                <div><dt class="text-gray-500">Collected (accepted returns)</dt><dd class="text-lg font-bold tabular-nums">₦{{ number_format($sa['collected'], 2) }}</dd></div>
                <div><dt class="text-gray-500">Paid in</dt><dd class="text-lg font-bold tabular-nums">₦{{ number_format($sa['remitted'], 2) }}</dd></div>
                <div><dt class="text-gray-500">Not yet paid in · due {{ $sa['due']->format('j M') }}</dt>
                    <dd @class(['text-lg font-bold tabular-nums', 'text-red-700' => $short > 0.004 && today()->isAfter($sa['due'])])>₦{{ number_format(max($short, 0), 2) }}</dd></div>
                <div><dt class="text-gray-500">{{ $sa['toCertify'] ? 'Schedules to certify' : 'Schedule' }}</dt>
                    <dd class="font-semibold">@if($sa['toCertify'])<span class="text-2xl text-gold-800">{{ $sa['toCertify'] }}</span>@else{{ $sa['schedule']?->statusLabel() ?? 'Not prepared' }}@endif</dd></div>
            </dl>
        </section>
    @endif

    @if($planningPanel)
        @php $pp21 = $planningPanel; @endphp
        <section class="card mt-6">
            <div class="card-header"><h3 class="font-semibold">{{ $pp21['ntr'] ? 'Non-Tax Revenue' : 'Planning' }}</h3>
                @if($pp21['figures'])<a href="{{ route('figures') }}" class="text-sm text-brand-700 hover:underline">Figures for the EC</a>@endif</div>
            <dl class="grid grid-cols-2 gap-4 p-4 text-sm sm:grid-cols-5">
                @if($pp21['ntr'])
                    <div><dt class="text-gray-500">Returns to check</dt><dd class="text-2xl font-bold {{ $pp21['returnsToCheck'] ? 'text-gold-800' : '' }}"><a href="{{ route('ntr.returns.index') }}" class="hover:underline">{{ $pp21['returnsToCheck'] }}</a></dd></div>
                    <div><dt class="text-gray-500">MDAs behind with returns</dt><dd class="text-2xl font-bold {{ $pp21['mdasBehind'] ? 'text-red-700' : '' }}"><a href="{{ route('ntr.mdas.index', ['show' => 'behind']) }}" class="hover:underline">{{ $pp21['mdasBehind'] }}</a></dd></div>
                    <div><dt class="text-gray-500">Follow-ups due</dt><dd class="text-2xl font-bold {{ $pp21['followUpsDue'] ? 'text-red-700' : '' }}"><a href="{{ route('ntr.follow-ups.index', ['show' => 'due']) }}" class="hover:underline">{{ $pp21['followUpsDue'] }}</a></dd></div>
                @endif
                @if($pp21['planToDecide'])
                    <div><dt class="text-gray-500">Annual plan to approve</dt><dd class="text-2xl font-bold text-gold-800"><a href="{{ route('planning.plans.index') }}" class="hover:underline">{{ $pp21['planToDecide'] }}</a></dd></div>
                @endif
                @if($pp21['dataToApprove'])
                    <div><dt class="text-gray-500">Data to approve for release</dt><dd class="text-2xl font-bold text-gold-800"><a href="{{ route('planning.requests.index', ['status' => 'awaiting_approval']) }}" class="hover:underline">{{ $pp21['dataToApprove'] }}</a></dd></div>
                @endif
                @if($pp21['toReport'])
                    <div><dt class="text-gray-500">Plan activities to report on this quarter</dt><dd class="text-2xl font-bold text-gold-800"><a href="{{ route('planning.plans.show', $pp21['plan']) }}" class="hover:underline">{{ $pp21['toReport'] }}</a></dd></div>
                @endif
                @if($pp21['planner'])
                    <div><dt class="text-gray-500">Requests for data open</dt><dd class="text-2xl font-bold"><a href="{{ route('planning.requests.index') }}" class="hover:underline">{{ $pp21['dataOpen'] }}</a></dd></div>
                    <div><dt class="text-gray-500">Annual plan {{ today()->year }}</dt><dd class="font-semibold">@if($pp21['plan'])<a href="{{ route('planning.plans.show', $pp21['plan']) }}" class="hover:underline">{{ $pp21['plan']->status->label() }}</a>@else<a href="{{ route('planning.plans.index') }}" class="hover:underline">Not started</a>@endif</dd></div>
                @endif
            </dl>
        </section>
    @endif

    @if($recordsPanel)
        @php $rp = $recordsPanel; @endphp
        <section class="card mt-6">
            <div class="card-header"><h3 class="font-semibold">Records</h3><a href="{{ route('records.retention.index') }}" class="text-sm text-brand-700 hover:underline">Retention and archive</a></div>
            <dl class="grid grid-cols-2 gap-4 p-4 text-sm sm:grid-cols-6">
                @if($rp['toApprove'] || ! $rp['manages'])
                    <div><dt class="text-gray-500">Disposal lists to approve</dt><dd class="text-2xl font-bold {{ $rp['toApprove'] ? 'text-gold-800' : '' }}"><a href="{{ route('records.disposals.index') }}" class="hover:underline">{{ $rp['toApprove'] }}</a></dd></div>
                @endif
                @if($rp['manages'])
                    <div><dt class="text-gray-500">Closed files due now</dt><dd class="text-2xl font-bold {{ $rp['dueNow'] ? 'text-gold-800' : '' }}"><a href="{{ route('records.retention.index') }}" class="hover:underline">{{ $rp['dueNow'] }}</a></dd></div>
                    <div><dt class="text-gray-500">Due within the notice period</dt><dd class="text-2xl font-bold"><a href="{{ route('records.retention.index') }}" class="hover:underline">{{ $rp['dueSoon'] }}</a></dd></div>
                    <div><dt class="text-gray-500">Dormant open files</dt><dd class="text-2xl font-bold"><a href="{{ route('records.retention.index', ['view' => 'dormant']) }}" class="hover:underline">{{ $rp['dormant'] }}</a></dd></div>
                    <div><dt class="text-gray-500">Approved, to destroy</dt><dd class="text-2xl font-bold {{ $rp['toDestroy'] ? 'text-gold-800' : '' }}"><a href="{{ route('records.disposals.index') }}" class="hover:underline">{{ $rp['toDestroy'] }}</a></dd></div>
                    <div><dt class="text-gray-500">Attachments with no readable text</dt><dd class="text-2xl font-bold"><a href="{{ route('records.retention.index') }}" class="hover:underline">{{ $rp['unread'] }}</a></dd></div>
                @endif
            </dl>
        </section>
    @endif

    @if($procurementPanel)
        @php $pp = $procurementPanel; @endphp
        <section class="card mt-6">
            <div class="card-header"><h3 class="font-semibold">Procurement</h3>@if($pp['all'])<a href="{{ route('procurement.reports') }}" class="text-sm text-brand-700 hover:underline">Reports</a>@endif</div>
            <dl class="grid grid-cols-2 gap-4 p-4 text-sm sm:grid-cols-6">
                <div><dt class="text-gray-500">Purchase requests to decide</dt><dd class="text-2xl font-bold {{ $pp['decide'] ? 'text-gold-800' : '' }}"><a href="{{ route('procurement.requests.index', ['status' => 'to_me']) }}" class="hover:underline">{{ $pp['decide'] }}</a></dd></div>
                @if($pp['all'])
                    <div><dt class="text-gray-500">Approved, to check</dt><dd class="text-2xl font-bold {{ $pp['check'] ? 'text-gold-800' : '' }}"><a href="{{ route('procurement.requests.index', ['status' => 'needs_check']) }}" class="hover:underline">{{ $pp['check'] }}</a></dd></div>
                    <div><dt class="text-gray-500">Collecting quotations</dt><dd class="text-2xl font-bold"><a href="{{ route('procurement.requests.index', ['status' => 'sourcing']) }}" class="hover:underline">{{ $pp['sourcing'] }}</a></dd></div>
                    <div><dt class="text-gray-500">Orders awaiting delivery</dt><dd class="text-2xl font-bold"><a href="{{ route('procurement.orders.index') }}" class="hover:underline">{{ $pp['outstanding'] }}</a>
                        @if($pp['late'])<div class="text-xs font-normal text-red-700"><a href="{{ route('procurement.orders.index', ['status' => 'late']) }}" class="hover:underline">{{ $pp['late'] }} late</a></div>@endif</dd></div>
                    <div><dt class="text-gray-500">Delivered, no voucher yet</dt><dd class="text-2xl font-bold {{ $pp['toPay'] ? 'text-gold-800' : '' }}"><a href="{{ route('procurement.orders.index', ['status' => 'to_pay']) }}" class="hover:underline">{{ $pp['toPay'] }}</a></dd></div>
                    <div><dt class="text-gray-500">Asset disposals to approve</dt><dd class="text-2xl font-bold {{ $pp['disposals'] ? 'text-gold-800' : '' }}"><a href="{{ route('procurement.assets.index', ['status' => 'disposal_requested']) }}" class="hover:underline">{{ $pp['disposals'] }}</a></dd></div>
                @else
                    <div><dt class="text-gray-500">My requests open</dt><dd class="text-2xl font-bold"><a href="{{ route('procurement.requests.index', ['status' => 'mine']) }}" class="hover:underline">{{ $pp['mine'] }}</a></dd></div>
                @endif
            </dl>
        </section>
    @endif

    @if($transportPanel)
        @php $tp = $transportPanel; @endphp
        <section class="card mt-6">
            <div class="card-header"><h3 class="font-semibold">Transport</h3>@if($tp['all'])<a href="{{ route('transport.reports') }}" class="text-sm text-brand-700 hover:underline">Reports</a>@endif</div>
            <dl class="grid grid-cols-2 gap-4 p-4 text-sm sm:grid-cols-6">
                @if($tp['approve'] || ! $tp['all'])
                    <div><dt class="text-gray-500">Vehicle requests to approve</dt><dd class="text-2xl font-bold {{ $tp['approve'] ? 'text-gold-800' : '' }}"><a href="{{ route('transport.trips.index', ['status' => 'approve']) }}" class="hover:underline">{{ $tp['approve'] }}</a></dd></div>
                @endif
                @if($tp['all'])
                    <div><dt class="text-gray-500">Approved, to allocate</dt><dd class="text-2xl font-bold {{ $tp['waiting'] ? 'text-gold-800' : '' }}"><a href="{{ route('transport.trips.index', ['status' => 'waiting']) }}" class="hover:underline">{{ $tp['waiting'] }}</a></dd></div>
                    <div><dt class="text-gray-500">Out now</dt><dd class="text-2xl font-bold"><a href="{{ route('transport.trips.index', ['status' => 'out']) }}" class="hover:underline">{{ $tp['out'] }}</a>@if($tp['overdue'])<div class="text-xs font-normal text-red-700">{{ $tp['overdue'] }} should be back</div>@endif</dd></div>
                    <div><dt class="text-gray-500">Vehicles on the road</dt><dd class="text-2xl font-bold"><a href="{{ route('transport.fleet.index') }}" class="hover:underline">{{ $tp['onRoad'] }}</a><div class="text-xs font-normal text-gray-500">of {{ $tp['fleet'] }} in the fleet</div></dd></div>
                    <div><dt class="text-gray-500">Papers to renew</dt><dd class="text-2xl font-bold {{ $tp['expired'] ? 'text-red-700' : ($tp['papers'] ? 'text-gold-800' : '') }}"><a href="{{ route('transport.fleet.index', ['status' => 'papers']) }}" class="hover:underline">{{ $tp['papers'] }}</a>@if($tp['expired'])<div class="text-xs font-normal text-red-700">{{ $tp['expired'] }} expired</div>@endif</dd></div>
                    <div><dt class="text-gray-500">Services due</dt><dd class="text-2xl font-bold {{ $tp['service'] ? 'text-gold-800' : '' }}"><a href="{{ route('transport.fleet.index', ['status' => 'service']) }}" class="hover:underline">{{ $tp['service'] }}</a></dd></div>
                @endif
            </dl>
        </section>
    @endif

    @if($ictPanel)
        @php $ip = $ictPanel; @endphp
        <section class="card mt-6">
            <div class="card-header"><h3 class="font-semibold">ICT</h3><a href="{{ route('ict.reports') }}" class="text-sm text-brand-700 hover:underline">Reports</a></div>
            <dl class="grid grid-cols-2 gap-4 p-4 text-sm sm:grid-cols-6">
                <div><dt class="text-gray-500">Requests open</dt><dd class="text-2xl font-bold"><a href="{{ route('ict.tickets.index', ['status' => 'open']) }}" class="hover:underline">{{ $ip['open'] }}</a></dd></div>
                @if($ip['officer'])
                    <div><dt class="text-gray-500">Not yet assigned</dt><dd class="text-2xl font-bold {{ $ip['unassigned'] ? 'text-gold-800' : '' }}"><a href="{{ route('ict.tickets.index', ['status' => 'unassigned']) }}" class="hover:underline">{{ $ip['unassigned'] }}</a></dd></div>
                    <div><dt class="text-gray-500">With you</dt><dd class="text-2xl font-bold"><a href="{{ route('ict.tickets.index', ['status' => 'mine']) }}" class="hover:underline">{{ $ip['mine'] }}</a></dd></div>
                @endif
                <div><dt class="text-gray-500">Overdue</dt><dd class="text-2xl font-bold {{ $ip['overdue'] ? 'text-red-700' : '' }}"><a href="{{ route('ict.tickets.index', ['status' => 'overdue']) }}" class="hover:underline">{{ $ip['overdue'] }}</a></dd></div>
                <div><dt class="text-gray-500">Equipment on the register</dt><dd class="text-2xl font-bold"><a href="{{ route('ict.assets.index') }}" class="hover:underline">{{ $ip['assets'] }}</a>@if($ip['repair'])<div class="text-xs font-normal text-gold-800">{{ $ip['repair'] }} faulty or in repair</div>@endif</dd></div>
                @if($ip['licences'] !== null)
                    <div><dt class="text-gray-500">Licences to renew</dt><dd class="text-2xl font-bold {{ $ip['licences'] ? 'text-gold-800' : '' }}"><a href="{{ route('ict.licences.index') }}" class="hover:underline">{{ $ip['licences'] }}</a></dd></div>
                @endif
            </dl>
        </section>
    @endif

    @if($servicePanel)
        @php $sp = $servicePanel; @endphp
        <section class="card mt-6">
            <div class="card-header"><h3 class="font-semibold">Taxpayer service</h3><a href="{{ route('taxpayer-service.reports') }}" class="text-sm text-brand-700 hover:underline">Reports</a></div>
            <dl class="grid grid-cols-2 gap-4 p-4 text-sm sm:grid-cols-6">
                <div><dt class="text-gray-500">Cases open</dt><dd class="text-2xl font-bold"><a href="{{ route('taxpayer-service.cases.index') }}" class="hover:underline">{{ $sp['open'] }}</a></dd></div>
                <div><dt class="text-gray-500">With you</dt><dd class="text-2xl font-bold"><a href="{{ route('taxpayer-service.cases.index', ['status' => 'mine']) }}" class="hover:underline">{{ $sp['mine'] }}</a></dd></div>
                <div><dt class="text-gray-500">Overdue</dt><dd class="text-2xl font-bold {{ $sp['overdue'] ? 'text-red-700' : '' }}"><a href="{{ route('taxpayer-service.cases.index', ['status' => 'overdue']) }}" class="hover:underline">{{ $sp['overdue'] }}</a></dd></div>
                <div><dt class="text-gray-500">Complaints open</dt><dd class="text-2xl font-bold {{ $sp['complaints'] ? 'text-gold-800' : '' }}"><a href="{{ route('taxpayer-service.cases.index', ['category' => 'complaint']) }}" class="hover:underline">{{ $sp['complaints'] }}</a></dd></div>
                <div><dt class="text-gray-500">Registrations being processed</dt><dd class="text-2xl font-bold"><a href="{{ route('taxpayer-service.registrations.index') }}" class="hover:underline">{{ $sp['registrations'] }}</a></dd></div>
                <div><dt class="text-gray-500">TINs issued this month</dt><dd class="text-2xl font-bold"><a href="{{ route('taxpayer-service.registrations.index', ['status' => 'issued']) }}" class="hover:underline">{{ $sp['tins'] }}</a></dd></div>
            </dl>
        </section>
    @endif

    @if($roadTaxPanel)
        @php $rp = $roadTaxPanel; @endphp
        <section class="card mt-6">
            <div class="card-header"><h3 class="font-semibold">Road taxes</h3><a href="{{ route('road-taxes.collections.index') }}" class="text-sm text-brand-700 hover:underline">Collections & banking</a></div>
            <dl class="grid grid-cols-2 gap-4 p-4 text-sm sm:grid-cols-5">
                <div><dt class="text-gray-500">Collected this month</dt><dd class="text-2xl font-bold">₦{{ number_format($rp['collected']) }}</dd></div>
                <div><dt class="text-gray-500">Banking differences not explained</dt><dd class="text-2xl font-bold {{ $rp['unexplained'] ? 'text-red-700' : '' }}"><a href="{{ route('road-taxes.collections.index', ['unexplained' => 1, 'from' => today()->subDays(90)->toDateString()]) }}" class="hover:underline">{{ $rp['unexplained'] }}</a></dd></div>
                <div><dt class="text-gray-500">Plates in stock</dt><dd class="text-2xl font-bold"><a href="{{ route('road-taxes.plates.index') }}" class="hover:underline">{{ number_format($rp['plates']) }}</a></dd></div>
                <div><dt class="text-gray-500">Vehicle licences expiring in {{ (int) \App\Models\Setting::get('roadtax_expiry_notice_days', 30) }} days</dt><dd class="text-2xl font-bold {{ $rp['expiring'] ? 'text-gold-800' : '' }}"><a href="{{ route('road-taxes.reports', 'expiring') }}" class="hover:underline">{{ $rp['expiring'] }}</a></dd></div>
                <div><dt class="text-gray-500">Fines unpaid</dt><dd class="text-2xl font-bold"><a href="{{ route('road-taxes.offences.index', ['status' => 'unpaid']) }}" class="hover:underline">{{ $rp['unpaid'] }}</a></dd></div>
            </dl>
        </section>
    @endif

    @if($storesPanel)
        <section class="card mt-6">
            <div class="card-header"><h3 class="font-semibold">Stores</h3><a href="{{ route('stores.index') }}" class="text-sm text-brand-700 hover:underline">Stores overview</a></div>
            <dl class="grid grid-cols-2 gap-4 p-4 text-sm sm:grid-cols-4">
                <div><dt class="text-gray-500">Requisitions waiting to be issued</dt><dd class="text-2xl font-bold {{ $storesPanel['awaiting'] ? 'text-gold-800' : '' }}"><a href="{{ route('stores.requisitions.index') }}" class="hover:underline">{{ $storesPanel['awaiting'] }}</a></dd></div>
                <div><dt class="text-gray-500">Items to reorder</dt><dd class="text-2xl font-bold {{ $storesPanel['low'] ? 'text-red-700' : '' }}"><a href="{{ route('stores.reports', 'reorder') }}" class="hover:underline">{{ $storesPanel['low'] }}</a></dd></div>
                <div><dt class="text-gray-500">Adjustments for you to approve</dt><dd class="text-2xl font-bold {{ $storesPanel['to_approve'] ? 'text-gold-800' : '' }}"><a href="{{ route('stores.vouchers.index', ['status' => 'pending']) }}" class="hover:underline">{{ $storesPanel['to_approve'] }}</a></dd></div>
                <div><dt class="text-gray-500">Issues not yet confirmed by the receiver</dt><dd class="text-2xl font-bold"><a href="{{ route('stores.vouchers.index', ['unconfirmed' => 1]) }}" class="hover:underline">{{ $storesPanel['unconfirmed'] }}</a></dd></div>
            </dl>
        </section>
    @endif

    @if($admin)
        <section class="card mt-6">
            <div class="card-header"><h3 class="font-semibold">Administration</h3><a href="{{ route('admin.users.index') }}" class="text-sm text-brand-700 hover:underline">Manage users</a></div>
            <dl class="card-body grid grid-cols-2 gap-4 text-sm sm:grid-cols-5">
                <div><dt class="text-gray-500">Active users</dt><dd class="text-2xl font-bold">{{ $admin['active_users'] }}</dd></div>
                <div><dt class="text-gray-500">Deactivated</dt><dd class="text-2xl font-bold">{{ $admin['inactive_users'] }}</dd></div>
                <div><dt class="text-gray-500">Not yet signed in</dt><dd class="text-2xl font-bold">{{ $admin['awaiting_first_sign_in'] }}</dd></div>
                <div><dt class="text-gray-500">Departments</dt><dd class="text-2xl font-bold">{{ $admin['directorates'] }}</dd></div>
                <div><dt class="text-gray-500">Delegations in force</dt><dd class="text-2xl font-bold">{{ $admin['current_delegations'] }}</dd></div>
            </dl>
        </section>
    @endif
</x-app-layout>
