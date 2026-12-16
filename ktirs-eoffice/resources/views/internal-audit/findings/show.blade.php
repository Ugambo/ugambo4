<x-app-layout :title="$finding->number">
    <x-slot name="header">{{ $finding->title }}</x-slot>
    @include('internal-audit.partials.nav')
    @php $status = $finding->status->value; $open = $finding->status->isOpen(); @endphp

    <div class="mb-4 flex flex-wrap items-center gap-2">
        <span class="font-mono text-sm text-gray-600">{{ $finding->number }}</span>
        <span class="badge {{ $finding->status->badgeClasses() }}">{{ $finding->status->label() }}</span>
        <span class="badge {{ $finding->risk->badgeClasses() }}">{{ $finding->risk->label() }} risk</span>
        @if($finding->isOverdue())<span class="badge bg-red-100 text-red-800">Overdue</span>@endif
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            <section class="card">
                <dl class="card-body grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
                    <div><dt class="text-gray-500">Department or unit</dt><dd>{{ $finding->directorate?->name }}@if($finding->directorate?->head)<div class="text-xs text-gray-500">Head: {{ $finding->directorate->head->name }}</div>@endif</dd></div>
                    <div><dt class="text-gray-500">From</dt><dd>
                        @if($finding->engagement)<a href="{{ route('internal-audit.engagements.show', $finding->engagement) }}" class="text-brand-700 hover:underline">{{ $finding->engagement->number }}</a> {{ $finding->engagement->title }}@endif
                        @if($finding->auditQuery)<div>Query <a href="{{ route('internal-audit.queries.show', $finding->auditQuery) }}" class="font-mono text-brand-700 hover:underline">{{ $finding->auditQuery->number }}</a></div>@endif
                        <div class="text-xs text-gray-500">{{ $finding->creator?->name }}, {{ $finding->created_at->format('j M Y') }}</div></dd></div>
                    @if($finding->auditRisk)<div><dt class="text-gray-500">Risk in the register</dt><dd>
                        @if(\App\Support\InternalAuditAccess::canSeeRisk(auth()->user(), $finding->auditRisk))<a href="{{ route('internal-audit.risks.show', $finding->auditRisk) }}" class="font-mono text-brand-700 hover:underline">{{ $finding->auditRisk->number }}</a>@else<span class="font-mono">{{ $finding->auditRisk->number }}</span>@endif
                        {{ $finding->auditRisk->title }} <span class="badge {{ $finding->auditRisk->level()->badgeClasses() }}">{{ $finding->auditRisk->level()->label() }}</span></dd></div>@endif
                    @if($finding->amount_involved)<div><dt class="text-gray-500">Amount involved</dt><dd class="tabular-nums">₦{{ number_format((float) $finding->amount_involved, 2) }}</dd></div>@endif
                    <div class="sm:col-span-2"><dt class="text-gray-500">Observation</dt><dd class="whitespace-pre-line">{{ $finding->observation }}</dd></div>
                    <div class="sm:col-span-2"><dt class="text-gray-500">Recommendation</dt><dd class="whitespace-pre-line">{{ $finding->recommendation }}</dd></div>
                    @if($finding->management_response)
                        <div class="border-t border-gray-100 pt-3 sm:col-span-2"><dt class="text-gray-500">Management response · {{ $finding->responded_at?->format('j M Y') }}</dt><dd class="whitespace-pre-line">{{ $finding->management_response }}</dd></div>
                        <div class="sm:col-span-2"><dt class="text-gray-500">Action agreed</dt><dd class="whitespace-pre-line">{{ $finding->agreed_action }}</dd>
                            <dd class="text-xs text-gray-500">By {{ $finding->owner?->name }} · target {{ $finding->target_on?->format('j M Y') }}</dd></div>
                    @endif
                </dl>
            </section>

            @include('internal-audit.partials.papers', ['attachments' => $finding->attachments, 'route' => 'internal-audit.findings.attachment', 'owner' => $finding])
            @include('internal-audit.partials.trail', ['events' => $finding->events])

            @if($open && ($auditor || $canReportDone))
                <form method="POST" action="{{ route('internal-audit.findings.comment', $finding) }}" class="card card-body space-y-2 text-sm">@csrf
                    <label for="body" class="form-label">Write a message on the finding</label>
                    <textarea id="body" name="body" rows="2" required maxlength="5000" class="form-input">{{ old('body') }}</textarea>
                    @error('body')<p class="form-error">{{ $message }}</p>@enderror
                    <div><button class="btn-secondary btn-sm">Send</button></div>
                </form>
            @endif
        </div>

        <aside class="order-first min-w-0 space-y-4 lg:order-none">
            <section class="card card-body text-sm">
                <dl class="space-y-1">
                    <div class="flex justify-between gap-3"><dt class="text-gray-500">Response due</dt><dd @class(['font-medium text-red-700' => $status === 'open' && $finding->isOverdue()])>{{ $finding->response_due_on?->format('j M Y') }}</dd></div>
                    @if($finding->target_on)<div class="flex justify-between gap-3"><dt class="text-gray-500">Action due</dt><dd @class(['font-medium text-red-700' => $status === 'responded' && $finding->isOverdue()])>{{ $finding->target_on->format('j M Y') }}</dd></div>@endif
                    @if($finding->implemented_at)<div class="flex justify-between gap-3"><dt class="text-gray-500">Reported done</dt><dd>{{ $finding->implemented_at->format('j M Y') }}</dd></div>@endif
                    @if($finding->closed_at)<div class="flex justify-between gap-3"><dt class="text-gray-500">Closed</dt><dd>{{ $finding->closed_at->format('j M Y') }} · {{ $finding->closer?->name }}</dd></div>@endif
                </dl>
            </section>

            @if($canRespond && in_array($status, ['open', 'responded'], true))
                <form method="POST" action="{{ route('internal-audit.findings.respond', $finding) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">{{ $status === 'open' ? "Give management's response" : 'Revise the action plan' }}</p>
                    <textarea name="management_response" rows="4" required maxlength="10000" aria-label="Management response" placeholder="Management's response" class="form-input">{{ old('management_response', $finding->management_response) }}</textarea>
                    @error('management_response')<p class="form-error">{{ $message }}</p>@enderror
                    <textarea name="agreed_action" rows="3" required maxlength="5000" aria-label="Action agreed" placeholder="Action agreed" class="form-input">{{ old('agreed_action', $finding->agreed_action) }}</textarea>
                    @error('agreed_action')<p class="form-error">{{ $message }}</p>@enderror
                    <label class="form-label" for="owner_id">Who will do it</label>
                    <select id="owner_id" name="owner_id" required class="form-input"><option value="">Choose…</option>@foreach($officers as $o)<option value="{{ $o->id }}" @selected(old('owner_id', $finding->owner_id) == $o->id)>{{ $o->name }}</option>@endforeach</select>
                    @error('owner_id')<p class="form-error">{{ $message }}</p>@enderror
                    <label class="form-label" for="target_on">By</label>
                    <input id="target_on" name="target_on" type="date" required min="{{ today()->toDateString() }}" value="{{ old('target_on', $finding->target_on?->toDateString()) }}" class="form-input">
                    @error('target_on')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-primary btn-sm">{{ $status === 'open' ? 'Send the response' : 'Save the revised plan' }}</button>
                </form>
            @elseif(! $auditor && $status === 'open')
                <section class="card card-body text-sm text-gray-600">Waiting for the response of the head of {{ $finding->directorate?->name }}.</section>
            @endif

            @if($canReportDone && $status === 'responded')
                <form method="POST" action="{{ route('internal-audit.findings.done', $finding) }}" enctype="multipart/form-data" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Report the action done</p>
                    <textarea name="note" rows="3" required maxlength="5000" aria-label="What was done" placeholder="What was done" class="form-input">{{ old('note') }}</textarea>
                    @error('note')<p class="form-error">{{ $message }}</p>@enderror
                    <input name="attachments[]" type="file" multiple aria-label="Evidence" class="block w-full text-sm">
                    <p class="text-xs text-gray-500">Attach evidence. Internal Audit verifies it before closing the finding.</p>
                    <button class="btn-primary btn-sm">Report done</button>
                </form>
            @endif

            @if($auditor && $status === 'implemented')
                <form method="POST" action="{{ route('internal-audit.findings.verify', $finding) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Verify the action</p>
                    <textarea name="note" rows="3" required maxlength="5000" aria-label="What was checked" placeholder="What you checked" class="form-input">{{ old('note') }}</textarea>
                    @error('note')<p class="form-error">{{ $message }}</p>@enderror
                    <div class="flex flex-wrap gap-2">
                        <button name="decision" value="close" class="btn-primary btn-sm">Verified: close</button>
                        <button name="decision" value="back" class="btn-secondary btn-sm">Not done: send back</button>
                    </div>
                </form>
            @endif

            @if($manager && $open)
                <form method="POST" action="{{ route('internal-audit.findings.accept-risk', $finding) }}" class="card card-body space-y-2 text-sm" data-confirm="Close this finding as a risk management accepted?">@csrf
                    <p class="font-semibold">Management accepts the risk</p>
                    <textarea name="note" rows="2" required maxlength="5000" aria-label="Who accepted the risk and why" placeholder="Who accepted the risk, and why" class="form-input"></textarea>
                    <button class="btn-secondary btn-sm">Close as risk accepted</button>
                </form>
            @endif
        </aside>
    </div>
</x-app-layout>
