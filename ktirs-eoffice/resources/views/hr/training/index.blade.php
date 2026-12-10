<x-app-layout :title="'Training plan '.$year">
    <x-slot name="header">Training plan {{ $year }}</x-slot>
    @include('hr.training.nav')
    @php $me = auth()->user(); @endphp

    <div class="mb-4 flex flex-wrap items-center gap-2">
        <form method="GET" class="flex items-center gap-2 text-sm"><label for="year" class="text-gray-600">Year</label>
            <select id="year" name="year" class="form-input w-28" onchange="this.form.submit()">@foreach($years as $y)<option value="{{ $y }}" @selected($y === $year)>{{ $y }}</option>@endforeach</select></form>
        @if($plan)<span class="badge {{ $plan->status->badgeClasses() }}">{{ $plan->status->label() }}</span>
            @if($plan->approved_at)<span class="text-xs text-gray-500">Approved by {{ $plan->approver?->name }} on {{ $plan->approved_at->format('j M Y') }}</span>@endif
        @endif
        @if($waiting)<a href="{{ route('hr.training.nominations.index', ['status' => 'to_me']) }}" class="ml-auto btn-secondary btn-sm">{{ $waiting }} {{ $waiting === 1 ? 'nomination' : 'nominations' }} waiting for you</a>@endif
    </div>

    @if(! $plan)
        <section class="card card-body text-sm">
            <p class="text-gray-600">There is no training plan for {{ $year }} yet.</p>
            @if($manager && $year >= today()->year - 1 && $year <= today()->year + 2)
                <form method="POST" action="{{ route('hr.training.plans.store') }}" class="mt-3">@csrf<input type="hidden" name="year" value="{{ $year }}">
                    <button class="btn-primary btn-sm"><x-icon name="plus" class="h-4 w-4" /> Start the {{ $year }} plan</button></form>
            @endif
        </section>
    @else
        @if($plan->return_note && $plan->status->value === 'draft')
            <div class="mb-4 rounded-md border border-gold-300 bg-gold-50 px-4 py-2 text-sm text-gold-900"><span class="font-medium">Returned by the Executive Chairman:</span> {{ $plan->return_note }}</div>
        @endif
        @error('plan')<div class="mb-4 rounded-md border border-red-300 bg-red-50 px-4 py-2 text-sm text-red-800">{{ $message }}</div>@enderror

        <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
            <div class="min-w-0 space-y-6 lg:col-span-2">
                <section class="card">
                    <div class="card-header flex flex-wrap items-center justify-between gap-2"><h2 class="font-semibold">Programmes</h2>
                        @if($manager && $plan->status->value !== 'submitted')<a href="{{ route('hr.training.programmes.create', ['year' => $year]) }}" class="btn-primary btn-sm"><x-icon name="plus" class="h-4 w-4" /> Add a programme</a>@endif</div>
                    <div class="overflow-x-auto"><table class="table">
                        <thead><tr><th>Programme</th><th>Dates</th><th class="text-right">Places</th><th class="text-right">Cost per head (₦)</th><th>Status</th></tr></thead>
                        <tbody>
                        @forelse($programmes as $p)
                            <tr>
                                <td class="min-w-56"><a href="{{ route('hr.training.programmes.show', $p) }}" class="font-medium text-brand-700 hover:underline">{{ $p->title }}</a>
                                    <div class="text-xs text-gray-500">{{ $p->kind->label() }}{{ $p->provider ? ' · '.$p->provider : '' }}{{ $p->target ? ' · For '.$p->target : '' }}</div></td>
                                <td class="whitespace-nowrap">{{ $p->dates() }}<div class="text-xs text-gray-500">{{ $p->venue }}</div></td>
                                <td class="whitespace-nowrap text-right">{{ $p->taken }}{{ $p->places ? ' of '.$p->places : '' }}</td>
                                <td class="text-right">{{ $p->cost_per_head !== null ? number_format((float) $p->cost_per_head, 2) : '—' }}</td>
                                <td class="min-w-32"><span class="badge whitespace-normal {{ $p->status->badgeClasses() }}">{{ $p->stageLabel() }}</span>
                                    @if($n = $mine->get($p->id))<div class="mt-1"><a href="{{ route('hr.training.nominations.show', $n) }}" class="text-xs text-brand-700 hover:underline">You: {{ $n->status->label() }}</a></div>@endif</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="py-6 text-center text-gray-500">No programmes {{ $manager ? 'yet. Add the first one.' : 'open yet.' }}</td></tr>
                        @endforelse
                        </tbody>
                    </table></div>
                    @if($programmes->isNotEmpty() && ($manager || $me->isEc()))
                        <div class="border-t border-gray-100 px-4 py-2 text-xs text-gray-500">{{ $programmes->count() }} programmes; {{ number_format($programmes->sum('places')) }} places; about ₦{{ number_format($programmes->sum(fn ($p) => (float) $p->cost_per_head * (int) $p->places), 2) }} if every place is filled.</div>
                    @endif
                </section>
            </div>

            <aside class="order-first min-w-0 space-y-4 lg:order-none">
                <section class="card card-body text-sm text-gray-600">
                    <p>HR draws up the year's training plan and the Executive Chairman approves it. Heads of department then nominate their staff, and any officer may ask to attend. After the training each officer sends a short report back to HR, and the training goes on their record.</p>
                </section>

                @if($manager && $plan->status->value === 'draft' && $programmes->isNotEmpty())
                    <form method="POST" action="{{ route('hr.training.plans.submit', $plan) }}" class="card card-body space-y-2 text-sm">@csrf
                        <p class="font-semibold">Send the plan for approval</p>
                        <p class="text-gray-600">The Executive Chairman is told. Programmes cannot be changed while the plan is with the EC.</p>
                        <button class="btn-primary btn-sm">Send to the Executive Chairman</button>
                    </form>
                @endif

                @if($me->isEc() && $plan->status->value === 'submitted')
                    <form method="POST" action="{{ route('hr.training.plans.decide', $plan) }}" class="card card-body space-y-2 text-sm" x-data="{ a: 'approve' }">@csrf
                        <p class="font-semibold">Approve the plan</p>
                        <label class="flex items-center gap-2"><input type="radio" name="action" value="approve" x-model="a"> Approve: nominations open</label>
                        <label class="flex items-center gap-2"><input type="radio" name="action" value="return" x-model="a"> Return to HR</label>
                        <textarea name="note" rows="2" maxlength="2000" :required="a === 'return'" :placeholder="a === 'return' ? 'What should change' : 'Note (optional)'" aria-label="Note" class="form-input">{{ old('note') }}</textarea>
                        @error('note')<p class="form-error">{{ $message }}</p>@enderror
                        <button class="btn-primary btn-sm">Record</button>
                    </form>
                @endif

                @if($manager || $me->isEc())
                    <section class="card">
                        <div class="card-header"><h2 class="font-semibold">Plan trail</h2></div>
                        <ol class="divide-y divide-gray-100 text-sm">
                            @forelse($plan->events->sortByDesc('id')->take(12) as $e)
                                <li class="px-4 py-2"><div class="text-xs text-gray-500">{{ $e->created_at->format('j M Y') }} · {{ $e->user?->name ?? 'e-Office' }}</div>{{ $e->body }}</li>
                            @empty
                                <li class="px-4 py-2 text-gray-500">Nothing yet.</li>
                            @endforelse
                        </ol>
                    </section>
                @endif
            </aside>
        </div>
    @endif
</x-app-layout>
