<x-app-layout title="Dispatch">
    <x-slot name="header">Outgoing dispatch register</x-slot>

    <div class="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
        @foreach(\App\Enums\DispatchStatus::cases() as $st)
            <a href="{{ route('dispatch.index', ['status' => $st->value]) }}" class="card border-l-4 p-4 hover:bg-gray-50 {{ ['pending' => 'border-gold-500', 'dispatched' => 'border-sky-500', 'delivered' => 'border-brand-600', 'returned' => 'border-red-500'][$st->value] }}">
                <p class="text-2xl font-bold text-gray-900">{{ number_format($counts[$st->value] ?? 0) }}</p>
                <p class="text-sm text-gray-600">{{ $st->label() }}</p>
            </a>
        @endforeach
    </div>

    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-gray-600">Signed letters sent to Registry from the e-Office, and letters produced elsewhere. {{ number_format($dispatches->total()) }} match.</p>
        <div class="flex gap-2">
            <a href="{{ request()->fullUrlWithQuery(['export' => 'csv']) }}" class="btn-secondary">Export CSV</a>
            @if($canRecord)<a href="{{ route('dispatch.create') }}" class="btn-secondary"><x-icon name="plus" class="h-4 w-4" /> Enter a letter produced elsewhere</a>@endif
        </div>
    </div>

    <form method="GET" class="card mb-4 grid grid-cols-2 gap-3 p-4 lg:grid-cols-7">
        <div class="col-span-2">
            <label for="q" class="form-label">Search</label>
            <input id="q" name="q" value="{{ $filters['q'] ?? '' }}" class="form-input" placeholder="Dispatch no., reference, addressee, subject">
        </div>
        <div>
            <label for="status" class="form-label">Status</label>
            <select id="status" name="status" class="form-input">
                <option value="">All</option>
                @foreach($statuses as $v => $l)<option value="{{ $v }}" @selected(($filters['status'] ?? '') === $v)>{{ $l }}</option>@endforeach
            </select>
        </div>
        <div>
            <label for="method" class="form-label">Method</label>
            <select id="method" name="method" class="form-input">
                <option value="">Any</option>
                @foreach($methods as $v => $l)<option value="{{ $v }}" @selected(($filters['method'] ?? '') === $v)>{{ $l }}</option>@endforeach
            </select>
        </div>
        <div>
            <label for="directorate" class="form-label">Directorate</label>
            <select id="directorate" name="directorate" class="form-input">
                <option value="">All</option>
                @foreach($directorates as $d)<option value="{{ $d->id }}" @selected(($filters['directorate'] ?? '') == $d->id)>{{ $d->abbreviation }}</option>@endforeach
            </select>
        </div>
        <div><label for="from" class="form-label">Entered from</label><input id="from" name="from" type="date" value="{{ $filters['from'] ?? '' }}" class="form-input"></div>
        <div><label for="to" class="form-label">to</label><input id="to" name="to" type="date" value="{{ $filters['to'] ?? '' }}" class="form-input"></div>
        <div class="col-span-2 flex items-end gap-2 lg:col-span-7">
            <button class="btn-primary">Filter</button>
            <a href="{{ route('dispatch.index') }}" class="btn-secondary">Clear</a>
        </div>
    </form>

    <div class="card overflow-x-auto">
        <table class="table">
            <thead><tr><th>Dispatch no.</th><th>Letter</th><th>Addressee</th><th class="hidden lg:table-cell">How</th><th>Status</th></tr></thead>
            <tbody>
            @forelse($dispatches as $d)
                <tr>
                    <td class="whitespace-nowrap">
                        <a href="{{ route('dispatch.show', $d) }}" class="font-mono text-xs font-semibold text-brand-800 hover:underline">{{ $d->dispatch_number }}</a>
                        <div class="text-xs text-gray-500">{{ $d->created_at->format('j M Y') }}</div>
                    </td>
                    <td>
                        <span class="font-mono text-xs">{{ $d->reference }}</span>
                        <div>{{ Str::limit($d->subject, 70) }}</div>
                        <div class="text-xs text-gray-500">{{ $d->directorate?->abbreviation }}@if($d->requester) · {{ $d->requester->name }}@endif @unless($d->document_id)· produced outside the e-Office @endunless</div>
                    </td>
                    <td class="text-sm">{{ $d->addresseeLine() }}</td>
                    <td class="hidden text-sm lg:table-cell">
                        @if($d->method){{ $d->method->label() }}<div class="text-xs text-gray-500">{{ $d->dispatched_at?->format('j M Y') }}@if($d->courier_name) · {{ $d->courier_name }}@endif</div>@else<span class="text-gray-400">—</span>@endif
                    </td>
                    <td>
                        <span class="badge {{ $d->status->badgeClasses() }}">{{ $d->status->label() }}</span>
                        @if($d->status->value !== 'pending')
                            <div class="mt-0.5 text-xs {{ $d->proof_count || $d->emailed_by_system ? 'text-gray-500' : 'font-semibold text-gold-800' }}">{{ $d->emailed_by_system ? 'Emailed by the e-Office' : ($d->proof_count ? $d->proof_count.' proof file(s)' : 'No proof yet') }}</div>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="py-8 text-center text-gray-500">Nothing in the register matches.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $dispatches->links() }}</div>
</x-app-layout>
