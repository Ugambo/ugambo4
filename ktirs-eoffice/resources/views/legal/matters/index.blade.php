<x-app-layout title="Legal matters">
    <x-slot name="header">Legal matters</x-slot>
    @include('legal.partials.nav')

    @if($referrals)
        <div class="mb-4 rounded-md border border-gold-200 bg-gold-50 px-4 py-3 text-sm text-gold-900">
            {{ $referrals }} case(s) referred by Tax Audit wait for a matter. <a href="{{ route('legal.referrals') }}" class="font-medium underline">Show them</a>
        </div>
    @endif
    @if($unrecorded && $filters['status'] !== 'unrecorded')
        <div class="mb-4 rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
            {{ $unrecorded }} matter(s) have a past sitting with nothing recorded. <a href="{{ route('legal.matters.index', ['status' => 'unrecorded']) }}" class="font-medium underline">Show them</a>
        </div>
    @endif

    <form method="GET" class="card mb-4 grid grid-cols-2 gap-3 p-4 [&>*]:min-w-0 lg:grid-cols-6">
        <div class="col-span-2"><label for="q" class="form-label">Search</label><input id="q" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Number, title, party, suit number or TIN" class="form-input"></div>
        <div><label for="status" class="form-label">Show</label>
            <select id="status" name="status" class="form-input">
                @if($officer)<option value="mine" @selected($filters['status'] === 'mine')>My matters</option>@endif
                <option value="open" @selected($filters['status'] === 'open')>All open</option>
                <option value="week" @selected($filters['status'] === 'week')>In court in the next 7 days</option>
                <option value="nodate" @selected($filters['status'] === 'nodate')>In court with no date</option>
                <option value="unrecorded" @selected($filters['status'] === 'unrecorded')>Past sitting not recorded</option>
                @foreach($statuses as $v => $l)<option value="{{ $v }}" @selected($filters['status'] === $v)>{{ $l }}</option>@endforeach
                <option value="all" @selected($filters['status'] === 'all')>All</option></select></div>
        <div><label for="kind" class="form-label">Kind</label>
            <select id="kind" name="kind" class="form-input"><option value="">Any</option>@foreach($kinds as $v => $l)<option value="{{ $v }}" @selected(($filters['kind'] ?? '') === $v)>{{ $l }}</option>@endforeach</select></div>
        <div class="col-span-2 flex flex-wrap items-end gap-2">
            <button class="btn-secondary">Show</button>
            @if($officer)<a href="{{ route('legal.matters.create') }}" class="btn-primary whitespace-nowrap"><x-icon name="plus" class="h-4 w-4" /> Open a matter</a>@endif
        </div>
    </form>

    <section class="card">
        <div class="overflow-x-auto"><table class="table">
            <thead><tr><th>Matter</th><th>Title</th><th>Court</th><th>Counsel</th><th>Next date</th><th>Status</th></tr></thead>
            <tbody>
            @forelse($matters as $m)
                <tr>
                    <td class="whitespace-nowrap"><a href="{{ route('legal.matters.show', $m) }}" class="font-mono text-xs text-brand-700 hover:underline">{{ $m->number }}</a><div class="text-xs text-gray-500">{{ $m->kind->short() }}</div></td>
                    <td class="min-w-48">{{ $m->title }}@if($m->amount_claimed !== null)<div class="text-xs text-gray-500">₦{{ number_format((float) $m->amount_claimed, 2) }} claimed</div>@endif</td>
                    <td class="min-w-40 text-sm">{{ $m->court }}@if($m->suit_number)<div class="text-xs text-gray-500">{{ $m->suit_number }}</div>@endif</td>
                    <td>{{ $m->counsel?->name ?? '—' }}</td>
                    <td class="whitespace-nowrap">@if($m->next_hearing_on)<span @class(['font-medium text-gold-800' => $m->next_hearing_on->lte(today()->addDays(7))])>{{ $m->next_hearing_on->format('D j M Y') }}</span>
                        @elseif(in_array($m->status->value, ['in_court', 'appeal'], true))<span class="text-xs font-medium text-red-700">No date</span>@else — @endif</td>
                    <td class="whitespace-nowrap"><span class="badge {{ $m->status->badgeClasses() }}">{{ $m->status->label() }}</span>
                        @if($m->outcome)<div class="mt-1 text-xs text-gray-500">{{ $m->outcome->label() }}</div>@endif</td>
                </tr>
            @empty
                <tr><td colspan="6" class="py-6 text-center text-gray-500">No matters here.</td></tr>
            @endforelse
            </tbody>
        </table></div>
        <div class="px-4 py-3">{{ $matters->links() }}</div>
    </section>
</x-app-layout>
