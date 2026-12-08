<x-app-layout title="Action point">
    <x-slot name="header">Action point</x-slot>
    @include('meetings.partials.nav')

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            <section class="card">
                <div class="card-body space-y-3 text-sm">
                    <div class="flex flex-wrap items-center gap-2"><span class="badge {{ $action->stateClasses() }}">{{ $action->stateLabel() }}</span>
                        <span class="text-gray-500">Due {{ $action->due_on->format('j M Y') }}</span></div>
                    <p class="whitespace-pre-line text-base">{{ $action->description }}</p>
                    <dl class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div><dt class="text-gray-500">Owner</dt><dd>{{ $action->owner->name }}</dd></div>
                        <div><dt class="text-gray-500">Meeting</dt><dd>@if($seesMeeting)<a href="{{ route('meetings.show', $action->meeting) }}" class="text-brand-700 hover:underline">{{ $action->meeting->title }}</a>@else{{ $action->meeting->title }}@endif
                            <div class="text-xs text-gray-500">{{ $action->meeting->committee->name }} · {{ $action->meeting->starts_at->format('j M Y') }} · {{ $action->meeting->number }}</div></dd></div>
                        @if($action->item)<div class="sm:col-span-2"><dt class="text-gray-500">From the item</dt><dd>{{ $action->item->title }}
                            @if($action->item->decision)<div class="mt-1 rounded-md bg-gray-50 p-2"><span class="font-medium">Decision:</span> <span class="whitespace-pre-line">{{ $action->item->decision }}</span></div>@endif</dd></div>@endif
                    </dl>
                </div>
            </section>

            <section class="card">
                <div class="card-header"><h2 class="font-semibold">Progress</h2></div>
                <ol class="divide-y divide-gray-100 text-sm">
                    @forelse($action->updates as $u)
                        <li class="flex gap-3 px-4 py-2.5"><span class="w-32 shrink-0 text-gray-500">{{ $u->created_at->format('j M Y, H:i') }}</span>
                            <div class="min-w-0"><span @class(['badge mr-1', 'bg-brand-100 text-brand-800' => $u->kind === 'done', 'bg-gold-100 text-gold-900' => $u->kind === 'reopened', 'bg-gray-100 text-gray-700' => ! in_array($u->kind, ['done', 'reopened'], true)])>{{ ['update' => 'Update', 'done' => 'Done', 'reopened' => 'Reopened', 'reassigned' => 'Changed'][$u->kind] ?? $u->kind }}</span>
                                <span class="whitespace-pre-line">{{ $u->body }}</span><div class="text-xs text-gray-500">{{ $u->user->name }}</div></div></li>
                    @empty
                        <li class="px-4 py-4 text-center text-gray-500">Nothing recorded yet.</li>
                    @endforelse
                </ol>
            </section>
        </div>

        <aside class="order-first min-w-0 space-y-4 lg:order-none">
            @if(($isOwner || $runs) && ! $action->isDone())
                <form method="POST" action="{{ route('meetings.actions.progress', $action) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Record progress</p>
                    <textarea name="body" rows="2" required maxlength="2000" aria-label="Progress" class="form-input"></textarea>
                    @error('body')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-secondary btn-sm">Save</button>
                </form>
                <form method="POST" action="{{ route('meetings.actions.done', $action) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Done</p>
                    <label for="note" class="form-label">What was done</label>
                    <textarea id="note" name="note" rows="2" required maxlength="2000" class="form-input"></textarea>
                    @error('note')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-primary btn-sm">Mark as done</button>
                </form>
            @endif
            @if($runs && ! $action->isDone())
                <form method="POST" action="{{ route('meetings.actions.reassign', $action) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Change the owner or the due date</p>
                    <x-picker name="owner_id" :options="$userOptions" :selected="$action->owner_id" />
                    <input name="due_on" type="date" required value="{{ max($action->due_on->toDateString(), today()->toDateString()) }}" min="{{ today()->toDateString() }}" aria-label="Due by" class="form-input">
                    <input name="note" maxlength="1000" placeholder="Note (optional)" aria-label="Note" class="form-input">
                    @error('owner_id')<p class="form-error">{{ $message }}</p>@enderror @error('due_on')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-secondary btn-sm">Save</button>
                </form>
            @endif
            @if($runs && $action->isDone())
                <form method="POST" action="{{ route('meetings.actions.reopen', $action) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Reopen</p>
                    <textarea name="reason" rows="2" required maxlength="2000" placeholder="Why it is not finished" aria-label="Reason" class="form-input"></textarea>
                    <label for="due_on" class="form-label">New due date (optional)</label><input id="due_on" name="due_on" type="date" min="{{ today()->toDateString() }}" class="form-input">
                    @error('reason')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-secondary btn-sm">Reopen</button>
                </form>
            @endif
        </aside>
    </div>
</x-app-layout>
