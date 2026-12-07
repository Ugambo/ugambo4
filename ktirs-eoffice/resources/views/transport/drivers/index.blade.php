<x-app-layout title="Drivers">
    <x-slot name="header">Drivers</x-slot>
    @include('transport.partials.nav')

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <section class="card min-w-0 lg:col-span-2">
            <div class="overflow-x-auto"><table class="table">
                <thead><tr><th>Driver</th><th>Licence</th><th>Licence state</th><th class="text-right">Trips this year</th><th class="text-right">Km</th><th>Now</th></tr></thead>
                <tbody>
                @forelse($drivers as $d)
                    <tr @class(['opacity-60' => ! $d->is_active])>
                        <td class="min-w-40">{{ $d->user->name }}<div class="text-xs text-gray-500">{{ $d->user->staff_id }}{{ $d->user->phone ? ' · '.$d->user->phone : '' }}</div>
                            @unless($d->is_active)<div class="text-xs font-medium text-gray-600">Not driving</div>@endunless</td>
                        <td class="text-sm">{{ $d->licence_number }}@if($d->licence_class)<div class="text-xs text-gray-500">Class {{ $d->licence_class }}</div>@endif</td>
                        <td class="whitespace-nowrap"><span class="badge {{ $d->licenceClasses() }}">{{ $d->licenceLabel() }}</span></td>
                        <td class="text-right tabular-nums">{{ $tripsDone[$d->user_id]['count'] ?? 0 }}</td>
                        <td class="text-right tabular-nums">{{ number_format($tripsDone[$d->user_id]['km'] ?? 0) }}</td>
                        <td class="text-sm">{{ ($tripsOut[$d->user_id] ?? 0) ? ($tripsOut[$d->user_id].' trip(s) allocated') : '—' }}</td>
                    </tr>
                    @if($manager)
                        <tr class="bg-gray-50"><td colspan="6" class="py-1">
                            <details class="text-sm"><summary class="cursor-pointer text-brand-700">Update {{ $d->user->name }}</summary>
                                <form method="POST" action="{{ route('transport.drivers.update', $d) }}" class="mt-2 grid grid-cols-2 gap-2 pb-2 lg:grid-cols-5">@csrf @method('PUT')
                                    <input name="licence_number" required maxlength="60" value="{{ $d->licence_number }}" aria-label="Licence number" class="form-input">
                                    <input name="licence_class" maxlength="20" value="{{ $d->licence_class }}" placeholder="Class" aria-label="Licence class" class="form-input">
                                    <input name="licence_expires_on" type="date" required value="{{ $d->licence_expires_on->toDateString() }}" aria-label="Licence expires" class="form-input">
                                    <select name="is_active" aria-label="Driving" class="form-input"><option value="1" @selected($d->is_active)>Driving</option><option value="0" @selected(! $d->is_active)>Not driving</option></select>
                                    <button class="btn-secondary btn-sm">Save</button>
                                    <input name="notes" maxlength="1000" value="{{ $d->notes }}" placeholder="Notes" aria-label="Notes" class="form-input col-span-2 lg:col-span-5">
                                </form></details></td></tr>
                    @endif
                @empty
                    <tr><td colspan="6" class="py-6 text-center text-gray-500">No drivers registered.</td></tr>
                @endforelse
                </tbody>
            </table></div>
            @error('is_active')<p class="form-error px-4 pb-3">{{ $message }}</p>@enderror
            <p class="border-t border-gray-100 px-4 py-2 text-xs text-gray-500">Trips and km: completed trips leaving since {{ $since->format('j M Y') }}. A driver whose licence has expired cannot be given a trip.</p>
        </section>

        @if($manager)
            <form method="POST" action="{{ route('transport.drivers.store') }}" class="card card-body order-first min-w-0 space-y-2 text-sm lg:order-none">@csrf
                <p class="font-semibold">Add a driver</p>
                <select name="user_id" required aria-label="Member of staff" class="form-input"><option value="">Member of staff…</option>
                    @foreach($people as $p)<option value="{{ $p->id }}" @selected((int) old('user_id') === $p->id)>{{ $p->name }} ({{ $p->staff_id }})</option>@endforeach</select>
                @error('user_id')<p class="form-error">{{ $message }}</p>@enderror
                <input name="licence_number" required maxlength="60" value="{{ old('licence_number') }}" placeholder="Driver's licence number" aria-label="Licence number" class="form-input">
                @error('licence_number')<p class="form-error">{{ $message }}</p>@enderror
                <input name="licence_class" maxlength="20" value="{{ old('licence_class') }}" placeholder="Class (e.g. B, E)" aria-label="Licence class" class="form-input">
                <label for="licence_expires_on" class="form-label">Licence expires</label>
                <input id="licence_expires_on" name="licence_expires_on" type="date" required value="{{ old('licence_expires_on') }}" class="form-input">
                @error('licence_expires_on')<p class="form-error">{{ $message }}</p>@enderror
                <input name="notes" maxlength="1000" value="{{ old('notes') }}" placeholder="Notes (optional)" aria-label="Notes" class="form-input">
                <button class="btn-primary btn-sm">Add</button>
            </form>
        @endif
    </div>
</x-app-layout>
