@php
    $actingForOther = $principal && ! $principal->is(auth()->user());
    $fileAccept = collect($attachmentExtensions)->map(fn ($e) => '.'.$e)->join(',');
@endphp
<x-app-layout :title="$document->displayReference()">
    <x-slot name="header">{{ $document->displayReference() }}</x-slot>

    <div x-data="{ panel: @jsv(old('action') ?? ($errors->has('grant') ? 'grant' : null)) }" class="pb-24 lg:pb-0">
        <div class="mb-4 flex flex-wrap items-center gap-2">
            <x-doc.badges :document="$document" />
            @if($document->isOpen() && $document->isOverdue($sla))<span class="badge bg-red-100 text-red-800">Overdue</span>@endif
            @if($document->isLocked())<span class="badge bg-brand-100 text-brand-900" title="Signed: the content can no longer change">🔒 Signed</span>@endif
            <span class="ml-auto flex flex-wrap gap-2">
                <a href="{{ route('documents.pdf', $document) }}" target="_blank" rel="noopener" class="btn-secondary btn-sm">
                    {{ $document->pdfs->isNotEmpty() ? 'Signed PDF (v'.$document->pdfs->last()->version.')' : 'Print copy (PDF)' }}
                </a>
                @if($canRecall)
                    <form method="POST" action="{{ route('documents.recall', $document) }}" data-confirm="Recall this document? It becomes a draft again.">
                        @csrf <button class="btn-secondary btn-sm">Recall</button>
                    </form>
                @endif
                @if($document->type === \App\Enums\DocumentType::Incoming)
                    <a href="{{ route('incoming.slip', $document) }}" target="_blank" rel="noopener" class="btn-secondary btn-sm">Acknowledgment slip</a>
                    <a href="{{ route('documents.create', ['related' => $document->reference, 'type' => 'outgoing']) }}" class="btn-secondary btn-sm">Reply by letter</a>
                    @if(\App\Support\DiaryAccess::runsAny(auth()->user()))
                        <a href="{{ route('diary.create', ['reference' => $document->reference]) }}" class="btn-secondary btn-sm">Add to the diary</a>
                    @endif
                    <a href="{{ route('travel.create', ['reference' => $document->reference]) }}" class="btn-secondary btn-sm">Ask to travel</a>
                @endif
                <a href="{{ route('documents.create', ['related' => $document->reference, 'type' => 'memo']) }}" class="btn-secondary btn-sm">New memo referring to this</a>
            </span>
        </div>

        @if(session('slip'))
            <div class="mb-4 flex flex-wrap items-center gap-3 rounded-md border border-indigo-200 bg-indigo-50 px-4 py-3 text-sm text-indigo-900">
                Give the person who delivered it an acknowledgment slip.
                <a href="{{ session('slip') }}" target="_blank" rel="noopener" class="btn-primary btn-sm">Print acknowledgment slip</a>
                <a href="{{ route('incoming.create') }}" class="font-medium underline">Log another letter</a>
            </div>
        @endif

        @if($actingForOther)
            <div class="mb-4 rounded-md border border-gold-300 bg-gold-50 px-4 py-3 text-sm text-gold-900">
                This is with <strong>{{ $principal->name }}</strong>. You may act on it under your delegation; it will be recorded as
                "by {{ auth()->user()->name }} on behalf of {{ $principal->name }}".
            </div>
        @endif

        <div class="grid grid-cols-1 gap-6 lg:grid-cols-5">
            <div class="lg:col-span-3">
                @include('documents.partials.content')
            </div>

            <div class="space-y-6 lg:col-span-2">
                {{-- Desktop action panel --}}
                @if($principal)
                    <section class="card hidden lg:block">
                        <div class="card-header"><h2 class="font-semibold">Your action</h2></div>
                        <div class="card-body flex flex-wrap gap-2">
                            @include('documents.partials.action-buttons')
                        </div>
                    </section>
                @endif

                {{-- Action forms (shown in a bottom sheet on phones) --}}
                @if($principal)
                    <div x-cloak x-show="panel" x-transition.opacity class="fixed inset-0 z-40 bg-gray-900/50 lg:hidden" @click="panel = null"></div>
                    <section x-cloak x-show="panel" x-transition
                             class="card fixed inset-x-0 bottom-0 z-50 max-h-[85vh] overflow-y-auto rounded-b-none lg:static lg:max-h-none lg:rounded-b-lg">
                        @include('documents.partials.action-forms')
                    </section>
                @endif

                @if($document->signatures->isNotEmpty())
                    @include('documents.partials.signatures')
                @endif

                @if($reply)
                    @include('correspondence.partials.panel')
                @endif

                @php
                    $versionCount = $document->versions()->visibleTo(auth()->user(), $document)->count();
                    $canRevise = auth()->user()->can('revise', $document);
                @endphp
                @if($canRevise || $versionCount > 1)
                    <section class="card card-body space-y-2 text-sm">
                        @if($canRevise)
                            <p class="text-gray-700">It was returned to you. Correct it before passing it on: the earlier text is kept.</p>
                            <a href="{{ route('documents.revise', $document) }}" class="btn-primary btn-sm"><x-icon name="pencil" class="h-4 w-4" /> Revise it</a>
                        @endif
                        @if($versionCount > 1)
                            <a href="{{ route('documents.versions', $document) }}" class="block text-brand-700 hover:underline">{{ $versionCount }} versions · see what changed</a>
                        @endif
                    </section>
                @endif

                @include('documents.partials.timeline')

                @if($canComment)
                    <form method="POST" action="{{ route('documents.comment', $document) }}" class="card card-body space-y-2">
                        @csrf
                        <label for="comment" class="form-label">Add a comment (you were copied or handled it earlier)</label>
                        <textarea id="comment" name="minute" rows="2" class="form-input" required maxlength="5000"></textarea>
                        <button class="btn-secondary btn-sm">Add comment</button>
                    </form>
                @endif

                @if($canFile)
                    <form method="POST" action="{{ route('documents.file', $document) }}" class="card card-body space-y-2" x-data="{ open: @jsv($errors->has('file_id') && ! old('action')) }">
                        @csrf
                        <button type="button" class="flex w-full items-center justify-between text-left" @click="open = !open">
                            <span class="form-label mb-0">{{ $document->file_id ? 'Move to another file' : 'File it' }}</span>
                            <span class="text-xs text-brand-700" x-text="open ? 'Hide' : 'Choose a file'"></span>
                        </button>
                        <div x-show="open" x-cloak class="space-y-2">
                            <x-file-picker name="file_id" :confidential="$document->is_confidential" required />
                            @if(! old('action'))@error('file_id')<p class="form-error">{{ $message }}</p>@enderror @endif
                            <input name="note" maxlength="500" class="form-input text-sm" placeholder="Note (optional)">
                            <button class="btn-secondary btn-sm">{{ $document->file_id ? 'Move' : 'Put in this file' }}</button>
                        </div>
                    </form>
                @endif

                @if($canCopy)
                        <form method="POST" action="{{ route('documents.copies', $document) }}" class="card card-body space-y-2">
                            @csrf
                            <label class="form-label">Copy someone in</label>
                            <x-picker name="cc_ids" :options="$allUserOptions" multiple />
                            <button class="btn-secondary btn-sm">Copy in</button>
                        </form>
                @endif
            </div>
        </div>

        {{-- Mobile action bar --}}
        @if($principal)
            <div class="fixed inset-x-0 bottom-0 z-30 flex gap-2 overflow-x-auto border-t border-gray-200 bg-white px-3 py-3 shadow-[0_-2px_8px_rgba(0,0,0,0.06)] lg:hidden">
                @include('documents.partials.action-buttons')
            </div>
        @endif
    </div>
</x-app-layout>
