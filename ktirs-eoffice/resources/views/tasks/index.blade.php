<x-app-layout title="Tasks">
    <x-slot name="header">Tasks</x-slot>
    @include('directives.nav')

    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap gap-1 text-sm">
            @foreach(array_filter(['mine' => ['My tasks', $counts['mine']], 'given' => ['Given by me', $counts['review'] ? $counts['review'].' to review' : null], 'team' => $heads ? ['My team', null] : null]) as $v => [$label, $n])
                <a href="{{ route('tasks.index', ['view' => $v, 'layout' => $layout]) }}" @class(['rounded-full border px-3 py-1', 'border-brand-700 bg-brand-700 text-white' => $view === $v, 'border-gray-300' => $view !== $v])>{{ $label }}@if($n) <span class="ml-1 rounded-full bg-gold-400 px-1.5 text-xs text-brand-950">{{ $n }}</span>@endif</a>
            @endforeach
        </div>
        <form method="GET" class="flex flex-wrap items-center gap-2">
            <input type="hidden" name="view" value="{{ $view }}">
            <input type="hidden" name="layout" value="{{ $layout }}">
            @if($layout === 'list')
                <label for="status" class="sr-only">Show</label>
                <select id="status" name="status" class="form-input w-auto" data-autosubmit>
                    @foreach(['open' => 'Open', 'overdue' => 'Overdue', 'review' => 'For review', 'done' => 'Done', 'cancelled' => 'Cancelled', 'all' => 'All'] as $v => $l)<option value="{{ $v }}" @selected($status === $v)>{{ $l }}</option>@endforeach
                </select>
            @endif
            <label for="q" class="sr-only">Search</label>
            <input id="q" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Title or number" class="form-input w-44">
            <button class="btn-secondary btn-sm">Find</button>
            <span class="ml-2 inline-flex overflow-hidden rounded-md border border-gray-300 text-xs">
                <a href="{{ route('tasks.index', ['view' => $view, 'layout' => 'board']) }}" @class(['px-3 py-1.5', 'bg-brand-700 text-white' => $layout === 'board'])>Board</a>
                <a href="{{ route('tasks.index', ['view' => $view, 'layout' => 'list']) }}" @class(['px-3 py-1.5', 'bg-brand-700 text-white' => $layout === 'list'])>List</a>
            </span>
        </form>
    </div>

    @if($layout === 'board')
        <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-4">
            @foreach($columns as $value => $tasks)
                @php $st = \App\Enums\TaskStatus::from($value); @endphp
                <section class="rounded-lg bg-gray-100 p-3" aria-label="{{ $st->label() }}">
                    <h2 class="mb-2 flex items-center justify-between text-sm font-semibold text-gray-700">{{ $st->label() }} <span class="rounded-full bg-white px-2 text-xs text-gray-500">{{ $tasks->count() }}</span></h2>
                    <div class="space-y-2">
                        @forelse($tasks as $t)
                            @include('tasks.partials.card', ['t' => $t])
                        @empty
                            <p class="py-4 text-center text-xs text-gray-400">Nothing</p>
                        @endforelse
                    </div>
                    @if($st === \App\Enums\TaskStatus::Done)<p class="mt-2 text-center text-xs text-gray-500">Last 14 days. <a class="text-brand-700 hover:underline" href="{{ route('tasks.index', ['view' => $view, 'layout' => 'list', 'status' => 'done']) }}">All done</a></p>@endif
                </section>
            @endforeach
        </div>
    @else
        <div class="card overflow-x-auto">
            <table class="table">
                <thead><tr><th>Task</th><th>{{ $view === 'mine' ? 'From' : 'Officer' }}</th><th>Due</th><th>Status</th><th class="text-right">Progress</th></tr></thead>
                <tbody>
                    @forelse($list as $t)
                        <tr>
                            <td><a href="{{ route('tasks.show', $t) }}" class="font-medium text-brand-800 hover:underline">{{ $t->title }}</a><div class="font-mono text-xs text-gray-500">{{ $t->number }}</div></td>
                            <td class="text-sm">{{ $t->isPersonal() ? 'My own' : ($view === 'mine' ? $t->assigner->name : $t->assignee->name) }}</td>
                            <td @class(['text-sm', 'font-semibold text-red-700' => $t->isOverdue()])>{{ $t->due_on?->format('j M Y') ?? '–' }}</td>
                            <td><span class="badge {{ $t->status->badgeClasses() }}">{{ $t->status->label() }}</span></td>
                            <td class="text-right text-sm">{{ $t->status->value === 'done' ? 100 : $t->progress }}%</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="py-6 text-center text-gray-500">No tasks here.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $list->links() }}</div>
    @endif
</x-app-layout>
