@php use App\Enums\ObjectionStatus as OS; $n = fn ($a) => '₦'.number_format((float) $a, 2); $a = $objection->assessment; @endphp
<x-app-layout :title="$objection->number">
    <x-slot name="header">Objection to {{ $a->number }}</x-slot>
    @include('tax-admin.partials.nav')

    <div class="mb-4 flex flex-wrap items-center gap-2">
        <span class="font-mono text-sm text-gray-600">{{ $objection->number }}</span>
        <span class="badge {{ $objection->status->badgeClasses() }}">{{ $objection->status->label() }}</span>
        @if($objection->late)<span class="badge bg-orange-100 text-orange-800">Received after the objection period</span>@endif
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            <section class="card">
                <dl class="card-body grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
                    <div><dt class="text-gray-500">Taxpayer</dt><dd><a href="{{ route('tax-admin.taxpayers.show', $a->taxpayer) }}" class="text-brand-700 hover:underline">{{ $a->taxpayer->name }}</a></dd></div>
                    <div><dt class="text-gray-500">Assessment</dt><dd><a href="{{ route('tax-admin.assessments.show', $a) }}" class="font-mono text-brand-700 hover:underline">{{ $a->number }}</a> · {{ $a->taxHead->name }} {{ $a->year }}</dd></div>
                    <div><dt class="text-gray-500">Assessed · issued</dt><dd>{{ $n($a->amount) }} · {{ $a->issued_on?->format('j M Y') }}</dd></div>
                    <div><dt class="text-gray-500">Received · recorded by</dt><dd>{{ $objection->received_on->format('j M Y') }} · {{ $objection->creator->name }}</dd></div>
                    @if($objection->amount_disputed !== null)<div><dt class="text-gray-500">Amount disputed</dt><dd>{{ $n($objection->amount_disputed) }}</dd></div>@endif
                    <div class="sm:col-span-2"><dt class="text-gray-500">Grounds</dt><dd class="whitespace-pre-line">{{ $objection->grounds }}</dd></div>
                    @if($objection->decision)
                        <div class="sm:col-span-2 border-t border-gray-100 pt-3"><dt class="text-gray-500">Decision · {{ $objection->decider?->name }}, {{ $objection->decided_on?->format('j M Y') }}</dt><dd class="whitespace-pre-line">{{ $objection->decision }}</dd></div>
                    @endif
                    @if($objection->revised)<div><dt class="text-gray-500">Revised assessment</dt><dd><a href="{{ route('tax-admin.assessments.show', $objection->revised) }}" class="font-mono text-brand-700 hover:underline">{{ $objection->revised->number }}</a> · {{ $n($objection->revised->amount) }}</dd></div>@endif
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
            @if($objection->status === OS::Received && $canWork)
                <form method="POST" action="{{ route('tax-admin.objections.review', $objection) }}" class="card card-body text-sm">@csrf
                    <p class="mb-2 text-gray-600">Mark it under review while the facts are checked (returns, accounts, the taxpayer's evidence).</p>
                    <button class="btn-secondary btn-sm">Start review</button>
                </form>
            @endif
            @if($objection->status->isOpen() && $isManager)
                <form method="POST" action="{{ route('tax-admin.objections.decide', $objection) }}" x-data="{ outcome: @jsv((string) old('outcome', 'refused')) }" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Decide</p>
                    <label for="outcome" class="form-label">Outcome</label>
                    <select id="outcome" name="outcome" x-model="outcome" class="form-input">
                        <option value="upheld">Upheld: withdraw the assessment</option>
                        <option value="partly_upheld">Partly upheld: revise the assessment</option>
                        <option value="refused">Refused: the assessment stands</option>
                    </select>
                    <div x-show="outcome === 'partly_upheld'" x-cloak>
                        <label for="revised_amount" class="form-label">Revised tax payable (₦)</label><input id="revised_amount" name="revised_amount" type="number" step="0.01" min="0" value="{{ old('revised_amount') }}" class="form-input">
                        @error('revised_amount')<p class="form-error">{{ $message }}</p>@enderror
                    </div>
                    <label for="decision" class="form-label">Reasons (for the letter to the taxpayer)</label><textarea id="decision" name="decision" rows="4" required maxlength="5000" class="form-input">{{ old('decision') }}</textarea>
                    @error('decision')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-primary btn-sm">Record decision</button>
                </form>
            @endif
            @if($objection->status->isOpen() && $canWork)
                <form method="POST" action="{{ route('tax-admin.objections.withdraw', $objection) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Taxpayer withdrew the objection</p>
                    <label for="wd_note" class="form-label">Note</label><textarea id="wd_note" name="note" rows="2" required maxlength="1000" class="form-input"></textarea>
                    <button class="btn-secondary btn-sm">Record withdrawal</button>
                </form>
            @endif
            @if($objection->status === OS::Refused && $isManager)
                <form method="POST" action="{{ route('tax-admin.objections.appeal', $objection) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Appeal to the Tax Appeal Tribunal</p>
                    <label for="ap_note" class="form-label">Appeal details</label><textarea id="ap_note" name="note" rows="2" required maxlength="1000" class="form-input" placeholder="Date filed, appeal number…"></textarea>
                    <button class="btn-secondary btn-sm">Record appeal</button>
                </form>
            @endif
            @unless($objection->status->isOpen())
                <section class="card card-body text-sm text-gray-600">This objection is decided.</section>
            @endunless
        </aside>
    </div>
</x-app-layout>
