@php
    $active = $items->whereNull('deleted_at');
    $issueTo = collect($people)->reject(fn ($p) => $p['id'] === $file->custodian_id)->values()->all();
@endphp
<x-app-layout :title="$file->file_number">
    <x-slot name="header">{{ $file->file_number }}</x-slot>

    <div class="mb-4 flex flex-wrap items-center gap-2">
        <span class="badge {{ $file->classification->badgeClasses() }}">{{ $file->classification->label() }}</span>
        <span class="badge bg-gray-100 text-gray-700">{{ $file->category->label() }}</span>
        @if($file->isClosed())<span class="badge bg-gray-200 text-gray-700">Closed {{ $file->closed_on?->format('j M Y') }}</span>@endif
        @if($file->isArchived())<span class="badge bg-brand-100 text-brand-800">In the archive: box {{ $file->archive_box }}{{ $file->archive_location ? ', '.$file->archive_location : '' }}</span>
        @elseif($file->isDestroyed())<span class="badge bg-red-100 text-red-800">Paper file destroyed{{ $file->disposal ? ' ('.$file->disposal->reference.')' : '' }}</span>
        @elseif($file->isClosed() && $file->retention_due_on)<span class="badge {{ $file->retention_due_on->lte(today()) ? 'bg-gold-100 text-gold-800' : 'bg-gray-100 text-gray-600' }}">Kept until {{ $file->retention_due_on->format('j M Y') }}, then {{ strtolower(\App\Models\RetentionRule::for($file->category)->action->shortLabel()) }}</span>@endif
        @if($file->isOverdue())<span class="badge bg-red-100 text-red-800">Overdue for return</span>@endif
        <span class="ml-auto flex flex-wrap gap-2">
            @if($canRead)<a href="{{ route('files.index-pdf', $file) }}" target="_blank" rel="noopener" class="btn-secondary btn-sm">Print file index</a>@endif
            @if($canUpdate)
                <a href="{{ route('files.edit', $file) }}" class="btn-secondary btn-sm">Edit details</a>
                @if(! $file->archive_status)
                <form method="POST" action="{{ route('files.close', $file) }}"
                      onsubmit="return confirm(@js($file->isClosed() ? 'Reopen this file?' : 'Close this file? Nothing more can be added until it is reopened.'))">
                    @csrf <button class="btn-secondary btn-sm">{{ $file->isClosed() ? 'Reopen file' : 'Close file' }}</button>
                </form>
                @endif
            @endif
            <a href="{{ route('files.index') }}" class="btn-secondary btn-sm">← File registry</a>
        </span>
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-5">
        <div class="space-y-6 lg:col-span-3">
            {{-- The jacket --}}
            <section class="card overflow-hidden">
                <div class="border-b-4 border-gold-500 bg-brand-900 px-5 py-4 text-white">
                    <p class="font-mono text-sm text-gold-300">{{ $file->file_number }}</p>
                    <h2 class="text-lg font-semibold">{{ $file->title }}</h2>
                </div>
                <dl class="card-body grid grid-cols-1 gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
                    <div><dt class="text-gray-500">Owner</dt><dd class="font-medium">{{ $file->directorate?->name ?? 'Office of the Executive Chairman' }}@if($file->department) · {{ $file->department->name }}@endif</dd></div>
                    <div><dt class="text-gray-500">Custodian</dt><dd class="font-medium">{{ $file->custodian?->name }}<span class="font-normal text-gray-500"> · {{ $file->custodian?->designation }}</span></dd></div>
                    @if($file->location)<div><dt class="text-gray-500">Paper jacket kept at</dt><dd>{{ $file->location }}</dd></div>@endif
                    <div><dt class="text-gray-500">Opened</dt><dd>{{ $file->opened_on?->format('j M Y') ?? '—' }}</dd></div>
                    @if($file->staffRecord && auth()->user()->can('view', $file->staffRecord))
                        <div><dt class="text-gray-500">Staff record</dt><dd><a href="{{ route('hr.staff.show', $file->staffRecord) }}" class="text-brand-800 hover:underline">{{ $file->staffRecord->displayName() }} ({{ $file->staffRecord->file_number }})</a></dd></div>
                    @endif
                    @if($file->tags)
                        <div class="sm:col-span-2"><dt class="text-gray-500">Tags</dt><dd class="mt-1 flex flex-wrap gap-1">@foreach($file->tags as $t)<a href="{{ route('files.index', ['q' => $t]) }}" class="badge bg-brand-50 text-brand-800 hover:bg-brand-100">{{ $t }}</a>@endforeach</dd></div>
                    @endif
                    @if($file->description)<div class="sm:col-span-2"><dt class="text-gray-500">Description</dt><dd class="whitespace-pre-line">{{ $file->description }}</dd></div>@endif
                </dl>
            </section>

            {{-- Folios --}}
            <section class="card" x-data="{ q: '' }">
                <div class="card-header flex flex-wrap items-center justify-between gap-2">
                    <h2 class="font-semibold">Contents <span class="text-sm font-normal text-gray-500">· {{ $canRead ? $active->count().' '.Str::plural('folio', $active->count()) : 'not open to you' }}</span></h2>
                    @if($canRead && $active->count() > 5)
                        <input type="search" x-model="q" placeholder="Find in this file…" class="form-input w-full py-1 text-sm sm:w-56" aria-label="Find in this file">
                    @endif
                </div>
                @if(! $canRead)
                    <div class="card-body text-sm text-gray-700">
                        This file is <strong>{{ strtolower($file->classification->label()) }}</strong>: {{ $file->classification->help() }}
                        @if($canRequest) Ask the custodian for it below; while it is issued to you, you can read everything in it.@endif
                    </div>
                @else
                    <ol class="divide-y divide-gray-100">
                        @forelse($items as $item)
                            @php $doc = $item->document; @endphp
                            <li id="folio-{{ $item->folio }}" @class(['px-4 py-3', 'bg-gray-50 opacity-70' => $item->trashed()])
                                x-show="q === '' || @js(mb_strtolower($item->title.' '.$item->reference.' '.implode(' ', $item->tags ?? []))).includes(q.toLowerCase())">
                                <div class="flex items-start gap-3">
                                    <span class="mt-0.5 inline-flex h-8 min-w-8 items-center justify-center rounded bg-brand-900 px-1.5 font-mono text-xs font-bold text-gold-300" title="Folio">{{ $item->folio }}</span>
                                    <div class="min-w-0 flex-1">
                                        <div class="flex flex-wrap items-baseline gap-x-2">
                                            @if($doc && ! $item->trashed())
                                                <a href="{{ route('documents.show', $doc) }}" @class(['font-medium hover:underline', 'text-brand-800'])>{{ $item->title }}</a>
                                                <span class="badge {{ $doc->type->badgeClasses() }}">{{ $doc->type->label() }}</span>
                                            @else
                                                <span @class(['font-medium', 'line-through' => $item->trashed()])>{{ $item->title }}</span>
                                                @if($item->circular_id && ! $item->trashed())
                                                    <a href="{{ route('circulars.show', $item->circular_id) }}" class="text-xs text-brand-700 hover:underline">Open circular</a>
                                                    <span class="badge bg-sky-100 text-sky-800">Circular</span>
                                                @elseif(! $doc)<span class="badge bg-amber-100 text-amber-900">Paper</span>@endif
                                            @endif
                                        </div>
                                        <p class="text-xs text-gray-500">
                                            @if($item->reference)<span class="font-mono">{{ $item->reference }}</span> · @endif
                                            {{ $item->item_date?->format('j M Y') ?? 'Undated' }} · added by {{ $item->adder?->name }} {{ $item->created_at->format('j M Y') }}
                                        </p>
                                        @if($item->tags)<p class="mt-1 flex flex-wrap gap-1">@foreach($item->tags as $t)<span class="badge bg-gray-100 text-gray-700">{{ $t }}</span>@endforeach</p>@endif
                                        @if($item->notes)<p class="mt-1 text-sm text-gray-700">{{ $item->notes }}</p>@endif
                                        @if($item->trashed())
                                            <p class="mt-1 text-xs text-red-700">Taken out by {{ $item->remover?->name }} on {{ $item->deleted_at->format('j M Y') }}: {{ $item->removal_reason }}</p>
                                        @elseif(! $doc && $item->attachments->isNotEmpty())
                                            <div class="mt-2 flex flex-wrap gap-2">
                                                @foreach($item->attachments as $a)
                                                    <span class="inline-flex items-center gap-2 rounded border border-gray-200 bg-white px-2 py-1 text-xs">
                                                        <x-icon name="document" class="h-4 w-4 text-gray-500" />
                                                        <span class="max-w-[14rem] truncate">{{ $a->original_name }}</span>
                                                        <span class="text-gray-400">{{ $a->humanSize() }}</span>
                                                        <x-text-status :attachment="$a" />
                                                        @if($a->isImage() || $a->mime === 'application/pdf')
                                                            <a href="{{ route('files.items.attachment', [$file, $item, $a, 'inline' => 1]) }}" target="_blank" rel="noopener" class="font-semibold text-brand-800 hover:underline">Read</a>
                                                        @endif
                                                        <a href="{{ route('files.items.attachment', [$file, $item, $a]) }}" class="text-brand-800 hover:underline">Download</a>
                                                    </span>
                                                @endforeach
                                            </div>
                                        @endif
                                    </div>
                                    @if($canManage && ! $item->trashed())
                                        <details class="relative">
                                            <summary class="cursor-pointer list-none text-xs text-gray-500 hover:text-red-700">Take out</summary>
                                            <form method="POST" action="{{ route('files.items.destroy', [$file, $item]) }}" class="absolute right-0 z-10 mt-1 w-64 space-y-2 rounded-md border border-gray-200 bg-white p-3 shadow-lg">
                                                @csrf @method('DELETE')
                                                <label class="form-label" for="reason-{{ $item->id }}">Why is it being taken out?</label>
                                                <input id="reason-{{ $item->id }}" name="reason" required maxlength="500" class="form-input text-sm" placeholder="e.g. Filed here by mistake">
                                                <button class="btn-danger btn-sm">Take out folio {{ $item->folio }}</button>
                                            </form>
                                        </details>
                                    @endif
                                </div>
                            </li>
                        @empty
                            <li class="px-4 py-6 text-center text-sm text-gray-500">Nothing in this file yet. Documents are filed from their own page (“File it”), or with “Close &amp; file”.</li>
                        @endforelse
                    </ol>
                @endif
            </section>

            {{-- Papers --}}
            @if($canAddPapers)
                <section class="card" x-data="{ cameraPages: 0, open: @js($errors->hasAny(['title', 'pages', 'pages.*', 'item_date'])) }">
                    <button type="button" class="card-header flex w-full items-center justify-between text-left" @click="open = !open" :aria-expanded="open">
                        <h2 class="font-semibold">Add papers to this file</h2>
                        <span class="text-sm text-brand-700" x-text="open ? 'Hide' : 'Show'"></span>
                    </button>
                    <form x-show="open" x-cloak method="POST" action="{{ route('files.papers.store', $file) }}" enctype="multipart/form-data" class="card-body grid grid-cols-1 gap-4 sm:grid-cols-2">
                        @csrf
                        <p class="text-sm text-gray-600 sm:col-span-2">For older correspondence on the paper file, or anything not in the e-Office. Each paper becomes the next folio.</p>
                        <x-form.input name="title" label="What it is" required class="sm:col-span-2" placeholder="e.g. Letter from FIRS on joint audit, 2019" />
                        <x-form.input name="reference" label="Its reference" />
                        <x-form.input name="item_date" label="Date on the paper" type="date" :max="now()->toDateString()" />
                        <x-form.input name="tags" label="Tags" class="sm:col-span-2" help="Separated by commas, e.g. PAYE, 2019, objection." />
                        <div class="sm:col-span-2">
                            <label for="pages" class="form-label">Scan or photos of every page<span class="text-red-600"> *</span></label>
                            <input id="pages" name="pages[]" type="file" multiple accept="application/pdf,image/jpeg,image/png" class="mt-1 block w-full text-sm">
                            <p class="form-help">PDF, JPG or PNG, up to {{ $maxUploadMb }} MB each.</p>
                            <template x-for="i in cameraPages" :key="i">
                                <div class="mt-2 flex items-center gap-2 text-sm"><span class="text-gray-500" x-text="'Page ' + i"></span>
                                    <input name="pages[]" type="file" accept="image/*" capture="environment" class="block w-full text-sm">
                                </div>
                            </template>
                            <button type="button" class="btn-secondary btn-sm mt-2" @click="cameraPages++"><x-icon name="plus" class="h-4 w-4" /> Add a page from the camera</button>
                            <label class="mt-2 flex items-start gap-2 text-sm"><input type="checkbox" name="combine_photos" value="1" checked class="mt-0.5 rounded border-gray-300"> Put photographed pages together into one PDF</label>
                            @error('pages')<p class="form-error">{{ $message }}</p>@enderror
                            @error('pages.*')<p class="form-error">{{ $message }}</p>@enderror
                        </div>
                        <div class="sm:col-span-2">
                            <label for="notes" class="form-label">Note (optional)</label>
                            <textarea id="notes" name="notes" rows="2" maxlength="2000" class="form-input">{{ old('notes') }}</textarea>
                        </div>
                        <div class="sm:col-span-2"><button class="btn-primary">Add as folio {{ $file->last_folio + 1 }}</button></div>
                    </form>
                </section>
            @endif
        </div>

        <div class="space-y-6 lg:col-span-2">
            {{-- Where is it --}}
            <section class="card">
                <div class="card-header"><h2 class="font-semibold">Where the file is</h2></div>
                <div class="card-body space-y-4 text-sm">
                    @if($file->holder)
                        <div @class(['rounded-md border px-3 py-2', 'border-red-200 bg-red-50' => $file->isOverdue(), 'border-sky-200 bg-sky-50' => ! $file->isOverdue()])>
                            With <strong>{{ $file->holder->name }}</strong> since {{ $file->held_since?->format('j M Y') }}.
                            Due back {{ $file->due_back_on?->format('j M Y') }}@if($file->isOverdue()) — <strong class="text-red-800">overdue</strong>@endif.
                        </div>
                    @else
                        <div class="rounded-md border border-brand-200 bg-brand-50 px-3 py-2">With the custodian, <strong>{{ $file->custodian?->name }}</strong>@if($file->location) ({{ $file->location }})@endif.</div>
                    @endif

                    @if($canReturn)
                        <form method="POST" action="{{ route('files.return', $file) }}" class="space-y-2">
                            @csrf
                            <label for="return-note" class="form-label">{{ $file->holder_id === auth()->id() ? 'Hand it back' : 'Record that it has come back' }}</label>
                            <input id="return-note" name="note" maxlength="1000" class="form-input" placeholder="Note (optional), e.g. returned with 2 new papers">
                            <button class="btn-primary btn-sm">{{ $file->holder_id === auth()->id() ? 'I have returned the file' : 'File received back' }}</button>
                        </form>
                    @endif

                    @if($canUpdate && ! $file->isOut())
                        <details class="rounded-md border border-gray-200 p-3" @if($errors->hasAny(['to_user_id', 'due_back_on'])) open @endif>
                            <summary class="cursor-pointer font-medium text-brand-800">Issue the file to someone</summary>
                            <form method="POST" action="{{ route('files.issue', $file) }}" class="mt-3 space-y-3">
                                @csrf
                                <div><label class="form-label">To</label><x-picker name="to_user_id" :options="$issueTo" />
                                    @error('to_user_id')<p class="form-error">{{ $message }}</p>@enderror</div>
                                <x-form.input name="due_back_on" label="Return by" type="date" :value="today()->addDays(7)->toDateString()" :min="today()->toDateString()" required />
                                <x-form.input name="note" label="Note (optional)" />
                                <button class="btn-primary btn-sm">Issue</button>
                            </form>
                        </details>
                    @endif

                    @if($myPending)
                        <div class="rounded-md border border-gold-300 bg-gold-50 px-3 py-2">
                            You asked for this file on {{ $myPending->created_at->format('j M') }}; waiting for {{ $file->custodian?->name }}.
                            <form method="POST" action="{{ route('files.requests.cancel', [$file, $myPending]) }}" class="mt-1">
                                @csrf <button class="text-xs font-medium text-red-700 hover:underline">Cancel my request</button>
                            </form>
                        </div>
                    @elseif($canRequest)
                        <form method="POST" action="{{ route('files.request', $file) }}" class="space-y-3 rounded-md border border-gray-200 p-3">
                            @csrf
                            <p class="font-medium">Request this file</p>
                            <div>
                                <label for="reason" class="form-label">What do you need it for?<span class="text-red-600"> *</span></label>
                                <textarea id="reason" name="reason" rows="2" maxlength="1000" required class="form-input" placeholder="e.g. To prepare the reply to FIRS on the 2019 assessment">{{ old('reason') }}</textarea>
                                @error('reason')<p class="form-error">{{ $message }}</p>@enderror
                            </div>
                            <x-form.input name="needed_until" label="I will return it by" type="date" :value="today()->addDays(7)->toDateString()" :min="today()->toDateString()" :max="today()->addDays(90)->toDateString()" required />
                            <button class="btn-primary btn-sm">Send request to the custodian</button>
                        </form>
                    @endif
                </div>
            </section>

            {{-- Requests --}}
            @if($requests->isNotEmpty())
                <section class="card">
                    <div class="card-header"><h2 class="font-semibold">{{ $canUpdate ? 'Requests' : 'My requests' }}</h2></div>
                    <ul class="divide-y divide-gray-100">
                        @foreach($requests as $r)
                            <li class="space-y-2 px-4 py-3 text-sm">
                                <div class="flex flex-wrap items-center gap-2">
                                    <strong>{{ $r->requester?->name }}</strong>
                                    <span class="badge {{ $r->status->badgeClasses() }}">{{ $r->status->label() }}</span>
                                    <span class="ml-auto text-xs text-gray-500">{{ $r->created_at->format('j M Y') }} · until {{ $r->needed_until->format('j M') }}</span>
                                </div>
                                <p class="text-gray-700">{{ $r->reason }}</p>
                                @if($r->decision_note)<p class="text-xs text-gray-500">{{ $r->decider?->name }}: {{ $r->decision_note }}</p>@endif
                                @if($canUpdate && $r->status === \App\Enums\FileRequestStatus::Pending)
                                    <form method="POST" action="{{ route('files.requests.decide', [$file, $r]) }}" class="space-y-2" x-data="{ decision: 'approve' }">
                                        @csrf
                                        <input name="note" maxlength="1000" class="form-input text-sm" :required="decision === 'decline'" placeholder="Note (needed if declining)">
                                        <div class="flex flex-wrap gap-2">
                                            @if($file->isOut())
                                                <span class="text-xs text-gray-600">The file is with {{ $file->holder->name }}: record its return before issuing it again.</span>
                                            @else
                                                <button name="decision" value="approve" class="btn-primary btn-sm" @click="decision = 'approve'">Approve and issue</button>
                                            @endif
                                            <button name="decision" value="decline" class="btn-secondary btn-sm text-red-700" @click="decision = 'decline'">Decline</button>
                                        </div>
                                    </form>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif

            @if($canManage)
                <details class="card card-body text-sm">
                    <summary class="cursor-pointer font-medium text-brand-800">Change custodian</summary>
                    <form method="POST" action="{{ route('files.custodian', $file) }}" class="mt-3 space-y-3">
                        @csrf
                        <x-picker name="custodian_id" :options="$people" />
                        <x-form.input name="note" label="Note (optional)" />
                        <button class="btn-secondary btn-sm">Change custodian</button>
                    </form>
                </details>
            @endif

            {{-- Movement card --}}
            <section class="card">
                <div class="card-header"><h2 class="font-semibold">Movement card</h2></div>
                <ol class="space-y-3 px-4 py-3 text-sm">
                    @foreach($movements as $m)
                        <li class="flex gap-3">
                            <span class="mt-1.5 h-2.5 w-2.5 shrink-0 rounded-full {{ $m->action->dotClasses() }}"></span>
                            <div>
                                <p><strong>{{ $m->action->label() }}</strong>
                                    @if($m->action === \App\Enums\FileMovementAction::Issued) to {{ $m->to?->name }}
                                    @elseif($m->action === \App\Enums\FileMovementAction::Returned) by {{ $m->from?->name }}
                                    @elseif($m->action === \App\Enums\FileMovementAction::CustodianChanged) from {{ $m->from?->name }} to {{ $m->to?->name }}
                                    @elseif($m->action === \App\Enums\FileMovementAction::Declined) for {{ $m->to?->name }}
                                    @endif
                                </p>
                                <p class="text-xs text-gray-500">{{ $m->created_at->format('j M Y, H:i') }} · {{ $m->by?->name }}</p>
                                @if($m->note)<p class="text-gray-700">{{ $m->note }}</p>@endif
                            </div>
                        </li>
                    @endforeach
                </ol>
            </section>
        </div>
    </div>
</x-app-layout>
