@php $open = $matter->status->isOpen(); $inCourt = $matter->status->inCourt(); $next = $matter->nextHearing(); @endphp
<x-app-layout :title="$matter->number">
    <x-slot name="header">{{ $matter->title }}</x-slot>
    @include('legal.partials.nav')

    <div class="mb-4 flex flex-wrap items-center gap-2">
        <span class="font-mono text-sm text-gray-600">{{ $matter->number }}</span>
        <span class="badge {{ $matter->status->badgeClasses() }}">{{ $matter->status->label() }}</span>
        <span class="badge bg-gray-100 text-gray-700">{{ $matter->kind->short() }}</span>
        @if($matter->outcome)<span class="badge bg-gray-100 text-gray-700">{{ $matter->outcome->label() }}</span>@endif
        @if($officer && $open)<a href="{{ route('legal.matters.edit', $matter) }}" class="btn-secondary btn-sm ml-auto"><x-icon name="pencil" class="h-4 w-4" /> Edit</a>@endif
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            <section class="card">
                <dl class="card-body grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
                    <div><dt class="text-gray-500">{{ $matter->sideLabel() }}</dt><dd>KTIRS</dd></div>
                    <div><dt class="text-gray-500">Other party</dt><dd>{{ $matter->other_party }}@if($matter->tin)<div class="text-xs text-gray-500">TIN {{ $matter->tin }}</div>@endif
                        @if($matter->other_party_counsel)<div class="text-xs text-gray-500">Counsel: {{ $matter->other_party_counsel }}</div>@endif</dd></div>
                    <div><dt class="text-gray-500">Court</dt><dd>{{ $matter->court }}@if($matter->judge)<div class="text-xs text-gray-500">{{ $matter->judge }}</div>@endif</dd></div>
                    <div><dt class="text-gray-500">Suit number</dt><dd>{{ $matter->suit_number ?? 'Not yet filed' }}@if($matter->filed_on)<div class="text-xs text-gray-500">Filed {{ $matter->filed_on->format('j M Y') }}</div>@endif</dd></div>
                    <div><dt class="text-gray-500">Counsel</dt><dd>{{ $matter->counsel?->name ?? 'Not yet assigned' }}@if($matter->external_counsel)<div class="text-xs text-gray-500">With {{ $matter->external_counsel }}{{ $matter->fee_agreed !== null ? ' · fee ₦'.number_format((float) $matter->fee_agreed, 2) : '' }}</div>@endif</dd></div>
                    <div><dt class="text-gray-500">Department concerned</dt><dd>{{ $matter->directorate?->name ?? 'The Service as a whole' }}</dd></div>
                    @if($matter->auditCase || $matter->enforcementCase)
                        @php $case = $matter->auditCase ?? $matter->enforcementCase; @endphp
                        <div class="sm:col-span-2"><dt class="text-gray-500">Referred by Tax Audit</dt><dd>
                            <a href="{{ $matter->auditCase ? route('tax-audit.cases.show', $case) : route('tax-audit.enforcement.show', $case) }}" class="text-brand-700 hover:underline">{{ $case->number }}</a>
                            · {{ $matter->auditCase ? $case->taxpayer_name.', '.$case->periodLabel() : $case->business_name }}</dd></div>
                    @endif
                    <div class="sm:col-span-2"><dt class="text-gray-500">Facts and what KTIRS wants</dt><dd class="whitespace-pre-line">{{ $matter->summary }}</dd></div>
                    @if($matter->judgment_on)
                        <div class="border-t border-gray-100 pt-3 sm:col-span-2"><dt class="text-gray-500">Judgment · {{ $matter->judgment_on->format('j M Y') }}</dt>
                            <dd><strong>{{ $matter->resultLabel() }}</strong>{{ $matter->judgment_amount !== null ? ' · ₦'.number_format((float) $matter->judgment_amount, 2) : '' }}<div class="whitespace-pre-line">{{ $matter->judgment_summary }}</div></dd></div>
                    @endif
                    @if($matter->closed_on)
                        <div class="border-t border-gray-100 pt-3 sm:col-span-2"><dt class="text-gray-500">Closed {{ $matter->closed_on->format('j M Y') }} by {{ $matter->closer?->name }}</dt><dd><strong>{{ $matter->outcome?->label() }}</strong><div class="whitespace-pre-line">{{ $matter->closing_note }}</div></dd></div>
                    @endif
                </dl>
            </section>

            <section class="card">
                <div class="card-header"><h2 class="font-semibold">Court diary</h2>@if($next)<span class="text-sm text-gray-600">Next: <strong>{{ $next->sits_on->format('D j M Y') }}</strong></span>@endif</div>
                <ol class="divide-y divide-gray-100 text-sm">
                    @forelse($matter->hearings->sortByDesc('sits_on') as $h)
                        <li class="px-4 py-3" x-data="{ open: false, move: false }">
                            <div class="flex flex-wrap items-start justify-between gap-2">
                                <div class="min-w-0"><span class="font-medium">{{ $h->sits_on->format('D j M Y') }}</span> · {{ $h->business }}
                                    @if($h->isRecorded())
                                        <div class="whitespace-pre-line text-gray-700">{{ $h->outcome }}</div>
                                        <div class="text-xs text-gray-500">{{ $h->adjourned_to ? 'Adjourned to '.$h->adjourned_to->format('j M Y').' · ' : '' }}Attended by {{ $h->attendee?->name ?? '—' }} · recorded by {{ $h->recorder?->name }}</div>
                                    @elseif($h->isPastUnrecorded())
                                        <div class="text-xs font-medium text-red-700">What happened is not yet recorded.</div>
                                    @else
                                        <div class="text-xs text-gray-500">Set down</div>
                                    @endif
                                </div>
                                @if($officer && $open && ! $h->isRecorded())
                                    <div class="flex gap-1">
                                        @if(! $h->sits_on->isFuture())<button type="button" class="btn-primary btn-sm" x-on:click="open = ! open">Record what happened</button>@endif
                                        @if($h->sits_on->gte(today()))<button type="button" class="btn-secondary btn-sm" x-on:click="move = ! move">Move</button>@endif
                                    </div>
                                @endif
                            </div>
                            @if($officer && $open && ! $h->isRecorded())
                                <form method="POST" action="{{ route('legal.matters.record', [$matter, $h]) }}" class="mt-2 grid grid-cols-1 gap-2 sm:grid-cols-3" x-show="open" x-cloak>@csrf
                                    <textarea name="outcome" rows="2" required maxlength="3000" placeholder="What happened (who appeared, what the court did)" aria-label="What happened" class="form-input sm:col-span-3"></textarea>
                                    <div><label class="form-label" for="adj{{ $h->id }}">Adjourned to</label><input id="adj{{ $h->id }}" name="adjourned_to" type="date" class="form-input"></div>
                                    <div><label class="form-label" for="nb{{ $h->id }}">For</label><input id="nb{{ $h->id }}" name="next_business" maxlength="150" list="business" value="Continuation" class="form-input"></div>
                                    <div><label class="form-label" for="att{{ $h->id }}">Attended by</label>
                                        <select id="att{{ $h->id }}" name="attended_by" class="form-input">@foreach($team as $p)<option value="{{ $p->id }}" @selected($p->id === ($matter->counsel_id ?? auth()->id()))>{{ $p->name }}</option>@endforeach</select></div>
                                    <div class="sm:col-span-3"><button class="btn-primary btn-sm">Record</button></div>
                                </form>
                                <form method="POST" action="{{ route('legal.matters.move', [$matter, $h]) }}" class="mt-2 flex flex-wrap gap-2" x-show="move" x-cloak>@csrf
                                    <input name="sits_on" type="date" required min="{{ today()->toDateString() }}" aria-label="New date" class="form-input w-auto">
                                    <input name="reason" required maxlength="1000" placeholder="Why (court not sitting, vacated…)" aria-label="Reason" class="form-input min-w-0 flex-1">
                                    <button class="btn-secondary btn-sm">Move the date</button>
                                </form>
                            @endif
                        </li>
                    @empty
                        <li class="px-4 py-3 text-gray-500">{{ $inCourt ? 'No date set down yet.' : 'Dates are set down once the matter is filed.' }}</li>
                    @endforelse
                </ol>
                @error('outcome')<p class="form-error px-4 pb-2">{{ $message }}</p>@enderror
                @error('adjourned_to')<p class="form-error px-4 pb-2">{{ $message }}</p>@enderror
                @if($officer && $open && $inCourt)
                    <form method="POST" action="{{ route('legal.matters.schedule', $matter) }}" class="flex flex-wrap items-end gap-2 border-t border-gray-100 p-4 text-sm">@csrf
                        <div><label for="sits_on" class="form-label">Set down a date</label><input id="sits_on" name="sits_on" type="date" required min="{{ today()->toDateString() }}" class="form-input"></div>
                        <div class="min-w-0 flex-1"><label for="business_new" class="form-label">For</label><input id="business_new" name="business" required maxlength="150" list="business" value="Hearing" class="form-input"></div>
                        <button class="btn-secondary btn-sm">Add to the diary</button>
                        @error('sits_on')<p class="form-error w-full">{{ $message }}</p>@enderror
                    </form>
                @endif
                <datalist id="business">@foreach($business as $b)<option value="{{ $b }}">@endforeach</datalist>
            </section>

            @if($matter->attachments->isNotEmpty())
                <section class="card">
                    <div class="card-header"><h2 class="font-semibold">Court processes and papers</h2></div>
                    <ul class="divide-y divide-gray-100 text-sm">
                        @foreach($matter->attachments->sortByDesc('id') as $a)
                            <li class="flex flex-wrap items-center justify-between gap-2 px-4 py-2"><a href="{{ route('legal.matters.attachment', [$matter, $a]) }}" class="text-brand-700 hover:underline">{{ $a->original_name }}</a>
                                <span class="text-xs text-gray-500">{{ $a->created_at->format('j M Y') }}</span></li>
                        @endforeach
                    </ul>
                </section>
            @endif

            <section class="card">
                <div class="card-header"><h2 class="font-semibold">History</h2></div>
                <ol class="divide-y divide-gray-100 text-sm">
                    @foreach($matter->events->sortByDesc(fn ($e) => [$e->happened_on, $e->id]) as $e)
                        <li class="flex gap-3 px-4 py-2.5"><span class="w-24 shrink-0 text-gray-500">{{ $e->happened_on->format('j M Y') }}</span>
                            <div class="min-w-0"><span class="badge mr-1 bg-gray-100 text-gray-700">{{ $e->actionLabel() }}</span><span class="whitespace-pre-line">{{ $e->note }}</span>
                                <div class="text-xs text-gray-500">{{ $e->user->name }}</div></div></li>
                    @endforeach
                </ol>
                @if($officer)
                    <form method="POST" action="{{ route('legal.matters.note', $matter) }}" enctype="multipart/form-data" class="space-y-2 border-t border-gray-100 p-4 text-sm">@csrf
                        <label for="note" class="form-label">Add a note or court processes (briefs, rulings, certified copies)</label>
                        <textarea id="note" name="note" rows="2" required maxlength="3000" class="form-input"></textarea>
                        @error('note')<p class="form-error">{{ $message }}</p>@enderror
                        <input name="attachments[]" type="file" multiple aria-label="Papers" class="block w-full text-sm">@error('attachments.*')<p class="form-error">{{ $message }}</p>@enderror
                        <button class="btn-secondary btn-sm">Add</button>
                    </form>
                @endif
            </section>
        </div>

        <aside class="order-first min-w-0 space-y-4 lg:order-none">
            <section class="card card-body text-sm">
                <dl class="space-y-1">
                    @if($matter->amount_claimed !== null)<div class="flex justify-between gap-3"><dt class="text-gray-500">Claimed</dt><dd class="tabular-nums">₦{{ number_format((float) $matter->amount_claimed, 2) }}</dd></div>@endif
                    @if($matter->judgment_amount !== null)<div class="flex justify-between gap-3"><dt class="text-gray-500">Judgment sum</dt><dd class="tabular-nums">₦{{ number_format((float) $matter->judgment_amount, 2) }}</dd></div>@endif
                    @if($matter->our_side === 'claimant')
                        <div class="flex justify-between gap-3"><dt class="text-gray-500">Recovered</dt><dd class="tabular-nums">₦{{ number_format($matter->recovered(), 2) }}</dd></div>
                        @if(($o = $matter->outstanding()) !== null)<div class="flex justify-between gap-3"><dt class="text-gray-500">Outstanding</dt><dd @class(['tabular-nums font-semibold', 'text-red-700' => $o > 0])>₦{{ number_format($o, 2) }}</dd></div>@endif
                        @if($matter->fromReferral())<p class="pt-1 text-xs text-gray-500">Payments are recorded by Tax Audit on the case.</p>@endif
                    @endif
                    <div class="flex justify-between gap-3"><dt class="text-gray-500">Opened</dt><dd>{{ $matter->created_at->format('j M Y') }}</dd></div>
                </dl>
            </section>

            @if($open && $officer)
                @if(! $matter->counsel_id && ! $manager)
                    <form method="POST" action="{{ route('legal.matters.assign', $matter) }}" class="card card-body text-sm">@csrf
                        <input type="hidden" name="counsel_id" value="{{ auth()->id() }}"><button class="btn-primary btn-sm">Take this matter</button>
                    </form>
                @endif
                @if($manager)
                    <form method="POST" action="{{ route('legal.matters.assign', $matter) }}" class="card card-body space-y-2 text-sm">@csrf
                        <p class="font-semibold">{{ $matter->counsel_id ? 'Change counsel' : 'Assign counsel' }}</p>
                        <select name="counsel_id" required aria-label="Counsel" class="form-input"><option value="">Legal officer…</option>
                            @foreach($team as $p)@continue($p->id === $matter->counsel_id)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach</select>
                        @error('counsel_id')<p class="form-error">{{ $message }}</p>@enderror
                        <input name="note" maxlength="1000" placeholder="Note (optional)" aria-label="Note" class="form-input">
                        <button class="btn-secondary btn-sm">Assign</button>
                    </form>
                @endif

                @if($matter->status->value === 'preparing')
                    <form method="POST" action="{{ route('legal.matters.file', $matter) }}" class="card card-body space-y-2 text-sm">@csrf
                        <p class="font-semibold">Filed in court</p>
                        <input name="suit_number" required maxlength="100" placeholder="Suit or appeal number" aria-label="Suit number" value="{{ old('suit_number') }}" class="form-input">
                        @error('suit_number')<p class="form-error">{{ $message }}</p>@enderror
                        <input name="court" maxlength="150" list="courts" value="{{ $matter->court }}" aria-label="Court" class="form-input">
                        <datalist id="courts">@foreach($courts as $c)<option value="{{ $c }}">@endforeach</datalist>
                        <label for="filed_on" class="form-label">Filed on</label>
                        <input id="filed_on" name="filed_on" type="date" required max="{{ today()->toDateString() }}" value="{{ today()->toDateString() }}" class="form-input">
                        @error('filed_on')<p class="form-error">{{ $message }}</p>@enderror
                        <button class="btn-primary btn-sm">Record the filing</button>
                    </form>
                @endif

                @if(in_array($matter->status->value, ['in_court', 'appeal'], true))
                    <form method="POST" action="{{ route('legal.matters.judgment', $matter) }}" class="card card-body space-y-2 text-sm">@csrf
                        <p class="font-semibold">{{ $matter->status->value === 'appeal' ? 'Appeal decided' : 'Judgment given' }}</p>
                        <input name="judgment_on" type="date" required max="{{ today()->toDateString() }}" value="{{ today()->toDateString() }}" aria-label="Date of judgment" class="form-input">
                        @error('judgment_on')<p class="form-error">{{ $message }}</p>@enderror
                        <select name="result" required aria-label="Result" class="form-input">@foreach($results as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach</select>
                        <input name="amount" type="number" step="0.01" min="0" placeholder="Sum awarded (₦), if any" aria-label="Sum awarded" class="form-input">
                        <textarea name="summary" rows="3" required maxlength="3000" placeholder="What the court decided, costs, any stay" aria-label="Summary" class="form-input"></textarea>
                        @error('summary')<p class="form-error">{{ $message }}</p>@enderror
                        <button class="btn-primary btn-sm">Record the judgment</button>
                    </form>
                @endif

                @if($matter->status->value === 'judgment')
                    <form method="POST" action="{{ route('legal.matters.appeal', $matter) }}" class="card card-body space-y-2 text-sm">@csrf
                        <p class="font-semibold">Appeal</p>
                        <select name="by" aria-label="Who appealed" class="form-input"><option value="us">KTIRS appealed</option><option value="them">{{ $matter->other_party }} appealed</option></select>
                        <input name="court" required maxlength="150" list="courts" placeholder="To which court" aria-label="Appeal court" class="form-input">
                        <datalist id="courts">@foreach($courts as $c)<option value="{{ $c }}">@endforeach</datalist>
                        <input name="suit_number" required maxlength="100" placeholder="Appeal number" aria-label="Appeal number" class="form-input">
                        <input name="filed_on" type="date" required max="{{ today()->toDateString() }}" value="{{ today()->toDateString() }}" aria-label="Filed on" class="form-input">
                        @error('court')<p class="form-error">{{ $message }}</p>@enderror @error('filed_on')<p class="form-error">{{ $message }}</p>@enderror
                        <button class="btn-secondary btn-sm">Record the appeal</button>
                    </form>
                @endif

                @if($matter->our_side === 'claimant' && ! $matter->fromReferral())
                    <form method="POST" action="{{ route('legal.matters.recovery', $matter) }}" class="card card-body space-y-2 text-sm">@csrf
                        <p class="font-semibold">Amount recovered</p>
                        <div class="grid grid-cols-2 gap-2">
                            <input name="amount" type="number" step="0.01" min="0.01" required placeholder="₦" aria-label="Amount" class="form-input">
                            <input name="received_on" type="date" required max="{{ today()->toDateString() }}" value="{{ today()->toDateString() }}" aria-label="Received on" class="form-input">
                        </div>
                        <input name="reference" required maxlength="100" placeholder="Receipt or bank reference" aria-label="Reference" class="form-input">
                        @error('amount')<p class="form-error">{{ $message }}</p>@enderror
                        <button class="btn-secondary btn-sm">Record</button>
                    </form>
                @endif
            @endif

            @if($manager && $open)
                <form method="POST" action="{{ route('legal.matters.close', $matter) }}" class="card card-body space-y-2 text-sm" onsubmit="return confirm('Close this matter?')">@csrf
                    <p class="font-semibold">Close the matter</p>
                    <select name="outcome" required aria-label="Outcome" class="form-input">@foreach($outcomes as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach</select>
                    <textarea name="note" rows="2" required maxlength="2000" placeholder="Why it is closed" aria-label="Note" class="form-input"></textarea>
                    @error('outcome')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-secondary btn-sm">Close</button>
                </form>
            @elseif($manager)
                <form method="POST" action="{{ route('legal.matters.reopen', $matter) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Reopen</p>
                    <input name="reason" required maxlength="1000" placeholder="Why" aria-label="Reason" class="form-input">
                    @error('reason')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-secondary btn-sm">Reopen the matter</button>
                </form>
            @endif
        </aside>
    </div>
</x-app-layout>
