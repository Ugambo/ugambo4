<x-app-layout :title="$forecast->number">
    <x-slot name="header">{{ $forecast->title }}</x-slot>
    @include('planning.nav')
    @php $edit = $officer && $forecast->isEditable(); $share = $months ? $months / 12 : 0; $aside = $edit || $forecast->status === 'submitted' || $errors->has('status'); @endphp

    <div class="mb-4 flex flex-wrap items-center gap-2">
        <span class="font-mono text-sm text-gray-600">{{ $forecast->number }}</span>
        <span class="badge {{ $forecast->statusClasses() }}">{{ $forecast->statusLabel() }}</span>
        <span class="badge bg-gray-100 text-gray-700">{{ $forecast->year }}</span>
        <span class="badge bg-gray-100 text-gray-700">{{ $forecast->methodLabel() }}</span>
    </div>

    <div class="mb-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
        <div class="card card-body"><div class="text-xs text-gray-500">Low case</div><div class="text-lg font-semibold">₦{{ number_format($totals['low']) }}</div></div>
        <div class="card card-body"><div class="text-xs text-gray-500">Expected</div><div class="text-lg font-semibold text-brand-800">₦{{ number_format($totals['expected']) }}</div></div>
        <div class="card card-body"><div class="text-xs text-gray-500">High case</div><div class="text-lg font-semibold">₦{{ number_format($totals['high']) }}</div></div>
        <div class="card card-body"><div class="text-xs text-gray-500">Collected {{ $months ? 'to '.\Carbon\Carbon::create($forecast->year, $months)->format('M') : 'so far' }}</div>
            <div class="text-lg font-semibold">₦{{ number_format($actual->sum()) }}</div>
            @if($months && $totals['expected'] > 0)<div class="text-xs text-gray-500">{{ round($actual->sum() / ($totals['expected'] * $share) * 100, 1) }}% of the expected for {{ $months }} {{ \Illuminate\Support\Str::plural('month', $months) }}</div>@endif</div>
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div @class(['min-w-0 space-y-6', 'lg:col-span-2' => $aside, 'lg:col-span-3' => ! $aside])>
            <form method="POST" action="{{ route('planning.forecasts.update', $forecast) }}" class="space-y-6">@csrf @method('PUT')
                <section class="card">
                    <div class="card-body space-y-3 text-sm">
                        @if($edit)
                            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <div><label for="title" class="form-label">Title</label><input id="title" name="title" required maxlength="200" value="{{ old('title', $forecast->title) }}" class="form-input"></div>
                                <div><label for="method" class="form-label">Method</label>
                                    <select id="method" name="method" class="form-input">@foreach(\App\Models\RevenueForecast::METHODS as $v => $l)<option value="{{ $v }}" @selected(old('method', $forecast->method) === $v)>{{ $l }}</option>@endforeach</select></div>
                            </div>
                            <div><label for="assumptions" class="form-label">Assumptions</label><textarea id="assumptions" name="assumptions" rows="3" required maxlength="5000" class="form-input">{{ old('assumptions', $forecast->assumptions) }}</textarea></div>
                        @else
                            <div><h3 class="font-medium text-gray-500">Assumptions</h3><p class="whitespace-pre-line">{{ $forecast->assumptions }}</p></div>
                            <p class="text-xs text-gray-500">Prepared by {{ $forecast->preparer?->name }}@if($forecast->decider) · {{ $forecast->status === 'returned' ? 'returned' : 'approved' }} by {{ $forecast->decider->name }}, {{ $forecast->decided_at?->format('j M Y') }}@endif</p>
                            @if($forecast->decision_note)<p class="whitespace-pre-line rounded bg-gray-50 p-2">{{ $forecast->decision_note }}</p>@endif
                        @endif
                    </div>
                </section>

                <section class="card">
                    <div class="card-header"><h2 class="font-semibold">By tax head</h2></div>
                    <div class="overflow-x-auto"><table class="table">
                        <thead><tr><th>Tax head</th><th class="text-right">{{ $forecast->year - 1 }} collected</th><th class="text-right">Low</th><th class="text-right">Expected</th><th class="text-right">High</th>
                            @if($months)<th class="text-right">Collected</th><th class="text-right">Against plan</th>@endif</tr></thead>
                        <tbody>
                        @foreach($forecast->lines as $l)
                            @php $got = $l->tax_head_id ? ($actual[$l->tax_head_id] ?? 0) : $actual->sum(); $due = (float) $l->expected * $share; $pc = $due > 0 ? round($got / $due * 100, 1) : null; @endphp
                            <tr>
                                <td class="min-w-40">{{ $l->label }}@if(! $edit && $l->note)<div class="text-xs text-gray-500">{{ $l->note }}</div>@endif</td>
                                <td class="whitespace-nowrap text-right text-gray-500">{{ number_format((float) $l->base_amount) }}</td>
                                @if($edit)
                                    @foreach(['low', 'expected', 'high'] as $f)
                                        <td class="min-w-40"><input name="lines[{{ $l->id }}][{{ $f }}]" type="number" step="0.01" min="0" required value="{{ old('lines.'.$l->id.'.'.$f, (float) $l->$f) }}" aria-label="{{ $l->label }}: {{ $f }}" class="form-input text-right text-sm"></td>
                                    @endforeach
                                @else
                                    <td class="whitespace-nowrap text-right">{{ number_format((float) $l->low) }}</td>
                                    <td class="whitespace-nowrap text-right font-medium">{{ number_format((float) $l->expected) }}</td>
                                    <td class="whitespace-nowrap text-right">{{ number_format((float) $l->high) }}</td>
                                @endif
                                @if($months)
                                    <td class="whitespace-nowrap text-right">{{ number_format($got) }}</td>
                                    <td class="text-right"><span class="badge {{ \App\Models\PlanningKpi::toneClasses(\App\Models\PlanningKpi::tone($pc)) }}">{{ $pc !== null ? $pc.'%' : '—' }}</span></td>
                                @endif
                            </tr>
                            @if($edit)<tr class="border-t-0"><td></td><td colspan="4" class="pt-0"><input name="lines[{{ $l->id }}][note]" maxlength="300" value="{{ old('lines.'.$l->id.'.note', $l->note) }}" aria-label="{{ $l->label }}: note" placeholder="Note on this head (optional)" class="form-input text-xs"></td>@if($months)<td colspan="2"></td>@endif</tr>@endif
                            @error('lines.'.$l->id.'.expected')<tr><td colspan="7" class="form-error">{{ $message }}</td></tr>@enderror
                        @endforeach
                        </tbody>
                        <tfoot class="font-semibold"><tr><td>Total</td><td class="text-right text-gray-500">{{ number_format($totals['base']) }}</td><td class="text-right">{{ number_format($totals['low']) }}</td><td class="text-right">{{ number_format($totals['expected']) }}</td><td class="text-right">{{ number_format($totals['high']) }}</td>
                            @if($months)<td class="text-right">{{ number_format($actual->sum()) }}</td><td></td>@endif</tr></tfoot>
                    </table></div>
                    @if($months)<p class="px-4 pb-3 text-xs text-gray-500">"Against plan" compares what accepted office returns show collected for {{ $months }} {{ \Illuminate\Support\Str::plural('month', $months) }} with {{ $months }}/12 of the expected figure.</p>@endif
                </section>
                @if($edit)<div><button class="btn-primary">Save the figures</button></div>@endif
            </form>

            @include('procurement.partials.trail', ['events' => $forecast->events])
            <form method="POST" action="{{ route('planning.forecasts.comment', $forecast) }}" class="card card-body space-y-2 text-sm">@csrf
                <label for="body" class="form-label">Write a message on the forecast</label>
                <textarea id="body" name="body" rows="2" required maxlength="5000" class="form-input"></textarea>
                <div><button class="btn-secondary btn-sm">Send</button></div>
            </form>
        </div>

        @if($aside)
        <aside class="order-first min-w-0 space-y-4 lg:order-none">
            @error('status')<div class="card card-body text-sm text-red-700">{{ $message }}</div>@enderror
            @if($edit)
                <form method="POST" action="{{ route('planning.forecasts.submit', $forecast) }}" class="card card-body space-y-2 text-sm" data-confirm="Send this forecast for approval? Save any changes first.">@csrf
                    <p class="font-semibold">Send for approval</p>
                    <p class="text-xs text-gray-500">It goes to {{ $approver?->name ?? 'the approver' }}. Save the figures first.</p>
                    <button class="btn-primary btn-sm">Send</button>
                </form>
            @endif
            @if($forecast->status === 'submitted')
                @if($isApprover)
                    <form method="POST" action="{{ route('planning.forecasts.decide', $forecast) }}" class="card card-body space-y-2 text-sm" x-data="{ d: 'approve' }">@csrf
                        <p class="font-semibold">Approve this forecast?</p>
                        <label class="flex items-center gap-2"><input type="radio" name="decision" value="approve" x-model="d"> Approve</label>
                        <label class="flex items-center gap-2"><input type="radio" name="decision" value="return" x-model="d"> Return for changes</label>
                        <textarea name="note" rows="2" maxlength="2000" :required="d === 'return'" aria-label="Note" placeholder="Note (needed if returned)" class="form-input"></textarea>
                        @error('note')<p class="form-error">{{ $message }}</p>@enderror
                        <button class="btn-primary btn-sm">Send</button>
                        <p class="text-xs text-gray-500">Approving it replaces any forecast approved earlier for {{ $forecast->year }}.</p>
                    </form>
                @else
                    <section class="card card-body text-sm text-gray-600">Waiting for {{ $approver?->name ?? 'approval' }}.</section>
                @endif
            @endif
        </aside>
        @endif
    </div>
</x-app-layout>
