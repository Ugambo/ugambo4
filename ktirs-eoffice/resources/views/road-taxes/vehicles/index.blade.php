@php use App\Models\Vehicle; @endphp
<x-app-layout title="Vehicles">
    <x-slot name="header">Vehicle register</x-slot>
    @include('road-taxes.partials.nav')

    <form method="GET" class="card mb-4 grid grid-cols-2 gap-3 p-4 [&>*]:min-w-0 lg:grid-cols-7">
        <div class="col-span-2"><label for="q" class="form-label">Search</label><input id="q" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Plate, owner, phone or chassis" class="form-input"></div>
        <div><label for="type" class="form-label">Type</label>
            <select id="type" name="type" class="form-input"><option value="">All</option>@foreach($types as $v => $l)<option value="{{ $v }}" @selected(($filters['type'] ?? '') === $v)>{{ $l }}</option>@endforeach</select></div>
        <div><label for="office" class="form-label">Office</label>
            <select id="office" name="office" class="form-input"><option value="">All</option>@foreach($offices as $o)<option value="{{ $o->id }}" @selected((int) ($filters['office'] ?? 0) === $o->id)>{{ $o->name }}</option>@endforeach</select></div>
        <div><label for="licence" class="form-label">Vehicle licence</label>
            <select id="licence" name="licence" class="form-input"><option value="">Any</option>
                @foreach(['valid' => 'Valid', 'expiring' => 'Expiring in '.(int) \App\Models\Setting::get('roadtax_expiry_notice_days', 30).' days', 'expired' => 'Expired', 'none' => 'None on record'] as $v => $l)<option value="{{ $v }}" @selected(($filters['licence'] ?? '') === $v)>{{ $l }}</option>@endforeach</select></div>
        <div class="col-span-2 flex flex-wrap items-end gap-2">
            <button class="btn-secondary">Show</button>
            @if($canRecord)
                <a href="{{ route('road-taxes.vehicles.create') }}" class="btn-primary whitespace-nowrap"><x-icon name="plus" class="h-4 w-4" /> Register a vehicle</a>
                <a href="{{ route('road-taxes.vehicles.create', ['mode' => 'existing']) }}" class="btn-secondary whitespace-nowrap">Add one registered before</a>
            @endif
        </div>
    </form>

    <section class="card">
        <div class="overflow-x-auto"><table class="table">
            <thead><tr><th>Plate</th><th>Vehicle</th><th>Owner</th><th>Office</th><th>Vehicle licence</th><th>Status</th></tr></thead>
            <tbody>
            @forelse($vehicles as $v)
                @php $exp = $v->licence_expires ? \Carbon\CarbonImmutable::parse($v->licence_expires) : null;
                     $state = ! $exp ? 'none' : ($exp->lt(today()) ? 'expired' : ($exp->lte(today()->addDays(30)) ? 'expiring' : 'valid')); @endphp
                <tr>
                    <td class="whitespace-nowrap"><a href="{{ route('road-taxes.vehicles.show', $v) }}" class="font-mono font-medium text-brand-700 hover:underline">{{ $v->plate_number }}</a></td>
                    <td>{{ $v->description() }}<div class="text-xs text-gray-500">{{ $v->vehicle_type->label() }}</div></td>
                    <td>{{ $v->owner_name }}@if($v->owner_phone)<div class="text-xs text-gray-500">{{ $v->owner_phone }}</div>@endif</td>
                    <td>{{ $v->office?->name ?? '—' }}</td>
                    <td class="whitespace-nowrap"><span class="badge {{ Vehicle::stateClasses($state) }}">{{ Vehicle::stateLabel($state) }}</span>@if($exp)<div class="text-xs text-gray-500">{{ $exp->lt(today()) ? 'Expired' : 'To' }} {{ $exp->format('j M Y') }}</div>@endif</td>
                    <td><span class="badge {{ $v->status->badgeClasses() }}">{{ $v->status->label() }}</span></td>
                </tr>
            @empty
                <tr><td colspan="6" class="py-6 text-center text-gray-500">No vehicles match.</td></tr>
            @endforelse
            </tbody>
        </table></div>
        <div class="px-4 py-3">{{ $vehicles->links() }}</div>
    </section>
</x-app-layout>
