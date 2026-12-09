@php $q2 = $offices->count() > 1 ? ['office' => $office->id] : []; @endphp
<x-app-layout title="Visitors register">
    <x-slot name="header">Visitors · {{ \App\Support\Office::label($office) }}</x-slot>
    @include('diary.partials.nav')

    <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
        <form method="GET" class="flex flex-wrap items-end gap-2">
            @if($q2)<input type="hidden" name="office" value="{{ $office->id }}">@endif
            <div><label for="vdate" class="form-label">Day</label><input id="vdate" type="date" name="date" value="{{ $day->toDateString() }}" class="form-input"></div>
            <div><label for="vq" class="form-label">Or search every day</label><input id="vq" name="q" value="{{ $q }}" placeholder="Name, organisation or purpose" class="form-input"></div>
            <button class="btn-secondary">Show</button>
        </form>
        @include('diary.partials.office-switch')
    </div>

    <div class="grid grid-cols-1 gap-4 lg:grid-cols-3">
        <section class="card lg:col-span-2">
            <h3 class="border-b border-gray-100 px-4 py-3 font-semibold">{{ $q ? 'Visitors matching "'.$q.'"' : ($day->isToday() ? 'Today' : $day->format('l j M Y')) }} · {{ $visitors->count() }}</h3>
            <div class="overflow-x-auto"><table class="table">
                <thead><tr><th>Arrived</th><th>Visitor</th><th>Purpose</th><th>What happened</th>@if($manages)<th><span class="sr-only">Actions</span></th>@endif</tr></thead>
                <tbody>
                @forelse($visitors as $v)
                    <tr>
                        <td class="whitespace-nowrap">{{ $v->arrived_at->format($q ? 'j M, H:i' : 'H:i') }}@if($v->left_at)<div class="text-xs text-gray-500">left {{ $v->left_at->format('H:i') }}</div>@endif
                            @if($v->logger && ! \App\Support\DiaryAccess::runsOffice($v->logger, $v->office_id))<div class="text-xs text-gray-500">front desk</div>@endif</td>
                        <td class="min-w-40"><span class="font-medium">{{ $v->name }}</span>
                            <div class="text-xs text-gray-500">{{ collect([$v->organisation, $v->phone, $v->tag_no ? 'tag '.$v->tag_no : null])->filter()->implode(' · ') }}</div></td>
                        <td class="min-w-48">{{ $v->purpose }}@if($v->entry)<div class="text-xs"><a href="{{ route('diary.entries.show', $v->entry) }}" class="text-brand-700 hover:underline">Appointment {{ $v->entry->starts_at->format('H:i') }}</a></div>@endif
                            @if($v->note)<div class="text-xs text-gray-500">{{ $v->note }}</div>@endif</td>
                        <td class="whitespace-nowrap"><span class="badge {{ $v->outcomeClasses() }}">{{ $v->outcomeLabel() }}</span></td>
                        @if($manages)
                            <td>
                                @if($v->outcome !== 'waiting' && ! $v->left_at)
                                    <form method="POST" action="{{ route('diary.visitors.out', $v) }}">@csrf<button class="btn-secondary btn-sm whitespace-nowrap">Sign out</button></form>
                                @endif
                            </td>
                        @endif
                    </tr>
                    @if($manages && $v->outcome === 'waiting')
                        <tr class="bg-amber-50/50">
                            <td colspan="5" class="pt-0">
                                <form method="POST" action="{{ route('diary.visitors.outcome', $v) }}" class="flex flex-wrap items-start gap-2" x-data="{ o: 'seen' }">@csrf
                                    <select name="outcome" x-model="o" class="form-input w-auto py-1 text-sm" aria-label="What happened to {{ $v->name }}">
                                        <option value="seen">Seen</option><option value="referred">Sent to another officer</option><option value="left">Left without being seen</option>
                                    </select>
                                    <div x-show="o === 'referred'" x-cloak class="w-64"><x-picker name="referred_to" :options="$userOptions" placeholder="The officer…" /></div>
                                    <input name="note" maxlength="500" placeholder="Note (optional)" aria-label="Note" class="form-input w-56 py-1 text-sm">
                                    <button class="btn-secondary btn-sm">Record</button>
                                </form>
                            </td>
                        </tr>
                    @endif
                @empty
                    <tr><td colspan="5" class="py-6 text-center text-gray-500">No visitors.</td></tr>
                @endforelse
                </tbody>
            </table></div>
            @foreach(['outcome', 'referred_to', 'visitor'] as $f)@error($f)<p class="form-error px-4 pb-3">{{ $message }}</p>@enderror @endforeach
        </section>

        @if($manages)
            <form method="POST" action="{{ route('diary.visitors.store') }}" class="card space-y-3 self-start p-4">@csrf
                <h3 class="font-semibold">Sign in a visitor</h3>
                @if($expected->isNotEmpty())
                    <div><label for="diary_entry_id" class="form-label">Expected today</label>
                        <select id="diary_entry_id" name="diary_entry_id" class="form-input"><option value="">Not by appointment</option>
                            @foreach($expected as $e)<option value="{{ $e->id }}" @selected((int) old('diary_entry_id') === $e->id)>{{ $e->starts_at->format('H:i') }} {{ \Illuminate\Support\Str::limit($e->with_whom ?: $e->title, 50) }}</option>@endforeach</select></div>
                @endif
                <div><label for="vname" class="form-label">Name</label><input id="vname" name="name" required maxlength="150" value="{{ old('name') }}" class="form-input">@error('name')<p class="form-error">{{ $message }}</p>@enderror</div>
                <div><label for="vorg" class="form-label">Organisation</label><input id="vorg" name="organisation" maxlength="150" value="{{ old('organisation') }}" class="form-input"></div>
                <div class="grid grid-cols-2 gap-2">
                    <div><label for="vphone" class="form-label">Phone</label><input id="vphone" name="phone" maxlength="30" value="{{ old('phone') }}" class="form-input"></div>
                    <div><label for="vtag" class="form-label">Visitor tag</label><input id="vtag" name="tag_no" maxlength="20" value="{{ old('tag_no') }}" class="form-input"></div>
                </div>
                <div><label for="vpurpose" class="form-label">Purpose of the visit</label><input id="vpurpose" name="purpose" required maxlength="255" value="{{ old('purpose') }}" class="form-input">@error('purpose')<p class="form-error">{{ $message }}</p>@enderror</div>
                <p class="text-xs text-gray-500">{{ $office->name }} is told the visitor is waiting.</p>
                <button class="btn-primary">Sign in</button>
            </form>
        @endif
    </div>
</x-app-layout>
