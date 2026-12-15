<x-app-layout title="Directives">
    <x-slot name="header">Directives</x-slot>
    @include('directives.nav')

    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap gap-1 text-sm">
            @foreach(array_filter(['mine' => ['To me', $counts['mine']], 'given' => $canIssue ? ['Given', $counts['review'] ? $counts['review'].' to review' : null] : null, 'all' => auth()->user()->isEc() ? ['All', null] : null]) as $v => [$label, $n])
                <a href="{{ route('directives.index', ['view' => $v, 'status' => $status]) }}" @class(['rounded-full border px-3 py-1', 'border-brand-700 bg-brand-700 text-white' => $view === $v, 'border-gray-300' => $view !== $v])>{{ $label }}@if($n) <span class="ml-1 rounded-full bg-gold-400 px-1.5 text-xs text-brand-950">{{ $n }}</span>@endif</a>
            @endforeach
        </div>
        <form method="GET" class="flex flex-wrap items-center gap-2">
            <input type="hidden" name="view" value="{{ $view }}">
            <label for="status" class="sr-only">Show</label>
            <select id="status" name="status" class="form-input w-auto" data-autosubmit>
                @foreach(['open' => 'Open', 'overdue' => 'Overdue', 'review' => 'Reported done: to review', 'finished' => 'Finished'] as $v => $l)<option value="{{ $v }}" @selected($status === $v)>{{ $l }}</option>@endforeach
            </select>
            <label for="q" class="sr-only">Search</label>
            <input id="q" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Subject or number" class="form-input w-48">
            <button class="btn-secondary btn-sm">Show</button>
        </form>
    </div>

    <div class="card divide-y divide-gray-100">
        @forelse($directives as $d)
            @php $myPart = $d->assignments->first(fn ($a) => in_array($a->user_id, $ids, true)); $done = $d->assignments->filter(fn ($a) => $a->status->isFinished())->count(); @endphp
            <a href="{{ route('directives.show', $d) }}" class="block px-5 py-3 hover:bg-gray-50">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div class="min-w-0">
                        <span class="font-mono text-xs text-gray-500">{{ $d->number }}</span>
                        @if($d->urgency->value !== 'normal')<span class="badge {{ $d->urgency->badgeClasses() }}">{{ $d->urgency->label() }}</span>@endif
                        <div class="font-semibold text-gray-900">{{ $d->subject }}</div>
                        <div class="text-xs text-gray-500">From {{ $d->issuer->name }} · to {{ $d->assignments->map(fn ($a) => $a->user->name)->take(4)->join(', ') }}@if($d->assignments->count() > 4) and {{ $d->assignments->count() - 4 }} more @endif</div>
                    </div>
                    <div class="text-right text-xs">
                        <span class="badge {{ $d->status->badgeClasses() }}">{{ $d->status->label() }}</span>
                        <div @class(['mt-1', 'font-semibold text-red-700' => $d->isOverdue(), 'text-gray-500' => ! $d->isOverdue()])>Due {{ $d->due_on->format('j M Y') }}</div>
                        @if($myPart && $view === 'mine')<div class="mt-1"><span class="badge {{ $myPart->status->badgeClasses() }}">{{ $myPart->status->label() }}</span></div>
                        @else<div class="mt-1 text-gray-500">{{ $done }}/{{ $d->assignments->count() }} done</div>@endif
                    </div>
                </div>
            </a>
        @empty
            <p class="px-5 py-6 text-center text-sm text-gray-500">No directives here.</p>
        @endforelse
    </div>
    <div class="mt-4">{{ $directives->links() }}</div>
</x-app-layout>
