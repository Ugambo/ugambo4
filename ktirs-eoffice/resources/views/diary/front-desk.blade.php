<x-app-layout title="Visitors at the front desk">
    <x-slot name="header">Visitors at the front desk</x-slot>

    <p class="mb-4 text-sm text-gray-600">Visitors for the Executive Chairman and the Executive Directors. Sign each one in here: the principal
        and their P.A.s are told someone is waiting, and the office records whether they were seen. Sign them out as they leave.</p>

    <form method="GET" class="mb-4 flex flex-wrap items-end gap-2">
        <div><label for="vdate" class="form-label">Day</label><input id="vdate" type="date" name="date" value="{{ $day->toDateString() }}" class="form-input"></div>
        <div><label for="vq" class="form-label">Or search every day</label><input id="vq" name="q" value="{{ $q }}" placeholder="Name, organisation or purpose" class="form-input"></div>
        <button class="btn-secondary">Show</button>
    </form>

    <div class="grid grid-cols-1 gap-4 lg:grid-cols-3">
        <section class="card min-w-0 lg:col-span-2">
            <h3 class="border-b border-gray-100 px-4 py-3 font-semibold">{{ $q ? 'Visitors matching "'.$q.'"' : ($day->isToday() ? 'Today' : $day->format('l j M Y')) }} · {{ $visitors->count() }}</h3>
            <div class="overflow-x-auto"><table class="table">
                <thead><tr><th>Arrived</th><th>Visitor</th><th>To see</th><th>Where they are</th><th><span class="sr-only">Actions</span></th></tr></thead>
                <tbody>
                @forelse($visitors as $v)
                    <tr>
                        <td class="whitespace-nowrap">{{ $v->arrived_at->format($q ? 'j M, H:i' : 'H:i') }}@if($v->left_at)<div class="text-xs text-gray-500">left {{ $v->left_at->format('H:i') }}</div>@endif</td>
                        <td class="min-w-40"><span class="font-medium">{{ $v->name }}</span>
                            <div class="text-xs text-gray-500">{{ collect([$v->organisation, $v->phone, $v->tag_no ? 'tag '.$v->tag_no : null])->filter()->implode(' · ') }}</div>
                            <div class="text-xs text-gray-500">{{ $v->purpose }}</div></td>
                        <td class="min-w-40 text-sm">{{ $v->office?->name }}<div class="text-xs text-gray-500">{{ \App\Support\Office::label($v->office) }}</div></td>
                        <td class="whitespace-nowrap"><span class="badge {{ $v->outcomeClasses() }}">{{ $v->outcomeLabel() }}</span></td>
                        <td>@unless($v->left_at)
                                <form method="POST" action="{{ route('diary.visitors.out', $v) }}">@csrf<button class="btn-secondary btn-sm whitespace-nowrap">Sign out</button></form>
                            @endunless</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="py-6 text-center text-gray-500">No visitors.</td></tr>
                @endforelse
                </tbody>
            </table></div>
            @error('visitor')<p class="form-error px-4 pb-3">{{ $message }}</p>@enderror
        </section>

        <form method="POST" action="{{ route('diary.front-desk.store') }}" class="card space-y-3 self-start p-4" x-data="{ appt: @jsv((string) old('diary_entry_id')) }">@csrf
            <h3 class="font-semibold">Sign in a visitor</h3>
            @if($expected->isNotEmpty())
                <div><label for="diary_entry_id" class="form-label">Expected today</label>
                    <select id="diary_entry_id" name="diary_entry_id" x-model="appt" class="form-input"><option value="">Not by appointment</option>
                        @foreach($expected as $e)<option value="{{ $e->id }}">{{ $e->starts_at->format('H:i') }} {{ \Illuminate\Support\Str::limit($e->with_whom ?: $e->title, 40) }} · {{ $e->office->name }}</option>@endforeach</select></div>
            @endif
            <div x-show="! appt"><label for="office_id" class="form-label">To see</label>
                <select id="office_id" name="office_id" class="form-input"><option value="">Choose…</option>
                    @foreach($offices as $id => $label)<option value="{{ $id }}" @selected((int) old('office_id') === $id)>{{ $label }}</option>@endforeach</select>
                @error('office_id')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label for="vname" class="form-label">Name</label><input id="vname" name="name" required maxlength="150" value="{{ old('name') }}" class="form-input">@error('name')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label for="vorg" class="form-label">Organisation</label><input id="vorg" name="organisation" maxlength="150" value="{{ old('organisation') }}" class="form-input"></div>
            <div class="grid grid-cols-2 gap-2">
                <div><label for="vphone" class="form-label">Phone</label><input id="vphone" name="phone" maxlength="30" value="{{ old('phone') }}" class="form-input"></div>
                <div><label for="vtag" class="form-label">Visitor tag</label><input id="vtag" name="tag_no" maxlength="20" value="{{ old('tag_no') }}" class="form-input"></div>
            </div>
            <div><label for="vpurpose" class="form-label">Purpose of the visit</label><input id="vpurpose" name="purpose" required maxlength="255" value="{{ old('purpose') }}" class="form-input">@error('purpose')<p class="form-error">{{ $message }}</p>@enderror</div>
            <button class="btn-primary">Sign in</button>
        </form>
    </div>
</x-app-layout>
