@php use App\Enums\TccStatus as TS; use App\Models\TccApplication; $n = fn ($a) => '₦'.number_format((float) $a, 2);
    $editable = $canWork && in_array($app->status, [TS::Received, TS::UnderReview, TS::Query], true); @endphp
<x-app-layout :title="$app->number">
    <x-slot name="header">TCC application · {{ $app->taxpayer->name }}</x-slot>
    @include('tax-admin.partials.nav')

    <div class="mb-4 flex flex-wrap items-center gap-2">
        <span class="font-mono text-sm text-gray-600">{{ $app->number }}</span>
        <span class="badge {{ $app->status->badgeClasses() }}">{{ $app->status->label() }}</span>
        @if($app->isOverdue())<span class="badge bg-red-100 text-red-800">Overdue — due {{ $app->dueOn()->format('j M Y') }}</span>@endif
        @if($app->status === TS::Issued)<a href="{{ route('tax-admin.tcc.certificate', $app) }}" class="btn-primary btn-sm ml-auto">Certificate (PDF)</a>@endif
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            <form method="POST" action="{{ route('tax-admin.tcc.review', $app) }}" class="card">@csrf
                <div class="card-header"><h2 class="font-semibold">Years covered</h2></div>
                <div class="overflow-x-auto"><table class="table">
                    <thead><tr><th>Year</th><th class="text-right">Income</th><th class="text-right">Tax assessed</th><th class="text-right">Tax paid</th><th>Receipts</th></tr></thead>
                    <tbody>
                    @foreach($app->years as $i => $y)
                        <tr>
                            @if($editable)
                                <td><input type="number" name="years[{{ $i }}][year]" value="{{ $y->year }}" min="2000" max="{{ today()->year }}" class="form-input w-24" aria-label="Year"></td>
                                <td><input type="number" step="0.01" min="0" name="years[{{ $i }}][income]" value="{{ $y->income }}" class="form-input w-36 text-right" aria-label="Income {{ $y->year }}"></td>
                                <td><input type="number" step="0.01" min="0" name="years[{{ $i }}][tax_assessed]" value="{{ $y->tax_assessed }}" class="form-input w-36 text-right" aria-label="Tax assessed {{ $y->year }}"></td>
                                <td><input type="number" step="0.01" min="0" name="years[{{ $i }}][tax_paid]" value="{{ $y->tax_paid }}" class="form-input w-36 text-right" aria-label="Tax paid {{ $y->year }}"></td>
                                <td><input name="years[{{ $i }}][receipts]" value="{{ $y->receipts }}" maxlength="255" class="form-input min-w-40" aria-label="Receipts {{ $y->year }}"></td>
                            @else
                                <td>{{ $y->year }}</td><td class="text-right tabular-nums">{{ $n($y->income) }}</td><td class="text-right tabular-nums">{{ $n($y->tax_assessed) }}</td><td class="text-right tabular-nums">{{ $n($y->tax_paid) }}</td><td class="text-xs">{{ $y->receipts }}</td>
                            @endif
                        </tr>
                    @endforeach
                    </tbody>
                </table></div>
                @error('years')<p class="form-error px-4">{{ $message }}</p>@enderror
                <div class="border-t border-gray-100 p-4 text-sm">
                    <p class="mb-2 font-semibold">Checks</p>
                    <ul class="space-y-1">
                        @foreach(TccApplication::CHECKS as $k => $label)
                            <li><label class="flex items-start gap-2"><input type="checkbox" name="checks[{{ $k }}]" value="1" @checked(! empty($app->checks[$k])) @disabled(! $editable) class="mt-0.5 rounded border-gray-300"> {{ $label }}</label></li>
                        @endforeach
                    </ul>
                    @error('checks')<p class="form-error">{{ $message }}</p>@enderror
                    @if($editable)<button class="btn-secondary btn-sm mt-3">Save review</button>@endif
                </div>
            </form>

            @if($owing->isNotEmpty())
                <section class="card border-red-200">
                    <div class="card-header"><h2 class="font-semibold text-red-800">Assessments not fully paid</h2></div>
                    <ul class="divide-y divide-gray-100 text-sm">
                        @foreach($owing as $a)
                            <li class="flex flex-wrap items-center justify-between gap-2 px-4 py-2.5"><a href="{{ route('tax-admin.assessments.show', $a) }}" class="font-mono text-xs text-brand-700 hover:underline">{{ $a->number }}</a><span>{{ $a->year }}</span><span class="tabular-nums">balance {{ $n($a->balance()) }}</span></li>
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
                <dl class="space-y-1.5">
                    <div><dt class="text-gray-500">Taxpayer</dt><dd><a href="{{ route('tax-admin.taxpayers.show', $app->taxpayer) }}" class="text-brand-700 hover:underline">{{ $app->taxpayer->label() }}</a></dd></div>
                    @if($app->purpose)<div><dt class="text-gray-500">Purpose</dt><dd>{{ $app->purpose }}</dd></div>@endif
                    <div class="flex justify-between gap-3"><dt class="text-gray-500">Received</dt><dd>{{ $app->received_on->format('j M Y') }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-gray-500">Office</dt><dd class="text-right">{{ $app->office->name }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-gray-500">Received by</dt><dd class="text-right">{{ $app->creator->name }}</dd></div>
                    @if($app->recommender)<div class="flex justify-between gap-3"><dt class="text-gray-500">Recommended by</dt><dd class="text-right">{{ $app->recommender->name }}</dd></div>@endif
                    @if($app->tcc_number)
                        <div class="flex justify-between gap-3 border-t border-gray-100 pt-1.5"><dt class="text-gray-500">Certificate</dt><dd class="font-mono text-xs">{{ $app->tcc_number }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-gray-500">Issued · valid to</dt><dd>{{ $app->issued_on->format('j M Y') }} · {{ $app->expires_on->format('j M Y') }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-gray-500">Verify code</dt><dd class="font-mono text-xs">{{ $app->verify_code }}</dd></div>
                    @endif
                    @if($app->query_note && $app->status->isOpen())<div class="border-t border-gray-100 pt-1.5"><dt class="text-gray-500">Query to the taxpayer</dt><dd class="whitespace-pre-line">{{ $app->query_note }}</dd></div>@endif
                    @if($app->refusal_reason)<div class="border-t border-gray-100 pt-1.5"><dt class="text-gray-500">Refused by {{ $app->decider?->name }}</dt><dd class="whitespace-pre-line">{{ $app->refusal_reason }}</dd></div>@endif
                </dl>
            </section>

            @if($canWork && $app->status === TS::UnderReview)
                <form method="POST" action="{{ route('tax-admin.tcc.recommend', $app) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="text-gray-600">When every check is ticked and saved, recommend the certificate to the manager.</p>
                    <button class="btn-primary btn-sm" @disabled(! $app->allChecked())>Recommend issue</button>
                </form>
            @endif
            @if($canWork && in_array($app->status, [TS::Received, TS::UnderReview], true))
                <form method="POST" action="{{ route('tax-admin.tcc.query', $app) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Query the taxpayer</p>
                    <label for="query_note" class="form-label">What is missing</label><textarea id="query_note" name="query_note" rows="2" required maxlength="2000" class="form-input"></textarea>
                    <button class="btn-secondary btn-sm">Record query</button>
                </form>
            @endif
            @if($isManager && $app->status === TS::Recommended)
                <form method="POST" action="{{ route('tax-admin.tcc.issue', $app) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="text-gray-600">Issue the certificate, valid to 31 December {{ today()->year }}.</p>
                    <button class="btn-primary btn-sm">Issue the certificate</button>
                </form>
            @endif
            @if($isManager && $app->status->isOpen())
                <form method="POST" action="{{ route('tax-admin.tcc.refuse', $app) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Refuse</p>
                    <label for="refusal_reason" class="form-label">Reason (for the letter to the taxpayer)</label><textarea id="refusal_reason" name="refusal_reason" rows="2" required maxlength="2000" class="form-input"></textarea>
                    <button class="btn-secondary btn-sm">Refuse the application</button>
                </form>
            @endif
        </aside>
    </div>
</x-app-layout>
