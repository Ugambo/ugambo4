<x-app-layout title="Voucher checks">
    <x-slot name="header">Payment vouchers to check before payment</x-slot>
    @include('internal-audit.partials.nav')

    @unless($enabled)
        <section class="card card-body mb-4 text-sm text-gray-600">The check of vouchers before payment is <strong>off</strong>: approved vouchers go straight to Finance. An administrator can turn it on in Settings (Internal audit).@if($waiting->isNotEmpty()) The vouchers below were held before it was turned off and still wait for a check.@endif</section>
    @endunless

    <section class="card mb-6">
        <div class="card-header"><h2 class="font-semibold">Waiting</h2><span class="text-sm text-gray-500">{{ $waiting->count() }}</span></div>
        <div class="overflow-x-auto"><table class="table">
            <thead><tr><th>Voucher</th><th>Unit and officer</th><th class="text-right">Amount (₦)</th><th class="w-80">Check</th></tr></thead>
            <tbody>
            @forelse($waiting as $c)
                @php $v = $c->voucher; $queryOpen = $c->auditQuery?->status->isOpen(); @endphp
                <tr class="align-top">
                    <td class="min-w-64"><a href="{{ route('documents.show', $v) }}" class="font-mono text-xs text-brand-700 hover:underline">{{ $v->reference }}</a>
                        <div>{{ $v->subject }}</div>
                        @if($v->budgetLine)<div class="text-xs text-gray-500">Budget line: {{ $v->budgetLine->code }} {{ $v->budgetLine->name }}</div>@endif
                        <div class="text-xs text-gray-500">Waiting since {{ $c->created_at->format('j M Y, H:i') }}</div></td>
                    <td class="min-w-40">{{ $v->directorate?->name }}<div class="text-xs text-gray-500">{{ $v->creator?->name }}</div></td>
                    <td class="text-right tabular-nums">{{ number_format((float) $v->total_amount, 2) }}</td>
                    <td class="w-80">
                        @if($c->status === 'queried')
                            <p class="mb-2 text-xs"><span class="badge bg-gold-100 text-gold-900">Held on a query</span>
                                @if($c->auditQuery)<a href="{{ route('internal-audit.queries.show', $c->auditQuery) }}" class="font-mono text-brand-700 hover:underline">{{ $c->auditQuery->number }}</a>
                                    <span class="text-gray-500">({{ mb_strtolower($c->auditQuery->status->label()) }})</span>@endif</p>
                        @endif
                        @if(! $auditor)
                        @elseif($v->created_by === auth()->id())
                            <p class="text-xs text-gray-500">You raised this voucher; another auditor checks it.</p>
                        @elseif($queryOpen)
                            <p class="text-xs text-gray-500">Pass it once the query is closed.</p>
                        @else
                            <div x-data="{ q: false }" class="space-y-2">
                                <form method="POST" action="{{ route('internal-audit.vouchers.pass', $c) }}" class="space-y-2">@csrf
                                    <input name="note" maxlength="2000" placeholder="Note (optional)" aria-label="Note for {{ $v->reference }}" class="form-input py-1 text-xs">
                                    <div class="flex flex-wrap gap-2">
                                        <button class="btn-primary btn-sm">Pass for payment</button>
                                        @if($c->status === 'pending')<button type="button" class="btn-secondary btn-sm" x-on:click="q = ! q">Hold and query</button>@endif
                                    </div>
                                </form>
                                @if($c->status === 'pending')
                                    <form method="POST" action="{{ route('internal-audit.vouchers.query', $c) }}" x-show="q" x-cloak class="space-y-2">@csrf
                                        <input name="subject" required maxlength="255" value="Payment voucher {{ $v->reference }}" aria-label="Subject" class="form-input py-1 text-xs">
                                        <textarea name="details" rows="3" required maxlength="10000" placeholder="What must be explained or produced before payment" aria-label="The query" class="form-input text-xs"></textarea>
                                        <button class="btn-secondary btn-sm">Send the query</button>
                                    </form>
                                @endif
                            </div>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="4" class="py-6 text-center text-gray-500">No vouchers waiting.</td></tr>
            @endforelse
            </tbody>
        </table></div>
    </section>

    <section class="card">
        <div class="card-header"><h2 class="font-semibold">Recently passed</h2></div>
        <div class="overflow-x-auto"><table class="table">
            <thead><tr><th>Voucher</th><th>Subject</th><th>Unit</th><th>Passed by</th><th>When</th><th>Note</th></tr></thead>
            <tbody>
            @forelse($recent as $c)
                <tr>
                    <td class="whitespace-nowrap"><a href="{{ route('documents.show', $c->voucher) }}" class="font-mono text-xs text-brand-700 hover:underline">{{ $c->voucher->reference }}</a></td>
                    <td class="min-w-48">{{ $c->voucher->subject }}</td>
                    <td>{{ $c->voucher->directorate?->name }}</td>
                    <td>{{ $c->checker?->name }}</td>
                    <td class="whitespace-nowrap">{{ $c->checked_at?->format('j M Y, H:i') }}</td>
                    <td class="text-xs text-gray-600">{{ $c->note }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="py-4 text-center text-gray-500">None yet.</td></tr>
            @endforelse
            </tbody>
        </table></div>
    </section>
</x-app-layout>
