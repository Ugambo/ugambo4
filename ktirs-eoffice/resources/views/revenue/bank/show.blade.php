@php use App\Enums\BankLineStatus as BS; $n = fn ($a) => '₦'.number_format((float) $a, 2); @endphp
<x-app-layout title="Bank credit">
    <x-slot name="header">Bank credit · {{ $line->bank }} · {{ $line->value_date->format('j M Y') }}</x-slot>
    @include('revenue.partials.nav')

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            @if($line->status === BS::Matched)
                <section class="card">
                    <div class="card-header"><h2 class="font-semibold">Matched receipts</h2></div>
                    <div class="overflow-x-auto"><table class="table">
                        <thead><tr><th>Receipt</th><th>Paid</th><th>Payer</th><th>Tax</th><th class="text-right">Amount</th></tr></thead>
                        <tbody>
                        @foreach($line->collections as $r)
                            <tr><td class="font-mono text-xs">{{ $r->receipt_number }}</td><td class="whitespace-nowrap">{{ $r->paid_on->format('j M Y') }}</td><td>{{ $r->payer_name }}</td><td>{{ $r->taxHead->name }}</td><td class="text-right tabular-nums">{{ $n($r->amount) }}</td></tr>
                        @endforeach
                        </tbody>
                    </table></div>
                </section>
            @elseif($line->status === BS::Unmatched)
                <form method="POST" action="{{ route('revenue.bank.match', $line) }}" class="card" x-data="{ total: 0 }">@csrf
                    <div class="card-header"><h2 class="font-semibold">Receipts not matched, closest amount first</h2><span class="text-sm">Ticked: <strong class="tabular-nums" x-text="'₦' + total.toLocaleString('en-NG', { minimumFractionDigits: 2, maximumFractionDigits: 2 })">₦0.00</strong> of {{ $n($line->amount) }}</span></div>
                    <div class="overflow-x-auto"><table class="table">
                        <thead><tr><th></th><th>Receipt</th><th>Paid</th><th>Payer</th><th>Bank · reference</th><th class="text-right">Amount</th></tr></thead>
                        <tbody>
                        @forelse($candidates as $r)
                            <tr>
                                <td><input type="checkbox" name="receipts[]" value="{{ $r->id }}" @disabled(! $canManage) @change="total = Math.round((total + ($event.target.checked ? 1 : -1) * {{ (float) $r->amount }}) * 100) / 100" class="rounded border-gray-300" aria-label="Receipt {{ $r->receipt_number }}"></td>
                                <td class="font-mono text-xs">{{ $r->receipt_number }}</td><td class="whitespace-nowrap">{{ $r->paid_on->format('j M Y') }}</td><td>{{ $r->payer_name }}<div class="text-xs text-gray-500">{{ $r->taxHead->name }}</div></td>
                                <td>{{ $r->bank }}<div class="break-all font-mono text-xs text-gray-500">{{ $r->payment_reference }}</div></td>
                                <td class="text-right tabular-nums">{{ $n($r->amount) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="py-4 text-center text-gray-500">No unmatched receipts at this bank near this date. Import the platform's receipts, or mark the credit as not revenue.</td></tr>
                        @endforelse
                        </tbody>
                    </table></div>
                    @error('receipts')<p class="form-error px-4">{{ $message }}</p>@enderror
                    @if($canManage && $candidates->isNotEmpty())<div class="border-t border-gray-100 px-4 py-3"><button class="btn-primary btn-sm">Match the receipts ticked</button></div>@endif
                </form>
            @endif
        </div>

        <aside class="order-first min-w-0 space-y-4 lg:order-none">
            <section class="card card-body text-sm">
                <dl class="space-y-1.5">
                    <div class="flex justify-between gap-3"><dt class="text-gray-500">Amount</dt><dd class="font-semibold tabular-nums">{{ $n($line->amount) }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-gray-500">Status</dt><dd><span class="badge {{ $line->status->badgeClasses() }}">{{ $line->status->label() }}</span></dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-gray-500">Account</dt><dd class="font-mono text-xs">{{ $line->account }}</dd></div>
                    <div><dt class="text-gray-500">Reference</dt><dd class="break-all font-mono text-xs">{{ $line->reference ?? '—' }}</dd></div>
                    <div><dt class="text-gray-500">Narration</dt><dd>{{ $line->narration ?? '—' }}</dd></div>
                    @if($line->excluded_reason)<div><dt class="text-gray-500">Not revenue because</dt><dd>{{ $line->excluded_reason }}</dd></div>@endif
                    @if($line->matcher)<div class="text-xs text-gray-500">{{ $line->matcher->name }}, {{ $line->matched_at?->format('j M Y, H:i') }}</div>@endif
                </dl>
            </section>
            @if($canManage && $line->status !== BS::Unmatched)
                <form method="POST" action="{{ route('revenue.bank.unmatch', $line) }}" class="card card-body text-sm">@csrf
                    <button class="btn-secondary btn-sm">{{ $line->status === BS::Matched ? 'Unmatch' : 'Count it as revenue again' }}</button>
                </form>
            @endif
            @if($canManage && $line->status === BS::Unmatched)
                <form method="POST" action="{{ route('revenue.bank.exclude', $line) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Not revenue</p>
                    <label for="reason" class="form-label">Why (transfer, reversal, interest…)</label><input id="reason" name="reason" required maxlength="255" class="form-input">
                    @error('reason')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-secondary btn-sm">Mark as not revenue</button>
                </form>
            @endif
            <a href="{{ route('revenue.bank.index', ['status' => 'unmatched']) }}" class="block text-sm text-brand-700 hover:underline">← Credits not matched</a>
        </aside>
    </div>
</x-app-layout>
