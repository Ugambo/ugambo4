<x-app-layout :title="$c->number">
    <x-slot name="header">Confirmation of appointment: {{ $c->staff?->displayName() }}</x-slot>
    @include('hr.career-nav')
    @php $st = $c->status->value; $s = $c->staff; @endphp

    <div class="mb-4 flex flex-wrap items-center gap-2">
        <span class="font-mono text-sm text-gray-600">{{ $c->number }}</span>
        <span class="badge {{ $c->status->badgeClasses() }}">{{ $c->decision ? $c->decisionLabel() : $c->status->label() }}</span>
        @if($c->extensions)<span class="badge bg-gray-100 text-gray-700">After {{ $c->extensions }} extension(s)</span>@endif
        @if($c->isReportOverdue())<span class="badge bg-red-100 text-red-800">Report overdue</span>@endif
        <div class="ml-auto">@if($c->decision)<a href="{{ route('hr.confirmations.letter', $c) }}" class="btn-secondary btn-sm"><x-icon name="document" class="h-4 w-4" /> Print the letter</a>@endif</div>
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            <section class="card">
                <dl class="card-body grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
                    <div><dt class="text-gray-500">Officer</dt><dd>@if($hr)<a href="{{ route('hr.staff.show', $s) }}" class="text-brand-700 hover:underline">{{ $s?->displayName() }}</a>@else{{ $s?->displayName() }}@endif
                        <div class="text-xs text-gray-500">{{ $s?->designation }} · {{ $s?->gradeLabel() }}@if($s?->file_number) · {{ $s->file_number }}@endif</div></dd></div>
                    <div><dt class="text-gray-500">Department or unit</dt><dd>{{ $s?->unitLabel() }}</dd></div>
                    <div><dt class="text-gray-500">First appointed</dt><dd>{{ $c->appointed_on->format('j M Y') }}</dd></div>
                    <div><dt class="text-gray-500">Probation ends</dt><dd>{{ $c->due_on->format('j M Y') }}</dd></div>
                    @if($c->reporter)<div><dt class="text-gray-500">Report from</dt><dd>{{ $c->reporter->name }}@if($c->report_due_on && ! $c->reported_at)<div class="text-xs text-gray-500">By {{ $c->report_due_on->format('j M Y') }}</div>@endif</dd></div>@endif
                    @if($c->decision)
                        <div class="border-t border-gray-100 pt-3 sm:col-span-2"><dt class="text-gray-500">Decision · {{ $c->decider?->name }}, {{ $c->decided_at?->format('j M Y') }}</dt>
                            <dd><strong>{{ $c->decisionLabel() }}</strong>@if($c->decision === 'extend') by {{ $c->extend_months }} months @endif with effect from {{ $c->effective_on?->format('j M Y') }}
                                @if($c->decision_note)<div class="mt-1 whitespace-pre-line">{{ $c->decision_note }}</div>@endif</dd></div>
                    @endif
                </dl>
            </section>

            @if($seesReport && $c->reported_at)
                <section class="card">
                    <div class="card-header"><h2 class="font-semibold">The head's report</h2><span class="text-sm text-gray-500">{{ $c->reporter?->name }}, {{ $c->reported_at->format('j M Y') }}</span></div>
                    <div class="card-body space-y-3 text-sm">
                        <table class="w-full text-sm">
                            @foreach(\App\Models\Confirmation::FACTORS as $k => $label)
                                @php $v = (int) ($c->scores[$k] ?? 0); @endphp
                                <tr class="border-b border-gray-100"><td class="py-1.5">{{ $label }}</td><td class="py-1.5 text-right tabular-nums">{{ $v }} · {{ \App\Models\Confirmation::SCALE[$v] ?? '—' }}</td></tr>
                            @endforeach
                            <tr><td class="py-1.5 font-medium">Average</td><td class="py-1.5 text-right font-medium tabular-nums">{{ number_format($c->averageScore(), 2) }}</td></tr>
                        </table>
                        <p class="whitespace-pre-line">{{ $c->report }}</p>
                        <p><span class="text-gray-500">Recommends:</span> <strong>{{ $c->outcomeLabel($c->head_recommendation) }}</strong></p>
                    </div>
                </section>
            @endif
            @if($seesReport && $c->recommended_at)
                <section class="card card-body space-y-1 text-sm">
                    <p class="font-semibold">HR's recommendation · {{ $c->recommender?->name }}, {{ $c->recommended_at->format('j M Y') }}</p>
                    <p><strong>{{ $c->outcomeLabel($c->hr_recommendation) }}</strong>@if($c->hr_recommendation === 'extend') by {{ $c->extend_months }} months @endif</p>
                    @if($c->hr_note)<p class="whitespace-pre-line text-gray-700">{{ $c->hr_note }}</p>@endif
                </section>
            @endif

            @if($canReport)
                <form method="POST" action="{{ route('hr.confirmations.report', $c) }}" class="card card-body space-y-3 text-sm">@csrf
                    <p class="font-semibold">Your report on {{ $s?->displayName() }}</p>
                    <p class="text-gray-600">Score each from 1 (poor) to 5 (excellent) over the probation period.</p>
                    @foreach(\App\Models\Confirmation::FACTORS as $k => $label)
                        <fieldset class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-100 pb-2"><legend class="sr-only">{{ $label }}</legend>
                            <span>{{ $label }}</span>
                            <span class="flex flex-wrap gap-3">@foreach(\App\Models\Confirmation::SCALE as $n => $word)
                                <label class="flex items-center gap-1"><input type="radio" name="scores[{{ $k }}]" value="{{ $n }}" required @checked((int) old('scores.'.$k) === $n)> <span title="{{ $word }}">{{ $n }}</span></label>
                            @endforeach</span>
                            @error('scores.'.$k)<p class="form-error w-full">{{ $message }}</p>@enderror
                        </fieldset>
                    @endforeach
                    <div><label for="report" class="form-label">Comments: strengths, weaknesses, anything HR should know</label><textarea id="report" name="report" rows="5" required maxlength="5000" class="form-input">{{ old('report') }}</textarea>@error('report')<p class="form-error">{{ $message }}</p>@enderror</div>
                    <div><label for="head_recommendation" class="form-label">You recommend</label>
                        <select id="head_recommendation" name="head_recommendation" required class="form-input">@foreach(\App\Models\Confirmation::OUTCOMES as $v => $l)<option value="{{ $v }}" @selected(old('head_recommendation', 'confirm') === $v)>{{ $l }}</option>@endforeach</select></div>
                    <button class="btn-primary btn-sm">Send the report to HR</button>
                </form>
            @endif

            @if($seesReport)
                <section class="card">
                    <div class="card-header"><h2 class="font-semibold">History</h2></div>
                    <ol class="divide-y divide-gray-100 text-sm">
                        @foreach($c->events->reverse() as $ev)
                            <li class="px-4 py-2"><div class="text-xs text-gray-500">{{ $ev->user?->name ?? 'System' }} · {{ $ev->created_at->format('j M Y, g:i a') }}</div><p>{{ $ev->body }}</p></li>
                        @endforeach
                    </ol>
                </section>
            @endif
        </div>

        <aside class="order-first min-w-0 space-y-4 lg:order-none">
            @if($evidence && ($hr || $approver))
                <section class="card card-body space-y-2 text-sm">
                    <p class="font-semibold">On the record</p>
                    <p><span class="text-gray-500">Appraisals:</span>
                        @forelse($evidence['appraisals'] as $a){{ $a['year'] }}: {{ number_format($a['score'], 2) }}@if(! $loop->last) · @endif @empty none completed @endforelse</p>
                    <p><span class="text-gray-500">Disciplinary cases:</span> {{ $evidence['openCases'] }} open, {{ $evidence['closedCases'] }} closed</p>
                    <p><span class="text-gray-500">Attendance, last 12 months:</span>
                        @if($evidence['attendance']){{ $evidence['attendance']['days'] }} days recorded, {{ $evidence['attendance']['late'] }} late, {{ $evidence['attendance']['absent'] }} absent @else not recorded @endif</p>
                </section>
            @endif

            @if($hr && in_array($st, ['due', 'report_requested'], true))
                <form method="POST" action="{{ route('hr.confirmations.request-report', $c) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">{{ $st === 'due' ? 'Ask for the report' : 'Ask someone else for the report' }}</p>
                    <x-picker name="reporter_id" id="reporter_id" :options="$heads" :selected="$st === 'due' ? $suggestedHead?->id : null" placeholder="Head or supervisor" />
                    @error('reporter_id')<p class="form-error">{{ $message }}</p>@enderror
                    @if($suggestedHead)<p class="text-xs text-gray-500">The officer's head on record: {{ $suggestedHead->name }}.</p>@endif
                    <button class="btn-primary btn-sm">Ask for the report</button>
                </form>
            @endif

            @if($hr && $st === 'reported')
                <form method="POST" action="{{ route('hr.confirmations.recommend', $c) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">HR's recommendation</p>
                    <select name="hr_recommendation" aria-label="Recommendation" class="form-input">@foreach(\App\Models\Confirmation::OUTCOMES as $v => $l)<option value="{{ $v }}" @selected(old('hr_recommendation', $c->head_recommendation) === $v)>{{ $l }}</option>@endforeach</select>
                    <label for="r_months" class="form-label">If extending, by how many months</label><input id="r_months" name="extend_months" type="number" min="1" max="24" value="{{ old('extend_months', $extendMonths) }}" class="form-input">
                    <textarea name="hr_note" rows="3" maxlength="3000" aria-label="Note" placeholder="Note (needed unless confirming)" class="form-input">{{ old('hr_note') }}</textarea>
                    @error('hr_note')<p class="form-error">{{ $message }}</p>@enderror @error('hr_recommendation')<p class="form-error">{{ $message }}</p>@enderror
                    <p class="text-xs text-gray-500">Goes to {{ $approverTitle }} to decide.</p>
                    <button class="btn-primary btn-sm">Send the recommendation</button>
                </form>
            @endif

            @if($approver && $st === 'recommended')
                <form method="POST" action="{{ route('hr.confirmations.decide', $c) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Decide</p>
                    <select name="decision" aria-label="Decision" class="form-input">@foreach(\App\Models\Confirmation::OUTCOMES as $v => $l)<option value="{{ $v }}" @selected(old('decision', $c->hr_recommendation) === $v)>{{ $l }}</option>@endforeach</select>
                    <label for="d_on" class="form-label">With effect from</label><input id="d_on" name="effective_on" type="date" value="{{ old('effective_on', $c->due_on->toDateString()) }}" class="form-input">
                    <label for="d_months" class="form-label">If extending, by how many months</label><input id="d_months" name="extend_months" type="number" min="1" max="24" value="{{ old('extend_months', $c->extend_months ?? $extendMonths) }}" class="form-input">
                    <textarea name="decision_note" rows="3" maxlength="3000" aria-label="Reasons" placeholder="Reasons (needed unless confirming; they go in the letter)" class="form-input">{{ old('decision_note') }}</textarea>
                    @error('decision_note')<p class="form-error">{{ $message }}</p>@enderror @error('decision')<p class="form-error">{{ $message }}</p>@enderror
                    <p class="text-xs text-gray-500">Confirming sets the date of confirmation on the staff record. The officer is told and can print the letter.</p>
                    <button class="btn-primary btn-sm">Record the decision</button>
                </form>
            @endif

            @if($hr && $c->status->isOpen())
                <form method="POST" action="{{ route('hr.confirmations.cancel', $c) }}" class="card card-body space-y-2 text-sm" data-confirm="Cancel this confirmation?">@csrf
                    <p class="font-semibold">Cancel</p>
                    <input name="reason" required maxlength="1000" placeholder="Why (e.g. the officer has left)" aria-label="Reason" class="form-input">
                    @error('reason')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-secondary btn-sm">Cancel</button>
                </form>
            @endif
        </aside>
    </div>
</x-app-layout>
