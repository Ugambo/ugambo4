<x-app-layout title="Ask for a vehicle">
    <x-slot name="header">Ask for a vehicle</x-slot>
    @include('transport.partials.nav')

    <form method="POST" action="{{ route('transport.trips.store') }}" class="card mx-auto max-w-3xl">@csrf
        <div class="card-body grid grid-cols-1 gap-4 sm:grid-cols-2 [&>*]:min-w-0">
            @if($officer)
                <div class="sm:col-span-2"><label for="requester_id" class="form-label">For (someone who called or came to Transport)</label>
                    <select id="requester_id" name="requester_id" class="form-input"><option value="">Me</option>
                        @foreach($people as $p)<option value="{{ $p->id }}" @selected((int) old('requester_id') === $p->id)>{{ $p->name }} ({{ $p->staff_id }})</option>@endforeach</select>
                    @error('requester_id')<p class="form-error">{{ $message }}</p>@enderror</div>
            @endif
            <div class="sm:col-span-2"><label for="destination" class="form-label">Where to</label>
                <input id="destination" name="destination" required maxlength="255" value="{{ old('destination') }}" placeholder="e.g. Funtua Area Revenue Office, then Bakori" class="form-input">
                @error('destination')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div class="sm:col-span-2"><label for="purpose" class="form-label">What for</label>
                <textarea id="purpose" name="purpose" rows="3" required maxlength="2000" class="form-input">{{ old('purpose') }}</textarea>
                @error('purpose')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label for="departs_at" class="form-label">Leaving</label>
                <input id="departs_at" name="departs_at" type="datetime-local" required value="{{ old('departs_at') }}" class="form-input">
                @error('departs_at')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label for="returns_at" class="form-label">Back by</label>
                <input id="returns_at" name="returns_at" type="datetime-local" required value="{{ old('returns_at') }}" class="form-input">
                @error('returns_at')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label for="passengers" class="form-label">Passengers (not counting the driver)</label>
                <input id="passengers" name="passengers" type="number" min="1" max="60" required value="{{ old('passengers', 1) }}" class="form-input">
                @error('passengers')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div class="sm:col-span-2"><label for="passenger_names" class="form-label">Names of the others going (optional)</label>
                <textarea id="passenger_names" name="passenger_names" rows="2" maxlength="2000" class="form-input">{{ old('passenger_names') }}</textarea></div>
            <p class="rounded-md bg-gray-50 px-3 py-2 text-sm text-gray-700 sm:col-span-2">
                @if($approver)It goes to <strong>{{ $approver->name }}</strong> for approval, then to the transport unit for a vehicle and driver.
                @else You need no approval: it goes straight to the transport unit for a vehicle and driver.@endif
            </p>
        </div>
        <div class="flex gap-2 border-t border-gray-100 px-4 py-3">
            <button class="btn-primary">Send the request</button>
            <a href="{{ route('transport.trips.index') }}" class="btn-secondary">Cancel</a>
        </div>
    </form>
</x-app-layout>
