@php
    $editing = $circular->exists;
    $audience = old('audience', $circular->audience?->value ?? 'all');
    $issuerId = (int) old('issuer_id', $circular->issued_by ?? $issuers->first()?->id);
    $chosenDirs = array_map('intval', old('directorate_ids', $circular->directorate_ids ?? []));
@endphp
@push('head') @vite('resources/js/editor.js') @endpush
<x-app-layout :title="$editing ? 'Edit circular' : 'New circular'">
    <x-slot name="header">{{ $editing ? 'Edit draft circular' : 'New circular' }}</x-slot>

    <form method="POST" enctype="multipart/form-data" action="{{ $editing ? route('circulars.update', $circular) : route('circulars.store') }}"
          class="mx-auto max-w-4xl space-y-5"
          x-data="{ audience: @js($audience), issuer: @js($issuerId), me: @js($user->id) }">
        @csrf
        @if($editing) @method('PUT') @endif

        @if($errors->any())
            <div class="rounded-md border border-red-200 bg-red-50 p-3 text-sm text-red-800" role="alert">
                <p class="font-semibold">Please correct the following:</p>
                <ul class="mt-1 list-disc pl-5">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
            </div>
        @endif

        <div class="card">
            <div class="card-header"><h2 class="font-semibold">The circular</h2></div>
            <div class="card-body space-y-4">
                @if($issuers->count() > 1 && ! $editing)
                    <div>
                        <label for="issuer_id" class="form-label">Issued by <span class="text-red-600">*</span></label>
                        <select id="issuer_id" name="issuer_id" class="form-input" x-model.number="issuer">
                            @foreach($issuers as $i)<option value="{{ $i->id }}">{{ $i->name }} — {{ $i->designation ?: $i->rank->label() }}</option>@endforeach
                        </select>
                        <p class="form-help">Writing for your principal: they check it and publish it with their PIN.</p>
                    </div>
                @else
                    <input type="hidden" name="issuer_id" value="{{ $issuerId }}">
                    <p class="text-sm text-gray-600">Issued by <strong>{{ $issuers->first()?->name }}</strong>, {{ $issuers->first()?->designation ?: $issuers->first()?->rank->label() }}</p>
                @endif

                <x-form.input name="title" label="Subject" :value="$circular->title" required maxlength="250" placeholder="e.g. Closing time during the Ramadan fast" />

                <div>
                    <label for="body" class="form-label">Text</label>
                    <input id="body" type="hidden" name="body" value="{{ old('body', $circular->body) }}">
                    <trix-editor input="body" class="trix-content form-input min-h-[14rem] bg-white"></trix-editor>
                    @error('body')<p class="form-error">{{ $message }}</p>@enderror
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h2 class="font-semibold">Who it goes to</h2></div>
            <div class="card-body space-y-4">
                <fieldset>
                    <legend class="sr-only">Audience</legend>
                    <div class="flex flex-wrap gap-2">
                        @foreach($audiences as $a)
                            <label class="flex cursor-pointer items-center gap-2 rounded-full border px-3 py-1.5 text-sm"
                                   :class="audience === '{{ $a->value }}' ? 'border-brand-600 bg-brand-50 text-brand-800' : 'border-gray-300'">
                                <input type="radio" name="audience" value="{{ $a->value }}" x-model="audience" class="text-brand-700 focus:ring-brand-600"> {{ $a->label() }}
                            </label>
                        @endforeach
                    </div>
                    <p class="form-help">Directors issue circulars to their own directorate or to chosen people. Choosing directorates also reaches the Executive Directors over them.</p>
                    @error('audience')<p class="form-error">{{ $message }}</p>@enderror
                </fieldset>

                <div x-show="audience === 'directorates'" x-cloak class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                    @foreach($directorates as $d)
                        <label class="flex items-center gap-2 text-sm">
                            <input type="checkbox" name="directorate_ids[]" value="{{ $d->id }}" @checked(in_array($d->id, $chosenDirs, true)) class="rounded border-gray-300 text-brand-700 focus:ring-brand-600">
                            {{ $d->name }} ({{ $d->abbreviation }})
                        </label>
                    @endforeach
                    @error('directorate_ids')<p class="form-error sm:col-span-2">{{ $message }}</p>@enderror
                </div>

                <div x-show="audience === 'users'" x-cloak>
                    <label class="form-label">People</label>
                    <x-picker name="user_ids" :options="$people" :selected="old('user_ids', $circular->user_ids ?? [])" multiple />
                    @error('user_ids')<p class="form-error">{{ $message }}</p>@enderror
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div class="flex items-end pb-1">
                        <x-form.checkbox name="requires_ack" label="Ask everyone to acknowledge it" :checked="$circular->requires_ack"
                                         help="Each person confirms they have read it; you can see who has not and remind them." />
                    </div>
                    <x-form.input name="expires_on" type="date" label="In force until (optional)" :value="$circular->expires_on?->toDateString()" help="After this date it moves to the archive." />
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h2 class="font-semibold">File and attachments</h2></div>
            <div class="card-body space-y-4">
                <div>
                    <label class="form-label">File @if($requireFile)<span class="text-red-600">*</span>@else<span class="font-normal text-gray-500">(optional)</span>@endif</label>
                    <x-file-picker name="file_id" :selected="old('file_id') ? \App\Models\OfficeFile::find(old('file_id')) : $circular->file" />
                    <p class="form-help">The signed circular is put into this file as a folio when it is published.</p>
                    @error('file_id')<p class="form-error">{{ $message }}</p>@enderror
                </div>
                @if($editing && $circular->attachments->isNotEmpty())
                    <ul class="space-y-1 text-sm">
                        @foreach($circular->attachments as $a)
                            <li>📎 <a href="{{ route('circulars.attachment', [$circular, $a]) }}" class="text-brand-700 hover:underline">{{ $a->original_name }}</a> <span class="text-gray-500">({{ $a->humanSize() }})</span></li>
                        @endforeach
                    </ul>
                @endif
                <div>
                    <label class="form-label" for="attachments">Attachments (optional)</label>
                    <input id="attachments" type="file" name="attachments[]" multiple accept="{{ collect($attachmentExtensions)->map(fn ($e) => '.'.$e)->join(',') }}" class="block w-full text-sm">
                    <p class="form-help">Allowed: {{ implode(', ', $attachmentExtensions) }} · up to {{ $maxUploadMb }} MB each.</p>
                    @error('attachments')<p class="form-error">{{ $message }}</p>@enderror
                    @foreach($errors->get('attachments.*') as $messages)@foreach($messages as $m)<p class="form-error">{{ $m }}</p>@endforeach @endforeach
                </div>
            </div>
        </div>

        <div class="card card-body" x-show="issuer === me">
            @if($user->hasSignature())
                <label class="form-label" for="signing_secret">To publish: {{ $user->hasSigningPin() ? 'your signing PIN (or password)' : 'your password' }}</label>
                <input id="signing_secret" name="signing_secret" type="password" class="form-input max-w-xs" autocomplete="off" @if($user->hasSigningPin()) inputmode="numeric" @endif>
                <p class="form-help">Publishing signs the circular with your signature, gives it a reference and verification code, and sends it to everyone chosen. It cannot be edited afterwards, only withdrawn.</p>
            @else
                <p class="text-sm text-gray-600">To publish circulars, <a href="{{ route('profile.edit') }}#signature" class="text-brand-700 underline">add your signature</a> on your profile.</p>
            @endif
            @error('signing_secret')<p class="form-error">{{ $message }}</p>@enderror
        </div>

        <div class="sticky bottom-0 z-20 -mx-4 flex flex-wrap items-center gap-2 border-t border-gray-200 bg-white/95 px-4 py-3 backdrop-blur sm:static sm:mx-0 sm:border-0 sm:bg-transparent sm:p-0">
            <button name="intent" value="publish" class="btn-primary" x-show="issuer === me"><x-icon name="megaphone" class="h-4 w-4" /> Publish</button>
            <button name="intent" value="submit" class="btn-primary" x-show="issuer !== me" x-cloak><x-icon name="send" class="h-4 w-4" /> Send to the issuer to publish</button>
            <button name="intent" value="draft" class="btn-secondary" formnovalidate>Save draft</button>
            @if($editing)
                <a href="{{ route('circulars.pdf', $circular) }}" target="_blank" class="btn-secondary">Preview PDF</a>
                <button type="submit" form="delete-draft" class="ml-auto text-sm text-red-700 hover:underline" onclick="return confirm('Delete this draft?')">Delete draft</button>
            @endif
        </div>
    </form>

    @if($editing)
        <form id="delete-draft" method="POST" action="{{ route('circulars.destroy', $circular) }}">@csrf @method('DELETE')</form>
    @endif
</x-app-layout>
