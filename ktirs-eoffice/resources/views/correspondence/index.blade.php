@php $owed = $direction === \App\Models\ReplyTracker::OWED; @endphp
<x-app-layout :title="$owed ? 'Replies we owe' : 'Replies we await'">
    <x-slot name="header">Correspondence</x-slot>
    @include('correspondence.partials.nav')

    <p class="mb-4 text-sm text-gray-600">
        @if($owed)
            Letters received that need a reply by a date. {{ $runs ? 'Start following one up from the letter\'s page (Does it need a reply?).' : 'These are the replies you have been asked to prepare.' }}
        @else
            Letters we sent where we expect an answer. {{ $runs ? 'Start waiting for one from our letter\'s page (Do we expect a reply?).' : 'These are the replies you have been asked to follow up.' }}
        @endif
        <span class="font-medium text-gray-800">{{ $counts['open'] }} open, {{ $counts['overdue'] }} overdue.</span>
    </p>

    <form method="GET" class="card mb-4 grid grid-cols-2 gap-3 p-4 [&>*]:min-w-0 lg:grid-cols-6">
        <input type="hidden" name="direction" value="{{ $direction }}">
        <div class="col-span-2"><label for="q" class="form-label">Search</label><input id="q" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Subject, reference, sender or their reference" class="form-input"></div>
        <div><label for="status" class="form-label">Show</label>
            <select id="status" name="status" class="form-input">
                @foreach($statuses as $v => $l)<option value="{{ $v }}" @selected($status === $v)>{{ $l }}</option>@endforeach
            </select></div>
        @if($offices->isNotEmpty())
            <div><label for="office" class="form-label">Office</label>
                <select id="office" name="office" class="form-input"><option value="">All</option>@foreach($offices as $id => $label)<option value="{{ $id }}" @selected((int) ($filters['office'] ?? 0) === $id)>{{ $label }}</option>@endforeach</select></div>
        @endif
        @if($runs)
            <div class="flex items-end"><label class="flex items-center gap-2 text-sm"><input type="checkbox" name="mine" value="1" @checked($mine) class="rounded border-gray-300"> Only mine</label></div>
        @endif
        <div class="flex items-end"><button class="btn-secondary">Show</button></div>
    </form>

    <section class="card">
        <div class="overflow-x-auto"><table class="table">
            <thead><tr><th>Letter</th><th>{{ $owed ? 'From' : 'To' }}</th><th>{{ $owed ? 'Received' : 'Sent' }}</th><th>{{ $owed ? 'Prepared by' : 'Followed up by' }}</th>@if($offices->isNotEmpty())<th>Office</th>@endif<th>State</th></tr></thead>
            <tbody>
            @forelse($trackers as $t)
                <tr>
                    <td class="min-w-56"><a href="{{ route('documents.show', $t->document) }}#reply" class="font-medium text-brand-700 hover:underline">{{ \Illuminate\Support\Str::limit($t->document->subject, 90) }}</a>
                        <div class="font-mono text-xs text-gray-500">{{ $t->document->reference }}@if($t->document->external_reference) · their ref. {{ $t->document->external_reference }}@endif</div></td>
                    <td class="min-w-40">{{ $t->party() }}</td>
                    <td class="whitespace-nowrap">{{ $t->startedOn()?->format('j M Y') ?? '—' }}</td>
                    <td class="min-w-32">{{ $t->officer?->name ?? '—' }}@if($t->chases)<div class="text-xs text-gray-500">{{ $owed ? 'Chased' : 'Reminded' }} {{ $t->chases }}×</div>@endif</td>
                    @if($offices->isNotEmpty())<td class="min-w-40 text-xs">{{ \App\Support\Office::label($t->office) }}</td>@endif
                    <td class="whitespace-nowrap"><span class="badge {{ $t->stateClasses() }}">{{ $t->stateLabel() }}</span>
                        @if($t->answer)<div class="font-mono text-xs text-gray-500">{{ $t->answer->reference }}</div>@endif</td>
                </tr>
            @empty
                <tr><td colspan="6" class="py-6 text-center text-gray-500">Nothing here.</td></tr>
            @endforelse
            </tbody>
        </table></div>
        <div class="px-4 py-3">{{ $trackers->links() }}</div>
    </section>
</x-app-layout>
