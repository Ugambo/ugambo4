@php use App\Enums\CaseStatus as CS; @endphp
<x-app-layout :title="$case->number">
    <x-slot name="header">{{ $case->subject }}</x-slot>
    @if($module)@include('taxpayer-service.partials.nav')@endif

    <div class="mb-4 flex flex-wrap items-center gap-2">
        <span class="font-mono text-sm text-gray-600">{{ $case->number }}</span>
        <span class="badge {{ $case->status->badgeClasses() }}">{{ $case->status->label() }}</span>
        @if($case->urgent)<span class="badge bg-red-100 text-red-800">Urgent</span>@endif
        @if($case->isOverdue())<span class="badge bg-red-100 text-red-800">Overdue since {{ $case->due_on->format('j M') }}</span>@endif
        <a href="{{ route('taxpayer-service.cases.slip', $case) }}" class="btn-secondary btn-sm ml-auto"><x-icon name="document" class="h-4 w-4" /> Acknowledgment slip</a>
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            <section class="card">
                <dl class="card-body grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
                    <div><dt class="text-gray-500">From</dt><dd>{{ $case->contact_name }}
                        @if($case->taxpayer)<div class="text-xs">@if($linkTaxpayer)<a href="{{ route('tax-admin.taxpayers.show', $case->taxpayer) }}" class="text-brand-700 hover:underline">{{ $case->taxpayer->label() }}</a>@else{{ $case->taxpayer->label() }}@endif</div>
                        @elseif($case->tin)<div class="text-xs text-gray-500">TIN {{ $case->tin }} (not on the register)</div>@endif</dd></div>
                    <div><dt class="text-gray-500">Contact</dt><dd>{{ $case->contact_phone ?? '—' }}@if($case->contact_email)<div class="break-all text-xs">{{ $case->contact_email }}</div>@endif</dd></div>
                    <div><dt class="text-gray-500">About · how</dt><dd>{{ $case->category->label() }} · {{ $case->channel->label() }}</dd></div>
                    <div><dt class="text-gray-500">Received · by</dt><dd>{{ $case->received_at->format('j M Y, H:i') }} · {{ $case->creator->name }}<div class="text-xs text-gray-500">{{ $case->officeName() }}</div></dd></div>
                    <div class="sm:col-span-2"><dt class="text-gray-500">Details</dt><dd class="whitespace-pre-line">{{ $case->details }}</dd></div>
                    @if($case->resolution)<div class="sm:col-span-2 border-t border-gray-100 pt-3"><dt class="text-gray-500">Resolution · {{ $case->resolver?->name }}, {{ $case->resolved_at?->format('j M Y') }}{{ $case->resolvedOnTime() === false ? ' (after the due date)' : '' }}</dt><dd class="whitespace-pre-line">{{ $case->resolution }}</dd></div>@endif
                    @if($case->closed_at)<div class="sm:col-span-2"><dt class="text-gray-500">Closed · {{ $case->closer?->name }}, {{ $case->closed_at->format('j M Y') }}</dt><dd>{{ $case->satisfaction ? 'Taxpayer\'s rating: '.$case->satisfaction.'/5' : 'Not rated' }}@if($case->feedback)<div class="whitespace-pre-line">{{ $case->feedback }}</div>@endif</dd></div>@endif
                </dl>
            </section>

            <section class="card">
                <div class="card-header"><h2 class="font-semibold">Trail</h2></div>
                <ol class="divide-y divide-gray-100 text-sm">
                    @forelse($case->notes as $n)
                        <li class="flex gap-3 px-4 py-2.5"><span class="w-32 shrink-0 text-gray-500">{{ $n->created_at->format('j M Y, H:i') }}</span>
                            <div class="min-w-0"><span @class(['badge mr-1', 'bg-brand-100 text-brand-800' => $n->kind === 'reply', 'bg-gray-100 text-gray-700' => $n->kind !== 'reply'])>{{ $n->kindLabel() }}</span><span class="whitespace-pre-line">{{ $n->body }}</span>
                                <div class="text-xs text-gray-500">{{ $n->user->name }}</div></div></li>
                    @empty
                        <li class="px-4 py-3 text-gray-500">Nothing recorded yet.</li>
                    @endforelse
                </ol>
                @if($canHandle && $case->status->isOpen())
                    <form method="POST" action="{{ route('taxpayer-service.cases.note', $case) }}" class="space-y-2 border-t border-gray-100 p-4 text-sm">@csrf
                        <label for="body" class="form-label">Add to the trail</label>
                        <textarea id="body" name="body" rows="2" required maxlength="5000" class="form-input">{{ old('body') }}</textarea>
                        @error('body')<p class="form-error">{{ $message }}</p>@enderror
                        <div class="flex flex-wrap gap-2">
                            <button name="kind" value="note" class="btn-secondary btn-sm">Add a note</button>
                            <button name="kind" value="reply" class="btn-secondary btn-sm">Record what the taxpayer was told</button>
                            <button name="kind" value="await" class="btn-secondary btn-sm">Waiting for the taxpayer</button>
                        </div>
                    </form>
                @endif
            </section>

            @if($others->isNotEmpty())
                <section class="card">
                    <div class="card-header"><h2 class="font-semibold">Other cases from this taxpayer</h2></div>
                    <ul class="divide-y divide-gray-100 text-sm">
                        @foreach($others as $o)
                            <li class="flex flex-wrap items-center justify-between gap-2 px-4 py-2"><span><a href="{{ route('taxpayer-service.cases.show', $o) }}" class="font-mono text-xs text-brand-700 hover:underline">{{ $o->number }}</a> {{ $o->subject }}</span>
                                <span class="badge {{ $o->status->badgeClasses() }}">{{ $o->status->label() }}</span></li>
                        @endforeach
                    </ul>
                </section>
            @endif
        </div>

        <aside class="order-first min-w-0 space-y-4 lg:order-none">
            <section class="card card-body text-sm">
                <dl class="space-y-1">
                    <div class="flex justify-between gap-3"><dt class="text-gray-500">With</dt><dd class="text-right">{{ $case->assignee?->name ?? '—' }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-gray-500">Due</dt><dd @class(['font-medium text-red-700' => $case->isOverdue()])>{{ $case->due_on->format('j M Y') }}</dd></div>
                </dl>
            </section>

            @if($canHandle && $case->status->isOpen())
                <form method="POST" action="{{ route('taxpayer-service.cases.resolve', $case) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Resolve</p>
                    <label for="resolution" class="form-label">What was done and told to the taxpayer</label>
                    <textarea id="resolution" name="resolution" rows="3" required maxlength="5000" class="form-input">{{ old('resolution') }}</textarea>
                    @error('resolution')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-primary btn-sm">Mark resolved</button>
                </form>
                <form method="POST" action="{{ route('taxpayer-service.cases.assign', $case) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Assign or refer</p>
                    <label for="assigned_to" class="form-label">To</label>
                    <select id="assigned_to" name="assigned_to" required class="form-input"><option value="">Choose…</option>
                        @foreach($people as $p)@continue($p->id === $case->assigned_to)<option value="{{ $p->id }}" @selected((int) old('assigned_to') === $p->id)>{{ $p->name }}{{ $p->designation ? ' — '.$p->designation : '' }}</option>@endforeach</select>
                    @error('assigned_to')<p class="form-error">{{ $message }}</p>@enderror
                    <label for="note" class="form-label">What they are asked to do</label>
                    <textarea id="note" name="note" rows="2" required maxlength="2000" class="form-input">{{ old('note') }}</textarea>
                    @error('note')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-secondary btn-sm">Assign</button>
                </form>
            @elseif($case->status->isOpen())
                <section class="card card-body text-sm text-gray-600">This case is with {{ $case->assignee?->name ?? 'the desk' }}.</section>
            @endif

            @if($case->status === CS::Resolved && $atDesk)
                <form method="POST" action="{{ route('taxpayer-service.cases.close', $case) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Close</p>
                    <p class="text-gray-600">Confirm with the taxpayer that the matter is settled.</p>
                    <label for="satisfaction" class="form-label">Their rating</label>
                    <select id="satisfaction" name="satisfaction" class="form-input"><option value="">Not given</option>
                        @foreach([5 => '5 — very satisfied', 4 => '4 — satisfied', 3 => '3 — neither', 2 => '2 — dissatisfied', 1 => '1 — very dissatisfied'] as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach</select>
                    <label for="feedback" class="form-label">Their comments (optional)</label>
                    <textarea id="feedback" name="feedback" rows="2" maxlength="2000" class="form-input"></textarea>
                    <button class="btn-primary btn-sm">Close the case</button>
                </form>
            @endif
            @if(! $case->status->isOpen() && $atDesk)
                <form method="POST" action="{{ route('taxpayer-service.cases.reopen', $case) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Reopen</p>
                    <label for="reason" class="form-label">Why (the taxpayer came back…)</label>
                    <textarea id="reason" name="reason" rows="2" required maxlength="2000" class="form-input">{{ old('reason') }}</textarea>
                    @error('reason')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-secondary btn-sm">Reopen the case</button>
                </form>
            @endif
        </aside>
    </div>
</x-app-layout>
