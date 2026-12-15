<x-app-layout :title="$release->number">
    <x-slot name="header">{{ $release->title }}</x-slot>
    @include('pr.nav')
    @php $status = $release->status->value; @endphp

    <div class="mb-4 flex flex-wrap items-center gap-2">
        <span class="font-mono text-sm text-gray-600">{{ $release->number }}</span>
        <span class="badge {{ $release->status->badgeClasses() }}">{{ $release->status->label() }}</span>
        @if($release->isEmbargoed())<span class="badge bg-gold-100 text-gold-900">Embargoed until {{ $release->embargo_until->format('j M Y, H:i') }}</span>@endif
        <div class="ml-auto flex flex-wrap gap-2">
            <a href="{{ route('pr.releases.pdf', $release) }}" class="btn-secondary btn-sm"><x-icon name="document" class="h-4 w-4" /> {{ in_array($status, ['issued', 'withdrawn'], true) ? 'Print' : 'Print a proof' }}</a>
            @if($officer && $release->isEditable())<a href="{{ route('pr.releases.edit', $release) }}" class="btn-secondary btn-sm"><x-icon name="pencil" class="h-4 w-4" /> Edit</a>@endif
            @if($officer && $status === 'issued')<a href="{{ route('pr.coverage.create', ['release' => $release->id]) }}" class="btn-secondary btn-sm"><x-icon name="plus" class="h-4 w-4" /> Record coverage</a>@endif
        </div>
    </div>

    @if($status === 'withdrawn')
        <div class="mb-4 rounded-md bg-red-50 p-3 text-sm text-red-800"><span class="font-medium">Withdrawn {{ $release->withdrawn_at?->format('j M Y') }}:</span> {{ $release->withdraw_note }}</div>
    @endif
    @if($status === 'returned' && $release->decision_note)
        <div class="mb-4 rounded-md bg-gold-50 p-3 text-sm text-gold-900"><span class="font-medium">Returned by {{ $release->approver?->name }}:</span> {{ $release->decision_note }}</div>
    @endif

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            <article class="card card-body">
                <p class="mb-2 text-center text-xs font-semibold uppercase tracking-wider text-gray-500">Press release · {{ $release->isEmbargoed() ? 'Embargoed' : 'For immediate release' }}</p>
                <h2 class="mb-4 text-center text-lg font-bold uppercase">{{ $release->title }}</h2>
                <div class="trix-content prose max-w-none text-sm">{!! $release->body !!}</div>
                <p class="mt-4 text-center text-sm">- ENDS -</p>
                @if($release->signer)<p class="mt-4 text-sm">{{ $release->signer->name }}<br><span class="text-gray-500">{{ $release->signer->designation ?: 'Head, Public Relations' }}</span></p>@endif
            </article>

            @if($release->outlets)
                <section class="card card-body text-sm"><p class="font-semibold">Sent to</p><p>{{ implode(', ', $release->outlets) }}</p></section>
            @endif

            @if($seesWork && $release->coverage->isNotEmpty())
                <section class="card">
                    <div class="card-header"><h2 class="font-semibold">Coverage it got</h2></div>
                    <ul class="divide-y divide-gray-100 text-sm">
                        @foreach($release->coverage as $c)
                            <li class="flex flex-wrap items-center justify-between gap-2 px-4 py-2"><a href="{{ route('pr.coverage.show', $c) }}" class="text-brand-700 hover:underline">{{ $c->outlet }}: {{ $c->headline }}</a><span class="badge {{ $c->tone->badgeClasses() }}">{{ $c->tone->label() }}</span></li>
                        @endforeach
                    </ul>
                </section>
            @endif

            @if($seesWork)
                @include('partials.unit-papers', ['attachments' => $release->attachments, 'route' => 'pr.releases.attachment', 'owner' => $release])
                @include('procurement.partials.trail', ['events' => $release->events])
                <form method="POST" action="{{ route('pr.releases.comment', $release) }}" enctype="multipart/form-data" class="card card-body space-y-2 text-sm">@csrf
                    <label for="cbody" class="form-label">Write a message on the release</label>
                    <textarea id="cbody" name="body" rows="2" required maxlength="5000" class="form-input">{{ old('body') }}</textarea>
                    @error('body')<p class="form-error">{{ $message }}</p>@enderror
                    <input name="attachments[]" type="file" multiple aria-label="Papers" class="block w-full text-sm">
                    <div><button class="btn-secondary btn-sm">Send</button></div>
                </form>
            @endif
        </div>

        <aside class="order-first min-w-0 space-y-4 lg:order-none">
            <section class="card card-body text-sm">
                <dl class="space-y-1">
                    <div class="flex justify-between gap-3"><dt class="text-gray-500">Drafted by</dt><dd class="text-right">{{ $release->drafter?->name }}</dd></div>
                    @if($release->campaign && $seesWork)<div class="flex justify-between gap-3"><dt class="text-gray-500">Campaign</dt><dd class="text-right"><a href="{{ route('pr.campaigns.show', $release->campaign) }}" class="text-brand-700 hover:underline">{{ $release->campaign->number }}</a></dd></div>@endif
                    @if($release->approver)<div class="flex justify-between gap-3"><dt class="text-gray-500">Approver</dt><dd class="text-right">{{ $release->approver->name }}</dd></div>@endif
                    @if($release->decided_at)<div class="flex justify-between gap-3"><dt class="text-gray-500">Decided</dt><dd>{{ $release->decided_at->format('j M Y, H:i') }}</dd></div>@endif
                    @if($release->issued_at)<div class="flex justify-between gap-3"><dt class="text-gray-500">Issued</dt><dd class="text-right">{{ $release->issued_at->format('j M Y, H:i') }}<div class="text-xs text-gray-500">{{ $release->issuer?->name }}</div></dd></div>@endif
                </dl>
                @if($seesWork && $release->requests->isNotEmpty())
                    <p class="mt-3 text-gray-500">Answers</p>
                    @foreach($release->requests as $rq)<a href="{{ route('pr.requests.show', $rq) }}" class="block text-brand-700 hover:underline">{{ $rq->number }} ({{ $rq->requester?->name }})</a>@endforeach
                @endif
            </section>

            @if($officer && $release->isEditable())
                <form method="POST" action="{{ route('pr.releases.submit', $release) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Send for approval</p>
                    <p class="text-gray-600">It goes to {{ \App\Support\PrAccess::approverFor(auth()->user())?->name ?? 'the Executive Chairman' }}. It cannot be edited while it waits.</p>
                    @error('release')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-primary btn-sm">Send for approval</button>
                </form>
            @endif

            @if($canDecide)
                <form method="POST" action="{{ route('pr.releases.decide', $release) }}" class="card card-body space-y-2 text-sm" x-data="{ a: 'approve' }">@csrf
                    <p class="font-semibold">Your approval</p>
                    <label class="flex items-center gap-2"><input type="radio" name="decision" value="approve" x-model="a"> Approve for issue</label>
                    <label class="flex items-center gap-2"><input type="radio" name="decision" value="return" x-model="a"> Return for changes</label>
                    <textarea name="note" rows="3" maxlength="5000" :required="a === 'return'" aria-label="Note" placeholder="Note (needed to return it)" class="form-input"></textarea>
                    @error('note')<p class="form-error">{{ $message }}</p>@enderror @error('decision')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-primary btn-sm">Record</button>
                </form>
            @elseif($status === 'submitted')
                <section class="card card-body text-sm text-gray-600">Waiting for {{ $release->approver?->name }} to approve.</section>
            @endif

            @if($officer && $status === 'approved')
                <form method="POST" action="{{ route('pr.releases.issue', $release) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Issue to the media</p>
                    <label for="outlets" class="form-label">Sent to</label>
                    <textarea id="outlets" name="outlets" rows="3" maxlength="2000" class="form-input" placeholder="One outlet per line, e.g. Radio Katsina">{{ old('outlets') }}</textarea>
                    <label for="embargo" class="form-label">Embargo until (optional)</label>
                    <input id="embargo" name="embargo_until" type="datetime-local" value="{{ old('embargo_until', $release->embargo_until?->format('Y-m-d\TH:i')) }}" class="form-input">
                    @error('outlets')<p class="form-error">{{ $message }}</p>@enderror
                    <p class="text-xs text-gray-500">Record it once it has gone out. All staff can then read it, and the requests it answers are marked done.</p>
                    <button class="btn-primary btn-sm">Record as issued</button>
                </form>
            @endif

            @if($officer && $status === 'issued')
                <form method="POST" action="{{ route('pr.releases.withdraw', $release) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Withdraw</p>
                    <textarea name="note" rows="2" required maxlength="5000" aria-label="Why it is withdrawn" placeholder="Why it is withdrawn" class="form-input"></textarea>
                    @error('note')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-secondary btn-sm">Withdraw</button>
                </form>
            @endif
        </aside>
    </div>
</x-app-layout>
