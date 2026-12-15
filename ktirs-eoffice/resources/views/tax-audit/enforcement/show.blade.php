@php use App\Enums\EnforcementStatus as ES; $n = fn ($a) => '₦'.number_format((float) $a, 2); @endphp
<x-app-layout :title="$case->number">
    <x-slot name="header">{{ $case->business_name }}</x-slot>
    @include('tax-audit.partials.nav')

    <div class="mb-4 flex flex-wrap items-center gap-2">
        <span class="font-mono text-sm text-gray-600">{{ $case->number }}</span>
        <span class="badge {{ $case->status->badgeClasses() }}">{{ $case->status->label() }}</span>
        @if($legalMatter)<a href="{{ route('legal.matters.show', $legalMatter) }}" class="badge bg-red-50 text-red-800 hover:underline">Legal matter {{ $legalMatter->number }}: {{ mb_strtolower($legalMatter->status->label()) }}</a>@endif
        @if((float) $case->amount_demanded > 0)<a href="{{ route('tax-audit.enforcement.demand', $case) }}" class="btn-secondary btn-sm ml-auto">Demand notice (PDF)</a>@endif
    </div>

    @if($errors->any())
        <div class="mb-4 rounded-md border border-red-200 bg-red-50 p-3 text-sm text-red-800" role="alert"><ul class="list-inside list-disc">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
    @endif

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            <section class="card">
                <dl class="card-body grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
                    <div><dt class="text-gray-500">Business</dt><dd class="font-medium">{{ $case->business_name }}</dd><dd>{{ $case->address }}@if($case->phone) · {{ $case->phone }}@endif</dd></div>
                    <div><dt class="text-gray-500">TIN · office</dt><dd>{{ $case->tin ?? 'No TIN' }} · {{ $case->office?->name ?? '—' }}</dd></div>
                    <div><dt class="text-gray-500">Found</dt><dd>{{ $case->finding->label() }}</dd></div>
                    <div><dt class="text-gray-500">Officer</dt><dd>{{ $case->officer?->name ?? '—' }}</dd></div>
                    @if($case->note)<div class="sm:col-span-2"><dt class="text-gray-500">Result</dt><dd>{{ $case->note }}</dd></div>@endif
                </dl>
            </section>

            <section class="card">
                <div class="card-header"><h3 class="font-semibold">What has been done</h3></div>
                <ol class="divide-y divide-gray-100 text-sm">
                    @foreach($case->steps as $s)
                        <li class="flex gap-3 px-4 py-2.5"><span class="w-24 shrink-0 text-gray-500">{{ $s->done_on->format('j M Y') }}</span>
                            <div class="min-w-0"><span class="font-medium">{{ $s->action->label() }}</span>@if((float) $s->amount > 0) <span>{{ $n($s->amount) }}</span>@endif @if($s->note)<span class="text-gray-700"> — {{ $s->note }}</span>@endif<div class="text-xs text-gray-500">{{ $s->user?->name }}</div></div></li>
                    @endforeach
                </ol>
                @if($case->attachments->isNotEmpty())
                    <div class="border-t border-gray-100 px-4 py-3 text-sm"><p class="mb-1 text-gray-500">Papers and photos</p>
                        <ul>@foreach($case->attachments as $a)<li><a href="{{ route('tax-audit.enforcement.attachment', [$case, $a]) }}" class="text-brand-700 hover:underline">{{ $a->original_name }}</a></li>@endforeach</ul></div>
                @endif
                @if($canWork)
                    <form method="POST" action="{{ route('tax-audit.enforcement.steps', $case) }}" enctype="multipart/form-data" class="grid grid-cols-2 gap-3 border-t border-gray-100 p-4 text-sm sm:grid-cols-4" x-data="{ a: @jsv((string) old('action', 'reminder')) }">@csrf
                        <div><label for="s_action" class="form-label">Step</label><select id="s_action" name="action" x-model="a" class="form-input">@foreach($actions as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach</select></div>
                        <div><label for="s_on" class="form-label">Date</label><input id="s_on" name="done_on" type="date" required value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}" class="form-input"></div>
                        <div x-show="a === 'demand_notice' || a === 'payment'"><label for="s_amount" class="form-label" x-text="a === 'payment' ? 'Amount paid (₦)' : 'Amount demanded (₦)'">Amount (₦)</label><input id="s_amount" name="amount" type="number" step="0.01" min="0.01" class="form-input"></div>
                        <div><label for="s_follow" class="form-label">Next follow-up</label><input id="s_follow" name="follow_up_on" type="date" class="form-input"></div>
                        <div class="col-span-2 sm:col-span-4"><label for="s_note" class="form-label">Note</label><input id="s_note" name="note" maxlength="1000" class="form-input"></div>
                        <div class="col-span-2"><label for="s_files" class="form-label">Papers (optional)</label><input id="s_files" name="attachments[]" type="file" multiple class="block w-full text-sm"></div>
                        <div class="col-span-2 flex items-end"><button class="btn-secondary btn-sm">Record step</button></div>
                    </form>
                @endif
            </section>
        </div>

        <aside class="order-first min-w-0 space-y-4 lg:order-none">
            <section class="card card-body text-sm">
                <dl class="space-y-1">
                    <div class="flex justify-between gap-3"><dt class="text-gray-500">Demanded</dt><dd class="font-semibold tabular-nums">{{ (float) $case->amount_demanded > 0 ? $n($case->amount_demanded) : '—' }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-gray-500">Paid</dt><dd class="tabular-nums">{{ $n($case->amount_paid) }}</dd></div>
                    <div class="flex justify-between gap-3 border-t border-gray-100 pt-1"><dt class="text-gray-500">Owing</dt><dd @class(['font-semibold tabular-nums', 'text-red-700' => $case->outstanding() > 0])>{{ $n($case->outstanding()) }}</dd></div>
                </dl>
                @if($case->follow_up_on)<p @class(['mt-2', 'font-medium text-red-700' => $case->isFollowUpDue()])>Follow up by {{ $case->follow_up_on->format('j M Y') }}</p>@endif
                @if($case->closed_on)<p class="mt-2">Closed {{ $case->closed_on->format('j M Y') }}</p>@endif
            </section>

            @if($canResolve)
                <form method="POST" action="{{ route('tax-audit.enforcement.resolve', $case) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Resolve</p>
                    <label for="r_status" class="form-label">Result</label>
                    <select id="r_status" name="status" class="form-input">
                        <option value="complied">Complied (registered, filed or paid)</option>
                        @if($case->status !== ES::Legal)<option value="legal">Refer to Legal Services</option>@endif
                        <option value="closed">Close without compliance</option>
                    </select>
                    <label for="r_note" class="form-label">What was done</label><textarea id="r_note" name="note" rows="2" required maxlength="1000" class="form-input"></textarea>
                    <button class="btn-primary btn-sm">Save</button>
                </form>
            @endif
        </aside>
    </div>
</x-app-layout>
