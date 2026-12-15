<x-app-layout :title="$mda->name">
    <x-slot name="header">{{ $mda->name }}</x-slot>
    @include('ntr.nav')

    <div class="mb-4 flex flex-wrap items-center gap-2">
        <span class="badge bg-gray-100 text-gray-700">{{ $mda->kind->label() }}</span>
        <span class="badge bg-gray-100 text-gray-700">{{ $mda->isQuarterly() ? 'Quarterly returns' : 'Monthly returns' }}</span>
        @unless($mda->is_active)<span class="badge bg-gray-200 text-gray-600">No longer collecting</span>@endunless
        @if($outstanding)<span class="badge bg-red-100 text-red-800">{{ count($outstanding) }} {{ count($outstanding) === 1 ? 'return' : 'returns' }} outstanding</span>@else<span class="badge bg-brand-100 text-brand-800">Up to date</span>@endif
        @if($officer)<a href="{{ route('ntr.mdas.edit', $mda) }}" class="btn-secondary btn-sm ml-auto">Edit</a>@endif
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            <section class="card">
                <dl class="card-body grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
                    <div><dt class="text-gray-500">Short name</dt><dd>{{ $mda->abbreviation ?: '—' }}</dd></div>
                    <div><dt class="text-gray-500">Under</dt><dd>{{ $mda->parent ?: '—' }}</dd></div>
                    <div class="sm:col-span-2"><dt class="text-gray-500">Revenue it collects</dt><dd class="whitespace-pre-line">{{ $mda->revenue_items ?: '—' }}</dd></div>
                    <div><dt class="text-gray-500">Write to</dt><dd>{{ $mda->contact_title ?: '—' }}{{ $mda->contact_name ? ' ('.$mda->contact_name.')' : '' }}<div class="text-xs text-gray-500">{{ $mda->address }}</div></dd></div>
                    <div><dt class="text-gray-500">Phone and email</dt><dd>{{ $mda->phone ?: '—' }}<div class="text-xs text-gray-500">{{ $mda->email }}</div></dd></div>
                    <div><dt class="text-gray-500">Returns expected from</dt><dd>{{ $mda->periodLabel($mda->returns_from->year, $mda->isQuarterly() ? (int) ceil($mda->returns_from->month / 3) * 3 : $mda->returns_from->month) }}</dd></div>
                    <div><dt class="text-gray-500">Desk officer</dt><dd>{{ $mda->deskOfficer?->name ?? 'Not assigned' }}</dd></div>
                    @if($mda->notes)<div class="sm:col-span-2"><dt class="text-gray-500">Notes</dt><dd class="whitespace-pre-line">{{ $mda->notes }}</dd></div>@endif
                </dl>
            </section>

            <section class="card">
                <div class="card-header"><h2 class="font-semibold">Returns</h2></div>
                <div class="overflow-x-auto"><table class="table">
                    <thead><tr><th>Period</th><th>Received</th><th class="text-right">Collected (₦)</th><th class="text-right">Paid in (₦)</th><th>Status</th><th></th></tr></thead>
                    <tbody>
                    @forelse($mda->returns as $r)
                        <tr x-data="{ fix: false }">
                            <td class="whitespace-nowrap">{{ $r->periodLabel() }}</td>
                            <td class="whitespace-nowrap text-sm">{{ $r->received_on->format('j M Y') }}{!! $r->wasLate() ? ' <span class="text-xs text-red-700">late</span>' : '' !!}<div class="text-xs text-gray-500">{{ $r->recorder?->name }}</div></td>
                            <td class="text-right tabular-nums">{{ number_format((float) $r->collected, 2) }}</td>
                            <td class="text-right tabular-nums">{{ number_format((float) $r->remitted, 2) }}@if($r->shortfall() > 0)<div class="text-xs text-red-700">{{ number_format($r->shortfall(), 2) }} not paid in</div>@endif</td>
                            <td><span class="badge {{ $r->status->badgeClasses() }}">{{ $r->status->label() }}</span>
                                @if($r->query_note)<div class="mt-1 max-w-56 text-xs text-red-700">{{ $r->query_note }}</div>@endif
                                @if($r->checker && $r->status->value === 'accepted')<div class="text-xs text-gray-500">by {{ $r->checker->name }}</div>@endif</td>
                            <td class="whitespace-nowrap text-sm">
                                @foreach($r->attachments as $p)<a href="{{ route('ntr.returns.attachment', [$r, $p]) }}" class="block text-brand-700 hover:underline">{{ \Illuminate\Support\Str::limit($p->original_name, 24) }}</a>@endforeach
                                @if($officer && $r->status->value === 'received')
                                    @if(\App\Support\NtrAccess::canAccept($user, $r))
                                        <form method="POST" action="{{ route('ntr.returns.accept', $r) }}" class="inline">@csrf<button class="btn-primary btn-sm">Accept</button></form>
                                    @endif
                                    <form method="POST" action="{{ route('ntr.returns.query', $r) }}" class="mt-1 flex gap-1">@csrf
                                        <input name="query_note" required maxlength="2000" placeholder="Query…" aria-label="Query" class="form-input py-1 text-xs"><button class="btn-secondary btn-sm">Query</button></form>
                                @elseif($officer && $r->status->value === 'queried')
                                    <button type="button" class="btn-secondary btn-sm" @click="fix = !fix">Correct</button>
                                    <form x-show="fix" x-cloak method="POST" action="{{ route('ntr.returns.update', $r) }}" enctype="multipart/form-data" class="mt-2 space-y-1">@csrf @method('PUT')
                                        <input type="date" name="received_on" value="{{ $r->received_on->toDateString() }}" required aria-label="Received on" class="form-input py-1 text-xs">
                                        <input name="collected" value="{{ $r->collected }}" required inputmode="decimal" aria-label="Collected" class="form-input py-1 text-xs">
                                        <input name="remitted" value="{{ $r->remitted }}" required inputmode="decimal" aria-label="Paid in" class="form-input py-1 text-xs">
                                        <input name="receipt_details" value="{{ $r->receipt_details }}" maxlength="300" aria-label="Receipts" placeholder="Receipt numbers" class="form-input py-1 text-xs">
                                        <input name="attachments[]" type="file" multiple aria-label="Papers" class="block w-full text-xs">
                                        <button class="btn-primary btn-sm">Save</button></form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-6 text-center text-gray-500">No returns recorded yet.</td></tr>
                    @endforelse
                    </tbody>
                </table></div>
            </section>

            <section class="card">
                <div class="card-header"><h2 class="font-semibold">Follow-up</h2></div>
                <ul class="divide-y divide-gray-100 text-sm">
                    @forelse($mda->followUps as $f)
                        <li class="px-4 py-3">
                            <div class="flex flex-wrap items-baseline justify-between gap-2">
                                <span><span class="font-medium">{{ $f->kind->label() }}</span> · {{ $f->happened_on->format('j M Y') }} · {{ $f->user?->name }}</span>
                                @if($f->done_at)<span class="badge bg-brand-100 text-brand-800">Done {{ $f->done_at->format('j M') }}</span>
                                @elseif($f->follow_up_on)<span class="badge {{ $f->isDue() ? 'bg-red-100 text-red-800' : 'bg-sky-100 text-sky-800' }}">Follow up by {{ $f->follow_up_on->format('j M Y') }}</span>@endif
                            </div>
                            <p class="mt-1">{{ $f->number ? $f->number.': ' : '' }}{{ $f->subject }}</p>
                            @if($f->periods)<p class="text-xs text-gray-500">Asks for: {{ collect($f->periods)->map(fn ($p) => $mda->periodLabel((int) substr($p, 0, 4), (int) substr($p, 5, 2)))->join(', ') }}</p>@endif
                            @if($f->note)<p class="mt-1 whitespace-pre-line text-gray-600">{{ $f->note }}</p>@endif
                            @if($f->document)<p class="mt-1 text-xs">Letter: <a href="{{ route('documents.show', $f->document) }}" class="text-brand-700 hover:underline">{{ $f->document->reference }}</a></p>@endif
                            @if($f->done_note)<p class="mt-1 text-xs text-gray-500">{{ $f->done_note }}</p>@endif
                            <div class="mt-1 flex flex-wrap items-center gap-2">
                                @if($f->number)<a href="{{ route('ntr.follow-ups.pdf', $f) }}" class="btn-secondary btn-sm">Print the letter (PDF)</a>@endif
                                @foreach($f->attachments as $p)<a href="{{ route('ntr.follow-ups.attachment', [$f, $p]) }}" class="text-xs text-brand-700 hover:underline">{{ $p->original_name }}</a>@endforeach
                                @if($officer && ! $f->done_at && $f->follow_up_on)
                                    <form method="POST" action="{{ route('ntr.follow-ups.close', $f) }}" class="flex gap-1">@csrf
                                        <input name="done_note" maxlength="300" placeholder="What happened (optional)" aria-label="What happened" class="form-input py-1 text-xs"><button class="btn-secondary btn-sm">Done</button></form>
                                @endif
                            </div>
                        </li>
                    @empty
                        <li class="px-4 py-6 text-center text-gray-500">No follow-up yet.</li>
                    @endforelse
                </ul>
            </section>
        </div>

        <aside class="order-first min-w-0 space-y-4 lg:order-none">
            @if($officer && $mda->is_active)
                @if($outstanding)
                    <form method="POST" action="{{ route('ntr.follow-ups.reminder', $mda) }}" class="card card-body space-y-2 text-sm">@csrf
                        <p class="font-semibold">Returns outstanding</p>
                        @foreach($outstanding as [$y, $m])
                            <label class="flex items-center gap-2"><input type="checkbox" name="periods[]" value="{{ sprintf('%04d-%02d', $y, $m) }}" checked> {{ $mda->periodLabel($y, $m) }}
                                <span class="text-xs text-gray-500">due {{ \App\Models\NtrMda::dueDate($y, $m)->format('j M') }}</span></label>
                        @endforeach
                        @error('periods')<p class="form-error">{{ $message }}</p>@enderror
                        <button class="btn-primary btn-sm">Send a reminder letter</button>
                        <p class="text-xs text-gray-500">The letter gets a reference, prints on the letterhead for the Director to sign, and sets a date to follow up.</p>
                    </form>
                @endif

                <form method="POST" action="{{ route('ntr.returns.store', $mda) }}" enctype="multipart/form-data" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Record a return</p>
                    <div class="grid grid-cols-2 gap-2">
                        <select name="month" aria-label="Month" class="form-input">@foreach($months as $n => $label)<option value="{{ $n }}" @selected((int) old('month', $outstanding[0][1] ?? today()->subMonthNoOverflow()->month) === $n)>{{ $label }}</option>@endforeach</select>
                        <input name="year" type="number" value="{{ old('year', $outstanding[0][0] ?? today()->subMonthNoOverflow()->year) }}" min="2000" max="{{ today()->year }}" aria-label="Year" class="form-input">
                    </div>
                    @error('month')<p class="form-error">{{ $message }}</p>@enderror
                    @if($mda->isQuarterly())<p class="text-xs text-gray-500">Quarterly: choose the last month of the quarter.</p>@endif
                    <x-form.input name="received_on" type="date" label="Received on" :value="today()->toDateString()" required />
                    <x-form.input name="collected" label="Collected (₦)" inputmode="decimal" required />
                    <x-form.input name="remitted" label="Paid into the State's account (₦)" inputmode="decimal" required />
                    <x-form.input name="receipt_details" label="Receipt or teller numbers" maxlength="300" />
                    <input name="attachments[]" type="file" multiple aria-label="The return and receipts" class="block w-full text-sm">
                    @error('attachments.*')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-primary btn-sm">Record</button>
                    <p class="text-xs text-gray-500">Another officer (or the Director) checks and accepts it.</p>
                </form>

                <form method="POST" action="{{ route('ntr.follow-ups.store', $mda) }}" enctype="multipart/form-data" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Record a follow-up</p>
                    <select name="kind" aria-label="How" class="form-input">@foreach($kinds as $v => $l)@if($v !== 'reminder')<option value="{{ $v }}" @selected(old('kind') === $v)>{{ $l }}</option>@endif @endforeach</select>
                    <x-form.input name="happened_on" type="date" label="When" :value="today()->toDateString()" required />
                    <x-form.input name="subject" label="Subject" maxlength="255" required />
                    <textarea name="note" rows="2" maxlength="5000" aria-label="Note" placeholder="What was said or agreed" class="form-input">{{ old('note') }}</textarea>
                    <x-form.input name="document_ref" label="e-Office letter (reference, optional)" maxlength="60" />
                    <x-form.input name="follow_up_on" type="date" label="Follow up again by (optional)" />
                    <input name="attachments[]" type="file" multiple aria-label="Papers" class="block w-full text-sm">
                    <button class="btn-secondary btn-sm">Save</button>
                </form>
            @endif
        </aside>
    </div>
</x-app-layout>
