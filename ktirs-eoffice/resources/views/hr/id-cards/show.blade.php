<x-app-layout :title="'ID card: '.$card->staff?->displayName()">
    <x-slot name="header">ID card: {{ $card->staff?->displayName() }}</x-slot>
    @include('hr.career-nav')

    <div class="mb-4 flex flex-wrap items-center gap-2">
        <span class="badge {{ $card->status->badgeClasses() }}">{{ $card->status->label() }}</span>
        @if($card->printed_at)<span class="text-sm text-gray-600">{{ $card->standing() }}</span>
            <a href="{{ route('hr.id-cards.view', $card) }}" class="btn-secondary btn-sm ml-auto">View the card (PDF)</a>@endif
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            <section class="card">
                <div class="card-header"><h2 class="font-semibold">The card</h2>
                    <span class="text-xs text-gray-500">{{ $face['preview'] ? 'Preview from the HR record now. The details are fixed when the card is printed.' : 'As printed.' }}</span></div>
                <style>@include('pdf.partials.id-card-css', ['design' => $face['design']])
                    .idc-zoom { zoom: 1.5; } .idc-zoom .idc { border-radius: 3mm; box-shadow: 0 1px 5px rgba(15, 23, 42, .3); text-align: left; }</style>
                <div class="card-body overflow-x-auto">
                    <div class="idc-screen flex flex-wrap justify-center gap-6">
                        @foreach(['front', 'back'] as $side)
                            <figure class="text-center">
                                <div class="idc-zoom">@include('pdf.partials.id-card-'.$side, ['i' => $face, 'org' => $face['org'], 'logo' => $face['logo'], 'design' => $face['design']])</div>
                                <figcaption class="mt-2 text-xs uppercase tracking-wide text-gray-500">{{ $side === 'front' ? 'Front' : 'Back' }}</figcaption>
                            </figure>
                        @endforeach
                    </div>
                    @unless($card->staff?->photo_path)<p class="mt-3 rounded bg-gold-50 p-2 text-sm text-gold-900">No photo on the HR record yet: the card cannot be printed until one is added.</p>@endunless
                </div>
            </section>

            <section class="card">
                <dl class="card-body grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
                    <div><dt class="text-gray-500">Officer</dt><dd>{{ $card->staff?->displayName() }}<div class="text-xs text-gray-500">{{ $card->staff?->file_number }} · {{ $card->staff?->designation }}</div></dd></div>
                    <div><dt class="text-gray-500">Department</dt><dd>{{ $card->staff?->directorate?->name }}</dd></div>
                    <div><dt class="text-gray-500">Card number</dt><dd>{{ $card->number ?? 'Given when approved' }}</dd></div>
                    <div><dt class="text-gray-500">Kind</dt><dd>{{ $card->kind->label() }}{{ $card->reason ? ': '.mb_strtolower($card->reason->label()) : '' }}</dd></div>
                    <div><dt class="text-gray-500">Asked for</dt><dd>{{ $card->created_at->format('j M Y') }} by {{ $card->requester?->name }}</dd></div>
                    @if($card->issued_on)<div><dt class="text-gray-500">Issued / expires</dt><dd>{{ $card->issued_on->format('j M Y') }} / {{ $card->expires_on?->format('j M Y') }}</dd></div>@endif
                    @if($card->collected_at)<div><dt class="text-gray-500">Handed over</dt><dd>{{ $card->collected_at->format('j M Y') }}</dd></div>@endif
                    @if($card->request_note)<div class="sm:col-span-2"><dt class="text-gray-500">Note</dt><dd class="whitespace-pre-line">{{ $card->request_note }}</dd></div>@endif
                    @if($card->decision_note)<div class="sm:col-span-2"><dt class="text-gray-500">HR</dt><dd>{{ $card->decision_note }}</dd></div>@endif
                    @if($card->end_note)<div class="sm:col-span-2"><dt class="text-gray-500">{{ $card->status->label() }}</dt><dd>{{ $card->end_note }}</dd></div>@endif
                    @if($card->replaces)<div class="sm:col-span-2"><dt class="text-gray-500">Replaces</dt><dd><a href="{{ route('hr.id-cards.show', $card->replaces) }}" class="text-brand-700 hover:underline">{{ $card->replaces->number }}</a> ({{ mb_strtolower($card->replaces->status->label()) }})</dd></div>@endif
                </dl>
            </section>

            @if($history->isNotEmpty())
                <section class="card">
                    <div class="card-header"><h2 class="font-semibold">Other cards of this officer</h2></div>
                    <ul class="divide-y divide-gray-100 text-sm">
                        @foreach($history as $h)
                            <li class="flex flex-wrap items-center justify-between gap-2 px-4 py-2"><a href="{{ route('hr.id-cards.show', $h) }}" class="text-brand-700 hover:underline">{{ $h->number ?? $h->kind->label() }}</a><span class="badge {{ $h->status->badgeClasses() }}">{{ $h->status->label() }}</span></li>
                        @endforeach
                    </ul>
                </section>
            @endif

            @include('procurement.partials.trail', ['events' => $card->events])
        </div>

        <aside class="order-first min-w-0 space-y-4 lg:order-none">
            @if($manager && $card->status->value === 'requested' && $card->user_id !== auth()->id())
                <form method="POST" action="{{ route('hr.id-cards.decide', $card) }}" class="card card-body space-y-2 text-sm" x-data="{ a: 'approve' }">@csrf
                    <p class="font-semibold">Approve</p>
                    @unless($card->staff?->photo_path)<p class="rounded bg-gold-50 p-2 text-gold-900">No photo on the HR record yet: add one before printing.</p>@endunless
                    <label class="flex items-center gap-2"><input type="radio" name="action" value="approve" x-model="a"> Approve for printing</label>
                    <label class="flex items-center gap-2"><input type="radio" name="action" value="decline" x-model="a"> Do not approve</label>
                    <textarea name="note" rows="2" maxlength="2000" :required="a === 'decline'" aria-label="Note" placeholder="Note (needed if not approved)" class="form-input"></textarea>
                    @error('note')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-primary btn-sm">Record</button>
                </form>
            @endif

            @if($manager && in_array($card->status->value, ['approved', 'printed'], true))
                <form method="POST" action="{{ route('hr.id-cards.print') }}" class="card card-body space-y-2 text-sm">@csrf
                    <input type="hidden" name="cards[]" value="{{ $card->id }}">
                    <p class="font-semibold">{{ $card->status->value === 'approved' ? 'Print' : 'Print again' }}</p>
                    @if($card->staff?->photo_path)
                        <p class="text-gray-600">Prints on card-sized pages (front, then back) for a card printer.</p>
                        <button class="btn-primary btn-sm">Print the card</button>
                    @else
                        <p class="text-red-700">Add a photo to the officer's HR record first.</p>
                        @if($card->staff)<a href="{{ route('hr.staff.edit', $card->staff) }}" class="btn-secondary btn-sm">Open the HR record</a>@endif
                    @endif
                    @error('cards')<p class="form-error">{{ $message }}</p>@enderror
                </form>
            @endif

            @if($manager && $card->status->value === 'printed')
                <form method="POST" action="{{ route('hr.id-cards.hand-over', $card) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Hand over</p>
                    <p class="text-gray-600">When the officer collects it. Any older card of theirs stops being valid; take it back.</p>
                    <input name="note" maxlength="1000" aria-label="Note" placeholder="Note (e.g. old card returned)" class="form-input">
                    <button class="btn-primary btn-sm">Handed over</button>
                </form>
            @endif

            @if($manager && in_array($card->status->value, ['approved', 'printed', 'issued'], true))
                <form method="POST" action="{{ route('hr.id-cards.end', $card) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">End this card</p>
                    <select name="status" aria-label="What happened" class="form-input">
                        <option value="returned">Returned to HR</option><option value="lost">Reported lost</option><option value="withdrawn">Withdrawn (e.g. not returned on leaving)</option>
                    </select>
                    <textarea name="note" rows="2" required maxlength="2000" aria-label="Note" placeholder="Note" class="form-input"></textarea>
                    @error('status')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-secondary btn-sm" data-confirm="The card will show as not valid when checked. Go on?">Record</button>
                </form>
            @endif

            @if($card->printed_at)
                <div class="card card-body text-sm">
                    <p class="font-semibold">Check this card</p>
                    <p class="mt-1 text-gray-600">The QR code on the back opens <a href="{{ route('id-cards.verify', $card->verification_code) }}" class="break-all text-brand-700 hover:underline">{{ route('id-cards.verify', $card->verification_code) }}</a></p>
                </div>
            @endif
        </aside>
    </div>
</x-app-layout>
