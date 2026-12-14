<x-app-layout :title="'Promotion '.$exercise->year">
    <x-slot name="header">Promotion {{ $exercise->year }}</x-slot>
    @include('hr.career-nav')

    <div class="mb-4 flex flex-wrap items-center gap-2">
        <span class="badge {{ $exercise->status->badgeClasses() }}">{{ $exercise->status->label() }}</span>
        <span class="text-sm text-gray-600">Takes effect {{ $exercise->effective_on->format('j M Y') }}</span>
        <a href="{{ route('hr.career-reports', ['report' => 'promotions', 'year' => $exercise->year]) }}" class="ml-auto text-sm text-brand-700 hover:underline">Report</a>
    </div>
    @if($exercise->return_note && $exercise->status->value === 'draft')
        <div class="mb-4 rounded-md border border-gold-300 bg-gold-50 p-3 text-sm text-gold-900"><strong>Returned by the EC:</strong> {{ $exercise->return_note }}</div>
    @endif
    @error('exercise')<div class="mb-4 rounded-md bg-red-50 p-3 text-sm text-red-800">{{ $message }}</div>@enderror

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3 xl:grid-cols-4">
        <div class="min-w-0 space-y-6 lg:col-span-2 xl:col-span-3">
            <section class="card">
                <div class="card-header flex flex-wrap items-center justify-between gap-2">
                    <h2 class="font-semibold">The list</h2>
                    <div class="flex flex-wrap gap-1 text-xs">
                        <a href="{{ route('hr.promotions.show', $exercise) }}" @class(['rounded-full border px-2 py-0.5', 'border-brand-700 bg-brand-700 text-white' => ! request('show'), 'border-gray-300' => request('show')])>All {{ $counts->sum() }}</a>
                        @foreach(\App\Enums\PromotionCandidateStatus::cases() as $s)
                            @if($counts[$s->value] ?? 0)
                                <a href="{{ route('hr.promotions.show', [$exercise, 'show' => $s->value]) }}" @class(['rounded-full border px-2 py-0.5', 'border-brand-700 bg-brand-700 text-white' => request('show') === $s->value, 'border-gray-300' => request('show') !== $s->value])>{{ $s->label() }} {{ $counts[$s->value] }}</a>
                            @endif
                        @endforeach
                        <a href="{{ route('hr.promotions.show', [$exercise, 'show' => 'not_eligible']) }}" @class(['rounded-full border px-2 py-0.5', 'border-brand-700 bg-brand-700 text-white' => request('show') === 'not_eligible', 'border-gray-300' => request('show') !== 'not_eligible'])>Not meeting every condition</a>
                    </div>
                </div>
                @if($canDecide)<form method="POST" action="{{ route('hr.promotions.decide', $exercise) }}" id="decide">@csrf</form>@endif
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="bg-gray-50 text-left text-xs uppercase text-gray-500">
                            <tr><th class="px-3 py-2">Officer</th><th class="px-3 py-2">Grade</th><th class="px-3 py-2 text-right">Years</th><th class="px-3 py-2 text-right">Appraisal</th><th class="px-3 py-2 text-right">Exam</th><th class="px-3 py-2">Stage</th></tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @forelse($candidates as $c)
                                <tr>
                                    <td class="min-w-[12rem] px-3 py-2"><a href="{{ route('hr.promotions.candidates.show', $c) }}" class="font-medium text-brand-700 hover:underline">{{ $c->staff?->displayName() }}</a>
                                        <div class="text-xs text-gray-500">{{ $c->staff?->file_number }} · {{ $c->directorate?->abbreviation }}</div>
                                        @unless($c->eligible)<div class="text-xs text-red-700">{{ implode('; ', (array) $c->shortfalls) }}</div>@endunless
                                        @if($c->hr_note)<div class="text-xs text-gray-600">HR: {{ $c->hr_note }}</div>@endif
                                        @if($c->decision_note)<div class="text-xs text-gray-600">EC: {{ $c->decision_note }}</div>@endif</td>
                                    <td class="whitespace-nowrap px-3 py-2">{{ \App\Models\PromotionCandidate::gradeLabel($c->from_grade) }} → {{ \App\Models\PromotionCandidate::gradeLabel($c->to_grade) }}</td>
                                    <td class="px-3 py-2 text-right">{{ $c->years_on_grade !== null ? number_format((float) $c->years_on_grade, 1) : '—' }}</td>
                                    <td class="px-3 py-2 text-right">{{ $c->appraisal_score !== null ? number_format((float) $c->appraisal_score, 2) : '—' }}</td>
                                    <td class="px-3 py-2 text-right">{{ $c->exam_score !== null ? number_format((float) $c->exam_score, 0) : ($c->needsExam() ? 'needed' : '') }}</td>
                                    <td class="px-3 py-2"><span class="badge whitespace-nowrap {{ $c->status->badgeClasses() }}">{{ $c->status->label() }}</span>
                                        @if($c->status->value === 'promoted')<a href="{{ route('hr.promotions.letter', $c) }}" class="ml-1 text-xs text-brand-700 hover:underline">Letter</a>@endif
                                        @if($canDecide && $c->status->value === 'recommended')
                                            <label class="mt-1 flex items-center gap-1 whitespace-nowrap text-xs"><input type="checkbox" form="decide" name="not_approved[]" value="{{ $c->id }}"> Not approved</label>
                                            <input form="decide" name="notes[{{ $c->id }}]" placeholder="Note" aria-label="Note on {{ $c->staff?->displayName() }}" class="form-input mt-1 w-32 text-xs">
                                        @endif</td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="px-4 py-3 text-gray-500">{{ $canEdit ? 'Nobody on the list yet. Find the officers due.' : 'Nobody on the list.' }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>

            @include('procurement.partials.trail', ['events' => $exercise->events])
        </div>

        <aside class="order-first min-w-0 space-y-4 lg:order-none">
            @if($canEdit)
                <div class="card card-body space-y-3 text-sm">
                    <p class="font-semibold">Prepare the list</p>
                    <form method="POST" action="{{ route('hr.promotions.find', $exercise) }}">@csrf<button class="btn-primary btn-sm">Find the officers due</button></form>
                    <p class="text-xs text-gray-500">Adds everyone in service who will have served long enough on their grade by {{ $exercise->effective_on->format('j M Y') }}, showing anything that stands in the way.</p>
                    <form method="POST" action="{{ route('hr.promotions.refresh', $exercise) }}">@csrf<button class="btn-secondary btn-sm">Check eligibility again</button></form>
                    <form method="POST" action="{{ route('hr.promotions.add', $exercise) }}" class="space-y-2">@csrf
                        <label class="form-label">Add an officer</label>
                        <x-picker name="staff_record_id" :options="$addable" placeholder="Type a name or file number…" />
                        @error('staff_record_id')<p class="form-error">{{ $message }}</p>@enderror
                        <button class="btn-secondary btn-sm">Add</button>
                    </form>
                    <form method="POST" action="{{ route('hr.promotions.update', $exercise) }}" class="space-y-2">@csrf @method('PUT')
                        <label for="effective_on" class="form-label">Takes effect on</label>
                        <input id="effective_on" name="effective_on" type="date" required value="{{ old('effective_on', $exercise->effective_on->toDateString()) }}" class="form-input">
                        <textarea name="notes" rows="2" aria-label="Notes" placeholder="Notes" class="form-input">{{ old('notes', $exercise->notes) }}</textarea>
                        <button class="btn-secondary btn-sm">Save</button>
                    </form>
                    <form method="POST" action="{{ route('hr.promotions.submit', $exercise) }}" class="border-t border-gray-100 pt-3">@csrf
                        <p class="mb-2 text-xs text-gray-500">Every officer on the list needs a recommendation first.</p>
                        <button class="btn-primary btn-sm" onclick="return confirm('Send the list to the Executive Chairman?')">Send to the EC</button>
                    </form>
                </div>
            @endif

            @if($canDecide)
                <div class="card card-body space-y-2 text-sm" x-data="{ a: 'approve' }">
                    <p class="font-semibold">Your decision</p>
                    <p class="text-gray-600">The recommended officers are approved, except any you tick as not approved in the list.</p>
                    <label class="flex items-center gap-2"><input form="decide" type="radio" name="action" value="approve" x-model="a"> Approve</label>
                    <label class="flex items-center gap-2"><input form="decide" type="radio" name="action" value="return" x-model="a"> Return to HR</label>
                    <textarea form="decide" name="note" rows="2" :required="a === 'return'" aria-label="Note" placeholder="Note (needed when returning)" class="form-input">{{ old('note') }}</textarea>
                    @error('note')<p class="form-error">{{ $message }}</p>@enderror
                    <button form="decide" class="btn-primary btn-sm">Record</button>
                </div>
            @endif

            @if($manager && $exercise->status->value === 'approved')
                <form method="POST" action="{{ route('hr.promotions.implement', $exercise) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Put on the records</p>
                    <p class="text-gray-600">Each approved officer's grade (step 1), designation and rank are changed from {{ $exercise->effective_on->format('j M Y') }}, the promotion goes on their career history, and they are told their letter is ready.</p>
                    <button class="btn-primary btn-sm" onclick="return confirm('Put the approved promotions on the records?')">Put on the records</button>
                </form>
            @endif

            <dl class="card card-body space-y-2 text-sm">
                @if($exercise->notes)<div><dt class="text-gray-500">Notes</dt><dd class="whitespace-pre-line">{{ $exercise->notes }}</dd></div>@endif
                @if($exercise->submitted_at)<div><dt class="text-gray-500">Sent to the EC</dt><dd>{{ $exercise->submitted_at->format('j M Y') }} by {{ $exercise->submitter?->name }}</dd></div>@endif
                @if($exercise->approved_at)<div><dt class="text-gray-500">Approved</dt><dd>{{ $exercise->approved_at->format('j M Y') }} by {{ $exercise->approver?->name }}</dd></div>@endif
                @if($exercise->implemented_at)<div><dt class="text-gray-500">On the records</dt><dd>{{ $exercise->implemented_at->format('j M Y') }} by {{ $exercise->implementer?->name }}</dd></div>@endif
                <div><dt class="text-gray-500">Examination</dt><dd>Needed for GL {{ $examFrom }} and above; pass mark {{ \App\Models\Setting::get('promotion_pass_mark', 60) }}.</dd></div>
            </dl>
        </aside>
    </div>
</x-app-layout>
