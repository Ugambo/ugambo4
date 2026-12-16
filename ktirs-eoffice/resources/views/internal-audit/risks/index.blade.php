<x-app-layout title="Risk register">
    <x-slot name="header">Risk register</x-slot>
    @include('internal-audit.partials.nav')

    <div class="mb-4 grid grid-cols-1 gap-4 lg:grid-cols-3">
        <section class="card lg:col-span-1">
            <div class="card-header"><h2 class="font-semibold">Heat map</h2><span class="text-xs text-gray-500">Open risks in view</span></div>
            <div class="card-body">
                <div class="flex gap-2">
                    <div class="flex w-5 items-center justify-center"><span class="-rotate-90 whitespace-nowrap text-xs text-gray-500">Impact →</span></div>
                    <div class="flex-1">
                        <table class="w-full table-fixed border-separate border-spacing-1 text-center text-sm" aria-label="Risks by likelihood and impact">
                            <tbody>
                            @foreach([5, 4, 3, 2, 1] as $i)
                                <tr>
                                    <th scope="row" class="w-5 text-xs font-normal text-gray-500">{{ $i }}</th>
                                    @foreach([1, 2, 3, 4, 5] as $l)
                                        @php $n = $map[$l.'-'.$i] ?? 0; $lv = \App\Enums\RiskLevel::fromScore($l * $i); $on = ($filters['cell'] ?? '') === $l.'-'.$i; @endphp
                                        <td class="p-0">
                                            <a href="{{ route('internal-audit.risks.index', array_filter(['cell' => $on ? null : $l.'-'.$i, 'status' => 'open', 'directorate_id' => $filters['directorate_id'] ?? null, 'category' => $filters['category'] ?? null])) }}"
                                               title="Likelihood {{ $l }}, impact {{ $i }}: {{ $lv->label() }} ({{ $l * $i }}). {{ $n }} risk(s)"
                                               @class(['flex h-10 items-center justify-center rounded font-semibold tabular-nums', $lv->cellClasses(), 'ring-2 ring-gray-900' => $on, 'opacity-60' => $n === 0])>{{ $n ?: '' }}</a>
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                            <tr><td></td>@foreach([1, 2, 3, 4, 5] as $l)<td class="text-xs text-gray-500">{{ $l }}</td>@endforeach</tr>
                            </tbody>
                        </table>
                        <p class="mt-1 text-center text-xs text-gray-500">Likelihood →</p>
                    </div>
                </div>
                <div class="mt-3 flex flex-wrap gap-2 text-xs">
                    @foreach(\App\Enums\RiskLevel::cases() as $lv)
                        <a href="{{ route('internal-audit.risks.index', ['level' => $lv->value]) }}" class="badge {{ $lv->badgeClasses() }}">{{ $lv->label() }} {{ $lv->range()[0] }}–{{ $lv->range()[1] }}</a>
                    @endforeach
                </div>
            </div>
        </section>

        <div class="space-y-4 lg:col-span-2">
            <form method="GET" class="card grid grid-cols-2 gap-3 p-4 [&>*]:min-w-0 lg:grid-cols-4">
                <div class="col-span-2"><label for="q" class="form-label">Search</label><input id="q" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Number or title" class="form-input"></div>
                <div><label for="status" class="form-label">Show</label>
                    <select id="status" name="status" class="form-input">
                        <option value="open" @selected($filters['status'] === 'open')>Not closed</option>
                        <option value="review" @selected($filters['status'] === 'review')>Review due ({{ $dueCount }})</option>
                        <option value="closed" @selected($filters['status'] === 'closed')>Closed</option>
                        <option value="all" @selected($filters['status'] === 'all')>All</option></select></div>
                <div><label for="level" class="form-label">Level</label>
                    <select id="level" name="level" class="form-input"><option value="">Any</option>@foreach($levels as $v => $l)<option value="{{ $v }}" @selected(($filters['level'] ?? '') === $v)>{{ $l }}</option>@endforeach</select></div>
                <div><label for="category" class="form-label">Kind</label>
                    <select id="category" name="category" class="form-input"><option value="">Any</option>@foreach($categories as $v => $l)<option value="{{ $v }}" @selected(($filters['category'] ?? '') === $v)>{{ $l }}</option>@endforeach</select></div>
                @if($units->count() > 1)
                    <div class="col-span-2"><label for="directorate_id" class="form-label">Department or unit</label>
                        <select id="directorate_id" name="directorate_id" class="form-input"><option value="">Any</option>@foreach($units as $u)<option value="{{ $u->id }}" @selected(($filters['directorate_id'] ?? '') == $u->id)>{{ $u->name }}</option>@endforeach</select></div>
                @endif
                @if(! empty($filters['cell']))<input type="hidden" name="cell" value="{{ $filters['cell'] }}">@endif
                <div class="flex flex-wrap items-end gap-2">
                    <button class="btn-secondary">Show</button>
                    @if($auditor)<a href="{{ route('internal-audit.risks.create') }}" class="btn-primary whitespace-nowrap"><x-icon name="plus" class="h-4 w-4" /> Record a risk</a>@endif
                </div>
            </form>
            @if(! empty($filters['cell']))
                @php [$cl, $ci] = explode('-', $filters['cell']); @endphp
                <p class="text-sm text-gray-600">Showing likelihood {{ $cl }}, impact {{ $ci }}. <a href="{{ route('internal-audit.risks.index', collect($filters)->except('cell')->filter()->all()) }}" class="text-brand-700 hover:underline">Show all</a></p>
            @endif
            @if(! $auditor)
                <p class="rounded-lg bg-gray-50 p-3 text-sm text-gray-600">These are the risks Internal Audit has recorded for your department. Open one to report what is being done about it.</p>
            @endif
        </div>
    </div>

    <section class="card">
        <div class="overflow-x-auto"><table class="table">
            <thead><tr><th>Risk</th><th>Title</th><th>Department</th><th class="text-right">Score</th><th>Owner</th><th>Next review</th><th>Status</th></tr></thead>
            <tbody>
            @forelse($risks as $r)
                <tr>
                    <td class="whitespace-nowrap"><a href="{{ route('internal-audit.risks.show', $r) }}" class="font-mono text-xs text-brand-700 hover:underline">{{ $r->number }}</a></td>
                    <td class="min-w-48">{{ $r->title }}<div class="text-xs text-gray-500">{{ $r->category->label() }}@if($r->findings_count) · {{ $r->findings_count }} finding(s)@endif</div></td>
                    <td class="min-w-40">{{ $r->directorate?->name ?? '—' }}</td>
                    <td class="whitespace-nowrap text-right"><span class="badge {{ $r->level()->badgeClasses() }}">{{ $r->level()->label() }} {{ $r->score }}</span>
                        <div class="text-xs text-gray-500">L{{ $r->likelihood }} × I{{ $r->impact }}</div></td>
                    <td>{{ $r->owner?->name ?? '—' }}</td>
                    <td @class(['whitespace-nowrap', 'font-medium text-red-700' => $r->isReviewDue()])>{{ $r->status->value === 'closed' ? '—' : $r->review_on?->format('j M Y') }}</td>
                    <td class="whitespace-nowrap"><span class="badge {{ $r->status->badgeClasses() }}">{{ $r->status->label() }}</span></td>
                </tr>
            @empty
                <tr><td colspan="7" class="py-6 text-center text-gray-500">No risks here.</td></tr>
            @endforelse
            </tbody>
        </table></div>
        <div class="px-4 py-3">{{ $risks->links() }}</div>
    </section>
</x-app-layout>
