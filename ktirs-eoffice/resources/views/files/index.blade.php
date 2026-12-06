<x-app-layout title="Files">
    <x-slot name="header">File registry</x-slot>

    <div class="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
        @foreach([
            ['Files with me', $stats['with_me'], 'border-brand-600', ['mine' => 'with_me']],
            ['Requests for me to decide', $stats['decide'], 'border-gold-500', ['mine' => 'custody']],
            ['Files out with officers', $stats['out'], 'border-sky-500', ['where' => 'out']],
            ['Overdue for return', $stats['overdue'], 'border-red-500', ['where' => 'overdue']],
        ] as [$label, $value, $border, $query])
            <a href="{{ route('files.index', $query) }}" class="card border-l-4 {{ $border }} p-4 hover:bg-gray-50">
                <p class="text-2xl font-bold text-gray-900">{{ number_format($value) }}</p>
                <p class="text-sm text-gray-600">{{ $label }}</p>
            </a>
        @endforeach
    </div>

    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-gray-600">Each file shows its full history like the physical jacket. {{ number_format($files->total()) }} {{ Str::plural('file', $files->total()) }} match.</p>
        <div class="flex gap-2">
            <a href="{{ request()->fullUrlWithQuery(['export' => 'csv']) }}" class="btn-secondary">Export CSV</a>
            @if($canCreate)<a href="{{ route('files.create') }}" class="btn-primary"><x-icon name="plus" class="h-4 w-4" /> Open a file</a>@endif
        </div>
    </div>

    <form method="GET" class="card mb-4 grid grid-cols-2 gap-3 p-4 lg:grid-cols-7">
        <div class="col-span-2">
            <label for="q" class="form-label">Search</label>
            <input id="q" name="q" value="{{ $filters['q'] ?? '' }}" class="form-input" placeholder="File no., title, tag, paper reference">
        </div>
        <div>
            <label for="category" class="form-label">Kind</label>
            <select id="category" name="category" class="form-input">
                <option value="">All</option>
                @foreach(\App\Enums\FileCategory::options() as $v => $l)<option value="{{ $v }}" @selected(($filters['category'] ?? '') === $v)>{{ $l }}</option>@endforeach
            </select>
        </div>
        <div>
            <label for="classification" class="form-label">Classification</label>
            <select id="classification" name="classification" class="form-input">
                <option value="">All</option>
                @foreach(\App\Enums\FileClassification::options() as $v => $l)<option value="{{ $v }}" @selected(($filters['classification'] ?? '') === $v)>{{ $l }}</option>@endforeach
            </select>
        </div>
        <div>
            <label for="directorate" class="form-label">Directorate</label>
            <select id="directorate" name="directorate" class="form-input">
                <option value="">All</option>
                <option value="none" @selected(($filters['directorate'] ?? '') === 'none')>Office of the EC</option>
                @foreach($directorates as $d)<option value="{{ $d->id }}" @selected(($filters['directorate'] ?? '') == $d->id)>{{ $d->abbreviation }}</option>@endforeach
            </select>
        </div>
        <div>
            <label for="where" class="form-label">Where</label>
            <select id="where" name="where" class="form-input">
                <option value="">Anywhere</option>
                @foreach(['in' => 'With custodian', 'out' => 'Out with an officer', 'overdue' => 'Overdue for return'] as $v => $l)<option value="{{ $v }}" @selected(($filters['where'] ?? '') === $v)>{{ $l }}</option>@endforeach
            </select>
        </div>
        <div>
            <label for="status" class="form-label">Status</label>
            <select id="status" name="status" class="form-input">
                <option value="">Open and closed</option>
                <option value="open" @selected(($filters['status'] ?? '') === 'open')>Open</option>
                <option value="closed" @selected(($filters['status'] ?? '') === 'closed')>Closed</option>
            </select>
        </div>
        @if(! empty($filters['mine']))<input type="hidden" name="mine" value="{{ $filters['mine'] }}">@endif
        <div class="col-span-2 flex flex-wrap items-end gap-2 lg:col-span-7">
            <button class="btn-primary">Filter</button>
            <a href="{{ route('files.index') }}" class="btn-secondary">Clear</a>
            @if(($filters['mine'] ?? null) === 'with_me')<span class="badge bg-brand-50 text-brand-800">Showing files with me</span>@endif
            @if(($filters['mine'] ?? null) === 'custody')<span class="badge bg-brand-50 text-brand-800">Showing files in my custody</span>@endif
        </div>
    </form>

    @if($papers->isNotEmpty())
        <section class="card mb-4">
            <div class="card-header"><h2 class="font-semibold">Papers in files matching “{{ $filters['q'] }}”</h2></div>
            <ul class="divide-y divide-gray-100">
                @foreach($papers as $p)
                    <li class="flex flex-wrap items-baseline gap-x-3 gap-y-1 px-4 py-2 text-sm">
                        <a href="{{ route('files.show', $p->file) }}#folio-{{ $p->folio }}" class="font-medium text-brand-800 hover:underline">{{ $p->title }}</a>
                        @if($p->reference)<span class="font-mono text-xs text-gray-500">{{ $p->reference }}</span>@endif
                        <span class="text-xs text-gray-500">{{ $p->file->file_number }}, folio {{ $p->folio }}@if($p->item_date) · {{ $p->item_date->format('j M Y') }}@endif</span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    <div class="card overflow-x-auto">
        <table class="table">
            <thead><tr><th>File number</th><th>Title</th><th class="hidden md:table-cell">Owner</th><th>Where it is</th><th class="hidden text-right lg:table-cell">Folios</th></tr></thead>
            <tbody>
            @forelse($files as $f)
                <tr>
                    <td class="whitespace-nowrap">
                        <a href="{{ route('files.show', $f) }}" class="font-mono text-xs font-semibold text-brand-800 hover:underline">{{ $f->file_number }}</a>
                        <div class="mt-0.5 flex flex-wrap gap-1">
                            <span class="badge {{ $f->classification->badgeClasses() }}">{{ $f->classification->label() }}</span>
                            @if($f->isClosed())<span class="badge bg-gray-200 text-gray-700">Closed</span>@endif
                        </div>
                    </td>
                    <td>
                        <a href="{{ route('files.show', $f) }}" class="font-medium text-gray-900 hover:underline">{{ $f->title }}</a>
                        <div class="text-xs text-gray-500">{{ $f->category->label() }}@if($f->tags) · {{ $f->tagLine() }}@endif</div>
                    </td>
                    <td class="hidden text-sm md:table-cell">{{ $f->directorate?->abbreviation ?? 'Office of the EC' }}@if($f->department)<div class="text-xs text-gray-500">{{ $f->department->name }}</div>@endif</td>
                    <td class="text-sm">
                        @if($f->holder)
                            {{ $f->holder->name }}
                            <div @class(['text-xs', 'font-semibold text-red-700' => $f->isOverdue(), 'text-gray-500' => ! $f->isOverdue()])>
                                Due back {{ $f->due_back_on?->format('j M') }}@if($f->isOverdue()) · overdue @endif
                            </div>
                        @else
                            {{ $f->custodian?->name }}<div class="text-xs text-gray-500">Custodian{{ $f->location ? " · ".$f->location : "" }}</div>
                        @endif
                    </td>
                    <td class="hidden text-right text-sm text-gray-600 lg:table-cell">{{ $f->items_count }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="py-8 text-center text-gray-500">No files match.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $files->links() }}</div>
</x-app-layout>
