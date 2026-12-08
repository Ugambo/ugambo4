@php use App\Enums\TccStatus as TS; use App\Models\TccAdjustment; use App\Models\TccApplication; $n = fn ($a) => '₦'.number_format((float) $a, 2);
    $editable = $holds && $app->status->inReview();
    $canAdjust = $holds && ($app->status->inReview() || $app->status === TS::Recommended);
    $papers = $app->attachments->where('category', '!=', 'tcc_copy'); $copy = $app->attachments->firstWhere('category', 'tcc_copy'); @endphp
<x-app-layout :title="$app->number">
    <x-slot name="header">TCC application · {{ $app->taxpayer->name }}</x-slot>
    @include('tax-admin.partials.nav')

    <div class="mb-4 flex flex-wrap items-center gap-2">
        <span class="font-mono text-sm text-gray-600">{{ $app->number }}</span>
        <span class="badge {{ $app->status->badgeClasses() }}">{{ $app->status->label() }}</span>
        @if($app->isOverdue())<span class="badge bg-red-100 text-red-800">Overdue — due {{ $app->dueOn()->format('j M Y') }}</span>@endif
        @if($app->holder)<span class="text-sm text-gray-600">File with <strong>{{ $holds ? 'you' : $app->holder->name }}</strong> since {{ $app->held_since?->format('j M Y, H:i') }}</span>@endif
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            <form method="POST" action="{{ route('tax-admin.tcc.review', $app) }}" class="card">@csrf
                <div class="card-header"><h2 class="font-semibold">Assessment of the years covered</h2></div>
                <div class="overflow-x-auto"><table class="table">
                    <thead><tr><th>Year</th><th class="text-right">Income</th><th class="text-right">Tax due</th><th class="text-right">Tax paid</th><th>Receipts</th></tr></thead>
                    <tbody>
                    @foreach($app->years as $i => $y)
                        @php $adj = $app->adjustments->where('year', $y->year); @endphp
                        <tr>
                            @if($editable)
                                <td><input type="number" name="years[{{ $i }}][year]" value="{{ $y->year }}" min="2000" max="{{ today()->year }}" class="form-input w-24" aria-label="Year"></td>
                                <td><input type="number" step="0.01" min="0" name="years[{{ $i }}][income]" value="{{ $y->income }}" class="form-input w-36 text-right" aria-label="Income {{ $y->year }}"></td>
                                <td><input type="number" step="0.01" min="0" name="years[{{ $i }}][tax_assessed]" value="{{ $y->tax_assessed }}" class="form-input w-36 text-right" aria-label="Tax due {{ $y->year }}"></td>
                                <td><input type="number" step="0.01" min="0" name="years[{{ $i }}][tax_paid]" value="{{ $y->tax_paid }}" class="form-input w-36 text-right" aria-label="Tax paid {{ $y->year }}"></td>
                                <td><input name="years[{{ $i }}][receipts]" value="{{ $y->receipts }}" maxlength="255" class="form-input min-w-40" aria-label="Receipts {{ $y->year }}"></td>
                            @else
                                <td>{{ $y->year }}</td><td class="text-right tabular-nums">{{ $n($y->income) }}</td><td class="text-right tabular-nums">{{ $n($y->tax_assessed) }}</td><td class="text-right tabular-nums">{{ $n($y->tax_paid) }}</td><td class="text-xs">{{ $y->receipts }}</td>
                            @endif
                        </tr>
                        @if($adj->isNotEmpty())
                            <tr class="bg-gold-50 text-sm">
                                <td class="text-xs text-gray-600">after adjustments</td>
                                @foreach(['income', 'tax_assessed', 'tax_paid'] as $f)<td class="text-right font-medium tabular-nums">{{ $n($app->adjusted($y, $f)) }}</td>@endforeach
                                <td class="text-xs text-gray-600">{{ $adj->count() }} adjustment{{ $adj->count() === 1 ? '' : 's' }}</td>
                            </tr>
                        @endif
                    @endforeach
                    </tbody>
                    <tfoot><tr class="border-t-2 border-gray-300 font-semibold"><td colspan="3">Tax still to pay over the years (after adjustments)</td><td class="text-right tabular-nums {{ $app->outstanding() > 0 ? 'text-red-700' : '' }}">{{ $n($app->outstanding()) }}</td><td></td></tr></tfoot>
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
                    @if($editable)<button class="btn-secondary btn-sm mt-3">Save assessment</button>
                        <p class="mt-2 text-xs text-gray-500">The figures are filled in from the records when the application is received. To change one for a reason (income found elsewhere, a receipt not in the records), record an adjustment below so the reason stays on the file.</p>@endif
                </div>
            </form>

            <section class="card">
                <div class="card-header"><h2 class="font-semibold">Adjustments</h2></div>
                <ul class="divide-y divide-gray-100 text-sm">
                    @forelse($app->adjustments as $a)
                        <li class="px-4 py-2.5"><div class="flex flex-wrap justify-between gap-2"><span><strong>{{ $a->year }}</strong> · {{ $a->fieldLabel() }}</span><span class="tabular-nums font-medium {{ $a->amount < 0 ? 'text-red-700' : '' }}">{{ $a->amount < 0 ? '−' : '+' }}{{ $n(abs($a->amount)) }}</span></div>
                            <div class="whitespace-pre-line text-gray-700">{{ $a->reason }}</div><div class="text-xs text-gray-500">{{ $a->user->name }} · {{ $a->created_at->format('j M Y, H:i') }}</div></li>
                    @empty
                        <li class="px-4 py-4 text-center text-gray-500">No adjustments.</li>
                    @endforelse
                </ul>
                @if($canAdjust)
                    <form method="POST" action="{{ route('tax-admin.tcc.adjust', $app) }}" class="grid grid-cols-1 gap-2 border-t border-gray-100 p-4 text-sm sm:grid-cols-3">@csrf
                        <div><label for="adj_year" class="form-label">Year</label><select id="adj_year" name="year" class="form-input">@foreach($app->years as $y)<option value="{{ $y->year }}" @selected((int) old('year') === $y->year)>{{ $y->year }}</option>@endforeach</select></div>
                        <div><label for="adj_field" class="form-label">Figure</label><select id="adj_field" name="field" class="form-input">@foreach(TccAdjustment::FIELDS as $v => $l)<option value="{{ $v }}" @selected(old('field') === $v)>{{ $l }}</option>@endforeach</select></div>
                        <div><label for="adj_amount" class="form-label">Amount (₦; negative to take off)</label><input id="adj_amount" name="amount" type="number" step="0.01" required value="{{ old('amount') }}" class="form-input">@error('amount')<p class="form-error">{{ $message }}</p>@enderror</div>
                        <div class="sm:col-span-3"><label for="adj_reason" class="form-label">Reason</label><textarea id="adj_reason" name="reason" rows="2" required maxlength="1000" class="form-input">{{ old('reason') }}</textarea>@error('reason')<p class="form-error">{{ $message }}</p>@enderror @error('year')<p class="form-error">{{ $message }}</p>@enderror</div>
                        <div><button class="btn-secondary btn-sm">Record adjustment</button></div>
                    </form>
                @endif
            </section>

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
                <div class="card-header"><h2 class="font-semibold">Minutes</h2></div>
                <ol class="divide-y divide-gray-100 text-sm">
                    @foreach($app->minutes as $m)
                        <li class="px-4 py-2.5">
                            <div class="flex flex-wrap justify-between gap-2"><span><strong>{{ $m->user->name }}</strong> · {{ $m->actionLabel() }}@if($m->recipient) → <strong>{{ $m->recipient->name }}</strong>@endif</span><span class="text-xs text-gray-500">{{ $m->created_at->format('j M Y, H:i') }}</span></div>
                            @if($m->body)<div class="mt-1 whitespace-pre-line text-gray-700">{{ $m->body }}</div>@endif
                        </li>
                    @endforeach
                </ol>
                @if($holds && $app->status->isOpen())
                    <form method="POST" action="{{ route('tax-admin.tcc.note', $app) }}" class="space-y-2 border-t border-gray-100 p-4 text-sm">@csrf
                        <label for="note_body" class="form-label">Add a minute (the file stays with you)</label><textarea id="note_body" name="body" rows="2" required maxlength="2000" class="form-input"></textarea>
                        <button class="btn-secondary btn-sm">Add minute</button>
                    </form>
                @endif
            </section>

            <section class="card">
                <div class="card-header"><h2 class="font-semibold">Papers on the file</h2></div>
                <ul class="divide-y divide-gray-100 text-sm">
                    @forelse($papers as $p)
                        <li class="flex flex-wrap justify-between gap-2 px-4 py-2.5"><a href="{{ route('tax-admin.tcc.attachment', [$app, $p]) }}" class="text-brand-700 hover:underline">{{ $p->original_name }}</a><span class="text-xs text-gray-500">{{ $p->created_at->format('j M Y') }}</span></li>
                    @empty
                        <li class="px-4 py-4 text-center text-gray-500">No papers.</li>
                    @endforelse
                </ul>
                @if($holds && $app->status->isOpen())
                    <form method="POST" action="{{ route('tax-admin.tcc.papers', $app) }}" enctype="multipart/form-data" class="space-y-2 border-t border-gray-100 p-4 text-sm">@csrf
                        <label for="papers" class="form-label">Add papers (the application letter, returns, receipts…)</label><input id="papers" name="papers[]" type="file" multiple required class="form-input">
                        @error('papers')<p class="form-error">{{ $message }}</p>@enderror @error('papers.*')<p class="form-error">{{ $message }}</p>@enderror
                        <button class="btn-secondary btn-sm">Add to the file</button>
                    </form>
                @endif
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
                    @if($app->approver)<div class="flex justify-between gap-3"><dt class="text-gray-500">Approved by</dt><dd class="text-right">{{ $app->approver->name }}<div class="text-xs text-gray-500">{{ $app->approved_at->format('j M Y') }}</div></dd></div>@endif
                    @if($app->tcc_number)
                        <div class="flex justify-between gap-3 border-t border-gray-100 pt-1.5"><dt class="text-gray-500">Certificate</dt><dd class="font-mono text-xs">{{ $app->tcc_number }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-gray-500">Issued · valid to</dt><dd>{{ $app->issued_on->format('j M Y') }} · {{ $app->expires_on->format('j M Y') }}</dd></div>
                        @if($app->recorder)<div class="flex justify-between gap-3"><dt class="text-gray-500">Recorded by</dt><dd class="text-right">{{ $app->recorder->name }}</dd></div>@endif
                        @if($copy)<div class="flex justify-between gap-3"><dt class="text-gray-500">Copy</dt><dd><a href="{{ route('tax-admin.tcc.attachment', [$app, $copy]) }}" class="text-brand-700 hover:underline">Download</a></dd></div>@endif
                    @endif
                    @if($app->query_note && $app->status->isOpen())<div class="border-t border-gray-100 pt-1.5"><dt class="text-gray-500">Query to the taxpayer</dt><dd class="whitespace-pre-line">{{ $app->query_note }}</dd></div>@endif
                    @if($app->refusal_reason)<div class="border-t border-gray-100 pt-1.5"><dt class="text-gray-500">Refused by {{ $app->decider?->name }}</dt><dd class="whitespace-pre-line">{{ $app->refusal_reason }}</dd></div>@endif
                </dl>
                <p class="mt-3 border-t border-gray-100 pt-2 text-xs text-gray-500">The certificate is issued on the TCC platform. This file records the assessment, the minutes, the Director's approval and the number issued.</p>
            </section>

            @if($canDecide && $app->status === TS::Recommended)
                <form method="POST" action="{{ route('tax-admin.tcc.approve', $app) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Approve</p>
                    <label for="approve_body" class="form-label">Minute (optional)</label><textarea id="approve_body" name="body" rows="2" maxlength="2000" class="form-input"></textarea>
                    <button class="btn-primary btn-sm">Approve the certificate</button>
                    <p class="text-xs text-gray-500">The file goes back to {{ $app->recommender?->name ?? 'the officer' }} to issue it on the platform and record its number.</p>
                </form>
                <form method="POST" action="{{ route('tax-admin.tcc.send-back', $app) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Return for more work</p>
                    <label for="back_to" class="form-label">To</label><select id="back_to" name="to_user_id" class="form-input"><option value="">{{ $app->recommender?->name ?? 'The officer' }}</option>@foreach($recipients as $u)@if($u->id !== $app->recommended_by)<option value="{{ $u->id }}">{{ $u->name }}</option>@endif @endforeach</select>
                    <label for="back_body" class="form-label">What is to be done</label><textarea id="back_body" name="body" rows="2" required maxlength="2000" class="form-input"></textarea>
                    <button class="btn-secondary btn-sm">Return the file</button>
                </form>
            @endif
            @if($canDecide && ($app->status === TS::Recommended || $app->status->inReview()))
                <form method="POST" action="{{ route('tax-admin.tcc.refuse', $app) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Refuse</p>
                    <label for="refusal_reason" class="form-label">Reason (for the letter to the taxpayer)</label><textarea id="refusal_reason" name="refusal_reason" rows="2" required maxlength="2000" class="form-input"></textarea>
                    @error('refusal_reason')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-secondary btn-sm">Refuse the application</button>
                </form>
            @endif

            @if($holds && $app->status === TS::Approved)
                <form method="POST" action="{{ route('tax-admin.tcc.record', $app) }}" enctype="multipart/form-data" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Record the certificate issued on the platform</p>
                    <div><label for="tcc_number" class="form-label">Certificate number</label><input id="tcc_number" name="tcc_number" required maxlength="60" value="{{ old('tcc_number') }}" class="form-input font-mono">@error('tcc_number')<p class="form-error">{{ $message }}</p>@enderror</div>
                    <div class="grid grid-cols-2 gap-2">
                        <div><label for="issued_on" class="form-label">Issued on</label><input id="issued_on" name="issued_on" type="date" required value="{{ old('issued_on', today()->toDateString()) }}" max="{{ today()->toDateString() }}" class="form-input">@error('issued_on')<p class="form-error">{{ $message }}</p>@enderror</div>
                        <div><label for="expires_on" class="form-label">Valid to</label><input id="expires_on" name="expires_on" type="date" value="{{ old('expires_on') }}" class="form-input" placeholder="31 December">@error('expires_on')<p class="form-error">{{ $message }}</p>@enderror</div>
                    </div>
                    <div><label for="copy" class="form-label">Scanned copy (optional)</label><input id="copy" name="copy" type="file" class="form-input">@error('copy')<p class="form-error">{{ $message }}</p>@enderror</div>
                    <p class="text-xs text-gray-500">Blank "valid to" means 31 December of the year of issue.</p>
                    <button class="btn-primary btn-sm">Record and close the file</button>
                </form>
            @endif

            @if($holds && $app->status === TS::UnderReview)
                <form method="POST" action="{{ route('tax-admin.tcc.recommend', $app) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Recommend to the Director</p>
                    @if($approvers->isEmpty())
                        <p class="text-gray-600">No Director is set for the department: ask ICT to set the head under Admin.</p>
                    @else
                        <label for="rec_to" class="form-label">To</label><select id="rec_to" name="to_user_id" class="form-input">@foreach($approvers as $u)<option value="{{ $u->id }}">{{ $u->name }}</option>@endforeach</select>
                        <label for="rec_body" class="form-label">Your minute</label><textarea id="rec_body" name="body" rows="3" required maxlength="2000" class="form-input" placeholder="Assessed for the three years; tax paid in full…">{{ old('body') }}</textarea>
                        <button class="btn-primary btn-sm" @disabled(! $app->allChecked())>Recommend</button>
                        @if(! $app->allChecked())<p class="text-xs text-gray-500">Tick and save every check first.</p>@endif
                    @endif
                    @error('to_user_id')<p class="form-error">{{ $message }}</p>@enderror
                </form>
            @endif
            @if($holds && in_array($app->status, [TS::Received, TS::UnderReview], true))
                <form method="POST" action="{{ route('tax-admin.tcc.query', $app) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Query the taxpayer</p>
                    <label for="query_note" class="form-label">What is missing</label><textarea id="query_note" name="query_note" rows="2" required maxlength="2000" class="form-input"></textarea>
                    <button class="btn-secondary btn-sm">Record query</button>
                </form>
            @endif
            @if($holds && $app->status->isOpen() && $recipients->isNotEmpty())
                <form method="POST" action="{{ route('tax-admin.tcc.send', $app) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Send the file</p>
                    <label for="send_to" class="form-label">To</label><select id="send_to" name="to_user_id" class="form-input">@foreach($recipients as $u)<option value="{{ $u->id }}" @selected((int) old('to_user_id') === $u->id)>{{ $u->name }}{{ $u->designation ? ' · '.$u->designation : '' }}</option>@endforeach</select>
                    <label for="send_body" class="form-label">Minute</label><textarea id="send_body" name="body" rows="2" required maxlength="2000" class="form-input" placeholder="For your check of the 2024 receipts, please.">{{ old('body') }}</textarea>
                    @error('to_user_id')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-secondary btn-sm">Send</button>
                </form>
            @endif
            @if($canCallFor)
                <form method="POST" action="{{ route('tax-admin.tcc.call-for', $app) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Call for the file</p>
                    <label for="call_body" class="form-label">Minute (optional)</label><textarea id="call_body" name="body" rows="2" maxlength="2000" class="form-input"></textarea>
                    <button class="btn-secondary btn-sm">Call for it</button>
                </form>
            @endif
        </aside>
    </div>
</x-app-layout>
