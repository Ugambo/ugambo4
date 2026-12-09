<x-app-layout :title="'Audit programme '.$programme->year">
    <x-slot name="header">{{ $programme->title }}</x-slot>
    @include('internal-audit.partials.nav')

    <div class="mb-4 flex flex-wrap items-center gap-2">
        <span class="text-sm font-semibold text-gray-700">{{ $programme->year }}</span>
        <span class="badge {{ $programme->status->badgeClasses() }}">{{ $programme->status->label() }}</span>
        @if($programme->approved_at)<span class="text-sm text-gray-600">Approved by {{ $programme->approver?->name }} on {{ $programme->approved_at->format('j M Y') }}</span>@endif
        <a href="{{ route('internal-audit.programmes.pdf', $programme) }}" class="btn-secondary btn-sm ml-auto"><x-icon name="document" class="h-4 w-4" /> Print the programme</a>
        @if($manager)<a href="{{ route('internal-audit.engagements.create', ['programme' => $programme->id]) }}" class="btn-primary btn-sm"><x-icon name="plus" class="h-4 w-4" /> Add an audit</a>@endif
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            @if($programme->notes)<section class="card card-body whitespace-pre-line text-sm">{{ $programme->notes }}</section>@endif
            @forelse($byQuarter->sortKeys() as $quarter => $list)
                <section class="card">
                    <div class="card-header"><h2 class="font-semibold">{{ $quarter }}</h2><span class="text-sm text-gray-500">{{ $list->count() }} {{ \Illuminate\Support\Str::plural('audit', $list->count()) }}</span></div>
                    <div class="overflow-x-auto"><table class="table">
                        <thead><tr><th>Audit</th><th>Unit</th><th>When</th><th>Lead</th><th>Status</th></tr></thead>
                        <tbody>
                        @foreach($list->sortBy(fn ($e) => $e->starts_on?->timestamp ?? PHP_INT_MAX) as $e)
                            <tr>
                                <td class="min-w-48"><a href="{{ route('internal-audit.engagements.show', $e) }}" class="text-brand-700 hover:underline">{{ $e->title }}</a><div class="font-mono text-xs text-gray-500">{{ $e->number }} · {{ $e->kind->label() }}</div></td>
                                <td class="min-w-40">{{ $e->directorate?->name }}</td>
                                <td class="whitespace-nowrap">{{ $e->periodLabel() }}</td>
                                <td>{{ $e->lead?->name ?? '—' }}</td>
                                <td class="whitespace-nowrap"><span class="badge {{ $e->status->badgeClasses() }}">{{ $e->status->label() }}</span>@if($e->isLate())<div><span class="badge bg-red-100 text-red-800">Late</span></div>@endif</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table></div>
                </section>
            @empty
                <section class="card card-body text-sm text-gray-500">No audits in this programme yet.@if($manager) Add the audits planned for each unit, then submit the programme.@endif</section>
            @endforelse
            @include('internal-audit.partials.trail', ['events' => $programme->events])
        </div>

        <aside class="order-first min-w-0 space-y-4 lg:order-none">
            @if($manager && $programme->status->value === 'draft')
                <form method="POST" action="{{ route('internal-audit.programmes.submit', $programme) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Submit for approval</p>
                    <p class="text-gray-600">The Executive Chairman approves the programme, or returns it with a note.</p>
                    <button class="btn-primary btn-sm">Submit to the Executive Chairman</button>
                </form>
            @endif
            @if($isEc && $programme->status->value === 'submitted')
                <form method="POST" action="{{ route('internal-audit.programmes.decide', $programme) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Your decision</p>
                    <textarea name="note" rows="3" maxlength="2000" placeholder="Note (needed if you return it)" aria-label="Note" class="form-input">{{ old('note') }}</textarea>
                    @error('note')<p class="form-error">{{ $message }}</p>@enderror
                    <div class="flex flex-wrap gap-2">
                        <button name="decision" value="approve" class="btn-primary btn-sm">Approve</button>
                        <button name="decision" value="return" class="btn-secondary btn-sm">Return for changes</button>
                    </div>
                </form>
            @elseif($programme->status->value === 'submitted')
                <section class="card card-body text-sm text-gray-600">With the Executive Chairman for approval since {{ $programme->submitted_at?->format('j M Y') }}.</section>
            @endif
            <section class="card card-body text-sm">
                <dl class="space-y-1">
                    @foreach(\App\Enums\EngagementStatus::cases() as $s)
                        <div class="flex justify-between gap-3"><dt class="text-gray-500">{{ $s->label() }}</dt><dd class="tabular-nums">{{ $programme->engagements->where('status', $s)->count() }}</dd></div>
                    @endforeach
                </dl>
            </section>
        </aside>
    </div>
</x-app-layout>
