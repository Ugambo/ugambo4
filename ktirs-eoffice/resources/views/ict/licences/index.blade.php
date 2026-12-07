<x-app-layout title="Licences and subscriptions">
    <x-slot name="header">Licences and subscriptions</x-slot>
    @include('ict.partials.nav')

    <div class="mb-4 flex flex-wrap items-center gap-2">
        @foreach(['current' => 'In use', 'lapsed' => 'Not renewed', 'all' => 'All'] as $v => $l)
            <a href="{{ route('ict.licences.index', ['show' => $v]) }}" @class(['rounded-full border px-3 py-1 text-sm', 'border-brand-700 bg-brand-700 text-white' => $show === $v, 'border-gray-300 bg-white text-gray-700 hover:bg-gray-50' => $show !== $v])>{{ $l }}</a>
        @endforeach
        @if($officer)<a href="{{ route('ict.licences.create') }}" class="btn-primary ml-auto"><x-icon name="plus" class="h-4 w-4" /> Add a licence</a>@endif
    </div>

    <section class="card">
        <div class="overflow-x-auto"><table class="table">
            <thead><tr><th>Name</th><th>Kind · vendor</th><th class="text-right">Seats</th><th>Expires</th><th class="text-right">Cost (₦)</th><th>Responsible</th></tr></thead>
            <tbody>
            @forelse($licences as $l)
                <tr>
                    <td><a href="{{ route('ict.licences.show', $l) }}" class="text-brand-700 hover:underline">{{ $l->name }}</a></td>
                    <td>{{ $l->kind->label() }}<div class="text-xs text-gray-500">{{ $l->vendor ?? '—' }}</div></td>
                    <td class="text-right">{{ $l->seats ?? '—' }}</td>
                    <td class="whitespace-nowrap">{{ $l->expires_on->format('j M Y') }}<div><span class="badge {{ $l->stateClasses() }}">{{ $l->stateLabel() }}</span></div></td>
                    <td class="text-right">{{ $l->cost !== null ? number_format((float) $l->cost, 2) : '—' }}</td>
                    <td>{{ $l->responsible?->name ?? '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="py-6 text-center text-gray-500">Nothing recorded.</td></tr>
            @endforelse
            </tbody>
        </table></div>
    </section>
</x-app-layout>
