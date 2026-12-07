<x-app-layout title="Service desk">
    <x-slot name="header">{{ $module ? 'Service desk' : 'Taxpayer cases referred to me' }}</x-slot>
    @if($module)@include('taxpayer-service.partials.nav')@endif

    <form method="GET" class="card mb-4 grid grid-cols-2 gap-3 p-4 [&>*]:min-w-0 lg:grid-cols-6">
        <div class="col-span-2"><label for="q" class="form-label">Search</label><input id="q" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Number, name, TIN, phone or subject" class="form-input"></div>
        <div><label for="status" class="form-label">Show</label>
            <select id="status" name="status" class="form-input">
                @foreach(['open' => 'Open', 'mine' => 'Open, with me', 'overdue' => 'Overdue', 'all' => 'All'] as $v => $l)<option value="{{ $v }}" @selected($filters['status'] === $v)>{{ $l }}</option>@endforeach
                @foreach($statuses as $v => $l)<option value="{{ $v }}" @selected($filters['status'] === $v)>{{ $l }}</option>@endforeach</select></div>
        <div><label for="category" class="form-label">About</label>
            <select id="category" name="category" class="form-input"><option value="">Anything</option>
                @foreach($categories as $v => $l)<option value="{{ $v }}" @selected(($filters['category'] ?? '') === $v)>{{ $l }}</option>@endforeach</select></div>
        @if($module)
            <div><label for="office" class="form-label">Office</label>
                <select id="office" name="office" class="form-input"><option value="">All</option>
                    @if($seesHq)<option value="hq" @selected($filters['office'] === 'hq')>Taxpayer Service (HQ)</option>@endif
                    @foreach($offices as $o)<option value="{{ $o->id }}" @selected((string) $filters['office'] === (string) $o->id)>{{ $o->name }}</option>@endforeach</select></div>
        @endif
        <div class="col-span-2 flex flex-wrap items-end gap-2 lg:col-span-1">
            <button class="btn-secondary">Show</button>
            @if($canAdd)<a href="{{ route('taxpayer-service.cases.create') }}" class="btn-primary whitespace-nowrap"><x-icon name="plus" class="h-4 w-4" /> New case</a>@endif
        </div>
    </form>

    <section class="card">
        <div class="overflow-x-auto"><table class="table">
            <thead><tr><th>Case</th><th>From</th><th>About</th><th>Office · with</th><th>Due</th><th>Status</th></tr></thead>
            <tbody>
            @forelse($cases as $c)
                <tr>
                    <td class="whitespace-nowrap"><a href="{{ route('taxpayer-service.cases.show', $c) }}" class="font-mono text-xs text-brand-700 hover:underline">{{ $c->number }}</a>
                        <div class="text-xs text-gray-500">{{ $c->received_at->format('j M Y, H:i') }}</div></td>
                    <td>{{ $c->contact_name }}@if($c->tin)<div class="text-xs text-gray-500">{{ $c->tin }}</div>@endif</td>
                    <td class="min-w-48">{{ $c->subject }}<div class="text-xs text-gray-500">{{ $c->category->label() }}@if($c->urgent) · <span class="font-medium text-red-700">urgent</span>@endif</div></td>
                    <td>{{ $c->officeName() }}<div class="text-xs text-gray-500">{{ $c->assignee?->name ?? '—' }}</div></td>
                    <td class="whitespace-nowrap @if($c->isOverdue()) font-medium text-red-700 @endif">{{ $c->due_on->format('j M Y') }}@if($c->isOverdue())<div class="text-xs">overdue</div>@endif</td>
                    <td class="whitespace-nowrap"><span class="badge {{ $c->status->badgeClasses() }}">{{ $c->status->label() }}</span></td>
                </tr>
            @empty
                <tr><td colspan="6" class="py-6 text-center text-gray-500">No cases match.</td></tr>
            @endforelse
            </tbody>
        </table></div>
        <div class="px-4 py-3">{{ $cases->links() }}</div>
    </section>
</x-app-layout>
