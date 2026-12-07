@php use App\Enums\AuditPlanStatus as P; $n = fn ($a) => '₦'.number_format((float) $a, 2); @endphp
<x-app-layout :title="$plan->title">
    <x-slot name="header">{{ $plan->title }}</x-slot>
    @include('tax-audit.partials.nav')

    @if($errors->any())
        <div class="mb-4 rounded-md border border-red-200 bg-red-50 p-3 text-sm text-red-800" role="alert"><ul class="list-inside list-disc">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
    @endif

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <section class="card min-w-0 lg:col-span-2">
            <div class="card-header"><h3 class="font-semibold">Taxpayers in the plan ({{ $cases->count() }})</h3>
                @if($canEdit)<a href="{{ route('tax-audit.cases.create', ['plan' => $plan->id]) }}" class="btn-secondary btn-sm"><x-icon name="plus" class="h-4 w-4" /> Add a taxpayer</a>@endif</div>
            <div class="overflow-x-auto"><table class="table text-sm">
                <thead><tr><th>Taxpayer</th><th>Why selected</th><th>Audit</th><th>Lead</th><th>Stage</th><th class="text-right">Assessed</th></tr></thead>
                <tbody>
                @forelse($cases as $c)
                    <tr>
                        <td><a href="{{ route('tax-audit.cases.show', $c) }}" class="text-brand-700 hover:underline">{{ $c->taxpayer_name }}</a><div class="font-mono text-xs text-gray-500">{{ $c->number }}</div></td>
                        <td class="max-w-xs">{{ \Illuminate\Support\Str::limit($c->selection_reason, 90) }}</td>
                        <td class="whitespace-nowrap">{{ $c->audit_type->label() }}<div class="text-xs text-gray-500">{{ $c->periodLabel() }}</div></td>
                        <td>{{ $c->lead?->name ?? '—' }}</td>
                        <td><span class="badge {{ $c->status->badgeClasses() }}">{{ $c->status->label() }}</span></td>
                        <td class="text-right">{{ $c->assessed_total > 0 ? $n($c->assessed_total) : '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="py-6 text-center text-gray-500">No taxpayers yet.</td></tr>
                @endforelse
                </tbody>
            </table></div>
        </section>

        <aside class="min-w-0 space-y-4">
            <section class="card card-body space-y-2 text-sm">
                <p><span class="badge {{ $plan->status->badgeClasses() }}">{{ $plan->status->label() }}</span> <span class="text-gray-500">for {{ $plan->year }}</span></p>
                <p>Prepared by {{ $plan->preparer?->name }}@if($plan->submitted_at), sent {{ $plan->submitted_at->format('j M Y') }}@endif</p>
                @if($plan->approved_at)<p>Approved by {{ $plan->approver?->name }} on {{ $plan->approved_at->format('j M Y') }}</p>@endif
                @if($plan->return_note)<p class="rounded bg-gold-50 p-2 text-gold-900"><strong>{{ $plan->status === P::Returned ? 'Returned:' : 'Note:' }}</strong> {{ $plan->return_note }}</p>@endif
                @if($plan->notes && ! $canEdit)<p class="text-gray-700">{{ $plan->notes }}</p>@endif
            </section>

            @if($canEdit)
                <form method="POST" action="{{ route('tax-audit.plans.update', $plan) }}" class="card card-body space-y-2 text-sm">@csrf @method('PUT')
                    <label for="title" class="form-label">Title</label><input id="title" name="title" required maxlength="150" value="{{ old('title', $plan->title) }}" class="form-input">
                    <label for="notes" class="form-label">Approach and priorities</label><textarea id="notes" name="notes" rows="3" maxlength="2000" class="form-input">{{ old('notes', $plan->notes) }}</textarea>
                    <button class="btn-secondary btn-sm">Save</button>
                </form>
                <form method="POST" action="{{ route('tax-audit.plans.submit', $plan) }}" class="card card-body text-sm">@csrf
                    <p class="mb-2 text-gray-600">When the list is complete, send it to the Director for approval. No audit notice can go out until it is approved.</p>
                    <button class="btn-primary btn-sm" @disabled($cases->isEmpty())>Send for approval</button>
                </form>
            @endif

            @if($isManager && $plan->status === P::Submitted)
                <form method="POST" action="{{ route('tax-audit.plans.decide', $plan) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Your decision</p>
                    <label for="d_note" class="form-label">Note (needed to return it)</label><textarea id="d_note" name="note" rows="2" maxlength="2000" class="form-input"></textarea>
                    <div class="flex gap-2"><button name="decision" value="approve" class="btn-primary btn-sm">Approve</button><button name="decision" value="return" class="btn-secondary btn-sm">Return for changes</button></div>
                </form>
            @endif
        </aside>
    </div>
</x-app-layout>
