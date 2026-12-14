<x-app-layout :title="'Appraisal '.$year">
    <x-slot name="header">Appraisal {{ $year }}</x-slot>
    @include('hr.career-nav')

    <div class="mb-4 flex flex-wrap items-center gap-2">
        <form method="GET" class="flex items-center gap-2">
            <label for="year" class="text-sm text-gray-600">Year</label>
            <select id="year" name="year" class="form-input w-auto" onchange="this.form.submit()">
                @foreach($years as $y)<option value="{{ $y }}" @selected($y === $year)>{{ $y }}</option>@endforeach
            </select>
        </form>
        @if($cycle)
            <span class="badge {{ $cycle->status->badgeClasses() }}">{{ $cycle->status->label() }}</span>
            <span class="text-sm text-gray-600">Self-assessment by {{ $cycle->self_due_on->format('j M Y') }} · reporting officers by {{ $cycle->review_due_on->format('j M Y') }}</span>
        @endif
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            @if($waiting->isNotEmpty())
                <section class="card">
                    <div class="card-header"><h2 class="font-semibold">Waiting for you</h2></div>
                    <ul class="divide-y divide-gray-100 text-sm">
                        @foreach($waiting as $w)
                            <li class="flex flex-wrap items-center justify-between gap-2 px-4 py-2.5">
                                <a href="{{ route('hr.appraisals.show', $w) }}" class="font-medium text-brand-700 hover:underline">{{ $w->staff?->displayName() }}</a>
                                <span class="text-xs text-gray-500">{{ $w->cycle->year }} · {{ $w->status->shortLabel() }}@if($w->isLate()) · <span class="font-medium text-red-700">late</span>@endif</span>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif

            @if($overview && $cycle)
                <section class="card">
                    <div class="card-header flex flex-wrap items-center justify-between gap-2">
                        <h2 class="font-semibold">{{ $manager || auth()->user()->isEc() ? 'All appraisals' : 'Your staff' }}</h2>
                        <div class="flex flex-wrap gap-1 text-xs">
                            <a href="{{ route('hr.appraisals.index', ['year' => $year]) }}" @class(['rounded-full border px-2 py-0.5', 'border-brand-700 bg-brand-700 text-white' => ! request('status'), 'border-gray-300' => request('status')])>All {{ $counts->sum() }}</a>
                            @foreach(\App\Enums\AppraisalStatus::cases() as $s)
                                @if($counts[$s->value] ?? 0)
                                    <a href="{{ route('hr.appraisals.index', ['year' => $year, 'status' => $s->value]) }}" @class(['rounded-full border px-2 py-0.5', 'border-brand-700 bg-brand-700 text-white' => request('status') === $s->value, 'border-gray-300' => request('status') !== $s->value])>{{ $s->shortLabel() }} {{ $counts[$s->value] }}</a>
                                @endif
                            @endforeach
                            <a href="{{ route('hr.appraisals.index', ['year' => $year, 'status' => 'late']) }}" @class(['rounded-full border px-2 py-0.5', 'border-red-700 bg-red-700 text-white' => request('status') === 'late', 'border-red-300 text-red-700' => request('status') !== 'late'])>Late</a>
                        </div>
                    </div>
                    <form method="GET" class="flex flex-wrap items-end gap-2 border-b border-gray-100 px-4 py-3">
                        <input type="hidden" name="year" value="{{ $year }}"><input type="hidden" name="status" value="{{ request('status') }}">
                        <input name="q" value="{{ request('q') }}" placeholder="Name or file number" aria-label="Search" class="form-input w-48">
                        <select name="directorate" aria-label="Department" class="form-input w-56">
                            <option value="">All departments</option>
                            @foreach($directorates as $d)<option value="{{ $d->id }}" @selected((string) request('directorate') === (string) $d->id)>{{ $d->name }}</option>@endforeach
                        </select>
                        <button class="btn-secondary btn-sm">Filter</button>
                    </form>
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead class="bg-gray-50 text-left text-xs uppercase text-gray-500">
                                <tr><th class="px-4 py-2">Officer</th><th class="px-4 py-2">Reporting officer</th><th class="px-4 py-2">Stage</th><th class="px-4 py-2 text-right">Score</th></tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                @forelse($list as $a)
                                    <tr>
                                        <td class="px-4 py-2"><a href="{{ route('hr.appraisals.show', $a) }}" class="font-medium text-brand-700 hover:underline">{{ $a->staff?->displayName() }}</a>
                                            <div class="text-xs text-gray-500">{{ $a->staff?->file_number }} · {{ $a->directorate?->abbreviation }}</div></td>
                                        <td class="px-4 py-2">{{ $a->reportingOfficer?->name ?? '—' }}@if($a->countersigningOfficer)<div class="text-xs text-gray-500">Countersigns: {{ $a->countersigningOfficer->name }}</div>@endif</td>
                                        <td class="px-4 py-2"><span class="badge {{ $a->status->badgeClasses() }}">{{ $a->status->shortLabel() }}</span>@if($a->isLate())<span class="ml-1 text-xs font-medium text-red-700">late</span>@endif</td>
                                        <td class="px-4 py-2 text-right">{{ $a->score !== null ? number_format((float) $a->score, 2) : '' }}@if($a->rating)<div class="text-xs text-gray-500">{{ $a->rating->label() }}</div>@endif</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="4" class="px-4 py-3 text-gray-500">None.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    @if($list->hasPages())<div class="px-4 py-3">{{ $list->links() }}</div>@endif
                </section>
            @endif

            @if(! $cycle)
                <div class="card card-body text-sm text-gray-600">There is no appraisal for {{ $year }}{{ $manager ? '. Set it up on the right.' : '. HR will tell you when it opens.' }}</div>
            @endif
        </div>

        <aside class="order-first min-w-0 space-y-4 lg:order-none">
            <section class="card card-body text-sm">
                <p class="font-semibold">Your appraisal {{ $year }}</p>
                @if($mine)
                    <p class="mt-1"><span class="badge {{ $mine->status->badgeClasses() }}">{{ $mine->status->label() }}</span></p>
                    <p class="mt-2 text-gray-600">Reporting officer: {{ $mine->reportingOfficer?->name ?? 'not yet named' }}@if($mine->countersigningOfficer)<br>Countersigning: {{ $mine->countersigningOfficer->name }}@endif</p>
                    @if($mine->dueOn())<p @class(['mt-1', 'font-medium text-red-700' => $mine->isLate(), 'text-gray-600' => ! $mine->isLate()])>Due {{ $mine->dueOn()->format('j M Y') }}</p>@endif
                    <a href="{{ route('hr.appraisals.show', $mine) }}" class="btn-primary btn-sm mt-3">{{ in_array($mine->status->value, ['self', 'acknowledging'], true) ? 'Open and fill in' : 'Open' }}</a>
                @else
                    <p class="mt-1 text-gray-600">{{ $cycle?->isOpen() ? 'You have no appraisal form this year. Ask HR if you think you should.' : 'Nothing yet.' }}</p>
                @endif
                @if($myPast->isNotEmpty())
                    <p class="mt-4 font-semibold">Your past results</p>
                    <ul class="mt-1 space-y-1">
                        @foreach($myPast as $p)
                            <li><a href="{{ route('hr.appraisals.show', $p) }}" class="text-brand-700 hover:underline">{{ $p->cycle->year }}</a>: {{ number_format((float) $p->score, 2) }} · {{ $p->rating?->label() }}</li>
                        @endforeach
                    </ul>
                @endif
            </section>

            @if($manager)
                @if(! $cycle)
                    <form method="POST" action="{{ route('hr.appraisals.cycles.store') }}" class="card card-body space-y-2 text-sm">@csrf
                        <p class="font-semibold">Set up the {{ $year }} appraisal</p>
                        <input type="hidden" name="year" value="{{ $year }}">
                        <div><label for="self_due_on" class="form-label">Self-assessments by</label><input id="self_due_on" name="self_due_on" type="date" required value="{{ old('self_due_on') }}" class="form-input"></div>
                        <div><label for="review_due_on" class="form-label">Reporting officers by</label><input id="review_due_on" name="review_due_on" type="date" required value="{{ old('review_due_on') }}" class="form-input"></div>
                        <div><label for="notes" class="form-label">Notes for staff</label><textarea id="notes" name="notes" rows="2" class="form-input">{{ old('notes') }}</textarea></div>
                        @foreach(['year', 'self_due_on', 'review_due_on'] as $f)@error($f)<p class="form-error">{{ $message }}</p>@enderror @endforeach
                        <button class="btn-primary btn-sm">Set up</button>
                    </form>
                @elseif($cycle->status->value !== 'closed')
                    <div class="card card-body space-y-3 text-sm">
                        <p class="font-semibold">Run the {{ $year }} appraisal</p>
                        <form method="POST" action="{{ route('hr.appraisals.cycles.update', $cycle) }}" class="space-y-2">@csrf @method('PUT')
                            <div><label for="self_due_on" class="form-label">Self-assessments by</label><input id="self_due_on" name="self_due_on" type="date" required value="{{ old('self_due_on', $cycle->self_due_on->toDateString()) }}" class="form-input"></div>
                            <div><label for="review_due_on" class="form-label">Reporting officers by</label><input id="review_due_on" name="review_due_on" type="date" required value="{{ old('review_due_on', $cycle->review_due_on->toDateString()) }}" class="form-input"></div>
                            <div><label for="notes" class="form-label">Notes for staff</label><textarea id="notes" name="notes" rows="2" class="form-input">{{ old('notes', $cycle->notes) }}</textarea></div>
                            @error('review_due_on')<p class="form-error">{{ $message }}</p>@enderror
                            <button class="btn-secondary btn-sm">Save dates</button>
                        </form>
                        @if($cycle->status->value === 'draft')
                            <form method="POST" action="{{ route('hr.appraisals.cycles.open', $cycle) }}">@csrf
                                <button class="btn-primary btn-sm" onclick="return confirm('Open the appraisal? Every officer in service with a login gets a form and is told.')">Open the appraisal</button>
                            </form>
                        @else
                            @if($missingOfficers)<p class="rounded bg-red-50 p-2 text-red-800">{{ $missingOfficers }} open appraisals have no reporting officer. <a href="{{ route('hr.appraisals.index', ['year' => $year, 'status' => 'missing']) }}" class="underline">Show them</a></p>@endif
                            <form method="POST" action="{{ route('hr.appraisals.cycles.add-missing', $cycle) }}">@csrf<button class="btn-secondary btn-sm">Add officers who joined since</button></form>
                            <form method="POST" action="{{ route('hr.appraisals.cycles.close', $cycle) }}">@csrf
                                <button class="btn-secondary btn-sm" onclick="return confirm('Close the year? Appraisals not completed are marked not completed.')">Close the year</button>
                            </form>
                        @endif
                        @error('cycle')<p class="form-error">{{ $message }}</p>@enderror
                    </div>
                @endif
            @endif

            @if($cycle && ($manager || auth()->user()->isEc()))
                @include('procurement.partials.trail', ['events' => $cycle->events])
            @endif
        </aside>
    </div>
</x-app-layout>
