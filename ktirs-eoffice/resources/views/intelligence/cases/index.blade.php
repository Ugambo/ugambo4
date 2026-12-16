<x-app-layout title="Intelligence cases">
    <x-slot name="header">Intelligence cases</x-slot>
    @include('intelligence.nav')

    @if($escalations->isNotEmpty())
        <section class="card mb-5 border-l-4 border-gold-400 p-4">
            <h2 class="font-semibold">Escalated to you</h2>
            <ul class="mt-2 divide-y divide-gray-100 text-sm">
                @foreach($escalations as $e)
                    <li class="flex flex-wrap items-center justify-between gap-2 py-2">
                        <a href="{{ route('intelligence.cases.show', $e->intelCase).'#escalations' }}" class="font-mono text-brand-800 hover:underline">{{ $e->intelCase->number }}</a>
                        <span class="text-gray-600">{{ $e->status === 'sent' ? 'Waiting for you to acknowledge, since '.$e->created_at->format('j M Y') : 'Acknowledged: record what was done' }}</span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    <form method="GET" class="mb-4 flex flex-wrap items-center gap-2">
        <label for="status" class="sr-only">Show</label>
        <select id="status" name="status" class="form-input w-auto" data-autosubmit>
            @foreach(['live' => 'Live cases', 'open' => 'Opened', 'investigating' => 'Under investigation', 'review' => 'For review', 'overdue' => 'Past target date', 'shelved' => 'Shelved', 'closed' => 'Closed', 'all' => 'All'] as $v => $l)<option value="{{ $v }}" @selected($status === $v)>{{ $l }}</option>@endforeach
        </select>
        <label for="kind" class="sr-only">Kind</label>
        <select id="kind" name="kind" class="form-input w-auto" data-autosubmit>
            <option value="">All kinds</option>
            @foreach($kinds as $v => $l)<option value="{{ $v }}" @selected(($filters['kind'] ?? '') === $v)>{{ $l }}</option>@endforeach
        </select>
        <label for="view" class="sr-only">Whose</label>
        <select id="view" name="view" class="form-input w-auto" data-autosubmit>
            <option value="all">All I may see</option>
            <option value="lead" @selected(($filters['view'] ?? '') === 'lead')>Cases I lead</option>
        </select>
        <label for="q" class="sr-only">Search</label>
        <input id="q" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Number, title, subject or TIN" class="form-input w-56">
        <button class="btn-secondary btn-sm">Find</button>
    </form>

    <div class="card overflow-x-auto">
        <table class="table">
            <thead><tr><th>Case</th><th>Subject</th><th>Marking</th><th>Lead</th><th>Target</th><th>Status</th></tr></thead>
            <tbody>
                @forelse($cases as $c)
                    <tr>
                        <td><a href="{{ route('intelligence.cases.show', $c) }}" class="font-medium text-brand-800 hover:underline">{{ $c->title }}</a>
                            <div class="font-mono text-xs text-gray-500">{{ $c->number }} · {{ $kinds[$c->kind] ?? $c->kind }}</div></td>
                        <td class="text-sm">{{ $c->subjectLine() }}</td>
                        <td><span class="badge {{ $c->classification->badgeClasses() }}">{{ $c->classification->label() }}</span></td>
                        <td class="text-sm">{{ $c->lead?->name ?? '–' }}</td>
                        <td @class(['text-sm', 'font-semibold text-red-700' => $c->isOverdue()])>{{ $c->target_on?->format('j M Y') ?? '–' }}</td>
                        <td class="whitespace-nowrap"><span class="badge {{ $c->status->badgeClasses() }}">{{ $c->status->label() }}</span>@if($c->outcome)<div class="text-xs text-gray-500">{{ $c->outcome->label() }}</div>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="py-8 text-center text-sm text-gray-500">No cases here.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $cases->links() }}</div>
</x-app-layout>
