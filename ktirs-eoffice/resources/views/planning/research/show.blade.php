<x-app-layout :title="$project->number">
    <x-slot name="header">{{ $project->title }}</x-slot>
    @include('planning.nav')

    <div class="mb-4 flex flex-wrap items-center gap-2">
        <span class="font-mono text-sm text-gray-600">{{ $project->number }}</span>
        <span class="badge {{ $project->statusClasses() }}">{{ $project->statusLabel() }}</span>
        <span class="badge bg-gray-100 text-gray-700">{{ $project->kindLabel() }}</span>
        @if($project->isLate())<span class="badge bg-red-100 text-red-800">Was to end {{ $project->ends_on->format('j M Y') }}</span>@endif
        @if($officer && in_array($project->status, ['proposed', 'approved', 'in_progress'], true))<a href="{{ route('planning.research.edit', $project) }}" class="btn-secondary btn-sm ml-auto">Change</a>@endif
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            <section class="card">
                <dl class="card-body grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
                    <div><dt class="text-gray-500">Lead</dt><dd>{{ $project->lead?->name }}</dd></div>
                    <div><dt class="text-gray-500">Team</dt><dd>{{ $team->pluck('name')->join(', ') ?: '—' }}</dd></div>
                    <div><dt class="text-gray-500">Period</dt><dd>{{ $project->starts_on?->format('j M Y') ?? '—' }} – {{ $project->ends_on?->format('j M Y') ?? '—' }}</dd></div>
                    <div><dt class="text-gray-500">For</dt><dd>{{ $project->directorate?->name ?? 'The Service as a whole' }}</dd></div>
                    @if($project->budget)<div><dt class="text-gray-500">Budget</dt><dd>₦{{ number_format((float) $project->budget, 2) }}</dd></div>@endif
                    <div><dt class="text-gray-500">Proposed</dt><dd>{{ $project->created_at->format('j M Y') }} by {{ $project->creator?->name }}</dd></div>
                    <div class="sm:col-span-2"><dt class="text-gray-500">Objectives</dt><dd class="whitespace-pre-line">{{ $project->objectives }}</dd></div>
                    @if($project->methodology)<div class="sm:col-span-2"><dt class="text-gray-500">How it will be done</dt><dd class="whitespace-pre-line">{{ $project->methodology }}</dd></div>@endif
                    @if($project->scope)<div class="sm:col-span-2"><dt class="text-gray-500">Scope</dt><dd class="whitespace-pre-line">{{ $project->scope }}</dd></div>@endif
                    @if($project->decider)<div class="sm:col-span-2"><dt class="text-gray-500">{{ $project->status === 'rejected' ? 'Not approved' : 'Approved' }}</dt><dd>{{ $project->decider->name }}, {{ $project->decided_at?->format('j M Y') }}@if($project->decision_note)<div class="whitespace-pre-line text-gray-700">{{ $project->decision_note }}</div>@endif</dd></div>@endif
                </dl>
            </section>

            @if($project->findings)
                <section class="card">
                    <div class="card-header flex flex-wrap items-center justify-between gap-2"><h2 class="font-semibold">Findings and recommendations</h2>
                        @if($project->accepter)<span class="text-xs text-gray-500">Accepted by {{ $project->accepter->name }}, {{ $project->accepted_at?->format('j M Y') }}</span>@endif</div>
                    <div class="card-body space-y-3 text-sm">
                        <div><h3 class="font-medium text-gray-500">Findings</h3><p class="whitespace-pre-line">{{ $project->findings }}</p></div>
                        <div><h3 class="font-medium text-gray-500">Recommendations</h3><p class="whitespace-pre-line">{{ $project->recommendations }}</p></div>
                    </div>
                </section>
            @endif

            @if($project->attachments->isNotEmpty())
                <section class="card">
                    <div class="card-header"><h2 class="font-semibold">Papers</h2></div>
                    <ul class="divide-y divide-gray-100 text-sm">
                        @foreach($project->attachments as $p)
                            <li class="flex flex-wrap items-center justify-between gap-2 px-4 py-2"><a href="{{ route('planning.research.attachment', [$project, $p]) }}" class="text-brand-700 hover:underline">{{ $p->original_name }}</a>
                                <span class="text-xs text-gray-500">{{ ['proposal' => 'Proposal', 'report' => 'Report', 'comment' => 'With a message'][$p->category] ?? '' }} · {{ $p->created_at->format('j M Y') }}</span></li>
                        @endforeach
                    </ul>
                </section>
            @endif
            @include('procurement.partials.trail', ['events' => $project->events])

            <form method="POST" action="{{ route('planning.research.comment', $project) }}" enctype="multipart/form-data" class="card card-body space-y-2 text-sm">@csrf
                <label for="body" class="form-label">Write a message on the project</label>
                <textarea id="body" name="body" rows="2" required maxlength="5000" class="form-input">{{ old('body') }}</textarea>
                @error('body')<p class="form-error">{{ $message }}</p>@enderror
                <input name="attachments[]" type="file" multiple aria-label="Papers" class="block w-full text-sm">
                <div><button class="btn-secondary btn-sm">Send</button></div>
            </form>
        </div>

        <aside class="order-first min-w-0 space-y-4 lg:order-none">
            @error('status')<div class="card card-body text-sm text-red-700">{{ $message }}</div>@enderror
            @if($isApprover && $project->status === 'proposed')
                <form method="POST" action="{{ route('planning.research.decide', $project) }}" class="card card-body space-y-2 text-sm" x-data="{ d: 'approve' }">@csrf
                    <p class="font-semibold">Approve this research?</p>
                    <label class="flex items-center gap-2"><input type="radio" name="decision" value="approve" x-model="d"> Approve</label>
                    <label class="flex items-center gap-2"><input type="radio" name="decision" value="reject" x-model="d"> Do not approve</label>
                    <textarea name="note" rows="2" maxlength="2000" :required="d === 'reject'" aria-label="Note" placeholder="Note (needed if not approved)" class="form-input"></textarea>
                    @error('note')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-primary btn-sm">Send</button>
                </form>
            @elseif($project->status === 'proposed')
                <section class="card card-body text-sm text-gray-600">Waiting for {{ $approver?->name ?? 'approval' }}.</section>
            @endif

            @if($project->status === 'approved' && ($isLead || $officer))
                <form method="POST" action="{{ route('planning.research.start', $project) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Ready to begin?</p>
                    <button class="btn-primary btn-sm">Mark it under way</button>
                </form>
            @endif

            @if($project->status === 'in_progress' && $isLead)
                <form method="POST" action="{{ route('planning.research.report', $project) }}" enctype="multipart/form-data" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Send the report</p>
                    <label for="findings" class="form-label">Findings</label>
                    <textarea id="findings" name="findings" rows="4" required maxlength="10000" class="form-input">{{ old('findings', $project->findings) }}</textarea>
                    @error('findings')<p class="form-error">{{ $message }}</p>@enderror
                    <label for="recommendations" class="form-label">Recommendations</label>
                    <textarea id="recommendations" name="recommendations" rows="4" required maxlength="10000" class="form-input">{{ old('recommendations', $project->recommendations) }}</textarea>
                    @error('recommendations')<p class="form-error">{{ $message }}</p>@enderror
                    <label for="report_files" class="form-label">The report</label>
                    <input id="report_files" name="attachments[]" type="file" multiple class="block w-full text-sm">
                    @error('attachments')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-primary btn-sm">Send for acceptance</button>
                </form>
            @endif

            @if($project->status === 'report_submitted')
                @if($isApprover)
                    <form method="POST" action="{{ route('planning.research.review', $project) }}" class="card card-body space-y-2 text-sm" x-data="{ d: 'accept' }">@csrf
                        <p class="font-semibold">Accept the report?</p>
                        <label class="flex items-center gap-2"><input type="radio" name="decision" value="accept" x-model="d"> Accept; the project is completed</label>
                        <label class="flex items-center gap-2"><input type="radio" name="decision" value="return" x-model="d"> Return to the lead</label>
                        <textarea name="note" rows="2" maxlength="2000" :required="d === 'return'" aria-label="Note" placeholder="Note (needed if returned)" class="form-input"></textarea>
                        @error('note')<p class="form-error">{{ $message }}</p>@enderror
                        <button class="btn-primary btn-sm">Send</button>
                        <p class="text-xs text-gray-500">Once accepted, the Executive Chairman, the Executive Directors and the unit it was for are told of the findings.</p>
                    </form>
                @else
                    <section class="card card-body text-sm text-gray-600">The report is with {{ $approver?->name ?? 'the approver' }} for acceptance.</section>
                @endif
            @endif

            @if(($isHead || auth()->user()->isEc()) && in_array($project->status, ['proposed', 'approved', 'in_progress'], true))
                <form method="POST" action="{{ route('planning.research.cancel', $project) }}" class="card card-body space-y-2 text-sm" data-confirm="Cancel this project?">@csrf
                    <p class="font-semibold">Cancel</p>
                    <textarea name="reason" rows="2" required maxlength="1000" aria-label="Reason" placeholder="Why it is cancelled" class="form-input"></textarea>
                    @error('reason')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-secondary btn-sm">Cancel the project</button>
                </form>
            @endif
        </aside>
    </div>
</x-app-layout>
