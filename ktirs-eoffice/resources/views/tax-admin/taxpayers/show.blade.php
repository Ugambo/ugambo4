@php $n = fn ($a) => '₦'.number_format((float) $a, 2); @endphp
<x-app-layout :title="$taxpayer->name">
    <x-slot name="header">{{ $taxpayer->name }}</x-slot>
    @include('tax-admin.partials.nav')

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            <section class="card">
                <div class="card-header"><h2 class="font-semibold">Assessments</h2>@if($canWork)<a href="{{ route('tax-admin.assessments.create', ['taxpayer' => $taxpayer->id]) }}" class="text-sm text-brand-700 hover:underline">Raise an assessment</a>@endif</div>
                <div class="overflow-x-auto"><table class="table">
                    <thead><tr><th>Assessment</th><th>Tax · year</th><th class="text-right">Amount</th><th class="text-right">Paid</th><th class="text-right">Balance</th><th>Status</th></tr></thead>
                    <tbody>
                    @forelse($assessments as $a)
                        <tr>
                            <td class="whitespace-nowrap">@if($canOpen)<a href="{{ route('tax-admin.assessments.show', $a) }}" class="font-mono text-xs text-brand-700 hover:underline">{{ $a->number }}</a>@else<span class="font-mono text-xs">{{ $a->number }}</span>@endif @if($a->due_on)<div class="text-xs text-gray-500">Due {{ $a->due_on->format('j M Y') }}</div>@endif</td>
                            <td>{{ $a->taxHead->name }}<div class="text-xs text-gray-500">{{ $a->year }}</div></td>
                            <td class="text-right tabular-nums">{{ $n($a->amount) }}</td>
                            <td class="text-right tabular-nums">{{ $n($a->paid()) }}</td>
                            <td class="text-right tabular-nums">{{ $a->status->isStanding() ? $n($a->balance()) : '—' }}</td>
                            <td class="whitespace-nowrap"><span class="badge {{ $a->status->badgeClasses() }}">{{ $a->status->label() }}</span>@if($a->isOverdue()) <span class="badge bg-red-100 text-red-800">Overdue</span>@endif</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-4 text-center text-gray-500">No assessments.</td></tr>
                    @endforelse
                    </tbody>
                </table></div>
            </section>

            <section class="card">
                <div class="card-header"><h2 class="font-semibold">Receipts</h2><span class="text-xs text-gray-500">Latest 50</span></div>
                <div class="overflow-x-auto"><table class="table">
                    <thead><tr><th>Receipt</th><th>Paid</th><th>Tax</th><th class="text-right">Amount</th><th>Against</th></tr></thead>
                    <tbody>
                    @forelse($receipts as $r)
                        <tr><td class="font-mono text-xs">{{ $r->receipt_number }}</td><td class="whitespace-nowrap">{{ $r->paid_on->format('j M Y') }}</td><td>{{ $r->taxHead->name }}</td><td class="text-right tabular-nums">{{ $n($r->amount) }}</td>
                            <td class="text-xs">@if($r->assessment_id && $canOpen)<a href="{{ route('tax-admin.assessments.show', $r->assessment_id) }}" class="text-brand-700 hover:underline">Assessment</a>@elseif($r->assessment_id) Assessment @else — @endif</td></tr>
                    @empty
                        <tr><td colspan="5" class="py-4 text-center text-gray-500">No receipts linked to this taxpayer.</td></tr>
                    @endforelse
                    </tbody>
                </table></div>
            </section>

            <section class="card">
                <div class="card-header"><h2 class="font-semibold">Clearance certificates and refunds</h2></div>
                <ul class="divide-y divide-gray-100 text-sm">
                    @foreach($taxpayer->tccApplications as $t)
                        <li class="flex flex-wrap items-center justify-between gap-2 px-4 py-2.5">@if($canOpen)<a href="{{ route('tax-admin.tcc.show', $t) }}" class="text-brand-700 hover:underline">TCC {{ $t->tcc_number ?? $t->number }}</a>@else<span>TCC {{ $t->tcc_number ?? $t->number }}</span>@endif<span class="text-gray-500">{{ $t->received_on->format('j M Y') }}</span><span class="badge {{ $t->status->badgeClasses() }}">{{ $t->status->label() }}</span></li>
                    @endforeach
                    @foreach($taxpayer->refunds as $r)
                        <li class="flex flex-wrap items-center justify-between gap-2 px-4 py-2.5">@if($canOpen)<a href="{{ route('tax-admin.refunds.show', $r) }}" class="text-brand-700 hover:underline">Refund {{ $r->number }}</a>@else<span>Refund {{ $r->number }}</span>@endif<span class="tabular-nums text-gray-500">{{ $n($r->amount_claimed) }}</span><span class="badge {{ $r->status->badgeClasses() }}">{{ $r->status->label() }}</span></li>
                    @endforeach
                    @if($taxpayer->tccApplications->isEmpty() && $taxpayer->refunds->isEmpty())<li class="px-4 py-4 text-center text-gray-500">None.</li>@endif
                </ul>
            </section>

            @if($serviceCases->isNotEmpty())
                <section class="card">
                    <div class="card-header"><h2 class="font-semibold">Service desk cases</h2></div>
                    <ul class="divide-y divide-gray-100 text-sm">
                        @foreach($serviceCases as $c)
                            <li class="flex flex-wrap items-center justify-between gap-2 px-4 py-2.5"><span class="min-w-0"><a href="{{ route('taxpayer-service.cases.show', $c) }}" class="font-mono text-xs text-brand-700 hover:underline">{{ $c->number }}</a> {{ $c->subject }}</span>
                                <span class="text-gray-500">{{ $c->received_at->format('j M Y') }}</span><span class="badge {{ $c->status->badgeClasses() }}">{{ $c->status->label() }}</span></li>
                        @endforeach
                    </ul>
                </section>
            @endif
        </div>

        <aside class="order-first min-w-0 space-y-4 lg:order-none">
            <section class="card card-body text-sm">
                <dl class="space-y-1.5">
                    <div class="flex justify-between gap-3"><dt class="text-gray-500">TIN</dt><dd class="font-mono">{{ $taxpayer->tin ?? '—' }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-gray-500">Kind</dt><dd class="text-right">{{ $taxpayer->type->label() }}</dd></div>
                    @if($taxpayer->rc_number)<div class="flex justify-between gap-3"><dt class="text-gray-500">RC number</dt><dd>{{ $taxpayer->rc_number }}</dd></div>@endif
                    <div class="flex justify-between gap-3"><dt class="text-gray-500">Office</dt><dd class="text-right">{{ $taxpayer->office?->name }}</dd></div>
                    @if($taxpayer->phone)<div class="flex justify-between gap-3"><dt class="text-gray-500">Phone</dt><dd>{{ $taxpayer->phone }}</dd></div>@endif
                    @if($taxpayer->email)<div class="flex justify-between gap-3"><dt class="text-gray-500">Email</dt><dd class="break-all text-right">{{ $taxpayer->email }}</dd></div>@endif
                    @if($taxpayer->address)<div><dt class="text-gray-500">Address</dt><dd>{{ $taxpayer->address }}</dd></div>@endif
                    <div class="flex justify-between gap-3 border-t border-gray-100 pt-1.5"><dt class="text-gray-500">Owed (issued, unpaid)</dt><dd class="font-semibold tabular-nums">{{ $n($owed) }}</dd></div>
                    @unless($taxpayer->is_active)<div class="text-gray-600">Inactive taxpayer.</div>@endunless
                    @if($taxpayer->note)<div class="border-t border-gray-100 pt-1.5 whitespace-pre-line text-gray-700">{{ $taxpayer->note }}</div>@endif
                </dl>
            </section>
            @if($canWork)
                <section class="card card-body flex flex-wrap gap-2 text-sm">
                    <a href="{{ route('tax-admin.taxpayers.edit', $taxpayer) }}" class="btn-secondary btn-sm">Edit details</a>
                    <a href="{{ route('tax-admin.tcc.create', ['taxpayer' => $taxpayer->id]) }}" class="btn-secondary btn-sm">TCC application</a>
                    <a href="{{ route('tax-admin.refunds.create', ['taxpayer' => $taxpayer->id]) }}" class="btn-secondary btn-sm">Refund claim</a>
                </section>
            @endif
        </aside>
    </div>
</x-app-layout>
