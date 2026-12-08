<x-app-layout title="Appointment requests">
    <x-slot name="header">Appointment requests · {{ \App\Support\Office::label($office) }}</x-slot>
    @include('diary.partials.nav')

    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <nav class="flex gap-1 text-sm" aria-label="Which requests">
            @foreach(['pending' => 'Waiting ('.$pendingCount.')', 'answered' => 'Answered'] as $k => $l)
                <a href="{{ request()->fullUrlWithQuery(['status' => $k, 'page' => null]) }}" @class(['rounded-full border px-3 py-1', 'border-brand-700 bg-brand-700 text-white' => ($pendingOnly ? 'pending' : 'answered') === $k, 'border-gray-300 bg-white text-gray-700 hover:bg-gray-50' => ($pendingOnly ? 'pending' : 'answered') !== $k])>{{ $l }}</a>
            @endforeach
        </nav>
        @include('diary.partials.office-switch')
    </div>

    @error('status')<p class="form-error mb-3">{{ $message }}</p>@enderror
    <div class="space-y-3">
        @forelse($requests as $r)
            <section class="card p-4" id="request-{{ $r->id }}">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div class="min-w-0">
                        <h3 class="font-semibold text-gray-900">{{ $r->subject }}</h3>
                        <p class="text-sm text-gray-600">{{ $r->requester->name }} · {{ $r->requester->designation ?: $r->requester->rank->label() }}@if($r->requester->directorate) · {{ $r->requester->directorate->abbreviation }}@endif · asked {{ $r->created_at->format('j M, H:i') }}</p>
                        <p class="mt-1 text-sm text-gray-500">Prefers: {{ $r->preferenceLabel() }}</p>
                    </div>
                    <span class="badge {{ $r->stateClasses() }}">{{ $r->stateLabel() }}</span>
                </div>
                <p class="mt-2 whitespace-pre-line text-sm">{{ $r->purpose }}</p>
                @if($r->response)<p class="mt-2 text-sm text-gray-600"><span class="font-medium">Office:</span> {{ $r->response }}@if($r->responder) ({{ $r->responder->name }})@endif</p>@endif
                @if($r->entry)<p class="mt-1 text-sm"><a href="{{ route('diary.entries.show', $r->entry) }}" class="text-brand-700 hover:underline">In the diary: {{ $r->entry->when() }}</a></p>@endif

                @if($manages && $r->isPending())
                    @php $mine = (int) old('request_id') === $r->id; @endphp
                    <div class="mt-3 grid grid-cols-1 gap-3 lg:grid-cols-2">
                        <form method="POST" action="{{ route('diary.requests.book', $r) }}" class="space-y-2 rounded border border-gray-200 p-3">@csrf
                            <input type="hidden" name="request_id" value="{{ $r->id }}">
                            <p class="text-sm font-medium">Book it</p>
                            @if($mine && $errors->has('starts_at'))
                                <div class="rounded border border-amber-300 bg-amber-50 p-2 text-sm text-amber-900">{{ $errors->first('starts_at') }}
                                    <label class="mt-1 flex items-center gap-2 font-medium"><input type="checkbox" name="anyway" value="1" class="rounded border-gray-300"> Book it anyway</label></div>
                            @endif
                            @php $start = $r->preferred_time === 'afternoon' ? '14:00' : '10:00'; @endphp
                            <div class="grid grid-cols-3 gap-2">
                                <div><label for="date-{{ $r->id }}" class="form-label">Date</label><input id="date-{{ $r->id }}" type="date" name="date" required min="{{ today()->toDateString() }}" value="{{ $mine ? old('date') : ($r->preferred_on && ! $r->preferred_on->isPast() ? $r->preferred_on->toDateString() : today()->toDateString()) }}" class="form-input"></div>
                                <div><label for="from-{{ $r->id }}" class="form-label">From</label><input id="from-{{ $r->id }}" type="time" name="from" required value="{{ $mine ? old('from') : $start }}" class="form-input"></div>
                                <div><label for="to-{{ $r->id }}" class="form-label">To</label><input id="to-{{ $r->id }}" type="time" name="to" required value="{{ $mine ? old('to') : \Illuminate\Support\Carbon::parse($start)->addMinutes($r->minutes)->format('H:i') }}" class="form-input"></div>
                            </div>
                            <input name="location" maxlength="200" value="{{ $mine ? old('location') : '' }}" placeholder="Venue (optional)" aria-label="Venue" class="form-input">
                            <input name="response" maxlength="500" value="{{ $mine ? old('response') : '' }}" placeholder="Message to them (optional)" aria-label="Message" class="form-input">
                            @if($mine)@foreach(['date', 'from', 'to', 'ends_at'] as $f)@error($f)<p class="form-error">{{ $message }}</p>@enderror @endforeach @endif
                            <button class="btn-primary btn-sm">Book and tell them</button>
                        </form>
                        <form method="POST" action="{{ route('diary.requests.decline', $r) }}" class="space-y-2 rounded border border-gray-200 p-3">@csrf
                            <input type="hidden" name="request_id" value="{{ $r->id }}">
                            <label for="decline-{{ $r->id }}" class="text-sm font-medium">Decline</label>
                            <textarea id="decline-{{ $r->id }}" name="response" rows="2" required maxlength="500" class="form-input" placeholder="Why, or who to see instead">{{ $mine ? old('response') : '' }}</textarea>
                            @if($mine)@error('response')<p class="form-error">{{ $message }}</p>@enderror @endif
                            <button class="btn-secondary btn-sm">Decline and tell them</button>
                        </form>
                    </div>
                @endif
            </section>
        @empty
            <p class="card p-6 text-center text-sm text-gray-500">{{ $pendingOnly ? 'No requests waiting.' : 'Nothing here.' }}</p>
        @endforelse
    </div>
    <div class="mt-3">{{ $requests->links() }}</div>
</x-app-layout>
