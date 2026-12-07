@php use App\Enums\RefundStatus as RS; $n = fn ($a) => '₦'.number_format((float) $a, 2); @endphp
<x-app-layout :title="$refund->number">
    <x-slot name="header">Refund claim · {{ $refund->taxpayer->name }}</x-slot>
    @if(auth()->user()->canSeeTaxAdmin())@include('tax-admin.partials.nav')@endif

    <div class="mb-4 flex flex-wrap items-center gap-2">
        <span class="font-mono text-sm text-gray-600">{{ $refund->number }}</span>
        <span class="badge {{ $refund->status->badgeClasses() }}">{{ $refund->status->label() }}</span>
        @if($refund->status->isOpen() && $refund->needsEc())<span class="badge bg-gold-100 text-gold-900">Needs the Executive Chairman's approval</span>@endif
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            <section class="card">
                <dl class="card-body grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
                    <div><dt class="text-gray-500">Taxpayer</dt><dd>@if(auth()->user()->canSeeTaxAdmin())<a href="{{ route('tax-admin.taxpayers.show', $refund->taxpayer) }}" class="text-brand-700 hover:underline">{{ $refund->taxpayer->label() }}</a>@else{{ $refund->taxpayer->label() }}@endif</dd></div>
                    <div><dt class="text-gray-500">Tax · office</dt><dd>{{ $refund->taxHead->name }} · {{ $refund->office->name }}</dd></div>
                    <div><dt class="text-gray-500">Received · recorded by</dt><dd>{{ $refund->received_on->format('j M Y') }} · {{ $refund->creator->name }}</dd></div>
                    <div class="sm:col-span-2"><dt class="text-gray-500">Grounds</dt><dd class="whitespace-pre-line">{{ $refund->grounds }}</dd></div>
                    @if($refund->review_note)<div class="sm:col-span-2 border-t border-gray-100 pt-3"><dt class="text-gray-500">Review · {{ $refund->recommender?->name }}</dt><dd class="whitespace-pre-line">{{ $refund->review_note }}</dd></div>@endif
                    @if($refund->decision_note)<div class="sm:col-span-2"><dt class="text-gray-500">Decision · {{ $refund->decider?->name }}</dt><dd class="whitespace-pre-line">{{ $refund->decision_note }}</dd></div>@endif
                    @if($refund->paid_on)<div class="sm:col-span-2"><dt class="text-gray-500">Paid</dt><dd>{{ $refund->paid_on->format('j M Y') }} · {{ $refund->payment_reference }}</dd></div>@endif
                </dl>
            </section>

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
                    <div class="flex justify-between gap-3"><dt class="text-gray-500">Claimed</dt><dd class="tabular-nums">{{ $n($refund->amount_claimed) }}</dd></div>
                    @if($refund->amount_approved !== null)<div class="flex justify-between gap-3"><dt class="text-gray-500">{{ $refund->status === RS::Recommended ? 'Recommended' : 'Approved' }}</dt><dd class="font-semibold tabular-nums">{{ $n($refund->amount_approved) }}</dd></div>@endif
                </dl>
            </section>

            @if($refund->status === RS::Received && $canWork)
                <form method="POST" action="{{ route('tax-admin.refunds.recommend', $refund) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Recommend</p>
                    <label for="amount_approved" class="form-label">Amount to refund (₦)</label><input id="amount_approved" name="amount_approved" type="number" step="0.01" min="0" max="{{ $refund->amount_claimed }}" required value="{{ old('amount_approved', $refund->amount_claimed) }}" class="form-input">
                    @error('amount_approved')<p class="form-error">{{ $message }}</p>@enderror
                    <label for="review_note" class="form-label">What was checked</label><textarea id="review_note" name="review_note" rows="3" required maxlength="2000" class="form-input">{{ old('review_note') }}</textarea>
                    @error('review_note')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-primary btn-sm">Recommend for approval</button>
                </form>
            @endif
            @if($refund->status === RS::Recommended && $canApprove)
                <form method="POST" action="{{ route('tax-admin.refunds.approve', $refund) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Approve {{ $n($refund->amount_approved) }}</p>
                    <label for="ap_note" class="form-label">Note (optional)</label><textarea id="ap_note" name="decision_note" rows="2" maxlength="2000" class="form-input"></textarea>
                    <button class="btn-primary btn-sm">Approve the refund</button>
                </form>
            @elseif($refund->status === RS::Recommended)
                <section class="card card-body text-sm text-gray-600">Waiting for {{ $refund->needsEc() ? 'the Executive Chairman' : 'a tax administration manager' }} to approve.</section>
            @endif
            @if(in_array($refund->status, [RS::Received, RS::Recommended], true) && $isManager)
                <form method="POST" action="{{ route('tax-admin.refunds.reject', $refund) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Reject</p>
                    <label for="rj_note" class="form-label">Reason</label><textarea id="rj_note" name="decision_note" rows="2" required maxlength="2000" class="form-input"></textarea>
                    <button class="btn-secondary btn-sm">Reject the claim</button>
                </form>
            @endif
            @if($refund->status === RS::Approved && $canPay)
                <form method="POST" action="{{ route('tax-admin.refunds.pay', $refund) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Record payment</p>
                    <label for="paid_on" class="form-label">Paid on</label><input id="paid_on" name="paid_on" type="date" required value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}" class="form-input">
                    @error('paid_on')<p class="form-error">{{ $message }}</p>@enderror
                    <label for="payment_reference" class="form-label">Payment reference</label><input id="payment_reference" name="payment_reference" required maxlength="100" class="form-input">
                    <button class="btn-primary btn-sm">Record payment</button>
                </form>
            @elseif($refund->status === RS::Approved)
                <section class="card card-body text-sm text-gray-600">Approved. Finance &amp; Accounts pays it and records the payment here.</section>
            @endif
        </aside>
    </div>
</x-app-layout>
