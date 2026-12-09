<x-app-layout title="Audit programme">
    <x-slot name="header">Internal audit programme</x-slot>
    @include('internal-audit.partials.nav')

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <section class="card min-w-0 lg:col-span-2">
            <div class="overflow-x-auto"><table class="table">
                <thead><tr><th>Year</th><th>Programme</th><th class="text-right">Audits</th><th class="text-right">Reported or closed</th><th>Status</th></tr></thead>
                <tbody>
                @forelse($programmes as $p)
                    <tr>
                        <td class="whitespace-nowrap font-semibold"><a href="{{ route('internal-audit.programmes.show', $p) }}" class="text-brand-700 hover:underline">{{ $p->year }}</a></td>
                        <td class="min-w-48">{{ $p->title }}</td>
                        <td class="text-right tabular-nums">{{ $p->engagements_count }}</td>
                        <td class="text-right tabular-nums">{{ $p->done_count }}@if($p->engagements_count) <span class="text-xs text-gray-500">({{ round($p->done_count / $p->engagements_count * 100) }}%)</span>@endif</td>
                        <td class="whitespace-nowrap"><span class="badge {{ $p->status->badgeClasses() }}">{{ $p->status->label() }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="py-6 text-center text-gray-500">No programme yet.</td></tr>
                @endforelse
                </tbody>
            </table></div>
        </section>

        @if($manager)
            <form method="POST" action="{{ route('internal-audit.programmes.store') }}" class="card card-body space-y-3 text-sm">@csrf
                <p class="font-semibold">Draft a programme</p>
                <div><label for="year" class="form-label">Year</label><input id="year" name="year" type="number" min="2020" max="2100" required value="{{ old('year', $nextYear) }}" class="form-input">@error('year')<p class="form-error">{{ $message }}</p>@enderror</div>
                <div><label for="title" class="form-label">Title</label><input id="title" name="title" required maxlength="255" value="{{ old('title', 'Internal audit programme '.old('year', $nextYear)) }}" class="form-input">@error('title')<p class="form-error">{{ $message }}</p>@enderror</div>
                <div><label for="notes" class="form-label">Approach and priorities (optional)</label><textarea id="notes" name="notes" rows="4" maxlength="5000" class="form-input">{{ old('notes') }}</textarea></div>
                <p class="text-xs text-gray-500">Then add the audits planned for each unit and submit the programme to the Executive Chairman.</p>
                <button class="btn-primary btn-sm">Draft the programme</button>
            </form>
        @endif
    </div>
</x-app-layout>
