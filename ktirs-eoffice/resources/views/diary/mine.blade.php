<x-app-layout title="My appointments">
    <x-slot name="header">My appointments</x-slot>
    @include('diary.partials.nav')

    <div class="grid grid-cols-1 gap-4 lg:grid-cols-3">
        <div class="space-y-4 lg:col-span-2">
            <section class="card">
                <h3 class="border-b border-gray-100 px-4 py-3 font-semibold">Where you are expected</h3>
                <ul class="divide-y divide-gray-100">
                    @forelse($upcoming as $e)
                        <li class="px-4 py-2 text-sm">
                            <a href="{{ route('diary.entries.show', $e) }}" class="font-medium text-brand-700 hover:underline">{{ $e->title }}</a>
                            <span class="badge {{ $e->kindClasses() }}">{{ $e->kindLabel() }}</span>
                            <div class="text-xs text-gray-500">{{ $e->when() }}@if($e->location) · {{ $e->location }}@endif · {{ \App\Support\Office::label($e->office) }}</div>
                        </li>
                    @empty
                        <li class="px-4 py-4 text-sm text-gray-500">Nothing coming up.</li>
                    @endforelse
                </ul>
            </section>

            <section class="card">
                <h3 class="border-b border-gray-100 px-4 py-3 font-semibold">Your requests</h3>
                <ul class="divide-y divide-gray-100">
                    @forelse($requests as $r)
                        <li class="flex flex-wrap items-start justify-between gap-2 px-4 py-2 text-sm">
                            <div class="min-w-0">
                                <p class="font-medium">{{ $r->subject }}</p>
                                <p class="text-xs text-gray-500">{{ \App\Support\Office::label($r->office) }} · asked {{ $r->created_at->format('j M Y') }} · prefers {{ $r->preferenceLabel() }}</p>
                                @if($r->response)<p class="text-xs text-gray-600">Office: {{ $r->response }}</p>@endif
                                @if($r->entry)<a href="{{ route('diary.entries.show', $r->entry) }}" class="text-xs text-brand-700 hover:underline">See the appointment</a>@endif
                            </div>
                            <div class="flex items-center gap-2">
                                <span class="badge {{ $r->stateClasses() }}">{{ $r->stateLabel() }}</span>
                                @if($r->isPending())
                                    <form method="POST" action="{{ route('diary.requests.withdraw', $r) }}">@csrf<button class="text-xs text-red-700 hover:underline">Withdraw</button></form>
                                @endif
                            </div>
                        </li>
                    @empty
                        <li class="px-4 py-4 text-sm text-gray-500">You have not asked for an appointment.</li>
                    @endforelse
                </ul>
            </section>
        </div>

        <form method="POST" action="{{ route('diary.requests.store') }}" class="card space-y-3 self-start p-4">@csrf
            <h3 class="font-semibold">Ask for an appointment</h3>
            <p class="text-xs text-gray-500">The P.A. of the office books it into the diary and tells you, or tells you why not.</p>
            <div><label for="office_id" class="form-label">With</label>
                <select id="office_id" name="office_id" required class="form-input">
                    <option value="">Choose…</option>
                    @foreach($principals as $id => $label)<option value="{{ $id }}" @selected((int) old('office_id') === $id)>{{ $label }}</option>@endforeach
                </select>@error('office_id')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label for="subject" class="form-label">Subject</label>
                <input id="subject" name="subject" required maxlength="200" value="{{ old('subject') }}" class="form-input">@error('subject')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label for="purpose" class="form-label">What it is about</label>
                <textarea id="purpose" name="purpose" rows="3" required maxlength="2000" class="form-input">{{ old('purpose') }}</textarea>@error('purpose')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div class="grid grid-cols-2 gap-2">
                <div><label for="preferred_on" class="form-label">Day you prefer</label>
                    <input id="preferred_on" type="date" name="preferred_on" min="{{ today()->toDateString() }}" value="{{ old('preferred_on') }}" class="form-input">@error('preferred_on')<p class="form-error">{{ $message }}</p>@enderror</div>
                <div><label for="preferred_time" class="form-label">Time</label>
                    <select id="preferred_time" name="preferred_time" class="form-input">@foreach($times as $k => $l)<option value="{{ $k }}" @selected(old('preferred_time', 'any') === $k)>{{ $l }}</option>@endforeach</select></div>
            </div>
            <div><label for="minutes" class="form-label">How long</label>
                <select id="minutes" name="minutes" class="form-input">@foreach([15, 30, 45, 60, 90, 120] as $m)<option value="{{ $m }}" @selected((int) old('minutes', 30) === $m)>{{ $m }} minutes</option>@endforeach</select></div>
            <button class="btn-primary">Send the request</button>
        </form>
    </div>
</x-app-layout>
