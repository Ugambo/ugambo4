<x-app-layout :title="$advice->number">
    <x-slot name="header">{{ $advice->subject }}</x-slot>
    @include('legal.partials.nav')

    <div class="mb-4 flex flex-wrap items-center gap-2">
        <span class="font-mono text-sm text-gray-600">{{ $advice->number }}</span>
        <span class="badge {{ $advice->status->badgeClasses() }}">{{ $advice->status->label() }}</span>
        @if($advice->urgent)<span class="badge bg-red-100 text-red-800">Urgent</span>@endif
        @if($advice->isOverdue())<span class="badge bg-red-100 text-red-800">Overdue since {{ $advice->due_on->format('j M') }}</span>@endif
        @if($advice->answered_at)
            <a href="{{ route('legal.advice.pdf', $advice) }}" class="btn-secondary btn-sm ml-auto"><x-icon name="document" class="h-4 w-4" /> Print the advice</a>
        @endif
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            <section class="card">
                <dl class="card-body grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
                    <div><dt class="text-gray-500">From</dt><dd>{{ $advice->requester->name }}<div class="text-xs text-gray-500">{{ $advice->requester->designation }}</div></dd></div>
                    <div><dt class="text-gray-500">Department or unit</dt><dd>{{ $advice->unitName() }}</dd></div>
                    <div><dt class="text-gray-500">Asked for</dt><dd>{{ $advice->kind->label() }}</dd></div>
                    <div><dt class="text-gray-500">Asked on</dt><dd>{{ $advice->created_at->format('j M Y, H:i') }}</dd></div>
                    <div class="sm:col-span-2"><dt class="text-gray-500">The facts and the question</dt><dd class="whitespace-pre-line">{{ $advice->details }}</dd></div>
                    @if($advice->advice)
                        <div class="border-t border-gray-100 pt-3 sm:col-span-2"><dt class="text-gray-500">Advice · {{ $advice->answerer?->name }}, {{ $advice->answered_at?->format('j M Y') }}{{ $advice->answeredOnTime() === false ? ' (after the due date)' : '' }}</dt>
                            <dd class="whitespace-pre-line">{{ $advice->advice }}</dd></div>
                    @endif
                </dl>
            </section>

            @if($papers->isNotEmpty())
                <section class="card">
                    <div class="card-header"><h2 class="font-semibold">Papers</h2></div>
                    <ul class="divide-y divide-gray-100 text-sm">
                        @foreach($papers as $p)
                            <li class="flex flex-wrap items-center justify-between gap-2 px-4 py-2"><a href="{{ route('legal.advice.attachment', [$advice, $p]) }}" class="text-brand-700 hover:underline">{{ $p->original_name }}</a>
                                <span class="text-xs text-gray-500">{{ ['request' => 'From the person asking', 'advice' => 'From Legal', 'internal' => 'Legal only'][$p->category] ?? '' }} · {{ $p->created_at->format('j M Y') }}</span></li>
                        @endforeach
                    </ul>
                </section>
            @endif

            <section class="card">
                <div class="card-header"><h2 class="font-semibold">Trail</h2></div>
                <ol class="divide-y divide-gray-100 text-sm">
                    @forelse($comments as $c)
                        <li @class(['flex gap-3 px-4 py-2.5', 'bg-gold-50' => $c->internal])><span class="w-32 shrink-0 text-gray-500">{{ $c->created_at->format('j M Y, H:i') }}</span>
                            <div class="min-w-0"><span @class(['badge mr-1', 'bg-gold-100 text-gold-900' => $c->internal, 'bg-gray-100 text-gray-700' => ! $c->internal])>{{ $c->kindLabel() }}</span><span class="whitespace-pre-line">{{ $c->body }}</span>
                                <div class="text-xs text-gray-500">{{ $c->user->name }}</div></div></li>
                    @empty
                        <li class="px-4 py-3 text-gray-500">Nothing yet. Legal Services has been told.</li>
                    @endforelse
                </ol>
                @if(($officer || $isRequester) && $advice->status->value !== 'withdrawn')
                    <form method="POST" action="{{ route('legal.advice.comment', $advice) }}" enctype="multipart/form-data" class="space-y-2 border-t border-gray-100 p-4 text-sm">@csrf
                        <label for="body" class="form-label">{{ $officer && ! $isRequester ? 'Write to '.$advice->requester->name.' (ask for facts or papers)' : 'Add information or reply' }}</label>
                        <textarea id="body" name="body" rows="2" required maxlength="5000" class="form-input">{{ old('body') }}</textarea>
                        @error('body')<p class="form-error">{{ $message }}</p>@enderror
                        <input name="attachments[]" type="file" multiple aria-label="Papers" class="block w-full text-sm">@error('attachments.*')<p class="form-error">{{ $message }}</p>@enderror
                        <div class="flex flex-wrap items-center gap-2">
                            <button class="btn-secondary btn-sm">Send</button>
                            @if($officer)<button name="internal" value="1" class="btn-secondary btn-sm">Note for Legal only</button>@endif
                        </div>
                    </form>
                @endif
            </section>
        </div>

        <aside class="order-first min-w-0 space-y-4 lg:order-none">
            <section class="card card-body text-sm">
                <dl class="space-y-1">
                    <div class="flex justify-between gap-3"><dt class="text-gray-500">Legal officer</dt><dd class="text-right">{{ $advice->officer?->name ?? 'Not yet assigned' }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-gray-500">Due</dt><dd @class(['font-medium text-red-700' => $advice->isOverdue()])>{{ $advice->due_on->format('j M Y') }}</dd></div>
                </dl>
            </section>

            @if($advice->status->isOpen() && $officer)
                @if(! $advice->assigned_to && ! $manager)
                    <form method="POST" action="{{ route('legal.advice.assign', $advice) }}" class="card card-body text-sm">@csrf
                        <input type="hidden" name="assigned_to" value="{{ auth()->id() }}">
                        <button class="btn-primary btn-sm">Take this request</button>
                    </form>
                @endif
                <form method="POST" action="{{ route('legal.advice.answer', $advice) }}" enctype="multipart/form-data" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Give the advice</p>
                    <textarea name="advice" rows="8" required maxlength="20000" aria-label="Advice" class="form-input">{{ old('advice') }}</textarea>
                    @error('advice')<p class="form-error">{{ $message }}</p>@enderror
                    <input name="attachments[]" type="file" multiple aria-label="Papers (a marked-up draft, a letter)" class="block w-full text-sm">
                    <p class="text-xs text-gray-500">The person who asked is told, and can print the advice on the letterhead.</p>
                    <button class="btn-primary btn-sm">Give the advice</button>
                </form>
                @if($manager)
                    <form method="POST" action="{{ route('legal.advice.assign', $advice) }}" class="card card-body space-y-2 text-sm">@csrf
                        <p class="font-semibold">{{ $advice->assigned_to ? 'Reassign' : 'Assign' }}</p>
                        <select name="assigned_to" required aria-label="Legal officer" class="form-input"><option value="">Legal officer…</option>
                            @foreach($team as $p)@continue($p->id === $advice->assigned_to)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach</select>
                        @error('assigned_to')<p class="form-error">{{ $message }}</p>@enderror
                        <input name="note" maxlength="1000" placeholder="Note (optional)" aria-label="Note" class="form-input">
                        <button class="btn-secondary btn-sm">Assign</button>
                    </form>
                @endif
            @elseif($advice->status->isOpen())
                <section class="card card-body text-sm text-gray-600">Legal Services is working on it. You will be told when the advice is given.</section>
            @endif

            @if($advice->status->value === 'answered' && ($isRequester || $officer))
                <form method="POST" action="{{ route('legal.advice.reopen', $advice) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">A follow-up question</p>
                    <textarea name="question" rows="3" required maxlength="5000" aria-label="Follow-up question" class="form-input"></textarea>
                    @error('question')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-secondary btn-sm">Send it back to Legal</button>
                </form>
            @endif
            @if($advice->status->isOpen() && ($isRequester || $manager))
                <form method="POST" action="{{ route('legal.advice.withdraw', $advice) }}" class="card card-body space-y-2 text-sm" onsubmit="return confirm('Withdraw this request?')">@csrf
                    <p class="font-semibold">No longer needed?</p>
                    <input name="reason" required maxlength="1000" placeholder="Why" aria-label="Reason" class="form-input">
                    @error('reason')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-secondary btn-sm">Withdraw the request</button>
                </form>
            @endif
        </aside>
    </div>
</x-app-layout>
