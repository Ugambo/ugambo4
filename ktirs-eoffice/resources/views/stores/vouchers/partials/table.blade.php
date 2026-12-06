<div class="overflow-x-auto">
    <table class="table">
        <thead><tr><th>Date</th><th>Voucher</th><th>Kind</th><th>Store</th><th>Particulars</th><th>Status</th><th class="text-right">Value</th></tr></thead>
        <tbody>
        @forelse($vouchers as $v)
            <tr>
                <td class="whitespace-nowrap">{{ $v->occurred_at->format('j M Y') }}</td>
                <td class="whitespace-nowrap font-mono text-xs"><a href="{{ route('stores.vouchers.show', $v) }}" class="text-brand-700 hover:underline">{{ $v->number }}</a></td>
                <td><span class="badge {{ $v->kind->badgeClasses() }}">{{ $v->kind->shortLabel() }}</span></td>
                <td class="whitespace-nowrap">{{ $v->store->code }}@if($v->toStore) → {{ $v->toStore->code }}@endif</td>
                <td class="max-w-xs truncate">
                    @switch($v->kind->value)
                        @case('receipt') {{ $v->supplier }} @break
                        @case('issue') {{ $v->party?->name }}@if($v->document) · {{ $v->document->reference }}@endif @break
                        @case('return') Returned by {{ $v->party?->name }} @break
                        @case('adjustment') {{ $v->reason?->label() }} @break
                        @default {{ \Illuminate\Support\Str::limit((string) $v->notes, 60) }}
                    @endswitch
                </td>
                <td class="whitespace-nowrap">
                    <span class="badge {{ $v->status->badgeClasses() }}">{{ $v->status->label() }}</span>
                    @if($v->awaitsAcknowledgment())<span class="badge bg-gray-100 text-gray-700">not yet confirmed</span>@endif
                </td>
                <td class="whitespace-nowrap text-right tabular-nums">{{ $v->isPending() ? '—' : '₦'.number_format((float) $v->total_value, 2) }}</td>
            </tr>
        @empty
            <tr><td colspan="7" class="py-6 text-center text-gray-500">No vouchers yet.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
