<x-app-layout :title="$title">
    <x-slot name="header">{{ $title }}</x-slot>

    @php $filtered = collect($filters)->filter()->isNotEmpty(); @endphp

    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-gray-600">{{ $intro }}</p>
        <a href="{{ route('documents.create') }}" class="btn-primary"><x-icon name="pencil" class="h-4 w-4" /> New</a>
    </div>

    <details class="card mb-4" @if($filtered) open @endif>
        <summary class="cursor-pointer select-none px-4 py-3 text-sm font-medium text-gray-700">Search and filter @if($filtered)<span class="badge ml-1 bg-brand-100 text-brand-800">On</span>@endif</summary>
        <form method="GET" class="grid grid-cols-1 gap-3 border-t border-gray-100 p-4 sm:grid-cols-2 lg:grid-cols-4">
            <div class="sm:col-span-2">
                <label for="q" class="form-label">Reference or subject</label>
                <input id="q" name="q" value="{{ $filters['q'] ?? '' }}" class="form-input" placeholder="e.g. KTIRS/DIRA/MEMO or 'training'">
            </div>
            <div>
                <label for="type" class="form-label">Type</label>
                <select id="type" name="type" class="form-input">
                    <option value="">All types</option>
                    @foreach(\App\Enums\DocumentType::options() as $v => $l)<option value="{{ $v }}" @selected(($filters['type'] ?? '') === $v)>{{ $l }}</option>@endforeach
                </select>
            </div>
            @if($mode !== 'inbox' && $mode !== 'drafts')
                <div>
                    <label for="status" class="form-label">Status</label>
                    <select id="status" name="status" class="form-input">
                        <option value="">Any status</option>
                        @foreach(\App\Enums\DocumentStatus::options() as $v => $l)@if($v !== 'draft')<option value="{{ $v }}" @selected(($filters['status'] ?? '') === $v)>{{ $l }}</option>@endif @endforeach
                    </select>
                </div>
            @endif
            <div>
                <label for="urgency" class="form-label">Urgency</label>
                <select id="urgency" name="urgency" class="form-input">
                    <option value="">Any</option>
                    @foreach(\App\Enums\Urgency::options() as $v => $l)<option value="{{ $v }}" @selected(($filters['urgency'] ?? '') === $v)>{{ $l }}</option>@endforeach
                </select>
            </div>
            <div>
                <label for="sender" class="form-label">Author (name or staff ID)</label>
                <input id="sender" name="sender" value="{{ $filters['sender'] ?? '' }}" class="form-input">
            </div>
            @if($directorates)
                <div>
                    <label for="directorate" class="form-label">Directorate</label>
                    <select id="directorate" name="directorate" class="form-input">
                        <option value="">All</option>
                        @foreach($directorates as $d)<option value="{{ $d->id }}" @selected(($filters['directorate'] ?? '') == $d->id)>{{ $d->name }}</option>@endforeach
                    </select>
                </div>
                <div>
                    <label for="department" class="form-label">Department / unit</label>
                    <select id="department" name="department" class="form-input">
                        <option value="">All</option>
                        @foreach($departments as $dp)<option value="{{ $dp->id }}" @selected(($filters['department'] ?? '') == $dp->id)>{{ $dp->name }}</option>@endforeach
                    </select>
                </div>
            @endif
            <div><label for="from" class="form-label">Sent from</label><input id="from" type="date" name="from" value="{{ $filters['from'] ?? '' }}" class="form-input"></div>
            <div><label for="to" class="form-label">Sent to</label><input id="to" type="date" name="to" value="{{ $filters['to'] ?? '' }}" class="form-input"></div>
            <div class="flex items-end gap-2 sm:col-span-2 lg:col-span-4">
                <button class="btn-primary">Apply</button>
                <a href="{{ url()->current() }}" class="btn-secondary">Clear</a>
            </div>
        </form>
    </details>

    <div class="space-y-2">
        @forelse($documents as $document)
            <x-doc.card :document="$document" :mode="$mode" :sla="$sla" />
        @empty
            <div class="card p-8 text-center text-sm text-gray-500">
                @if($filtered) Nothing matches these filters.
                @elseif($mode === 'inbox') Nothing is waiting for you. 🎉
                @else Nothing here yet.
                @endif
            </div>
        @endforelse
    </div>

    <div class="mt-4">{{ $documents->links() }}</div>
</x-app-layout>
