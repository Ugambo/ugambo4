<x-app-layout title="Intelligence report">
    <x-slot name="header">Intelligence &amp; Investigation: {{ $year }}</x-slot>
    @include('intelligence.nav')

    <form method="GET" class="mb-4 flex items-center gap-2">
        <label for="year" class="sr-only">Year</label>
        <select id="year" name="year" class="form-input w-auto" data-autosubmit>@foreach(range(now()->year, now()->year - 5) as $y)<option value="{{ $y }}" @selected($year === $y)>{{ $y }}</option>@endforeach</select>
    </form>

    <div class="mb-6 grid grid-cols-2 gap-4 md:grid-cols-4">
        <div class="card p-4"><p class="text-xs uppercase text-gray-500">Cases opened</p><p class="text-2xl font-semibold">{{ $total }}</p></div>
        <div class="card p-4"><p class="text-xs uppercase text-gray-500">Live now</p><p class="text-2xl font-semibold">{{ array_sum($ageing) }}</p></div>
        <div class="card p-4"><p class="text-xs uppercase text-gray-500">Past target date</p><p @class(['text-2xl font-semibold', 'text-red-700' => $overdue])>{{ $overdue }}</p></div>
        <div class="card p-4"><p class="text-xs uppercase text-gray-500">Information waiting</p><p class="text-2xl font-semibold">{{ $tips['Waiting'] }}</p></div>
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        @foreach(['Cases opened in '.$year.', by where they are now' => $byStatus, 'By kind' => $byKind, 'Closed in '.$year.', by outcome' => $byOutcome, 'Live cases by age' => collect($ageing), 'Information' => collect($tips)] as $title => $rows)
            <section class="card">
                <div class="card-header"><h2 class="font-semibold">{{ $title }}</h2></div>
                <table class="table"><tbody>
                    @forelse($rows as $label => $n)<tr><td class="text-sm">{{ $title === 'By kind' ? (\App\Services\Intel\IntelService::KINDS[$label] ?? $label) : $label }}</td><td class="text-right text-sm font-semibold">{{ $n }}</td></tr>@empty<tr><td class="text-sm text-gray-500">None</td></tr>@endforelse
                </tbody></table>
            </section>
        @endforeach
        <section class="card">
            <div class="card-header"><h2 class="font-semibold">Escalations waiting</h2></div>
            <ul class="divide-y divide-gray-100 text-sm">
                @forelse($escalations as $e)
                    <li class="px-5 py-2"><a href="{{ route('intelligence.cases.show', $e->intelCase).'#escalations' }}" class="font-mono text-brand-800 hover:underline">{{ $e->intelCase->number }}</a> to {{ $e->toName() }}<div class="text-xs text-gray-500">{{ \App\Models\IntelEscalation::STATUSES[$e->status] }} · since {{ $e->created_at->format('j M Y') }}</div></li>
                @empty
                    <li class="px-5 py-3 text-gray-500">None.</li>
                @endforelse
            </ul>
        </section>
    </div>
</x-app-layout>
