<x-app-layout :title="'Appraisal '.$a->cycle->year.': '.$a->staff?->displayName()">
    <x-slot name="header">Appraisal {{ $a->cycle->year }}: {{ $a->staff?->displayName() }}</x-slot>
    @include('hr.career-nav')
    @php $score = $a->finalScore(); $rating = $a->finalRating(); @endphp

    <div class="mb-4 flex flex-wrap items-center gap-2">
        <span class="badge {{ $a->status->badgeClasses() }}">{{ $a->status->label() }}</span>
        @if($a->dueOn() && $a->status->isOpen())<span @class(['text-sm', 'font-medium text-red-700' => $a->isLate(), 'text-gray-600' => ! $a->isLate()])>Due {{ $a->dueOn()->format('j M Y') }}</span>@endif
        @if($seesAssessment)<a href="{{ route('hr.appraisals.pdf', $a) }}" class="btn-secondary btn-sm ml-auto">PDF</a>@endif
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            <section class="card">
                <dl class="card-body grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
                    <div><dt class="text-gray-500">Officer</dt><dd>{{ trim(($a->staff?->title ? $a->staff->title.' ' : '').$a->staff?->displayName()) }}<div class="text-xs text-gray-500">{{ $a->staff?->file_number }} · {{ $a->designation }} · {{ \App\Models\PromotionCandidate::gradeLabel($a->grade_level) }}</div></dd></div>
                    <div><dt class="text-gray-500">Department</dt><dd>{{ $a->staff?->directorate?->name }}@if($a->staff?->department)<div class="text-xs text-gray-500">{{ $a->staff->department->name }}</div>@endif</dd></div>
                    <div><dt class="text-gray-500">Reporting officer</dt><dd>{{ $a->reportingOfficer?->name ?? 'Not yet named' }}<div class="text-xs text-gray-500">{{ $a->reportingOfficer?->designation }}</div></dd></div>
                    <div><dt class="text-gray-500">Countersigning officer</dt><dd>{{ $a->countersigningOfficer?->name ?? 'None' }}<div class="text-xs text-gray-500">{{ $a->countersigningOfficer?->designation }}</div></dd></div>
                </dl>
            </section>

            {{-- Part 1 --}}
            <section class="card">
                <div class="card-header flex flex-wrap items-center justify-between gap-2"><h2 class="font-semibold">1. Self-assessment</h2><span class="text-xs text-gray-500">{{ $a->submitted_at ? 'Sent '.$a->submitted_at->format('j M Y') : 'By '.$a->cycle->self_due_on->format('j M Y') }}</span></div>
                @if($can['fill'])
                    <form method="POST" action="{{ route('hr.appraisals.self', $a) }}" class="card-body space-y-3 text-sm">@csrf
                        @foreach([
                            'duties' => ['Your main duties in the year', 6, 'What your job is: the main tasks you were given.'],
                            'achievements' => ['What you achieved', 8, 'Targets met, work done, improvements you made. Give figures where you can.'],
                            'difficulties' => ['Difficulties you met', 3, 'Optional: anything that held your work back.'],
                            'training_needs' => ['Training you need', 3, 'Optional: courses or skills that would help you.'],
                        ] as $field => [$label, $rows, $hint])
                            <div><label for="{{ $field }}" class="form-label">{{ $label }}</label>
                                <textarea id="{{ $field }}" name="{{ $field }}" rows="{{ $rows }}" maxlength="5000" class="form-input" placeholder="{{ $hint }}">{{ old($field, $a->$field) }}</textarea>
                                @error($field)<p class="form-error">{{ $message }}</p>@enderror</div>
                        @endforeach
                        <div class="flex flex-wrap gap-2">
                            <button name="action" value="save" class="btn-secondary btn-sm">Save draft</button>
                            <button name="action" value="submit" class="btn-primary btn-sm" onclick="return confirm('Send to your reporting officer? You cannot change it afterwards unless it is returned to you.')">Send to my reporting officer</button>
                        </div>
                    </form>
                @else
                    <dl class="card-body space-y-3 text-sm">
                        @foreach(['duties' => 'Main duties', 'achievements' => 'What was achieved', 'difficulties' => 'Difficulties', 'training_needs' => 'Training needed'] as $field => $label)
                            @if($a->$field || in_array($field, ['duties', 'achievements'], true))
                                <div><dt class="text-gray-500">{{ $label }}</dt><dd class="whitespace-pre-line">{{ $a->$field ?: '—' }}</dd></div>
                            @endif
                        @endforeach
                    </dl>
                @endif
            </section>

            {{-- Part 2 --}}
            <section class="card">
                <div class="card-header flex flex-wrap items-center justify-between gap-2"><h2 class="font-semibold">2. Reporting officer's assessment</h2>@if($a->reviewed_at)<span class="text-xs text-gray-500">{{ $a->reportingOfficer?->name }} · {{ $a->reviewed_at->format('j M Y') }}</span>@endif</div>
                @if($can['report'])
                    <form method="POST" action="{{ route('hr.appraisals.report', $a) }}" class="card-body space-y-4 text-sm">@csrf
                        <p class="text-gray-600">Score each factor: 1 poor, 2 fair, 3 good, 4 very good, 5 outstanding.</p>
                        <div class="overflow-x-auto">
                            <table class="w-full">
                                <thead class="text-xs text-gray-500"><tr><th class="py-1 text-left">Factor</th>@for($i = 1; $i <= 5; $i++)<th class="w-10 py-1 text-center">{{ $i }}</th>@endfor</tr></thead>
                                <tbody class="divide-y divide-gray-100">
                                    @foreach($factors as $key => $label)
                                        <tr><td class="py-1.5 pr-2">{{ $label }}</td>
                                            @for($i = 1; $i <= 5; $i++)<td class="text-center"><input type="radio" name="scores[{{ $key }}]" value="{{ $i }}" required aria-label="{{ $label }}: {{ $i }}" @checked((int) old('scores.'.$key, $a->scores[$key] ?? 0) === $i)></td>@endfor
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        @error('scores')<p class="form-error">{{ $message }}</p>@enderror @error('scores.*')<p class="form-error">{{ $message }}</p>@enderror
                        <div><label for="strengths" class="form-label">Strengths</label><textarea id="strengths" name="strengths" rows="2" class="form-input">{{ old('strengths', $a->strengths) }}</textarea></div>
                        <div><label for="improvements" class="form-label">To improve</label><textarea id="improvements" name="improvements" rows="2" class="form-input">{{ old('improvements', $a->improvements) }}</textarea></div>
                        <div><label for="reporting_comments" class="form-label">General comments</label><textarea id="reporting_comments" name="reporting_comments" rows="4" required class="form-input">{{ old('reporting_comments', $a->reporting_comments) }}</textarea>@error('reporting_comments')<p class="form-error">{{ $message }}</p>@enderror</div>
                        <fieldset><legend class="form-label">Promotion</legend>
                            @foreach($promotability as $value => $label)
                                <label class="flex items-center gap-2"><input type="radio" name="promotability" value="{{ $value }}" required @checked(old('promotability', $a->promotability?->value) === $value)> {{ $label }}</label>
                            @endforeach
                            @error('promotability')<p class="form-error">{{ $message }}</p>@enderror
                        </fieldset>
                        <button class="btn-primary btn-sm">{{ $a->countersigning_officer_id ? 'Send to the countersigning officer' : 'Send to the officer to sign as seen' }}</button>
                    </form>
                @elseif($seesAssessment && $a->scores)
                    <div class="card-body space-y-3 text-sm">
                        <table class="w-full">
                            <tbody class="divide-y divide-gray-100">
                                @foreach($factors as $key => $label)
                                    <tr><td class="py-1.5">{{ $label }}</td><td class="w-40 py-1.5"><span class="inline-flex gap-0.5" aria-label="{{ (int) ($a->scores[$key] ?? 0) }} out of 5">@for($i = 1; $i <= 5; $i++)<span @class(['h-2.5 w-5 rounded-sm', 'bg-brand-600' => $i <= (int) ($a->scores[$key] ?? 0), 'bg-gray-200' => $i > (int) ($a->scores[$key] ?? 0)])></span>@endfor</span></td><td class="w-8 text-right font-medium">{{ $a->scores[$key] ?? '—' }}</td></tr>
                                @endforeach
                            </tbody>
                            <tfoot><tr class="border-t border-gray-200 font-medium"><td class="py-1.5">Average</td><td></td><td class="text-right">{{ number_format((float) $a->averageScore(), 2) }}</td></tr></tfoot>
                        </table>
                        @if($a->strengths)<div><p class="text-gray-500">Strengths</p><p class="whitespace-pre-line">{{ $a->strengths }}</p></div>@endif
                        @if($a->improvements)<div><p class="text-gray-500">To improve</p><p class="whitespace-pre-line">{{ $a->improvements }}</p></div>@endif
                        <div><p class="text-gray-500">General comments</p><p class="whitespace-pre-line">{{ $a->reporting_comments }}</p></div>
                        <p><span class="text-gray-500">Promotion:</span> {{ $a->promotability?->label() }}</p>
                    </div>
                @else
                    <p class="card-body text-sm text-gray-500">{{ $officer && $a->status->isOpen() ? 'You will see the assessment once the reporting'.($a->countersigning_officer_id ? ' and countersigning officers are' : ' officer is').' done.' : 'Not yet done.' }}</p>
                @endif
            </section>

            {{-- Part 3 --}}
            @if($a->countersigning_officer_id || $a->countersigned_at)
                <section class="card">
                    <div class="card-header flex flex-wrap items-center justify-between gap-2"><h2 class="font-semibold">3. Countersigning officer</h2>@if($a->countersigned_at)<span class="text-xs text-gray-500">{{ $a->countersigningOfficer?->name }} · {{ $a->countersigned_at->format('j M Y') }}</span>@endif</div>
                    @if($can['countersign'])
                        <form method="POST" action="{{ route('hr.appraisals.countersign', $a) }}" class="card-body space-y-3 text-sm" x-data="{ agrees: '{{ old('agrees', '1') }}' }">@csrf
                            <p class="text-gray-600">The reporting officer's average is <strong>{{ number_format((float) $a->averageScore(), 2) }}</strong> ({{ \App\Enums\AppraisalRating::fromScore((float) $a->averageScore())->label() }}).</p>
                            <label class="flex items-center gap-2"><input type="radio" name="agrees" value="1" x-model="agrees"> I agree with the reporting officer</label>
                            <label class="flex items-center gap-2"><input type="radio" name="agrees" value="0" x-model="agrees"> I do not fully agree: the overall score should be</label>
                            <div x-show="agrees === '0'" x-cloak><input name="countersign_score" type="number" step="0.1" min="1" max="5" value="{{ old('countersign_score') }}" aria-label="Overall score" class="form-input w-28">@error('countersign_score')<p class="form-error">{{ $message }}</p>@enderror</div>
                            <div><label for="countersign_comments" class="form-label">Comments</label><textarea id="countersign_comments" name="countersign_comments" rows="3" :required="agrees === '0'" class="form-input">{{ old('countersign_comments') }}</textarea>@error('countersign_comments')<p class="form-error">{{ $message }}</p>@enderror</div>
                            <button class="btn-primary btn-sm">Countersign</button>
                        </form>
                    @elseif($seesAssessment && $a->countersigned_at)
                        <div class="card-body space-y-2 text-sm">
                            <p>{{ $a->countersign_agrees ? 'Agrees with the reporting officer.' : 'Does not fully agree: overall score changed to '.number_format((float) $a->countersign_score, 2).'.' }}</p>
                            @if($a->countersign_comments)<p class="whitespace-pre-line">{{ $a->countersign_comments }}</p>@endif
                        </div>
                    @else
                        <p class="card-body text-sm text-gray-500">Not yet done.</p>
                    @endif
                </section>
            @endif

            @if($seesAssessment && $score !== null && $a->status->isReported())
                <section class="card card-body flex flex-wrap items-center gap-3">
                    <span class="text-sm text-gray-600">Overall</span><span class="text-2xl font-semibold">{{ number_format($score, 2) }}</span>
                    <span class="badge {{ $rating->badgeClasses() }}">{{ $rating->label() }}</span>
                </section>
            @endif

            {{-- Part 4 --}}
            @if($a->status->isReported())
                <section class="card">
                    <div class="card-header flex flex-wrap items-center justify-between gap-2"><h2 class="font-semibold">4. The officer</h2>@if($a->acknowledged_at)<span class="text-xs text-gray-500">Seen {{ $a->acknowledged_at->format('j M Y') }}</span>@endif</div>
                    @if($can['acknowledge'])
                        <form method="POST" action="{{ route('hr.appraisals.acknowledge', $a) }}" class="card-body space-y-3 text-sm" x-data="{ agrees: '{{ old('agrees', '1') }}' }">@csrf
                            <p class="text-gray-600">Sign your appraisal as seen by {{ $a->acknowledge_due_on?->format('j M Y') }}. After that it is completed as seen.</p>
                            <label class="flex items-center gap-2"><input type="radio" name="agrees" value="1" x-model="agrees"> I have seen it and agree</label>
                            <label class="flex items-center gap-2"><input type="radio" name="agrees" value="0" x-model="agrees"> I have seen it but disagree (HR will look into it)</label>
                            <div><label for="officer_comments" class="form-label">Your comments</label><textarea id="officer_comments" name="officer_comments" rows="3" :required="agrees === '0'" class="form-input">{{ old('officer_comments') }}</textarea>@error('officer_comments')<p class="form-error">{{ $message }}</p>@enderror</div>
                            <button class="btn-primary btn-sm">Sign as seen</button>
                        </form>
                    @elseif($a->acknowledged_at)
                        <div class="card-body space-y-2 text-sm">
                            <p>{{ $a->officer_agrees ? 'Seen and agreed.' : 'Seen; disagrees.' }}</p>
                            @if($a->officer_comments)<p class="whitespace-pre-line">{{ $a->officer_comments }}</p>@endif
                        </div>
                    @elseif($a->status->value === 'completed')
                        <p class="card-body text-sm text-gray-600">Completed as seen: not signed within the time allowed.</p>
                    @else
                        <p class="card-body text-sm text-gray-500">Waiting for the officer.</p>
                    @endif
                    @if($a->hr_note)
                        <div class="border-t border-gray-100 px-4 py-3 text-sm"><p class="text-gray-500">HR</p><p class="whitespace-pre-line">{{ $a->hr_note }}</p><p class="text-xs text-gray-500">{{ $a->completer?->name }} · {{ $a->completed_at?->format('j M Y') }}</p></div>
                    @endif
                </section>
            @endif

            @include('procurement.partials.trail', ['events' => $events])
        </div>

        <aside class="order-first min-w-0 space-y-4 lg:order-none">
            @if($can['report'])
                <form method="POST" action="{{ route('hr.appraisals.return', $a) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Return to the officer</p>
                    <p class="text-gray-600">If the self-assessment is incomplete, send it back with what to add.</p>
                    <textarea name="note" rows="2" required maxlength="2000" aria-label="What to add or change" placeholder="What to add or change" class="form-input">{{ old('note') }}</textarea>
                    @error('note')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-secondary btn-sm">Return</button>
                </form>
            @endif

            @if($can['settle'])
                <form method="POST" action="{{ route('hr.appraisals.settle', $a) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Settle the disagreement</p>
                    <p class="text-gray-600">Look into it with the officers named, then complete the appraisal. Change the score only if it was wrong.</p>
                    <textarea name="note" rows="3" required maxlength="3000" aria-label="How it was settled" placeholder="How it was settled" class="form-input">{{ old('note') }}</textarea>
                    <div><label for="score" class="form-label">New overall score (optional)</label><input id="score" name="score" type="number" step="0.1" min="1" max="5" value="{{ old('score') }}" class="form-input w-28"></div>
                    @error('note')<p class="form-error">{{ $message }}</p>@enderror @error('score')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-primary btn-sm">Complete the appraisal</button>
                </form>
            @endif

            @if($can['reassign'])
                <form method="POST" action="{{ route('hr.appraisals.reassign', $a) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Change the officers</p>
                    <div><label class="form-label">Reporting officer</label><x-picker name="reporting_officer_id" :options="$appraisers" :selected="old('reporting_officer_id', $a->reporting_officer_id)" /></div>
                    <div><label class="form-label">Countersigning officer (optional)</label><x-picker name="countersigning_officer_id" :options="$appraisers" :selected="old('countersigning_officer_id', $a->countersigning_officer_id)" /></div>
                    @error('reporting_officer_id')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-secondary btn-sm">Save</button>
                </form>
            @endif

            @if($can['cancel'])
                <form method="POST" action="{{ route('hr.appraisals.cancel', $a) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Cancel this appraisal</p>
                    <textarea name="note" rows="2" required maxlength="2000" aria-label="Why" placeholder="Why (e.g. on study leave all year)" class="form-input"></textarea>
                    <button class="btn-secondary btn-sm" onclick="return confirm('Cancel this appraisal?')">Cancel appraisal</button>
                </form>
            @endif
        </aside>
    </div>
</x-app-layout>
