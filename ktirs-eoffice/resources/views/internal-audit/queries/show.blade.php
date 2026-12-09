<x-app-layout :title="$query->number">
    <x-slot name="header">{{ $query->subject }}</x-slot>
    @include('internal-audit.partials.nav')
    @php $status = $query->status->value; $open = $query->status->isOpen(); @endphp

    <div class="mb-4 flex flex-wrap items-center gap-2">
        <span class="font-mono text-sm text-gray-600">{{ $query->number }}</span>
        <span class="badge {{ $query->status->badgeClasses() }}">{{ $query->status->label() }}</span>
        @if($query->isOverdue())<span class="badge bg-red-100 text-red-800">Reply overdue since {{ $query->due_on->format('j M') }}</span>@endif
        @if($query->outcome)<span @class(['badge', 'bg-brand-100 text-brand-800' => $query->outcome === 'satisfactory', 'bg-red-100 text-red-800' => $query->outcome !== 'satisfactory'])>{{ $query->outcome === 'satisfactory' ? 'Reply satisfactory' : 'Reply unsatisfactory' }}</span>@endif
        <div class="ml-auto flex flex-wrap gap-2">
            <a href="{{ route('internal-audit.queries.pdf', $query) }}" class="btn-secondary btn-sm"><x-icon name="document" class="h-4 w-4" /> Print the query</a>
            @if($auditor && $query->engagement)<a href="{{ route('internal-audit.findings.create', ['engagement' => $query->audit_engagement_id, 'query' => $query->id]) }}" class="btn-secondary btn-sm"><x-icon name="plus" class="h-4 w-4" /> Record a finding</a>@endif
        </div>
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            <section class="card">
                <dl class="card-body grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
                    <div><dt class="text-gray-500">To</dt><dd>{{ $query->addressee?->name }}<div class="text-xs text-gray-500">{{ $query->addressee?->designation }}</div></dd></div>
                    <div><dt class="text-gray-500">Department or unit</dt><dd>{{ $query->directorate?->name }}</dd></div>
                    <div><dt class="text-gray-500">From</dt><dd>{{ $query->raiser?->name }}<div class="text-xs text-gray-500">Internal Audit · {{ $query->created_at->format('j M Y') }}</div></dd></div>
                    <div><dt class="text-gray-500">On</dt><dd>
                        @if($query->engagement)<a href="{{ route('internal-audit.engagements.show', $query->engagement) }}" class="text-brand-700 hover:underline">{{ $query->engagement->number }}</a> {{ $query->engagement->title }}@endif
                        @if($query->voucher)<div>Payment voucher <a href="{{ route('documents.show', $query->voucher) }}" class="font-mono text-brand-700 hover:underline">{{ $query->voucher->reference }}</a></div>@endif
                        @if(! $query->engagement && ! $query->voucher)—@endif</dd></div>
                    <div class="sm:col-span-2"><dt class="text-gray-500">The query</dt><dd class="whitespace-pre-line">{{ $query->details }}</dd></div>
                    @if($query->reply)
                        <div class="border-t border-gray-100 pt-3 sm:col-span-2"><dt class="text-gray-500">Reply · {{ $query->replier?->name }}, {{ $query->replied_at?->format('j M Y') }}{{ $query->repliedOnTime() === false ? ' (after the date)' : '' }}</dt>
                            <dd class="whitespace-pre-line">{{ $query->reply }}</dd></div>
                    @endif
                </dl>
            </section>

            @if($query->findings->isNotEmpty())
                <section class="card">
                    <div class="card-header"><h2 class="font-semibold">Findings from this query</h2></div>
                    <ul class="divide-y divide-gray-100 text-sm">
                        @foreach($query->findings as $f)
                            <li class="flex flex-wrap items-center justify-between gap-2 px-4 py-2"><a href="{{ route('internal-audit.findings.show', $f) }}" class="text-brand-700 hover:underline">{{ $f->number }}: {{ $f->title }}</a><span class="badge {{ $f->status->badgeClasses() }}">{{ $f->status->label() }}</span></li>
                        @endforeach
                    </ul>
                </section>
            @endif

            @include('internal-audit.partials.papers', ['attachments' => $query->attachments, 'route' => 'internal-audit.queries.attachment', 'owner' => $query])
            @include('internal-audit.partials.trail', ['events' => $query->events])

            @if($open && ($auditor || $canReply || ($isEc && $status === 'escalated')))
                <form method="POST" action="{{ route('internal-audit.queries.comment', $query) }}" enctype="multipart/form-data" class="card card-body space-y-2 text-sm">@csrf
                    <label for="body" class="form-label">Write a message on the query</label>
                    <textarea id="body" name="body" rows="2" required maxlength="5000" class="form-input">{{ old('body') }}</textarea>
                    @error('body')<p class="form-error">{{ $message }}</p>@enderror
                    <input name="attachments[]" type="file" multiple aria-label="Papers" class="block w-full text-sm">
                    <div><button class="btn-secondary btn-sm">Send</button></div>
                </form>
            @endif
        </div>

        <aside class="order-first min-w-0 space-y-4 lg:order-none">
            <section class="card card-body text-sm">
                <dl class="space-y-1">
                    <div class="flex justify-between gap-3"><dt class="text-gray-500">Reply due</dt><dd @class(['font-medium text-red-700' => $query->isOverdue()])>{{ $query->due_on->format('j M Y') }}</dd></div>
                    @if($query->closed_at)<div class="flex justify-between gap-3"><dt class="text-gray-500">Closed</dt><dd>{{ $query->closed_at->format('j M Y') }} · {{ $query->closer?->name }}</dd></div>@endif
                </dl>
            </section>

            @if($canReply && $status === 'issued')
                <form method="POST" action="{{ route('internal-audit.queries.reply', $query) }}" enctype="multipart/form-data" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Reply to the query</p>
                    <textarea name="reply" rows="8" required maxlength="20000" aria-label="Reply" class="form-input">{{ old('reply') }}</textarea>
                    @error('reply')<p class="form-error">{{ $message }}</p>@enderror
                    <input name="attachments[]" type="file" multiple aria-label="Supporting papers" class="block w-full text-sm">
                    <p class="text-xs text-gray-500">Attach the papers that support the reply (receipts, approvals, schedules).</p>
                    <button class="btn-primary btn-sm">Send the reply</button>
                </form>
            @elseif(! $auditor && $status === 'replied')
                <section class="card card-body text-sm text-gray-600">Internal Audit is reviewing your reply.</section>
            @endif

            @if($auditor && $open)
                @if($status !== 'issued' || $manager)
                    <form method="POST" action="{{ route('internal-audit.queries.close', $query) }}" class="card card-body space-y-2 text-sm">@csrf
                        <p class="font-semibold">Close the query</p>
                        <select name="outcome" required aria-label="Outcome" class="form-input"><option value="satisfactory">Reply satisfactory</option><option value="unsatisfactory" @selected(old('outcome') === 'unsatisfactory')>Reply unsatisfactory</option></select>
                        <textarea name="note" rows="2" maxlength="5000" placeholder="Note (needed if unsatisfactory)" aria-label="Note" class="form-input">{{ old('note') }}</textarea>
                        @error('outcome')<p class="form-error">{{ $message }}</p>@enderror @error('note')<p class="form-error">{{ $message }}</p>@enderror
                        <button class="btn-primary btn-sm">Close</button>
                    </form>
                @endif
                @if($status === 'replied')
                    <form method="POST" action="{{ route('internal-audit.queries.requery', $query) }}" class="card card-body space-y-2 text-sm">@csrf
                        <p class="font-semibold">Query again</p>
                        <textarea name="note" rows="2" required maxlength="5000" placeholder="What is still not explained" aria-label="What is still not explained" class="form-input"></textarea>
                        <p class="text-xs text-gray-500">A new reply date is set.</p>
                        <button class="btn-secondary btn-sm">Query again</button>
                    </form>
                @endif
                @if($manager && in_array($status, ['issued', 'replied'], true))
                    <form method="POST" action="{{ route('internal-audit.queries.escalate', $query) }}" class="card card-body space-y-2 text-sm">@csrf
                        <p class="font-semibold">Refer to the Executive Chairman</p>
                        <textarea name="note" rows="2" required maxlength="5000" placeholder="Why it needs the Executive Chairman" aria-label="Why it needs the Executive Chairman" class="form-input"></textarea>
                        <button class="btn-secondary btn-sm">Refer</button>
                    </form>
                @endif
            @endif
        </aside>
    </div>
</x-app-layout>
