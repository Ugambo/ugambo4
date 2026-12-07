<x-app-layout title="My equipment">
    <x-slot name="header">My equipment</x-slot>
    @include('ict.partials.nav')

    <p class="mb-4 text-sm text-gray-600">ICT equipment issued to you. If anything here is not with you, or something you use is missing, tell ICT through the help desk.</p>
    <section class="card">
        <div class="overflow-x-auto"><table class="table">
            <thead><tr><th>Tag</th><th>Item</th><th>Where</th><th>Status</th><th></th></tr></thead>
            <tbody>
            @forelse($assets as $a)
                <tr>
                    <td class="whitespace-nowrap"><a href="{{ route('ict.assets.show', $a) }}" class="font-mono text-xs text-brand-700 hover:underline">{{ $a->tag }}</a></td>
                    <td>{{ trim($a->make.' '.$a->model) }}<div class="text-xs text-gray-500">{{ $a->category->label() }}@if($a->serial_number) · S/N {{ $a->serial_number }}@endif</div></td>
                    <td>{{ $a->whereabouts() }}</td>
                    <td><span class="badge {{ $a->status->badgeClasses() }}">{{ $a->status->label() }}</span></td>
                    <td class="whitespace-nowrap text-right"><a href="{{ route('ict.tickets.create', ['asset' => $a->id]) }}" class="text-sm text-brand-700 hover:underline">Report a fault</a></td>
                </tr>
            @empty
                <tr><td colspan="5" class="py-6 text-center text-gray-500">No equipment is recorded as issued to you.</td></tr>
            @endforelse
            </tbody>
        </table></div>
    </section>
</x-app-layout>
