<x-app-layout :title="$risk->number">
    <x-slot name="header">{{ $risk->title }}</x-slot>
    @include('internal-audit.partials.nav')
    @php $closed = $risk->status->value === 'closed'; $lv = $risk->level(); $res = $risk->residualLevel(); @endphp

    <div class="mb-4 flex flex-wrap items-center gap-2">
        <span class="font-mono text-sm text-gray-600">{{ $risk->number }}</span>
        <span class="badge {{ $lv->badgeClasses() }}">{{ $lv->label() }} · {{ $risk->score }}</span>
        <span class="badge {{ $risk->status->badgeClasses() }}">{{ $risk->status->label() }}</span>
        <span class="badge bg-gray-100 text-gray-700">{{ $risk->category->label() }}</span>
        @if($risk->isReviewDue())<span class="badge bg-red-100 text-red-800">Review due</span>@endif
        <div class="ml-auto flex flex-wrap gap-2">
            @if($auditor && ! $closed)
                <a href="{{ route('internal-audit.risks.edit', $risk) }}" class="btn-secondary btn-sm">Change</a>
                <a href="{{ route('internal-audit.findings.create', ['risk' => $risk->id]) }}" class="btn-secondary btn-sm"><x-icon name="plus" class="h-4 w-4" /> Record a finding</a>
            @endif
        </div>
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            <section class="card">
                <dl class="card-body grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
                    <div><dt class="text-gray-500">Department or unit</dt><dd>{{ $risk->directorate?->name ?? '—' }}@if($risk->directorate?->head)<div class="text-xs text-gray-500">Head: {{ $risk->directorate->head->name }}</div>@endif</dd></div>
                    <div><dt class="text-gray-500">Owner</dt><dd>{{ $risk->owner?->name ?? '—' }}@if($risk->owner?->designation)<div class="text-xs text-gray-500">{{ $risk->owner->designation }}</div>@endif</dd></div>
                    <div class="sm:col-span-2"><dt class="text-gray-500">The risk</dt><dd class="whitespace-pre-line">{{ $risk->description }}</dd></div>
                    <div><dt class="text-gray-500">Rating before controls</dt>
                        <dd>Likelihood {{ $risk->likelihood }} ({{ \App\Models\AuditRisk::LIKELIHOOD[$risk->likelihood] }}) × impact {{ $risk->impact }} ({{ \App\Models\AuditRisk::IMPACT[$risk->impact] }}) = <strong>{{ $risk->score }}</strong></dd></div>
                    <div><dt class="text-gray-500">Once the controls work</dt>
                        <dd>@if($res)Likelihood {{ $risk->residual_likelihood }} × impact {{ $risk->residual_impact }} = <strong>{{ $risk->residualScore() }}</strong> <span class="badge {{ $res->badgeClasses() }}">{{ $res->label() }}</span>@else Not rated @endif</dd></div>
                    <div class="sm:col-span-2"><dt class="text-gray-500">Controls in place</dt><dd class="whitespace-pre-line">{{ $risk->controls ?: '—' }}@if($risk->control_rating)<div class="mt-1"><span class="badge bg-gray-100 text-gray-700">{{ $ratings[$risk->control_rating] ?? $risk->control_rating }}</span></div>@endif</dd></div>
                    <div class="sm:col-span-2"><dt class="text-gray-500">Mitigation</dt><dd class="whitespace-pre-line">{{ $risk->mitigation ?: '—' }}@if($risk->target_on)<div @class(['text-xs', 'font-medium text-red-700' => ! $closed && $risk->target_on->lt(today()), 'text-gray-500' => $closed || $risk->target_on->gte(today())])>Due by {{ $risk->target_on->format('j M Y') }}</div>@endif</dd></div>
                    <div><dt class="text-gray-500">Last reviewed</dt><dd>{{ $risk->last_reviewed_at?->format('j M Y') ?? '—' }}</dd></div>
                    <div><dt class="text-gray-500">Next review</dt><dd @class(['font-medium text-red-700' => $risk->isReviewDue()])>{{ $closed ? '—' : $risk->review_on?->format('j M Y') }}</dd></div>
                    @if($risk->closing_note)<div class="sm:col-span-2"><dt class="text-gray-500">Closed · {{ $risk->closed_at?->format('j M Y') }}</dt><dd class="whitespace-pre-line">{{ $risk->closing_note }}</dd></div>@endif
                </dl>
            </section>

            @if($engagements->isNotEmpty() || $findings->isNotEmpty())
                <section class="card">
                    <div class="card-header"><h2 class="font-semibold">Audits and findings</h2></div>
                    <ul class="divide-y divide-gray-100 text-sm">
                        @foreach($engagements as $e)
                            <li class="flex flex-wrap items-center justify-between gap-2 px-4 py-2"><span>Audit <a href="{{ route('internal-audit.engagements.show', $e) }}" class="font-mono text-brand-700 hover:underline">{{ $e->number }}</a> {{ $e->title }}</span><span class="badge {{ $e->status->badgeClasses() }}">{{ $e->status->label() }}</span></li>
                        @endforeach
                        @foreach($findings as $f)
                            <li class="flex flex-wrap items-center justify-between gap-2 px-4 py-2"><span>Finding <a href="{{ route('internal-audit.findings.show', $f) }}" class="font-mono text-brand-700 hover:underline">{{ $f->number }}</a> {{ $f->title }}</span><span class="badge whitespace-normal {{ $f->status->badgeClasses() }}">{{ $f->status->label() }}</span></li>
                        @endforeach
                    </ul>
                </section>
            @endif

            <section class="card">
                <div class="card-header"><h2 class="font-semibold">History</h2></div>
                <ol class="divide-y divide-gray-100 text-sm">
                    @foreach($risk->events->reverse() as $ev)
                        <li class="px-4 py-3">
                            <div class="flex flex-wrap items-center gap-2 text-xs text-gray-500"><span class="font-medium text-gray-700">{{ $ev->kindLabel() }}</span> · {{ $ev->user?->name ?? 'System' }} · {{ $ev->created_at->format('j M Y, g:i a') }}
                                @if($ev->likelihood && $ev->impact)@php $evl = \App\Enums\RiskLevel::fromScore($ev->likelihood * $ev->impact); @endphp<span class="badge {{ $evl->badgeClasses() }}">L{{ $ev->likelihood }} × I{{ $ev->impact }} = {{ $ev->likelihood * $ev->impact }}</span>@endif</div>
                            <p class="mt-1 whitespace-pre-line">{{ $ev->body }}</p>
                        </li>
                    @endforeach
                </ol>
            </section>
        </div>

        <aside class="order-first min-w-0 space-y-4 lg:order-none">
            @if($auditor && ! $closed)
                <form method="POST" action="{{ route('internal-audit.risks.review', $risk) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Review the risk</p>
                    <div class="grid grid-cols-2 gap-2">@include('internal-audit.risks.partials.ratings', ['l' => $risk->likelihood, 'i' => $risk->impact])</div>
                    <div class="grid grid-cols-2 gap-2">@include('internal-audit.risks.partials.ratings', ['prefix' => 'residual_', 'l' => $risk->residual_likelihood, 'i' => $risk->residual_impact, 'optional' => true])</div>
                    <select name="control_rating" aria-label="How well the controls work" class="form-input"><option value="">Controls: not assessed</option>@foreach($ratings as $v => $l)<option value="{{ $v }}" @selected($risk->control_rating === $v)>Controls: {{ $l }}</option>@endforeach</select>
                    <textarea name="note" rows="3" required maxlength="5000" aria-label="What the review found" placeholder="What the review found" class="form-input">{{ old('note') }}</textarea>
                    @error('note')<p class="form-error">{{ $message }}</p>@enderror
                    <p class="text-xs text-gray-500">The next review date is set from the new level. If the score rises, the owner and the head are told.</p>
                    <button class="btn-primary btn-sm">Record the review</button>
                </form>
            @endif
            @if($canUpdate && ! $closed)
                <form method="POST" action="{{ route('internal-audit.risks.progress', $risk) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Report what is being done</p>
                    <textarea name="body" rows="4" required maxlength="5000" aria-label="Update" placeholder="Action taken on the mitigation, what is left, any help needed" class="form-input">{{ old('body') }}</textarea>
                    @error('body')<p class="form-error">{{ $message }}</p>@enderror
                    <p class="text-xs text-gray-500">Internal Audit is told.</p>
                    <button class="btn-primary btn-sm">Send the update</button>
                </form>
            @endif
            @if($manager && ! $closed)
                <form method="POST" action="{{ route('internal-audit.risks.close', $risk) }}" class="card card-body space-y-2 text-sm" data-confirm="Close this risk?">@csrf
                    <p class="font-semibold">Close the risk</p>
                    <input name="closing_note" required maxlength="2000" placeholder="Why it no longer applies" aria-label="Closing note" class="form-input">
                    @error('closing_note')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-secondary btn-sm">Close</button>
                </form>
            @endif
            @if($manager && $closed)
                <form method="POST" action="{{ route('internal-audit.risks.reopen', $risk) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Reopen the risk</p>
                    <input name="note" required maxlength="2000" placeholder="Why" aria-label="Reason" class="form-input">
                    @error('note')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-secondary btn-sm">Reopen</button>
                </form>
            @endif
        </aside>
    </div>
</x-app-layout>
