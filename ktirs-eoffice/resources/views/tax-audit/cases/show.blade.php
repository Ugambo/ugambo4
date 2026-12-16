@php
    use App\Enums\AuditStatus as S;
    $n = fn ($a) => '₦'.number_format((float) $a, 2);
    $assessed = $case->assessed(); $collected = $case->collected(); $balance = $case->balance();
    $editFindings = $canWork && in_array($case->status, [S::InProgress, S::Objected], true);
    $collecting = $canWork && in_array($case->status, [S::FindingsIssued, S::Agreed, S::Instalments, S::Legal, S::Objected], true) && $balance > 0;
@endphp
<x-app-layout :title="$case->number">
    <x-slot name="header">{{ $case->taxpayer_name }}</x-slot>
    @include('tax-audit.partials.nav')

    <div class="mb-4 flex flex-wrap items-center gap-2">
        <span class="font-mono text-sm text-gray-600">{{ $case->number }}</span>
        <span class="badge {{ $case->status->badgeClasses() }}">{{ $case->status->label() }}</span>
        @if($case->outcome)<span class="badge bg-gray-100 text-gray-700">{{ $case->outcome->label() }}</span>@endif
        @if($legalMatter)<a href="{{ route('legal.matters.show', $legalMatter) }}" class="badge bg-red-50 text-red-800 hover:underline">Legal matter {{ $legalMatter->number }}: {{ mb_strtolower($legalMatter->status->label()) }}</a>@endif
        <span class="ml-auto flex flex-wrap gap-2">
            @if($canWork && in_array($case->status, [S::Planned, S::Notified, S::InProgress], true))<a href="{{ route('tax-audit.cases.edit', $case) }}" class="btn-secondary btn-sm">Edit details</a>@endif
            @if($case->notice_issued_on)<a href="{{ route('tax-audit.cases.letter', [$case, 'notice']) }}" class="btn-secondary btn-sm">Audit notice (PDF)</a>@endif
            @if($case->findings_issued_on)<a href="{{ route('tax-audit.cases.letter', [$case, 'findings']) }}" class="btn-secondary btn-sm">Findings letter (PDF)</a>@endif
        </span>
    </div>

    @if($errors->any())
        <div class="mb-4 rounded-md border border-red-200 bg-red-50 p-3 text-sm text-red-800" role="alert">
            <ul class="list-inside list-disc">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
        </div>
    @endif

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            <section class="card">
                <div class="card-header"><h3 class="font-semibold">Taxpayer and audit</h3></div>
                <dl class="card-body grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
                    <div><dt class="text-gray-500">Taxpayer</dt><dd class="font-medium">{{ $case->taxpayer_name }}</dd><dd class="text-gray-600">{{ $case->taxpayer_type->label() }}</dd></div>
                    <div><dt class="text-gray-500">TIN</dt><dd class="font-mono">{{ $case->tin ?? '—' }}</dd></div>
                    <div><dt class="text-gray-500">Address · phone</dt><dd>{{ $case->address ?? '—' }}@if($case->phone) · {{ $case->phone }}@endif</dd></div>
                    <div><dt class="text-gray-500">Tax office</dt><dd>{{ $case->office?->name ?? '—' }}</dd></div>
                    <div><dt class="text-gray-500">Audit</dt><dd>{{ $case->audit_type->label() }}, {{ $case->period_from->format('j M Y') }} to {{ $case->period_to->format('j M Y') }}</dd></div>
                    <div><dt class="text-gray-500">Taxes</dt><dd>{{ $case->taxHeads()->pluck('name')->join(', ') ?: 'All' }}</dd></div>
                    <div class="sm:col-span-2"><dt class="text-gray-500">Why selected</dt><dd>{{ $case->selection_reason }}</dd></div>
                    <div><dt class="text-gray-500">Plan</dt><dd>@if($case->plan)<a href="{{ route('tax-audit.plans.show', $case->plan) }}" class="text-brand-700 hover:underline">{{ $case->plan->title }}</a> ({{ $case->plan->status->label() }})@else Opened outside the plan @endif</dd></div>
                    <div><dt class="text-gray-500">Key dates</dt><dd>Notice {{ $case->notice_issued_on?->format('j M Y') ?? '—' }} · started {{ $case->fieldwork_started_on?->format('j M Y') ?? '—' }} · findings {{ $case->findings_issued_on?->format('j M Y') ?? '—' }}</dd></div>
                    @if($case->objection_grounds)<div class="sm:col-span-2"><dt class="text-gray-500">Objection</dt><dd>{{ $case->objection_grounds }}</dd></div>@endif
                    @if($case->closing_note)<div class="sm:col-span-2"><dt class="text-gray-500">Closed {{ $case->closed_on?->format('j M Y') }} by {{ $case->closer?->name }}</dt><dd>{{ $case->closing_note }}</dd></div>@endif
                </dl>
            </section>

            <section class="card">
                <div class="card-header"><h3 class="font-semibold">Findings</h3>@if($editFindings)<span class="text-sm text-gray-500">Add or correct the findings, then issue them</span>@endif</div>
                <div class="overflow-x-auto"><table class="table text-sm">
                    <thead><tr><th>Item</th><th class="text-right">Tax underpaid</th><th class="text-right">Penalty</th><th class="text-right">Interest</th><th class="text-right">Total</th>@if($editFindings)<th></th>@endif</tr></thead>
                    <tbody>
                    @forelse($case->findings as $f)
                        <tr>
                            <td class="min-w-[12rem]">@if($f->taxHead)<span class="text-xs font-medium text-gray-500">{{ $f->taxHead->name }}</span><br>@endif{{ $f->description }}
                                <div class="text-xs text-gray-500">Due {{ $n($f->tax_due) }}, paid {{ $n($f->tax_paid) }}@if($f->note) · {{ $f->note }}@endif</div></td>
                            <td class="text-right">{{ $n($f->difference()) }}</td>
                            <td class="text-right">{{ $n($f->penalty) }}</td><td class="text-right">{{ $n($f->interest) }}</td><td class="text-right font-medium">{{ $n($f->additional()) }}</td>
                            @if($editFindings)
                                <td class="whitespace-nowrap text-right">
                                    <form method="POST" action="{{ route('tax-audit.cases.findings.destroy', [$case, $f]) }}" class="inline">@csrf @method('DELETE')<button class="text-xs text-red-700 hover:underline" data-confirm="Remove this finding?">Remove</button></form>
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-4 text-center text-gray-500">No findings yet.</td></tr>
                    @endforelse
                    </tbody>
                    @if($case->findings->isNotEmpty())
                        <tfoot><tr class="font-semibold"><td>Additional tax</td><td class="text-right">{{ $n($case->findings->sum(fn ($f) => $f->difference())) }}</td><td class="text-right">{{ $n($case->findings->sum('penalty')) }}</td><td class="text-right">{{ $n($case->findings->sum('interest')) }}</td><td class="text-right">{{ $n($assessed) }}</td>@if($editFindings)<td></td>@endif</tr></tfoot>
                    @endif
                </table></div>
                @if($editFindings)
                    <form method="POST" action="{{ route('tax-audit.cases.findings.store', $case) }}" class="grid grid-cols-2 gap-3 border-t border-gray-100 p-4 text-sm sm:grid-cols-6">
                        @csrf
                        <div class="col-span-2"><label for="f_head" class="form-label">Tax</label><select id="f_head" name="tax_head_id" class="form-input"><option value="">—</option>@foreach($taxHeads as $h)<option value="{{ $h->id }}">{{ $h->name }}</option>@endforeach</select></div>
                        <div class="col-span-2 sm:col-span-4"><label for="f_desc" class="form-label">Period and item</label><input id="f_desc" name="description" required maxlength="250" placeholder="e.g. 2024: housing allowance not taxed" class="form-input">@error('description')<p class="form-error">{{ $message }}</p>@enderror</div>
                        @foreach(['tax_due' => 'Tax due', 'tax_paid' => 'Tax paid', 'penalty' => 'Penalty', 'interest' => 'Interest'] as $k => $l)
                            <div><label for="f_{{ $k }}" class="form-label">{{ $l }} (₦)</label><input id="f_{{ $k }}" name="{{ $k }}" type="number" step="0.01" min="0" class="form-input"></div>
                        @endforeach
                        <div class="col-span-2"><label for="f_note" class="form-label">Note</label><input id="f_note" name="note" maxlength="250" class="form-input"></div>
                        <div class="col-span-2 sm:col-span-6"><button class="btn-secondary btn-sm">Add finding</button></div>
                    </form>
                @endif
            </section>

            <section class="card">
                <div class="card-header"><h3 class="font-semibold">Records requested from the taxpayer</h3></div>
                <div class="overflow-x-auto"><table class="table text-sm">
                    <thead><tr><th>Record</th><th>Requested</th><th>By</th><th>Received</th></tr></thead>
                    <tbody>
                    @forelse($case->documentsRequested as $d)
                        <tr>
                            <td>{{ $d->description }}</td><td class="whitespace-nowrap">{{ $d->requested_on->format('j M Y') }}</td>
                            <td @class(['whitespace-nowrap', 'text-red-700' => $d->isOverdue()])>{{ $d->due_on?->format('j M Y') ?? '—' }}</td>
                            <td class="whitespace-nowrap">
                                @if($d->received_on){{ $d->received_on->format('j M Y') }}
                                @elseif($canWork)
                                    <form method="POST" action="{{ route('tax-audit.cases.documents.received', [$case, $d]) }}" class="flex items-center gap-1">@csrf
                                        <label for="rcv{{ $d->id }}" class="sr-only">Received on</label><input id="rcv{{ $d->id }}" name="received_on" type="date" value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}" class="form-input w-36 py-1 text-xs">
                                        <button class="btn-secondary btn-sm">Received</button></form>
                                @else <span class="text-gray-500">Not yet</span> @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="py-4 text-center text-gray-500">None requested.</td></tr>
                    @endforelse
                    </tbody>
                </table></div>
                @if($canWork && in_array($case->status, [S::Notified, S::InProgress, S::Objected], true))
                    <details class="border-t border-gray-100 px-4 py-3 text-sm"><summary class="cursor-pointer text-brand-700">Request more records</summary>
                        <form method="POST" action="{{ route('tax-audit.cases.documents', $case) }}" class="mt-3 space-y-2">@csrf
                            @foreach(range(0, 2) as $i)
                                <div class="grid grid-cols-3 gap-2"><label class="sr-only" for="rq{{ $i }}">Record</label><input id="rq{{ $i }}" name="documents[{{ $i }}][description]" maxlength="200" placeholder="Record" class="form-input col-span-2">
                                    <label class="sr-only" for="rqd{{ $i }}">By</label><input id="rqd{{ $i }}" name="documents[{{ $i }}][due_on]" type="date" class="form-input"></div>
                            @endforeach
                            @error('documents')<p class="form-error">{{ $message }}</p>@enderror
                            <button class="btn-secondary btn-sm">Request</button></form>
                    </details>
                @endif
            </section>

            @if($case->findings_issued_on || $case->collections->isNotEmpty())
                <section class="card">
                    <div class="card-header"><h3 class="font-semibold">Payments of the assessment</h3><span class="text-sm text-gray-500">As seen on the bank statement or receipt</span></div>
                    <div class="overflow-x-auto"><table class="table text-sm">
                        <thead><tr><th>Date</th><th>Reference</th><th class="text-right">Amount</th><th>Recorded by</th></tr></thead>
                        <tbody>
                        @forelse($case->collections as $c)
                            <tr><td class="whitespace-nowrap">{{ $c->received_on->format('j M Y') }}</td><td>{{ $c->reference }}@if($c->note)<div class="text-xs text-gray-500">{{ $c->note }}</div>@endif</td><td class="text-right">{{ $n($c->amount) }}</td><td>{{ $c->recorder?->name }}</td></tr>
                        @empty
                            <tr><td colspan="4" class="py-4 text-center text-gray-500">Nothing paid yet.</td></tr>
                        @endforelse
                        </tbody>
                    </table></div>
                    @if($collecting)
                        <form method="POST" action="{{ route('tax-audit.cases.collections', $case) }}" class="grid grid-cols-2 gap-3 border-t border-gray-100 p-4 text-sm sm:grid-cols-5">@csrf
                            <div><label for="c_on" class="form-label">Paid on</label><input id="c_on" name="received_on" type="date" required value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}" class="form-input"></div>
                            <div><label for="c_amount" class="form-label">Amount (₦)</label><input id="c_amount" name="amount" type="number" step="0.01" min="0.01" max="{{ $balance }}" required class="form-input">@error('amount')<p class="form-error">{{ $message }}</p>@enderror</div>
                            <div class="col-span-2"><label for="c_ref" class="form-label">Receipt / bank reference</label><input id="c_ref" name="reference" required maxlength="100" class="form-input">@error('reference')<p class="form-error">{{ $message }}</p>@enderror</div>
                            <div class="flex items-end"><button class="btn-secondary btn-sm">Record payment</button></div>
                        </form>
                    @endif
                </section>
            @endif

            @include('working-papers.section', ['owner' => $case, 'papers' => $case->papers, 'canPaper' => $canPaper,
                'storeRoute' => route('tax-audit.cases.papers.store', $case), 'gate' => 'the findings are issued'])

            <section class="card">
                <div class="card-header"><h3 class="font-semibold">Case record</h3></div>
                <ol class="divide-y divide-gray-100 text-sm">
                    @foreach($case->events as $e)
                        <li class="flex gap-3 px-4 py-2.5"><span class="w-24 shrink-0 text-gray-500">{{ $e->happened_on->format('j M Y') }}</span>
                            <div class="min-w-0"><span class="font-medium">{{ $e->label() }}</span>@if($e->note)<span class="text-gray-700"> — {{ $e->note }}</span>@endif<div class="text-xs text-gray-500">{{ $e->user?->name }}</div></div></li>
                    @endforeach
                </ol>
                @if($case->attachments->isNotEmpty())
                    <div class="border-t border-gray-100 px-4 py-3 text-sm"><p class="mb-1 text-gray-500">Working papers</p>
                        <ul>@foreach($case->attachments as $a)<li><a href="{{ route('tax-audit.cases.attachment', [$case, $a]) }}" class="text-brand-700 hover:underline">{{ $a->original_name }}</a> <span class="text-xs text-gray-500">{{ $a->created_at->format('j M Y') }}</span></li>@endforeach</ul></div>
                @endif
                @if($canWork)
                    <form method="POST" action="{{ route('tax-audit.cases.events', $case) }}" enctype="multipart/form-data" class="grid grid-cols-2 gap-3 border-t border-gray-100 p-4 text-sm sm:grid-cols-4">@csrf
                        <div><label for="e_kind" class="form-label">Add</label><select id="e_kind" name="kind" class="form-input">@foreach($manualKinds as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
                        <div><label for="e_on" class="form-label">Date</label><input id="e_on" name="happened_on" type="date" required value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}" class="form-input"></div>
                        <div class="col-span-2"><label for="e_files" class="form-label">Papers (optional)</label><input id="e_files" name="attachments[]" type="file" multiple class="block w-full text-sm">@error('attachments.*')<p class="form-error">{{ $message }}</p>@enderror</div>
                        <div class="col-span-2 sm:col-span-4"><label for="e_note" class="form-label">What happened</label><textarea id="e_note" name="note" rows="2" required maxlength="2000" class="form-input"></textarea>@error('note')<p class="form-error">{{ $message }}</p>@enderror</div>
                        <div class="col-span-2 sm:col-span-4"><button class="btn-secondary btn-sm">Add to the record</button></div>
                    </form>
                @endif
            </section>
        </div>

        <aside class="order-first min-w-0 space-y-4 lg:order-none">
            <section class="card card-body text-sm">
                <dl class="space-y-1">
                    <div class="flex justify-between gap-3"><dt class="text-gray-500">Assessed</dt><dd class="font-semibold tabular-nums">{{ $n($assessed) }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-gray-500">Paid</dt><dd class="tabular-nums">{{ $n($collected) }}</dd></div>
                    <div class="flex justify-between gap-3 border-t border-gray-100 pt-1"><dt class="text-gray-500">Owing</dt><dd @class(['font-semibold tabular-nums', 'text-red-700' => $balance > 0])>{{ $n($balance) }}</dd></div>
                </dl>
                @if($case->response_due_on && $case->status === S::FindingsIssued)<p @class(['mt-2', 'text-red-700' => $case->response_due_on->isPast()])>Response due by {{ $case->response_due_on->format('j M Y') }}</p>@endif
                @if($case->instalments)<p class="mt-2">{{ $case->instalments }} instalments from {{ $case->first_instalment_on?->format('j M Y') }}</p>@endif
            </section>

            <section class="card card-body text-sm">
                <p class="text-gray-500">Audit team</p>
                <p class="mt-1 font-medium">{{ $case->lead?->name ?? 'No lead yet' }} @if($case->lead)<span class="text-xs font-normal text-gray-500">(lead)</span>@endif</p>
                @foreach($case->members as $m)<p>{{ $m->name }}</p>@endforeach
                @if($isManager && $case->status !== S::Closed)
                    <details class="mt-3"><summary class="cursor-pointer text-brand-700">Assign the team</summary>
                        <form method="POST" action="{{ route('tax-audit.cases.team', $case) }}" class="mt-2 space-y-2">@csrf
                            <label for="t_lead" class="form-label">Lead</label><select id="t_lead" name="lead_id" required class="form-input"><option value="">Choose</option>@foreach($auditors as $u)<option value="{{ $u->id }}" @selected($case->lead_id === $u->id)>{{ $u->name }}</option>@endforeach</select>
                            @error('lead_id')<p class="form-error">{{ $message }}</p>@enderror
                            <label for="t_members" class="form-label">Members</label><select id="t_members" name="member_ids[]" multiple size="4" class="form-input">@foreach($auditors as $u)<option value="{{ $u->id }}" @selected($case->members->contains('id', $u->id))>{{ $u->name }}</option>@endforeach</select>
                            <button class="btn-secondary btn-sm">Save team</button></form>
                    </details>
                @endif
            </section>

            @if($canWork)
                @if($case->status === S::Planned)
                    <form method="POST" action="{{ route('tax-audit.cases.notice', $case) }}" class="card card-body space-y-2 text-sm">@csrf
                        <p class="font-semibold">Issue the audit notice</p>
                        @if($case->plan && $case->plan->status !== \App\Enums\AuditPlanStatus::Approved)<p class="text-gold-900">The plan is not approved yet.</p>@endif
                        <label for="n_on" class="form-label">Date of the notice</label><input id="n_on" name="issued_on" type="date" required value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}" class="form-input">
                        @error('issued_on')<p class="form-error">{{ $message }}</p>@enderror
                        <p class="form-label">Records to make available</p>
                        @foreach(['Payroll and PAYE schedules', 'Audited accounts and ledgers', 'Evidence of tax remitted'] as $i => $suggest)
                            <div class="grid grid-cols-5 gap-1"><label class="sr-only" for="nd{{ $i }}">Record</label><input id="nd{{ $i }}" name="documents[{{ $i }}][description]" value="{{ $suggest }}" maxlength="200" class="form-input col-span-3 py-1 text-xs">
                                <label class="sr-only" for="ndd{{ $i }}">By</label><input id="ndd{{ $i }}" name="documents[{{ $i }}][due_on]" type="date" value="{{ today()->addDays(14)->toDateString() }}" class="form-input col-span-2 py-1 text-xs"></div>
                        @endforeach
                        <label for="n_note" class="form-label">Note</label><input id="n_note" name="note" maxlength="500" class="form-input">
                        <button class="btn-primary btn-sm">Record the notice</button>
                    </form>
                @elseif($case->status === S::Notified)
                    <form method="POST" action="{{ route('tax-audit.cases.start', $case) }}" class="card card-body space-y-2 text-sm">@csrf
                        <p class="font-semibold">Start the audit</p>
                        <label for="s_on" class="form-label">{{ $case->audit_type === \App\Enums\AuditType::Field ? 'First visit' : 'Review started' }}</label><input id="s_on" name="started_on" type="date" required value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}" class="form-input">
                        @error('started_on')<p class="form-error">{{ $message }}</p>@enderror
                        <label for="s_note" class="form-label">Note</label><input id="s_note" name="note" maxlength="500" class="form-input">
                        <button class="btn-primary btn-sm">Start</button>
                    </form>
                @elseif(in_array($case->status, [S::InProgress, S::Objected], true))
                    <form method="POST" action="{{ route('tax-audit.cases.issue-findings', $case) }}" class="card card-body space-y-2 text-sm">@csrf
                        <p class="font-semibold">{{ $case->status === S::Objected ? 'Issue revised findings' : 'Issue the findings' }}</p>
                        <p class="text-gray-600">Additional tax: <strong>{{ $n($assessed) }}</strong>. The taxpayer has {{ \App\Models\Setting::get('audit_response_days', 21) }} days to pay or object.</p>
                        <label for="i_on" class="form-label">Date of the letter</label><input id="i_on" name="issued_on" type="date" required value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}" class="form-input">
                        @error('issued_on')<p class="form-error">{{ $message }}</p>@enderror
                        <label for="i_note" class="form-label">Note</label><input id="i_note" name="note" maxlength="500" class="form-input">
                        <button class="btn-primary btn-sm" @disabled($assessed <= 0)>Issue findings</button>
                    </form>
                @elseif($case->status === S::FindingsIssued)
                    <form method="POST" action="{{ route('tax-audit.cases.response', $case) }}" class="card card-body space-y-2 text-sm" x-data="{ r: 'accepted' }">@csrf
                        <p class="font-semibold">The taxpayer's response</p>
                        <div class="flex gap-4"><label class="flex items-center gap-1"><input type="radio" name="response" value="accepted" x-model="r"> Accepted</label><label class="flex items-center gap-1"><input type="radio" name="response" value="objected" x-model="r"> Objected</label></div>
                        <label for="r_on" class="form-label">Date received</label><input id="r_on" name="responded_on" type="date" required value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}" class="form-input">
                        <label for="r_grounds" class="form-label" x-text="r === 'objected' ? 'Grounds of objection' : 'Note'">Note</label><textarea id="r_grounds" name="grounds" rows="2" maxlength="2000" class="form-input"></textarea>
                        @error('grounds')<p class="form-error">{{ $message }}</p>@enderror
                        <button class="btn-primary btn-sm">Record response</button>
                    </form>
                @endif

                @if($isManager)
                    @if(in_array($case->status, [S::Agreed, S::FindingsIssued], true) && $balance > 0)
                        <details class="card card-body text-sm"><summary class="cursor-pointer font-semibold">Agree payment by instalments</summary>
                            <form method="POST" action="{{ route('tax-audit.cases.instalments', $case) }}" class="mt-2 space-y-2">@csrf
                                <label for="ins_n" class="form-label">Number of instalments</label><input id="ins_n" name="instalments" type="number" min="2" max="36" required class="form-input">
                                <label for="ins_on" class="form-label">First instalment by</label><input id="ins_on" name="first_on" type="date" required class="form-input">
                                <label for="ins_note" class="form-label">Note</label><input id="ins_note" name="note" maxlength="500" class="form-input">
                                <button class="btn-secondary btn-sm">Record instalments</button></form></details>
                    @endif
                    @if(in_array($case->status, [S::FindingsIssued, S::Objected, S::Agreed, S::Instalments], true))
                        <details class="card card-body text-sm"><summary class="cursor-pointer font-semibold">Refer to Legal Services</summary>
                            <form method="POST" action="{{ route('tax-audit.cases.legal', $case) }}" class="mt-2 space-y-2">@csrf
                                <label for="l_note" class="form-label">Why, and what Legal is asked to do</label><textarea id="l_note" name="note" rows="3" required maxlength="2000" class="form-input"></textarea>
                                @error('note')<p class="form-error">{{ $message }}</p>@enderror
                                <button class="btn-secondary btn-sm">Refer to Legal</button></form></details>
                    @endif
                    <details class="card card-body text-sm" @if($errors->has('outcome')) open @endif><summary class="cursor-pointer font-semibold">Close the case</summary>
                        <form method="POST" action="{{ route('tax-audit.cases.close', $case) }}" class="mt-2 space-y-2">@csrf
                            <label for="cl_outcome" class="form-label">Outcome</label><select id="cl_outcome" name="outcome" class="form-input">@foreach($outcomes as $v => $l)<option value="{{ $v }}" @selected($v === ($balance <= 0 && $assessed > 0 ? 'settled' : ($assessed <= 0 ? 'nil' : 'withdrawn')))>{{ $l }}</option>@endforeach</select>
                            @error('outcome')<p class="form-error">{{ $message }}</p>@enderror
                            <label for="cl_note" class="form-label">Note</label><textarea id="cl_note" name="note" rows="2" maxlength="2000" class="form-input"></textarea>
                            <button class="btn-secondary btn-sm">Close</button></form></details>
                @endif
            @elseif($isManager && $case->status === S::Closed)
                <details class="card card-body text-sm"><summary class="cursor-pointer font-semibold">Reopen the case</summary>
                    <form method="POST" action="{{ route('tax-audit.cases.reopen', $case) }}" class="mt-2 space-y-2">@csrf
                        <label for="ro_note" class="form-label">Why</label><textarea id="ro_note" name="note" rows="2" required maxlength="1000" class="form-input"></textarea>
                        <button class="btn-secondary btn-sm">Reopen</button></form></details>
            @endif
        </aside>
    </div>
</x-app-layout>
