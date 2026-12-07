<x-app-layout :title="$licence->name">
    <x-slot name="header">{{ $licence->name }}</x-slot>
    @include('ict.partials.nav')

    <div class="mb-4 flex flex-wrap items-center gap-2">
        <span class="badge {{ $licence->stateClasses() }}">{{ $licence->stateLabel() }}</span>
        @if($officer)<a href="{{ route('ict.licences.edit', $licence) }}" class="btn-secondary btn-sm ml-auto"><x-icon name="pencil" class="h-4 w-4" /> Edit</a>@endif
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            <section class="card">
                <dl class="card-body grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
                    <div><dt class="text-gray-500">Kind</dt><dd>{{ $licence->kind->label() }}</dd></div>
                    <div><dt class="text-gray-500">Vendor</dt><dd>{{ $licence->vendor ?? '—' }}</dd></div>
                    <div><dt class="text-gray-500">Reference</dt><dd>{{ $licence->reference ?? '—' }}</dd></div>
                    <div><dt class="text-gray-500">Seats</dt><dd>{{ $licence->seats ?? '—' }}</dd></div>
                    <div><dt class="text-gray-500">Current period</dt><dd>{{ $licence->starts_on?->format('j M Y') ?? '…' }} to {{ $licence->expires_on->format('j M Y') }}</dd></div>
                    <div><dt class="text-gray-500">Cost</dt><dd>{{ $licence->cost !== null ? '₦'.number_format((float) $licence->cost, 2) : '—' }}</dd></div>
                    <div><dt class="text-gray-500">Responsible</dt><dd>{{ $licence->responsible?->name ?? '—' }}</dd></div>
                    <div><dt class="text-gray-500">Added by</dt><dd>{{ $licence->creator->name }}, {{ $licence->created_at->format('j M Y') }}</dd></div>
                    @if($licence->notes)<div class="sm:col-span-2"><dt class="text-gray-500">Notes</dt><dd class="whitespace-pre-line">{{ $licence->notes }}</dd></div>@endif
                </dl>
            </section>

            <section class="card">
                <div class="card-header"><h2 class="font-semibold">Renewals</h2></div>
                <div class="overflow-x-auto"><table class="table">
                    <thead><tr><th>Recorded</th><th>Was to expire</th><th>New period</th><th class="text-right">Cost (₦)</th><th>Order or receipt</th><th>By</th></tr></thead>
                    <tbody>
                    @forelse($licence->renewals as $r)
                        <tr><td>{{ $r->created_at->format('j M Y') }}</td><td>{{ $r->previous_expiry->format('j M Y') }}</td><td>{{ $r->starts_on->format('j M Y') }} to {{ $r->expires_on->format('j M Y') }}@if($r->note)<div class="text-xs text-gray-500">{{ $r->note }}</div>@endif</td>
                            <td class="text-right">{{ $r->cost !== null ? number_format((float) $r->cost, 2) : '—' }}</td><td>{{ $r->reference ?? '—' }}</td><td>{{ $r->user->name }}</td></tr>
                    @empty
                        <tr><td colspan="6" class="py-4 text-center text-gray-500">No renewal recorded yet.</td></tr>
                    @endforelse
                    </tbody>
                </table></div>
            </section>
        </div>

        @if($officer)
            <aside class="order-first min-w-0 space-y-4 lg:order-none">
                <form method="POST" action="{{ route('ict.licences.renew', $licence) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Record a renewal</p>
                    <label for="r_starts" class="form-label">New period from</label><input id="r_starts" name="starts_on" type="date" required value="{{ old('starts_on', $licence->expires_on->addDay()->toDateString()) }}" class="form-input">
                    <label for="r_expires" class="form-label">to</label><input id="r_expires" name="expires_on" type="date" required value="{{ old('expires_on', $licence->expires_on->addYear()->toDateString()) }}" class="form-input">
                    @error('expires_on')<p class="form-error">{{ $message }}</p>@enderror
                    <label for="r_cost" class="form-label">Cost (₦)</label><input id="r_cost" name="cost" type="number" step="0.01" min="0" value="{{ old('cost', $licence->cost) }}" class="form-input">
                    <label for="r_ref" class="form-label">Order, voucher or receipt</label><input id="r_ref" name="reference" maxlength="100" class="form-input">
                    <input name="note" maxlength="1000" placeholder="Note (optional)" aria-label="Note" class="form-input">
                    <button class="btn-primary btn-sm">Record renewal</button>
                </form>
                @if($licence->is_active)
                    <form method="POST" action="{{ route('ict.licences.lapse', $licence) }}" class="card card-body space-y-2 text-sm">@csrf
                        <p class="font-semibold">Not renewing</p>
                        <textarea name="note" rows="2" required maxlength="1000" placeholder="Why (replaced, no longer needed…)" aria-label="Why it is not renewed" class="form-input"></textarea>
                        @error('note')<p class="form-error">{{ $message }}</p>@enderror
                        <button class="btn-secondary btn-sm">Mark as not renewed</button>
                    </form>
                @endif
                @if($manager)
                    <form method="POST" action="{{ route('ict.licences.destroy', $licence) }}" class="card card-body text-sm" onsubmit="return confirm('Delete this entry and its renewals? Use this only for an entry made in error.')">@csrf @method('DELETE')
                        <button class="text-left text-red-700 hover:underline">Delete this entry (made in error)</button>
                    </form>
                @endif
            </aside>
        @endif
    </div>
</x-app-layout>
