@php $n = fn ($a) => '₦'.number_format((float) $a, 2); @endphp
<x-app-layout :title="$line->code.' '.$line->name">
    <x-slot name="header">{{ $line->code }} · {{ $line->name }}</x-slot>
    @include('finance.partials.nav')

    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-gray-600">{{ $line->directorate?->name ?? 'Agency-wide' }} · {{ $line->category->label() }}@unless($line->is_active) · <span class="font-medium text-red-700">inactive</span>@endunless</p>
        <form method="GET" class="flex items-center gap-2"><label for="year" class="text-sm text-gray-600">Year</label>
            <select id="year" name="year" onchange="this.form.submit()" class="form-input w-28">@foreach(range(now()->year + 1, now()->year - 5) as $y)<option value="{{ $y }}" @selected($y === $year)>{{ $y }}</option>@endforeach</select>
            <noscript><button class="btn-secondary btn-sm">Show</button></noscript></form>
    </div>

    <div class="mb-6 grid grid-cols-2 gap-3 lg:grid-cols-6">
        @foreach([['Appropriation', $f['allocation']], ['Adjustments', $f['adjustments']], ['Revised budget', $f['revised']], ['Committed', $f['committed']], ['Paid', $f['paid']], ['Available', $f['available']]] as [$label, $value])
            <div class="card min-w-0 break-words p-4"><div class="text-xs uppercase tracking-wide text-gray-500">{{ $label }}</div>
                <div @class(['mt-1 font-semibold', 'text-red-700' => $value < 0])>{{ $n($value) }}</div></div>
        @endforeach
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            <section class="card">
                <div class="card-header"><h3 class="font-semibold">Supplementary budgets, reductions and virements, {{ $year }}</h3></div>
                <div class="overflow-x-auto"><table class="table">
                    <thead><tr><th>Date</th><th>Kind</th><th>Approval reference</th><th class="text-right">Amount</th><th>By</th></tr></thead>
                    <tbody>
                    @forelse($adjustments as $a)
                        @php $other = $a->counterpart(); @endphp
                        <tr><td class="whitespace-nowrap">{{ $a->created_at->format('j M Y') }}</td>
                            <td>{{ $a->kind->label() }}@if($other)<div class="text-xs text-gray-500">{{ $a->kind->adds() ? 'from' : 'to' }} {{ $other->line?->label() }}</div>@endif @if($a->note)<div class="text-xs text-gray-500">{{ $a->note }}</div>@endif</td>
                            <td>{{ $a->reference }}</td>
                            <td @class(['text-right', 'text-red-700' => $a->amount < 0])>{{ $n($a->amount) }}</td>
                            <td>{{ $a->recorder?->name }}</td></tr>
                    @empty
                        <tr><td colspan="5" class="py-4 text-center text-gray-500">None this year.</td></tr>
                    @endforelse
                    </tbody>
                </table></div>
            </section>

            <section class="card">
                <div class="card-header"><h3 class="font-semibold">Vouchers charged to this line, {{ $year }}</h3></div>
                <div class="overflow-x-auto"><table class="table">
                    <thead><tr><th>Voucher</th><th>Approved</th><th>Payee</th><th class="text-right">Amount</th><th class="text-right">Paid</th><th>Status</th></tr></thead>
                    <tbody>
                    @forelse($vouchers as $v)
                        <tr><td><a href="{{ route('documents.show', $v) }}" class="font-mono text-xs text-brand-700 hover:underline">{{ $v->reference }}</a><div class="text-xs text-gray-500">{{ \Illuminate\Support\Str::limit($v->subject, 50) }}</div></td>
                            <td class="whitespace-nowrap">{{ $v->approved_at?->format('j M Y') }}</td>
                            <td>{{ $v->meta['payee_name'] ?? '—' }}</td>
                            <td class="text-right">{{ $n($v->total_amount) }}</td>
                            <td class="text-right">{{ $n($v->paid_sum) }}</td>
                            <td>@if($v->pay_status)<span class="badge {{ $v->pay_status->badgeClasses() }}">{{ $v->pay_status->label() }}</span>@endif</td></tr>
                    @empty
                        <tr><td colspan="6" class="py-4 text-center text-gray-500">No approved vouchers this year.</td></tr>
                    @endforelse
                    </tbody>
                </table></div>
            </section>

            <section class="card">
                <div class="card-header"><h3 class="font-semibold">Payments, {{ $year }}</h3></div>
                <div class="overflow-x-auto"><table class="table">
                    <thead><tr><th>Payment</th><th>Paid on</th><th>Voucher</th><th>Payee</th><th class="text-right">Gross</th></tr></thead>
                    <tbody>
                    @forelse($payments as $p)
                        <tr @class(['text-gray-400 line-through' => $p->isReversed()])><td><a href="{{ route('finance.payments.show', $p) }}" class="font-mono text-xs text-brand-700 hover:underline">{{ $p->number }}</a></td>
                            <td class="whitespace-nowrap">{{ $p->paid_on->format('j M Y') }}</td><td class="font-mono text-xs">{{ $p->voucher?->reference }}</td>
                            <td>{{ $p->payee_name }}</td><td class="text-right">{{ $n($p->gross_amount) }}</td></tr>
                    @empty
                        <tr><td colspan="5" class="py-4 text-center text-gray-500">No payments this year.</td></tr>
                    @endforelse
                    </tbody>
                </table></div>
            </section>
        </div>

        @if($canEdit)
            <div class="min-w-0 space-y-6">
                <section class="card">
                    <div class="card-header"><h3 class="font-semibold">Appropriation for {{ $year }}</h3></div>
                    <form method="POST" action="{{ route('finance.budget.allocate', $line) }}" class="card-body space-y-3">
                        @csrf
                        <input type="hidden" name="year" value="{{ $year }}">
                        <div><label for="alloc_amount" class="form-label">Approved budget (₦)</label>
                            <input id="alloc_amount" name="amount" type="number" step="0.01" min="0" value="{{ old('amount', $f['allocation'] ?: '') }}" required class="form-input">
                            @error('amount')<p class="form-error">{{ $message }}</p>@enderror
                            <p class="mt-1 text-xs text-gray-500">The appropriation as passed. Use a supplementary budget or a virement for changes during the year.</p></div>
                        <button class="btn-primary">Save</button>
                    </form>
                </section>

                <section class="card" x-data="{ kind: '{{ old('kind', 'supplementary') }}' }">
                    <div class="card-header"><h3 class="font-semibold">Change the budget</h3></div>
                    <form method="POST" action="{{ route('finance.budget.adjust', $line) }}" class="card-body space-y-3">
                        @csrf
                        <input type="hidden" name="year" value="{{ $year }}">
                        <div><label for="kind" class="form-label">Change</label>
                            <select id="kind" name="kind" x-model="kind" class="form-input">
                                <option value="supplementary">Supplementary budget (adds)</option>
                                <option value="reduction">Reduction (takes away)</option>
                                <option value="virement">Virement to another line</option>
                            </select></div>
                        <div x-show="kind === 'virement'" x-cloak><label for="to_line_id" class="form-label">Move to</label>
                            <select id="to_line_id" name="to_line_id" class="form-input"><option value="">Choose a line</option>@foreach($otherLines as $o)<option value="{{ $o->id }}" @selected((string) old('to_line_id') === (string) $o->id)>{{ $o->label() }}</option>@endforeach</select>
                            @error('to_line_id')<p class="form-error">{{ $message }}</p>@enderror</div>
                        <div><label for="adj_amount" class="form-label">Amount (₦)</label><input id="adj_amount" name="amount" type="number" step="0.01" min="0.01" required class="form-input"></div>
                        <div><label for="reference" class="form-label">Approval reference</label><input id="reference" name="reference" value="{{ old('reference') }}" required maxlength="100" placeholder="EC's approval or memo number" class="form-input">
                            @error('reference')<p class="form-error">{{ $message }}</p>@enderror</div>
                        <div><label for="note" class="form-label">Note</label><textarea id="note" name="note" rows="2" maxlength="500" class="form-input">{{ old('note') }}</textarea></div>
                        <button class="btn-primary">Record change</button>
                    </form>
                </section>

                <section class="card">
                    <div class="card-header"><h3 class="font-semibold">Edit line</h3></div>
                    <form method="POST" action="{{ route('finance.budget.lines.update', $line) }}" class="card-body space-y-3">
                        @csrf @method('PUT')
                        <div><label for="code" class="form-label">Economic code</label><input id="code" name="code" value="{{ old('code', $line->code) }}" required maxlength="30" class="form-input font-mono">@error('code')<p class="form-error">{{ $message }}</p>@enderror</div>
                        <div><label for="name" class="form-label">Name</label><input id="name" name="name" value="{{ old('name', $line->name) }}" required maxlength="150" class="form-input"></div>
                        <div><label for="category" class="form-label">Category</label><select id="category" name="category" class="form-input">@foreach(\App\Enums\BudgetCategory::options() as $v => $l)<option value="{{ $v }}" @selected($line->category->value === $v)>{{ $l }}</option>@endforeach</select></div>
                        <div><label for="directorate_id" class="form-label">Department</label>
                            <select id="directorate_id" name="directorate_id" class="form-input"><option value="">Agency-wide</option>@foreach(\App\Models\Directorate::orderBy('name')->get(['id', 'name']) as $d)<option value="{{ $d->id }}" @selected($line->directorate_id === $d->id)>{{ $d->name }}</option>@endforeach</select></div>
                        <input type="hidden" name="is_active" value="0">
                        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" value="1" @checked($line->is_active) class="rounded border-gray-300"> Active (vouchers can be charged to it)</label>
                        <button class="btn-secondary">Save line</button>
                    </form>
                </section>
            </div>
        @endif
    </div>
</x-app-layout>
