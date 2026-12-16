<x-app-layout :title="$engagement->number">
    <x-slot name="header">{{ $engagement->title }}</x-slot>
    @include('internal-audit.partials.nav')
    @php $status = $engagement->status->value; @endphp

    <div class="mb-4 flex flex-wrap items-center gap-2">
        <span class="font-mono text-sm text-gray-600">{{ $engagement->number }}</span>
        <span class="badge {{ $engagement->status->badgeClasses() }}">{{ $engagement->status->label() }}</span>
        <span class="badge {{ $engagement->kind->badgeClasses() }}">{{ $engagement->kind->label() }}</span>
        @if($engagement->isLate())<span class="badge bg-red-100 text-red-800">Late</span>@endif
        <div class="ml-auto flex flex-wrap gap-2">
            @if($engagement->reported_at)<a href="{{ route('internal-audit.engagements.pdf', $engagement) }}" class="btn-secondary btn-sm"><x-icon name="document" class="h-4 w-4" /> Print the report</a>@endif
            @if($manager && $status === 'planned')<a href="{{ route('internal-audit.engagements.edit', $engagement) }}" class="btn-secondary btn-sm">Change the plan</a>@endif
            @if($auditor && in_array($status, ['fieldwork', 'reported'], true))
                <a href="{{ route('internal-audit.queries.create', ['engagement' => $engagement->id]) }}" class="btn-secondary btn-sm"><x-icon name="plus" class="h-4 w-4" /> Raise a query</a>
                <a href="{{ route('internal-audit.findings.create', ['engagement' => $engagement->id]) }}" class="btn-secondary btn-sm"><x-icon name="plus" class="h-4 w-4" /> Record a finding</a>
            @endif
        </div>
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            <section class="card">
                <dl class="card-body grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
                    <div><dt class="text-gray-500">Unit audited</dt><dd>{{ $engagement->directorate?->name }}@if($engagement->directorate?->head)<div class="text-xs text-gray-500">Head: {{ $engagement->directorate->head->name }}</div>@endif</dd></div>
                    <div><dt class="text-gray-500">When</dt><dd>{{ $engagement->periodLabel() }}</dd></div>
                    <div><dt class="text-gray-500">Programme</dt><dd>@if($engagement->programme && $auditor)<a href="{{ route('internal-audit.programmes.show', $engagement->programme) }}" class="text-brand-700 hover:underline">{{ $engagement->programme->year }}</a>@else{{ $engagement->programme?->year ?? 'Outside the programme' }}@endif</dd></div>
                    <div><dt class="text-gray-500">Lead auditor</dt><dd>{{ $engagement->lead?->name ?? 'Not yet chosen' }}@php $members = $team->where('id', '!=', $engagement->lead_id); @endphp @if($members->isNotEmpty())<div class="text-xs text-gray-500">With {{ $members->pluck('name')->join(', ') }}</div>@endif</dd></div>
                    <div class="sm:col-span-2"><dt class="text-gray-500">Objectives and scope</dt><dd class="whitespace-pre-line">{{ $engagement->objectives }}</dd></div>
                    @if($engagement->report_summary)
                        <div class="border-t border-gray-100 pt-3 sm:col-span-2"><dt class="text-gray-500">Report · {{ $engagement->reported_at?->format('j M Y') }}</dt><dd class="whitespace-pre-line">{{ $engagement->report_summary }}</dd></div>
                    @endif
                    @if($engagement->closing_note)<div class="sm:col-span-2"><dt class="text-gray-500">Closed · {{ $engagement->closed_at?->format('j M Y') }}</dt><dd class="whitespace-pre-line">{{ $engagement->closing_note }}</dd></div>@endif
                </dl>
            </section>

            <section class="card">
                <div class="card-header"><h2 class="font-semibold">Findings</h2><span class="text-sm text-gray-500">{{ $engagement->findings->count() }}</span></div>
                <div class="overflow-x-auto"><table class="table">
                    <thead><tr><th>Finding</th><th>Risk</th><th>Owner</th><th>Due</th><th>Status</th></tr></thead>
                    <tbody>
                    @forelse($engagement->findings->sortBy(fn ($f) => $f->risk->sortOrder()) as $f)
                        <tr>
                            <td class="min-w-48"><a href="{{ route('internal-audit.findings.show', $f) }}" class="text-brand-700 hover:underline">{{ $f->title }}</a><div class="font-mono text-xs text-gray-500">{{ $f->number }}</div></td>
                            <td><span class="badge {{ $f->risk->badgeClasses() }}">{{ $f->risk->label() }}</span></td>
                            <td>{{ $f->owner?->name ?? '—' }}</td>
                            <td @class(['whitespace-nowrap', 'font-medium text-red-700' => $f->isOverdue()])>{{ ($f->target_on ?? $f->response_due_on)?->format('j M Y') }}</td>
                            <td class="min-w-36"><span class="badge whitespace-normal {{ $f->status->badgeClasses() }}">{{ $f->status->label() }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="py-4 text-center text-gray-500">No findings recorded.</td></tr>
                    @endforelse
                    </tbody>
                </table></div>
            </section>

            <section class="card">
                <div class="card-header"><h2 class="font-semibold">Queries</h2><span class="text-sm text-gray-500">{{ $engagement->queries->count() }}</span></div>
                <div class="overflow-x-auto"><table class="table">
                    <thead><tr><th>Query</th><th>To</th><th>Reply due</th><th>Status</th></tr></thead>
                    <tbody>
                    @forelse($engagement->queries as $q)
                        <tr>
                            <td class="min-w-48"><a href="{{ route('internal-audit.queries.show', $q) }}" class="text-brand-700 hover:underline">{{ $q->subject }}</a><div class="font-mono text-xs text-gray-500">{{ $q->number }}</div></td>
                            <td>{{ $q->addressee?->name }}</td>
                            <td @class(['whitespace-nowrap', 'font-medium text-red-700' => $q->isOverdue()])>{{ $q->due_on->format('j M Y') }}</td>
                            <td class="min-w-28"><span class="badge whitespace-normal {{ $q->status->badgeClasses() }}">{{ $q->status->label() }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="py-4 text-center text-gray-500">No queries issued.</td></tr>
                    @endforelse
                    </tbody>
                </table></div>
            </section>

            @if($auditor)
                @include('working-papers.section', ['owner' => $engagement, 'papers' => $papers, 'canPaper' => $canPaper,
                    'storeRoute' => route('internal-audit.engagements.papers.store', $engagement), 'gate' => 'the report is issued'])
            @endif

            @if($engagement->risks->isNotEmpty() || ($leads && ! in_array($status, ['closed', 'cancelled'], true)))
                <section class="card">
                    <div class="card-header"><h2 class="font-semibold">Risks covered</h2><span class="text-sm text-gray-500">From the risk register</span></div>
                    @if($engagement->risks->isNotEmpty())
                        <ul class="divide-y divide-gray-100 text-sm">
                            @foreach($engagement->risks as $r)
                                <li class="flex flex-wrap items-center justify-between gap-2 px-4 py-2">
                                    <span>@if(\App\Support\InternalAuditAccess::canSeeRisk(auth()->user(), $r))<a href="{{ route('internal-audit.risks.show', $r) }}" class="font-mono text-brand-700 hover:underline">{{ $r->number }}</a>@else<span class="font-mono">{{ $r->number }}</span>@endif {{ $r->title }}</span>
                                    <span class="badge {{ $r->level()->badgeClasses() }}">{{ $r->level()->label() }} {{ $r->score }}</span></li>
                            @endforeach
                        </ul>
                    @endif
                    @if($leads && ! in_array($status, ['closed', 'cancelled'], true))
                        <details class="border-t border-gray-100 px-4 py-3 text-sm" @if($engagement->risks->isEmpty()) open @endif>
                            <summary class="cursor-pointer font-medium text-brand-700">Choose the risks this audit covers</summary>
                            <form method="POST" action="{{ route('internal-audit.engagements.risks', $engagement) }}" class="mt-2 space-y-2">@csrf
                                <x-picker name="risk_ids" id="risk_ids" :options="$riskOptions" :selected="$engagement->risks->pluck('id')->all()" :multiple="true" placeholder="Search the risk register…" />
                                @error('risk_ids')<p class="form-error">{{ $message }}</p>@enderror
                                <p class="text-xs text-gray-500">{{ $engagement->directorate?->name }}'s own risks are listed first.</p>
                                <button class="btn-secondary btn-sm">Save</button>
                            </form>
                        </details>
                    @endif
                </section>
            @endif

            @include('internal-audit.partials.papers', ['attachments' => $engagement->attachments, 'route' => 'internal-audit.engagements.attachment', 'owner' => $engagement])
            @include('internal-audit.partials.trail', ['events' => $engagement->events])
        </div>

        <aside class="order-first min-w-0 space-y-4 lg:order-none">
            @if($leads && $status === 'planned')
                <form method="POST" action="{{ route('internal-audit.engagements.start', $engagement) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Start fieldwork</p>
                    <p class="text-gray-600">The head of {{ $engagement->directorate?->name }} and their Executive Director are told the audit has begun.</p>
                    <button class="btn-primary btn-sm">Start fieldwork</button>
                </form>
            @endif
            @if($leads && $status === 'fieldwork')
                <form method="POST" action="{{ route('internal-audit.engagements.report', $engagement) }}" enctype="multipart/form-data" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Issue the report</p>
                    <textarea name="report_summary" rows="7" required maxlength="10000" aria-label="Summary of the report" placeholder="Summary: scope covered, overall opinion, key findings" class="form-input">{{ old('report_summary') }}</textarea>
                    @error('report_summary')<p class="form-error">{{ $message }}</p>@enderror
                    <input name="attachments[]" type="file" multiple aria-label="Full report and working papers" class="block w-full text-sm">@error('attachments.*')<p class="form-error">{{ $message }}</p>@enderror
                    <p class="text-xs text-gray-500">Record the findings first: the printed report lists them. The head, the ED and the Executive Chairman are told.</p>
                    <button class="btn-primary btn-sm">Issue the report</button>
                </form>
            @endif
            @if($manager && $status === 'reported')
                <form method="POST" action="{{ route('internal-audit.engagements.close', $engagement) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Close the audit</p>
                    <p class="text-gray-600">Once every finding is closed, or management has accepted the risk.</p>
                    <input name="closing_note" maxlength="2000" placeholder="Note (optional)" aria-label="Closing note" class="form-input">
                    @error('closing_note')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-primary btn-sm">Close the audit</button>
                </form>
            @endif
            @if($manager && in_array($status, ['planned', 'fieldwork'], true))
                <form method="POST" action="{{ route('internal-audit.engagements.cancel', $engagement) }}" class="card card-body space-y-2 text-sm" data-confirm="Cancel this audit?">@csrf
                    <p class="font-semibold">Cancel the audit</p>
                    <input name="reason" required maxlength="1000" placeholder="Why" aria-label="Reason" class="form-input">
                    @error('reason')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-secondary btn-sm">Cancel the audit</button>
                </form>
            @endif
            @if(! $auditor && $status === 'fieldwork')
                <section class="card card-body text-sm text-gray-600">Internal Audit is carrying out this audit. Queries and findings for your department will reach you here and in your notices.</section>
            @endif
        </aside>
    </div>
</x-app-layout>
