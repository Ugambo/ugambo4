<x-app-layout :title="$item->number.' · '.$case->number">
    <x-slot name="header">{{ $item->number }}: {{ $item->title }}</x-slot>
    @include('intelligence.nav')
    @include('intelligence.partials.marking')

    <p class="mb-4 text-sm"><a href="{{ route('intelligence.cases.show', $case).'#evidence' }}" class="text-brand-700 hover:underline">&larr; Case {{ $case->number }}: {{ $case->title }}</a></p>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            <section class="card p-5 text-sm">
                <dl class="grid grid-cols-1 gap-x-6 gap-y-2 sm:grid-cols-2">
                    <div><dt class="text-xs uppercase text-gray-500">Kind</dt><dd>{{ $item->kindLabel() }}</dd></div>
                    <div><dt class="text-xs uppercase text-gray-500">Status</dt><dd>{{ $item->statusLabel() }}</dd></div>
                    <div><dt class="text-xs uppercase text-gray-500">Collected</dt><dd>{{ $item->collected_on->format('j M Y') }} by {{ $item->collector->name }}</dd></div>
                    <div><dt class="text-xs uppercase text-gray-500">Held by</dt><dd>{{ $item->holderName() }}</dd></div>
                    @if($item->source)<div><dt class="text-xs uppercase text-gray-500">From</dt><dd>{{ $item->source }}</dd></div>@endif
                    @if($item->location)<div><dt class="text-xs uppercase text-gray-500">Kept at</dt><dd>{{ $item->location }}</dd></div>@endif
                </dl>
                @if($item->description)<p class="mt-4 whitespace-pre-line">{{ $item->description }}</p>@endif
                @if($item->attachments->isNotEmpty())
                    <ul class="mt-3 flex flex-wrap gap-2">@foreach($item->attachments as $f)<li><a href="{{ route('intelligence.cases.paper', [$case, $f]) }}" class="inline-flex items-center gap-1 rounded border border-gray-200 px-2 py-1 text-brand-700 hover:bg-gray-50"><x-icon name="document" class="h-4 w-4" /> {{ $f->original_name }}</a></li>@endforeach</ul>
                @endif
            </section>

            <section class="card">
                <div class="card-header"><h2 class="font-semibold">Chain of custody</h2></div>
                <div class="overflow-x-auto"><table class="table">
                    <thead><tr><th>When</th><th>What</th><th>From</th><th>To</th><th>Recorded by</th></tr></thead>
                    <tbody>@foreach($item->custody->sortBy('happened_at') as $c)
                        <tr>
                            <td class="whitespace-nowrap text-sm">{{ $c->happened_at->format('j M Y, H:i') }}</td>
                            <td class="text-sm">{{ $c->label() }}@if($c->note)<div class="text-xs text-gray-500">{{ $c->note }}</div>@endif</td>
                            <td class="text-sm">{{ $c->from_name ?? '–' }}</td>
                            <td class="text-sm">{{ $c->toName() ?? '–' }}</td>
                            <td class="text-sm">{{ $c->recorder->name }}</td>
                        </tr>
                    @endforeach</tbody>
                </table></div>
            </section>
        </div>

        @if($contributes && $item->isHeld())
            <aside>
                <section class="card p-5">
                    <h2 class="font-semibold">Record a movement</h2>
                    <form method="POST" action="{{ route('intelligence.evidence.custody', [$case, $item]) }}" class="mt-3 space-y-3">
                        @csrf
                        <div><label for="cu_action" class="form-label">What happened</label><select id="cu_action" name="action" class="form-input">@foreach($actions as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach</select>@error('action')<p class="form-error">{{ $message }}</p>@enderror</div>
                        <div><label class="form-label" for="cu_user">To a member of staff</label><x-picker name="to_user_id" id="cu_user" :options="$people" />@error('to_user_id')<p class="form-error">{{ $message }}</p>@enderror</div>
                        <div><label for="cu_name" class="form-label">Or to someone outside</label><input id="cu_name" name="to_name" maxlength="150" class="form-input" placeholder="Name and office">@error('to_name')<p class="form-error">{{ $message }}</p>@enderror</div>
                        <div><label for="cu_at" class="form-label">When</label><input id="cu_at" type="datetime-local" name="happened_at" value="{{ now()->format('Y-m-d\TH:i') }}" class="form-input">@error('happened_at')<p class="form-error">{{ $message }}</p>@enderror</div>
                        <div><label for="cu_note" class="form-label">Note</label><input id="cu_note" name="note" maxlength="500" class="form-input"></div>
                        <button class="btn-primary btn-sm">Record</button>
                    </form>
                </section>
            </aside>
        @endif
    </div>
</x-app-layout>
