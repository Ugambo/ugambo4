<x-app-layout title="Audit plans">
    <x-slot name="header">Audit plans</x-slot>
    @include('tax-audit.partials.nav')

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <section class="card min-w-0 lg:col-span-2">
            <div class="card-header"><h3 class="font-semibold">Plans</h3><span class="text-sm text-gray-500">The taxpayers chosen for audit each year, approved by the Director</span></div>
            <div class="overflow-x-auto"><table class="table">
                <thead><tr><th>Year</th><th>Plan</th><th class="text-right">Taxpayers</th><th>Status</th><th>Prepared by</th></tr></thead>
                <tbody>
                @forelse($plans as $p)
                    <tr>
                        <td>{{ $p->year }}</td>
                        <td><a href="{{ route('tax-audit.plans.show', $p) }}" class="text-brand-700 hover:underline">{{ $p->title }}</a></td>
                        <td class="text-right">{{ $p->cases_count }}</td>
                        <td><span class="badge {{ $p->status->badgeClasses() }}">{{ $p->status->label() }}</span>@if($p->approved_at)<div class="text-xs text-gray-500">{{ $p->approved_at->format('j M Y') }}</div>@endif</td>
                        <td>{{ $p->preparer?->name }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="py-6 text-center text-gray-500">No audit plans yet.</td></tr>
                @endforelse
                </tbody>
            </table></div>
        </section>

        @if($canCreate)
            <form method="POST" action="{{ route('tax-audit.plans.store') }}" class="card card-body min-w-0 space-y-3 self-start text-sm">@csrf
                <h3 class="font-semibold">Start a plan</h3>
                <div><label for="year" class="form-label">Year</label><input id="year" name="year" type="number" required value="{{ old('year', now()->year + (now()->month >= 10 ? 1 : 0)) }}" class="form-input">@error('year')<p class="form-error">{{ $message }}</p>@enderror</div>
                <div><label for="title" class="form-label">Title</label><input id="title" name="title" required maxlength="150" value="{{ old('title') }}" placeholder="e.g. 2027 audit plan" class="form-input">@error('title')<p class="form-error">{{ $message }}</p>@enderror</div>
                <div><label for="notes" class="form-label">Approach and priorities</label><textarea id="notes" name="notes" rows="3" maxlength="2000" class="form-input">{{ old('notes') }}</textarea></div>
                <button class="btn-primary">Start plan</button>
            </form>
        @endif
    </div>
</x-app-layout>
