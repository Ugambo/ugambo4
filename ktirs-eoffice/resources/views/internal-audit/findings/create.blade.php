<x-app-layout title="Record a finding">
    <x-slot name="header">Record an audit finding</x-slot>
    @include('internal-audit.partials.nav')
    @php $fixedUnit = $engagement?->directorate_id ?? $auditQuery?->directorate_id; @endphp

    <form method="POST" action="{{ route('internal-audit.findings.store') }}" enctype="multipart/form-data" class="card card-body max-w-3xl space-y-4 text-sm">@csrf
        @if($engagement)<input type="hidden" name="audit_engagement_id" value="{{ $engagement->id }}">@endif
        @if($auditQuery)<input type="hidden" name="audit_query_id" value="{{ $auditQuery->id }}">@endif
        @if($engagement || $auditQuery)
            <p class="rounded bg-gray-50 p-3">
                @if($engagement)On audit <a href="{{ route('internal-audit.engagements.show', $engagement) }}" class="font-mono text-brand-700 hover:underline">{{ $engagement->number }}</a>: {{ $engagement->title }}.@endif
                @if($auditQuery) From query <a href="{{ route('internal-audit.queries.show', $auditQuery) }}" class="font-mono text-brand-700 hover:underline">{{ $auditQuery->number }}</a>.@endif
            </p>
        @endif
        <div><label for="directorate_id" class="form-label">Department or unit</label>
            @if($fixedUnit)
                <input type="hidden" name="directorate_id" value="{{ $fixedUnit }}"><p id="directorate_id" class="form-input bg-gray-50">{{ $units->firstWhere('id', $fixedUnit)?->name }}</p>
            @else
                <select id="directorate_id" name="directorate_id" required class="form-input"><option value="">Choose…</option>@foreach($units as $u)<option value="{{ $u->id }}" @selected(old('directorate_id') == $u->id)>{{ $u->name }}</option>@endforeach</select>
            @endif
            @error('directorate_id')<p class="form-error">{{ $message }}</p>@enderror @error('audit_engagement_id')<p class="form-error">{{ $message }}</p>@enderror</div>
        <div><label for="title" class="form-label">Finding</label><input id="title" name="title" required maxlength="255" value="{{ old('title') }}" placeholder="For example: Imprest retired late, without receipts" class="form-input">@error('title')<p class="form-error">{{ $message }}</p>@enderror</div>
        <div><label for="observation" class="form-label">What was observed (condition, criteria, cause, effect)</label><textarea id="observation" name="observation" rows="6" required maxlength="10000" class="form-input">{{ old('observation') }}</textarea>@error('observation')<p class="form-error">{{ $message }}</p>@enderror</div>
        <div><label for="recommendation" class="form-label">Recommendation</label><textarea id="recommendation" name="recommendation" rows="4" required maxlength="10000" class="form-input">{{ old('recommendation') }}</textarea>@error('recommendation')<p class="form-error">{{ $message }}</p>@enderror</div>
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <div><label for="risk" class="form-label">Risk</label><select id="risk" name="risk" required class="form-input">@foreach($risks as $v => $l)<option value="{{ $v }}" @selected(old('risk', 'medium') === $v)>{{ $l }}</option>@endforeach</select></div>
            <div><label for="amount_involved" class="form-label">Amount involved, ₦ (optional)</label><input id="amount_involved" name="amount_involved" type="number" step="0.01" min="0" value="{{ old('amount_involved') }}" class="form-input">@error('amount_involved')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label for="attachments" class="form-label">Evidence (optional)</label><input id="attachments" name="attachments[]" type="file" multiple class="block w-full text-sm"></div>
        </div>
        @if($registerRisks->isNotEmpty())
            @php $riskOptions = $registerRisks->when($fixedUnit, fn ($c) => $c->sortByDesc(fn ($r) => $r->directorate_id === $fixedUnit))
                ->map(fn ($r) => ['id' => $r->id, 'name' => $r->number.' · '.$r->title, 'detail' => ($r->directorate?->name ?? '—').' · '.$r->level()->label().' ('.$r->score.')'])->values()->all(); @endphp
            <div><label for="audit_risk_id" class="form-label">Risk in the register this bears on (optional)</label>
                <x-picker name="audit_risk_id" id="audit_risk_id" :options="$riskOptions" :selected="old('audit_risk_id', request('risk'))" placeholder="Search the risk register…" />
                @error('audit_risk_id')<p class="form-error">{{ $message }}</p>@enderror</div>
        @endif
        <p class="text-xs text-gray-500">The head of the department is asked for management's response within {{ $days }} working days. For a high risk, their Executive Director is told too.</p>
        <div class="flex flex-wrap gap-2"><button class="btn-primary">Record the finding</button>
            <a href="{{ $engagement ? route('internal-audit.engagements.show', $engagement) : route('internal-audit.findings.index') }}" class="btn-secondary">Cancel</a></div>
    </form>
</x-app-layout>
