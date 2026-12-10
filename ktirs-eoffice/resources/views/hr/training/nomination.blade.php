<x-app-layout :title="'Training: '.$n->staff?->displayName()">
    <x-slot name="header">{{ $n->programme->title }}</x-slot>
    @include('hr.training.nav')
    @php $p = $n->programme; @endphp

    <div class="mb-4 flex flex-wrap items-center gap-2">
        <span class="badge {{ $n->status->badgeClasses() }}">{{ $n->status->label() }}</span>
        <a href="{{ route('hr.training.programmes.show', $p) }}" class="ml-auto text-sm text-brand-700 hover:underline">{{ $p->number }} · {{ $p->dates() }}</a>
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            <section class="card">
                <dl class="card-body grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
                    <div><dt class="text-gray-500">Officer</dt><dd>{{ trim(($n->staff?->title ? $n->staff->title.' ' : '').$n->staff?->displayName()) }}<div class="text-xs text-gray-500">{{ $n->staff?->file_number }} · {{ $n->staff?->designation }}</div></dd></div>
                    <div><dt class="text-gray-500">Department</dt><dd>{{ $n->staff?->directorate?->name }}@if($n->staff?->department)<div class="text-xs text-gray-500">{{ $n->staff->department->name }}</div>@endif</dd></div>
                    <div><dt class="text-gray-500">Programme</dt><dd>{{ $p->title }}<div class="text-xs text-gray-500">{{ $p->kind->label() }}{{ $p->provider ? ' · '.$p->provider : '' }}</div></dd></div>
                    <div><dt class="text-gray-500">When and where</dt><dd>{{ $p->dates() }}<div class="text-xs text-gray-500">{{ $p->venue }}</div></dd></div>
                    <div><dt class="text-gray-500">Put forward</dt><dd>{{ $n->requested_by === $n->user_id ? 'Asked to attend' : 'Nominated by '.$n->requester?->name }}<div class="text-xs text-gray-500">{{ $n->created_at->format('j M Y') }}</div></dd></div>
                    @if($n->recommender || $n->recommended_at)<div><dt class="text-gray-500">Head of unit</dt><dd>{{ $n->recommender?->name ?? '—' }}<div class="text-xs text-gray-500">{{ $n->recommended_at ? 'Recommended '.$n->recommended_at->format('j M Y') : 'Not yet' }}</div></dd></div>@endif
                    @if($n->reason)<div class="sm:col-span-2"><dt class="text-gray-500">Why</dt><dd class="whitespace-pre-line">{{ $n->reason }}</dd></div>@endif
                    @if($n->decision_note)<div class="sm:col-span-2"><dt class="text-gray-500">Note</dt><dd>{{ $n->decision_note }}</dd></div>@endif
                    @if($n->report_due_on)<div><dt class="text-gray-500">Report back due</dt><dd @class(['font-medium text-red-700' => $n->isReportOverdue()])>{{ $n->report_due_on->format('j M Y') }}</dd></div>@endif
                </dl>
            </section>

            @if($n->report)
                <section class="card">
                    <div class="card-header flex flex-wrap items-center justify-between gap-2"><h2 class="font-semibold">Report back</h2><span class="text-xs text-gray-500">{{ $n->reported_at?->format('j M Y') }}</span></div>
                    <div class="card-body whitespace-pre-line text-sm">{{ $n->report }}</div>
                </section>
            @endif

            @if($n->attachments->isNotEmpty())
                <section class="card">
                    <div class="card-header"><h2 class="font-semibold">Certificate and papers</h2></div>
                    <ul class="divide-y divide-gray-100 text-sm">
                        @foreach($n->attachments as $a)
                            <li class="flex flex-wrap items-center justify-between gap-2 px-4 py-2"><a href="{{ route('hr.training.nominations.attachment', [$n, $a]) }}" class="text-brand-700 hover:underline">{{ $a->original_name }}</a><span class="text-xs text-gray-500">{{ $a->created_at->format('j M Y') }}</span></li>
                        @endforeach
                    </ul>
                </section>
            @endif

            @include('procurement.partials.trail', ['events' => $n->events])
        </div>

        <aside class="order-first min-w-0 space-y-4 lg:order-none">
            @if($can['recommend'])
                <form method="POST" action="{{ route('hr.training.nominations.recommend', $n) }}" class="card card-body space-y-2 text-sm" x-data="{ a: 'recommend' }">@csrf
                    <p class="font-semibold">Recommend</p>
                    <label class="flex items-center gap-2"><input type="radio" name="action" value="recommend" x-model="a"> Recommend: send to HR</label>
                    <label class="flex items-center gap-2"><input type="radio" name="action" value="decline" x-model="a"> Do not recommend</label>
                    <textarea name="note" rows="2" maxlength="2000" :required="a === 'decline'" placeholder="Note (needed if not recommended)" aria-label="Note" class="form-input">{{ old('note') }}</textarea>
                    @error('note')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-primary btn-sm">Record</button>
                </form>
            @endif

            @if($can['decide'])
                <form method="POST" action="{{ route('hr.training.nominations.decide', $n) }}" class="card card-body space-y-2 text-sm" x-data="{ a: 'approve' }">@csrf
                    <p class="font-semibold">Approve the place</p>
                    @if($n->status->value === 'requested')<p class="text-xs text-gray-500">The head of unit has not recommended this yet.</p>@endif
                    <p class="text-gray-600">{{ $p->placesTaken() }}{{ $p->places ? ' of '.$p->places : '' }} places taken.</p>
                    <label class="flex items-center gap-2"><input type="radio" name="action" value="approve" x-model="a"> Approve</label>
                    <label class="flex items-center gap-2"><input type="radio" name="action" value="decline" x-model="a"> Do not approve</label>
                    <textarea name="note" rows="2" maxlength="2000" :required="a === 'decline'" placeholder="Note (needed if not approved)" aria-label="Note" class="form-input">{{ old('note') }}</textarea>
                    @error('note')<p class="form-error">{{ $message }}</p>@enderror @error('reason')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-primary btn-sm">Record</button>
                </form>
            @endif

            @if($can['report'])
                <form method="POST" action="{{ route('hr.training.nominations.report', $n) }}" enctype="multipart/form-data" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">{{ $n->user_id === auth()->id() ? 'Report back' : 'Record the report back' }}</p>
                    <textarea name="report" rows="6" required maxlength="10000" placeholder="What was covered, what you learnt and how you will use it at work" aria-label="Report" class="form-input">{{ old('report') }}</textarea>
                    @error('report')<p class="form-error">{{ $message }}</p>@enderror
                    <label for="attachments" class="form-label">Certificate and papers</label><input id="attachments" name="attachments[]" type="file" multiple class="block w-full text-sm">
                    @error('attachments.*')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-primary btn-sm">Send to HR</button>
                </form>
            @endif

            @if($can['review'])
                <form method="POST" action="{{ route('hr.training.nominations.review', $n) }}" class="card card-body space-y-2 text-sm" x-data="{ a: 'accept' }">@csrf
                    <p class="font-semibold">Review the report back</p>
                    <label class="flex items-center gap-2"><input type="radio" name="action" value="accept" x-model="a"> Accept: put the training on the HR record</label>
                    <label class="flex items-center gap-2"><input type="radio" name="action" value="return" x-model="a"> Return: something is missing</label>
                    <textarea name="note" rows="2" maxlength="2000" :required="a === 'return'" placeholder="Note (needed when returning)" aria-label="Note" class="form-input">{{ old('note') }}</textarea>
                    @error('note')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-primary btn-sm">Record</button>
                </form>
            @endif

            @if($can['withdraw'])
                <form method="POST" action="{{ route('hr.training.nominations.withdraw', $n) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Withdraw</p>
                    <textarea name="note" rows="2" maxlength="2000" placeholder="Why (optional)" aria-label="Why" class="form-input"></textarea>
                    <button class="btn-secondary btn-sm" onclick="return confirm('Withdraw from this training?')">Withdraw</button>
                </form>
            @endif
        </aside>
    </div>
</x-app-layout>
