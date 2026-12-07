@php use App\Enums\AssessmentStatus as AsSt; $n = fn ($a) => '₦'.number_format((float) $a, 2); @endphp
<x-app-layout :title="$assessment->number">
    <x-slot name="header">{{ $assessment->taxHead->name }} assessment · {{ $assessment->year }}</x-slot>
    @include('tax-admin.partials.nav')

    <div class="mb-4 flex flex-wrap items-center gap-2">
        <span class="font-mono text-sm text-gray-600">{{ $assessment->number }}</span>
        <span class="badge {{ $assessment->status->badgeClasses() }}">{{ $assessment->status->label() }}</span>
        @if($assessment->isOverdue())<span class="badge bg-red-100 text-red-800">Overdue</span>@endif
        @if(! in_array($assessment->status, [AsSt::Draft, AsSt::Withdrawn], true))
            <a href="{{ route('tax-admin.assessments.notice', $assessment) }}" class="btn-secondary btn-sm ml-auto">Notice (PDF)</a>
        @endif
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            <section class="card">
                <dl class="card-body grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
                    <div><dt class="text-gray-500">Taxpayer</dt><dd><a href="{{ route('tax-admin.taxpayers.show', $assessment->taxpayer) }}" class="text-brand-700 hover:underline">{{ $assessment->taxpayer->name }}</a>@if($assessment->taxpayer->tin) · <span class="font-mono">{{ $assessment->taxpayer->tin }}</span>@endif</dd></div>
                    <div><dt class="text-gray-500">Kind · period</dt><dd>{{ $assessment->kind->label() }} · {{ $assessment->periodLabel() }}</dd></div>
                    <div><dt class="text-gray-500">Office</dt><dd>{{ $assessment->office->name }}</dd></div>
                    <div><dt class="text-gray-500">Prepared · issued</dt><dd>{{ $assessment->creator->name }}@if($assessment->issuer) · {{ $assessment->issuer->name }}, {{ $assessment->issued_on->format('j M Y') }}@endif</dd></div>
                    @if($assessment->supersedes)<div><dt class="text-gray-500">Replaces</dt><dd><a href="{{ route('tax-admin.assessments.show', $assessment->supersedes) }}" class="font-mono text-brand-700 hover:underline">{{ $assessment->supersedes->number }}</a></dd></div>@endif
                    @if($assessment->revision)<div><dt class="text-gray-500">Replaced by</dt><dd><a href="{{ route('tax-admin.assessments.show', $assessment->revision) }}" class="font-mono text-brand-700 hover:underline">{{ $assessment->revision->number }}</a></dd></div>@endif
                    @if($assessment->basis)<div class="sm:col-span-2"><dt class="text-gray-500">Basis</dt><dd class="whitespace-pre-line">{{ $assessment->basis }}</dd></div>@endif
                    @if($assessment->note)<div class="sm:col-span-2"><dt class="text-gray-500">Notes</dt><dd class="whitespace-pre-line">{{ $assessment->note }}</dd></div>@endif
                </dl>
            </section>

            <section class="card">
                <div class="card-header"><h2 class="font-semibold">Receipts paid against it</h2></div>
                <div class="overflow-x-auto"><table class="table">
                    <thead><tr><th>Receipt</th><th>Paid</th><th>Bank</th><th class="text-right">Amount</th><th>Bank credit</th><th></th></tr></thead>
                    <tbody>
                    @forelse($assessment->collections as $r)
                        <tr>
                            <td class="font-mono text-xs">{{ $r->receipt_number }}</td><td class="whitespace-nowrap">{{ $r->paid_on->format('j M Y') }}</td><td>{{ $r->bank }}</td>
                            <td class="text-right tabular-nums">{{ $n($r->amount) }}</td>
                            <td>@if($r->bankLine)<span class="badge bg-brand-100 text-brand-800">Matched</span>@else<span class="badge bg-gray-100 text-gray-700">Not yet</span>@endif</td>
                            <td class="text-right">@if($canWork && $assessment->status->isStanding())
                                <form method="POST" action="{{ route('tax-admin.assessments.unlink', [$assessment, $r]) }}">@csrf @method('DELETE')<button class="text-xs text-red-700 hover:underline">Unlink</button></form>@endif</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-4 text-center text-gray-500">No receipts linked yet.</td></tr>
                    @endforelse
                    </tbody>
                </table></div>
                @if($linkable->isNotEmpty())
                    <form method="POST" action="{{ route('tax-admin.assessments.link', $assessment) }}" class="border-t border-gray-100 p-4 text-sm">@csrf
                        <p class="mb-2 font-semibold">Receipts of this taxpayer for {{ $assessment->taxHead->name }} not linked to an assessment</p>
                        <div class="max-h-60 space-y-1 overflow-y-auto">
                            @foreach($linkable as $r)
                                <label class="flex flex-wrap items-center gap-x-3 gap-y-0.5"><input type="checkbox" name="receipts[]" value="{{ $r->id }}" class="rounded border-gray-300">
                                    <span class="font-mono text-xs">{{ $r->receipt_number }}</span><span>{{ $r->paid_on->format('j M Y') }}</span><span class="tabular-nums">{{ $n($r->amount) }}</span></label>
                            @endforeach
                        </div>
                        @error('receipts')<p class="form-error">{{ $message }}</p>@enderror
                        <button class="btn-secondary btn-sm mt-2">Link the receipts ticked</button>
                    </form>
                @endif
            </section>

            @if($assessment->objections->isNotEmpty())
                <section class="card">
                    <div class="card-header"><h2 class="font-semibold">Objections</h2></div>
                    <ul class="divide-y divide-gray-100 text-sm">
                        @foreach($assessment->objections as $o)
                            <li class="flex flex-wrap items-center justify-between gap-2 px-4 py-2.5"><a href="{{ route('tax-admin.objections.show', $o) }}" class="font-mono text-xs text-brand-700 hover:underline">{{ $o->number }}</a><span class="text-gray-500">received {{ $o->received_on->format('j M Y') }}</span><span class="badge {{ $o->status->badgeClasses() }}">{{ $o->status->label() }}</span></li>
                        @endforeach
                    </ul>
                </section>
            @endif

            <section class="card">
                <div class="card-header"><h2 class="font-semibold">History</h2></div>
                <ol class="divide-y divide-gray-100 text-sm">
                    @foreach($history as $h)
                        <li class="flex gap-3 px-4 py-2.5"><span class="w-32 shrink-0 text-gray-500">{{ $h->created_at->format('j M Y, H:i') }}</span><div class="min-w-0">{{ $h->description }}<div class="text-xs text-gray-500">{{ $h->causer?->name }}</div></div></li>
                    @endforeach
                </ol>
            </section>
        </div>

        <aside class="order-first min-w-0 space-y-4 lg:order-none">
            <section class="card card-body text-sm">
                <dl class="space-y-1">
                    @if($assessment->income !== null)<div class="flex justify-between gap-3"><dt class="text-gray-500">Income assessed</dt><dd class="tabular-nums">{{ $n($assessment->income) }}</dd></div>@endif
                    <div class="flex justify-between gap-3"><dt class="text-gray-500">Tax payable</dt><dd class="font-semibold tabular-nums">{{ $n($assessment->amount) }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-gray-500">Paid</dt><dd class="tabular-nums">{{ $n($assessment->paid()) }}</dd></div>
                    @if($assessment->status->isStanding())<div class="flex justify-between gap-3 border-t border-gray-100 pt-1"><dt class="text-gray-500">Balance</dt><dd class="font-semibold tabular-nums">{{ $n($assessment->balance()) }}</dd></div>@endif
                    @if($assessment->due_on)<div class="flex justify-between gap-3"><dt class="text-gray-500">Due</dt><dd>{{ $assessment->due_on->format('j M Y') }}</dd></div>@endif
                </dl>
            </section>

            @if($assessment->status === AsSt::Draft)
                <section class="card card-body flex flex-wrap gap-2 text-sm">
                    @if($canWork)<a href="{{ route('tax-admin.assessments.edit', $assessment) }}" class="btn-secondary btn-sm">Edit</a>@endif
                    @if($canIssue)<form method="POST" action="{{ route('tax-admin.assessments.issue', $assessment) }}">@csrf<button class="btn-primary btn-sm">Issue the assessment</button></form>
                    @else<p class="w-full text-gray-600">Waiting for a manager or a head over the office to issue it.</p>@endif
                </section>
            @endif

            @if($assessment->status === AsSt::Issued && $canWork)
                <form method="POST" action="{{ route('tax-admin.objections.store', $assessment) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Record an objection</p>
                    <label for="obj_on" class="form-label">Received on</label><input id="obj_on" name="received_on" type="date" required value="{{ today()->toDateString() }}" min="{{ $assessment->issued_on->toDateString() }}" max="{{ today()->toDateString() }}" class="form-input">
                    @error('received_on')<p class="form-error">{{ $message }}</p>@enderror
                    <label for="obj_amount" class="form-label">Amount disputed (₦, optional)</label><input id="obj_amount" name="amount_disputed" type="number" step="0.01" min="0" class="form-input">
                    <label for="obj_grounds" class="form-label">Grounds</label><textarea id="obj_grounds" name="grounds" rows="3" required maxlength="5000" class="form-input"></textarea>
                    @error('grounds')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-secondary btn-sm">Record objection</button>
                </form>
            @endif

            @if(in_array($assessment->status, [AsSt::Draft, AsSt::Issued], true) && $isManager)
                <form method="POST" action="{{ route('tax-admin.assessments.withdraw', $assessment) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Withdraw</p>
                    <label for="wd_reason" class="form-label">Reason</label><textarea id="wd_reason" name="reason" rows="2" required maxlength="500" class="form-input"></textarea>
                    @error('reason')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-secondary btn-sm">Withdraw the assessment</button>
                </form>
            @endif
        </aside>
    </div>
</x-app-layout>
