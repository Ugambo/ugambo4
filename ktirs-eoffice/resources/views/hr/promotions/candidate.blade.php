<x-app-layout :title="'Promotion: '.$c->staff?->displayName()">
    <x-slot name="header">Promotion {{ $c->exercise->year }}: {{ $c->staff?->displayName() }}</x-slot>
    @include('hr.career-nav')

    <div class="mb-4 flex flex-wrap items-center gap-2">
        <span class="badge {{ $c->status->badgeClasses() }}">{{ $c->status->label() }}</span>
        @if($c->status->value === 'promoted')<a href="{{ route('hr.promotions.letter', $c) }}" class="btn-secondary btn-sm">Letter {{ $c->letter_number }}</a>@endif
        <a href="{{ route('hr.promotions.show', $c->exercise) }}" class="ml-auto text-sm text-brand-700 hover:underline">Back to the list</a>
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            <section class="card">
                <dl class="card-body grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
                    <div><dt class="text-gray-500">Officer</dt><dd>@if($c->staff)<a href="{{ route('hr.staff.show', $c->staff) }}" class="text-brand-700 hover:underline">{{ $c->staff->displayName() }}</a>@endif<div class="text-xs text-gray-500">{{ $c->staff?->file_number }} · {{ $c->from_designation }}</div></dd></div>
                    <div><dt class="text-gray-500">Department</dt><dd>{{ $c->directorate?->name }}@if($c->department)<div class="text-xs text-gray-500">{{ $c->department->name }}</div>@endif</dd></div>
                    <div><dt class="text-gray-500">Present grade</dt><dd>{{ \App\Models\PromotionCandidate::gradeLabel($c->from_grade) }}{{ $c->from_step ? ', step '.$c->from_step : '' }}<div class="text-xs text-gray-500">Since {{ $c->on_grade_since?->format('j M Y') ?? '—' }}</div></dd></div>
                    <div><dt class="text-gray-500">Years on grade by {{ $c->exercise->effective_on->format('j M Y') }}</dt><dd>{{ $c->years_on_grade !== null ? number_format((float) $c->years_on_grade, 1) : '—' }}</dd></div>
                    <div><dt class="text-gray-500">Average appraisal</dt><dd>{{ $c->appraisal_score !== null ? number_format((float) $c->appraisal_score, 2).' ('.\App\Enums\AppraisalRating::fromScore((float) $c->appraisal_score)->label().')' : '—' }}<div class="text-xs text-gray-500">{{ $c->appraisals_counted }} appraisals counted</div></dd></div>
                    <div><dt class="text-gray-500">Open disciplinary cases</dt><dd>{{ $c->open_cases }}</dd></div>
                    <div class="sm:col-span-2"><dt class="text-gray-500">Meets every condition</dt><dd>@if($c->eligible)<span class="text-brand-800">Yes</span>@else<ul class="list-disc pl-5 text-red-700">@foreach((array) $c->shortfalls as $s)<li>{{ $s }}</li>@endforeach</ul>@endif</dd></div>
                </dl>
            </section>

            <section class="card">
                <div class="card-header"><h2 class="font-semibold">Recent appraisals</h2></div>
                <ul class="divide-y divide-gray-100 text-sm">
                    @forelse($appraisals as $a)
                        <li class="flex flex-wrap items-center justify-between gap-2 px-4 py-2"><a href="{{ route('hr.appraisals.show', $a) }}" class="text-brand-700 hover:underline">{{ $a->cycle->year }}</a>
                            <span>{{ number_format((float) $a->score, 2) }} · {{ $a->rating?->label() }} · {{ $a->promotability?->label() }}</span></li>
                    @empty
                        <li class="px-4 py-3 text-gray-500">No completed appraisal on record.</li>
                    @endforelse
                </ul>
            </section>

            @include('procurement.partials.trail', ['events' => $c->events])
        </div>

        <aside class="order-first min-w-0 space-y-4 lg:order-none">
            @if($canEdit)
                <form method="POST" action="{{ route('hr.promotions.candidates.recommend', $c) }}" class="card card-body space-y-2 text-sm" x-data="{ a: '{{ old('action', $c->status->value === 'not_recommended' ? 'not_recommend' : 'recommend') }}' }">@csrf
                    <p class="font-semibold">HR's recommendation</p>
                    <div class="grid grid-cols-2 gap-2">
                        <div><label for="to_grade" class="form-label">New grade</label><input id="to_grade" name="to_grade" type="number" min="2" max="17" required value="{{ old('to_grade', $c->to_grade) }}" class="form-input"></div>
                        <div><label for="exam_score" class="form-label">Exam score</label><input id="exam_score" name="exam_score" type="number" step="0.5" min="0" max="100" value="{{ old('exam_score', $c->exam_score !== null ? (float) $c->exam_score : '') }}" class="form-input"></div>
                    </div>
                    <p class="text-xs text-gray-500">{{ $c->needsExam() ? 'GL '.$c->to_grade.' needs a pass in the examination ('.\App\Models\Setting::get('promotion_pass_mark', 60).').' : 'No examination needed for this grade.' }}</p>
                    <div><label for="to_designation" class="form-label">New designation (if it changes)</label><input id="to_designation" name="to_designation" maxlength="150" value="{{ old('to_designation', $c->to_designation) }}" placeholder="{{ $c->from_designation }}" class="form-input"></div>
                    <div><label for="to_rank" class="form-label">New rank (if it changes)</label>
                        <select id="to_rank" name="to_rank" class="form-input"><option value="">No change ({{ $c->from_rank?->label() }})</option>@foreach($ranks as $v => $l)<option value="{{ $v }}" @selected(old('to_rank', $c->to_rank?->value) === $v)>{{ $l }}</option>@endforeach</select></div>
                    <label class="flex items-center gap-2"><input type="radio" name="action" value="recommend" x-model="a"> Recommend</label>
                    <label class="flex items-center gap-2"><input type="radio" name="action" value="not_recommend" x-model="a"> Do not recommend</label>
                    <label class="flex items-center gap-2"><input type="radio" name="action" value="listed" x-model="a"> Leave undecided</label>
                    <textarea name="hr_note" rows="2" maxlength="2000" aria-label="Note" placeholder="{{ $c->eligible ? 'Note (needed if not recommended)' : 'Why recommend although a condition is not met, or why not' }}" class="form-input">{{ old('hr_note', $c->hr_note) }}</textarea>
                    @foreach(['to_grade', 'exam_score', 'hr_note', 'to_designation', 'exercise'] as $f)@error($f)<p class="form-error">{{ $message }}</p>@enderror @endforeach
                    <label class="flex items-center gap-2 text-xs text-gray-600"><input type="checkbox" name="next" value="1" checked> Then open the next officer without a recommendation</label>
                    <button class="btn-primary btn-sm">Save</button>
                </form>
                <form method="POST" action="{{ route('hr.promotions.candidates.remove', $c) }}" class="card card-body text-sm">@csrf @method('DELETE')
                    <button class="btn-secondary btn-sm" onclick="return confirm('Take this officer off the list?')">Take off the list</button>
                </form>
            @else
                <dl class="card card-body space-y-2 text-sm">
                    <div><dt class="text-gray-500">Would go to</dt><dd>{{ \App\Models\PromotionCandidate::gradeLabel($c->to_grade) }}{{ $c->to_designation ? ' · '.$c->to_designation : '' }}{{ $c->to_rank ? ' · '.$c->to_rank->label() : '' }}</dd></div>
                    <div><dt class="text-gray-500">Exam</dt><dd>{{ $c->exam_score !== null ? number_format((float) $c->exam_score, 1) : ($c->needsExam() ? 'Needed; not recorded' : 'Not needed') }}</dd></div>
                    @if($c->hr_note)<div><dt class="text-gray-500">HR's note</dt><dd>{{ $c->hr_note }}</dd></div>@endif
                    @if($c->decision_note)<div><dt class="text-gray-500">EC's note</dt><dd>{{ $c->decision_note }}</dd></div>@endif
                </dl>
            @endif
        </aside>
    </div>
</x-app-layout>
