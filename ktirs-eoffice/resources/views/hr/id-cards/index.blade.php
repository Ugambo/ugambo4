<x-app-layout title="ID cards">
    <x-slot name="header">Staff ID cards</x-slot>
    @include('hr.career-nav')

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            @if($register)
                <section class="card">
                    <div class="card-header flex flex-wrap items-center justify-between gap-2">
                        <h2 class="font-semibold">Register</h2>
                        <div class="flex flex-wrap gap-1 text-xs">
                            @foreach(array_filter([
                                $manager ? ['to_do', 'To do', $counts->only(['requested', 'approved', 'printed'])->sum()] : null,
                                ['all', 'All', $counts->sum()],
                                ['requested', 'Asked for', $counts['requested'] ?? 0], ['approved', 'To print', $counts['approved'] ?? 0], ['printed', 'To hand over', $counts['printed'] ?? 0],
                                ['issued', 'In use', $counts['issued'] ?? 0], ['expiring', 'Expiring', $expiring], ['leavers', 'Held by leavers', $leavers], ['lost', 'Lost', $counts['lost'] ?? 0],
                            ]) as [$v, $label, $n])
                                <a href="{{ route('hr.id-cards.index', ['view' => $v]) }}" @class(['rounded-full border px-2 py-0.5', 'border-brand-700 bg-brand-700 text-white' => $view === $v, 'border-gray-300' => $view !== $v])>{{ $label }} {{ $n }}</a>
                            @endforeach
                        </div>
                    </div>
                    <form method="GET" class="flex flex-wrap items-end gap-2 border-b border-gray-100 px-4 py-3">
                        <input type="hidden" name="view" value="{{ $view }}">
                        <input name="q" value="{{ request('q') }}" placeholder="Name, file or card number" aria-label="Search" class="form-input w-56">
                        <select name="directorate" aria-label="Department" class="form-input w-56"><option value="">All departments</option>@foreach($directorates as $d)<option value="{{ $d->id }}" @selected((string) request('directorate') === (string) $d->id)>{{ $d->name }}</option>@endforeach</select>
                        <button class="btn-secondary btn-sm">Filter</button>
                    </form>
                    @if($manager)<form method="POST" action="{{ route('hr.id-cards.print') }}" id="print">@csrf</form>@endif
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead class="bg-gray-50 text-left text-xs uppercase text-gray-500">
                                <tr>@if($manager)<th class="w-8 px-4 py-2"><span class="sr-only">Print</span></th>@endif<th class="px-4 py-2">Officer</th><th class="px-4 py-2">Card</th><th class="px-4 py-2">Status</th><th class="px-4 py-2">Expires</th></tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                @forelse($list as $card)
                                    <tr>
                                        @if($manager)<td class="px-4 py-2">@if(in_array($card->status->value, ['approved', 'printed'], true))<input type="checkbox" form="print" name="cards[]" value="{{ $card->id }}" aria-label="Print {{ $card->staff?->displayName() }}" @checked($card->status->value === 'approved' && $card->staff?->photo_path)>@endif</td>@endif
                                        <td class="px-4 py-2"><a href="{{ route('hr.id-cards.show', $card) }}" class="font-medium text-brand-700 hover:underline">{{ $card->staff?->displayName() }}</a>
                                            <div class="text-xs text-gray-500">{{ $card->staff?->file_number }} · {{ $card->staff?->directorate?->abbreviation }}@if(! $card->staff?->photo_path && $card->status->isPending()) · <span class="text-red-700">no photo</span>@endif</div></td>
                                        <td class="px-4 py-2">{{ $card->number ?? '—' }}<div class="text-xs text-gray-500">{{ $card->kind->label() }}{{ $card->reason ? ': '.mb_strtolower($card->reason->label()) : '' }}</div></td>
                                        <td class="px-4 py-2"><span class="badge {{ $card->status->badgeClasses() }}">{{ $card->status->label() }}</span>
                                            @if($card->status->value === 'issued' && ! $card->isValid())<div class="text-xs text-red-700">{{ $card->standing() }}</div>@elseif($card->isExpiring())<div class="text-xs text-gold-900">Expiring</div>@endif</td>
                                        <td class="px-4 py-2">{{ $card->expires_on?->format('j M Y') ?? '' }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="5" class="px-4 py-3 text-gray-500">None.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    @if($manager && $list->getCollection()->contains(fn ($c) => in_array($c->status->value, ['approved', 'printed'], true)))
                        <div class="flex flex-wrap items-center gap-2 border-t border-gray-100 px-4 py-3 text-sm">
                            <button form="print" class="btn-primary btn-sm">Print the cards ticked</button>
                            <span class="text-xs text-gray-500">One card prints on card-sized pages for a card printer; several print on A4, nine to a page, to cut out. Cards printed are marked ready to collect.</span>
                            @error('cards')<p class="form-error w-full">{{ $message }}</p>@enderror
                        </div>
                    @endif
                    @if($list->hasPages())<div class="px-4 py-3">{{ $list->links() }}</div>@endif
                </section>
            @endif

            @unless($register)
                <section class="card card-body text-sm text-gray-600">
                    <p>Your staff ID card shows that you work for the Service. Anyone can check it by scanning the QR code on its back. Ask for a new one before it expires, and straight away if it is lost.</p>
                </section>
            @endunless
        </div>

        <aside class="order-first min-w-0 space-y-4 lg:order-none">
            <section class="card card-body space-y-2 text-sm">
                <p class="font-semibold">Your card</p>
                @php $current = $mine->first(fn ($c) => $c->status->value === 'issued'); $pending = $mine->first(fn ($c) => $c->status->isPending()); @endphp
                @if($current)
                    <p><a href="{{ route('hr.id-cards.show', $current) }}" class="text-brand-700 hover:underline">{{ $current->number }}</a>: {{ $current->standing() }}</p>
                @elseif(! $pending)
                    <p class="text-gray-600">You have no card in use.</p>
                @endif
                @if($pending)
                    <p><a href="{{ route('hr.id-cards.show', $pending) }}" class="text-brand-700 hover:underline">{{ $pending->kind->label() }}</a>: {{ $pending->status->label() }}</p>
                @endif
                @if($staff && ! $pending && $staff->status?->allowsLogin())
                    <form method="POST" action="{{ route('hr.id-cards.store') }}" class="space-y-2 border-t border-gray-100 pt-2" x-data="{ reason: @jsv((string) old('reason')) }">@csrf
                        @if($current && ! $current->isExpiring() && ! $current->isExpired())
                            <label for="reason" class="form-label">Ask for a replacement</label>
                            <select id="reason" name="reason" x-model="reason" required class="form-input"><option value="">Why?</option>@foreach($reasons as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach</select>
                        @elseif($current)
                            <p class="text-gray-600">Your card expires soon: ask for a renewal.</p>
                        @endif
                        <textarea name="note" rows="2" maxlength="2000" :required="reason === 'lost'" aria-label="Note" :placeholder="reason === 'lost' ? 'When and where was it lost?' : 'Note (optional)'" class="form-input">{{ old('note') }}</textarea>
                        <p x-show="reason === 'lost'" x-cloak class="text-xs text-red-700">Your present card stops being valid as soon as you send this.</p>
                        @foreach(['reason', 'note'] as $f)@error($f)<p class="form-error">{{ $message }}</p>@enderror @endforeach
                        <button class="btn-primary btn-sm">{{ $current ? ($current->isExpiring() || $current->isExpired() ? 'Ask for a renewal' : 'Ask for a replacement') : 'Ask for a card' }}</button>
                        @unless($staff->photo_path)<p class="text-xs text-gray-500">HR needs a passport photo of you on your record to print the card.</p>@endunless
                    </form>
                @endif
                @if($mine->count() > 1)
                    <details class="border-t border-gray-100 pt-2"><summary class="cursor-pointer text-gray-600">Earlier cards</summary>
                        <ul class="mt-1 space-y-1">@foreach($mine->skip(1) as $c)<li><a href="{{ route('hr.id-cards.show', $c) }}" class="text-brand-700 hover:underline">{{ $c->number ?? $c->kind->label() }}</a>: {{ $c->status->label() }}</li>@endforeach</ul>
                    </details>
                @endif
            </section>

            @if($manager)
                <form method="POST" action="{{ route('hr.id-cards.store') }}" class="card card-body space-y-2 text-sm" x-data="{ reason: '' }">@csrf
                    <p class="font-semibold">Ask for a card for an officer</p>
                    <x-picker name="staff_record_id" :options="$staffOptions" placeholder="Type a name or file number…" />
                    <select name="reason" x-model="reason" aria-label="Reason" class="form-input"><option value="">First card or renewal</option>@foreach($reasons as $v => $l)<option value="{{ $v }}">Replacement: {{ mb_strtolower($l) }}</option>@endforeach</select>
                    <textarea name="note" rows="2" maxlength="2000" :required="reason === 'lost'" aria-label="Note" placeholder="Note" class="form-input"></textarea>
                    @error('staff_record_id')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-secondary btn-sm">Approve for printing</button>
                </form>
                <form method="POST" action="{{ route('hr.id-cards.approve-all') }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Cards for everyone without one</p>
                    <p class="text-gray-600">{{ $withoutCard }} officers in service have no card in use or on its way. This approves a card for each of them, and a renewal for every card expiring within {{ \App\Models\Setting::get('id_card_notice_days', 30) }} days.</p>
                    <button class="btn-secondary btn-sm" data-confirm="Approve cards for all of them?">Approve them all</button>
                </form>
            @endif
        </aside>
    </div>
</x-app-layout>
