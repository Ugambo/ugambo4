@php
    $titles = [
        'forward' => 'Minute and forward', 'approve' => 'Approve', 'return' => 'Return to an earlier person',
        'clarify' => 'Request clarification', 'reject' => 'Reject', 'note' => 'Mark as noted / treated', 'close' => 'Close and file',
    ] + (($leave['canGrant'] ?? false) ? ['grant' => 'Grant leave and record it'] : [])
      + (($canSendForDispatch ?? false) ? ['dispatch' => 'Send to Registry for dispatch'] : []);
    $earlierOptions = $earlier->mapWithKeys(fn ($u) => [$u->id => $u->name.' — '.($u->designation ?: $u->rank->label())]);
@endphp
<div class="card-header">
    <h2 class="font-semibold" x-data="{ titles: @jsv($titles) }" x-text="titles[panel] || ''"></h2>
    <button type="button" class="text-gray-500 hover:text-gray-800" @click="panel = null" aria-label="Close"><x-icon name="x" /></button>
</div>

{{-- Send an approved outgoing letter to Registry --}}
@if($canSendForDispatch ?? false)
    <form x-show="panel === 'dispatch'" method="POST" action="{{ route('documents.send-for-dispatch', $document) }}" class="card-body space-y-3">
        @csrf <input type="hidden" name="action" value="dispatch">
        <p class="text-sm text-gray-600">Registry receives the signed copy and dispatches it (by hand, courier, post or email), then records the proof. The letter is closed here and you are told when it goes out.</p>
        <div>
            <label class="form-label" for="dispatch-minute">Instructions for Registry (optional)</label>
            <textarea id="dispatch-minute" name="minute" rows="2" class="form-input" maxlength="1000" placeholder="e.g. Deliver by hand before Friday; also email a copy.">{{ old('action') === 'dispatch' ? old('minute') : '' }}</textarea>
        </div>
        @error('dispatch')<p class="form-error">{{ $message }}</p>@enderror
        <button class="btn bg-cyan-700 text-white hover:bg-cyan-800">Send to Registry</button>
    </form>
@endif

{{-- Grant leave (HR) --}}
@if($leave['canGrant'] ?? false)
    @php $me = auth()->user(); $lm = $document->meta ?? []; @endphp
    <div x-show="panel === 'grant'" class="card-body space-y-3">
        @if(! $leave['recommended'])
            <p class="rounded-md bg-gold-50 p-3 text-sm text-gold-900">This application has not yet been approved by the applicant's Director (or higher). Forward it to them for approval first; HR grants approved leave.</p>
        @else
            <form method="POST" action="{{ route('documents.grant-leave', $document) }}" class="space-y-3">
                @csrf <input type="hidden" name="action" value="grant">
                <p class="text-sm text-gray-600">Checks {{ $leave['staff']->first_name }}'s balance, writes the leave register, signs the application and files it. The applicant is notified and the signed copy is their leave letter. You may shorten or move the dates.</p>
                <x-form.select name="leave_type_id" label="Type of leave" :options="$leave['types']->pluck('name', 'id')->all()" :value="$lm['leave_type_id'] ?? null" required />
                <div class="grid grid-cols-2 gap-3">
                    <x-form.input name="start_date" label="First day" type="date" :value="$lm['start_date'] ?? ''" required />
                    <x-form.input name="end_date" label="Last day" type="date" :value="$lm['end_date'] ?? ''" required />
                </div>
                <div>
                    <label class="form-label" for="grant-minute">Minute (optional)</label>
                    <textarea id="grant-minute" name="minute" rows="2" class="form-input" maxlength="2000" placeholder="Filled in with the leave details if left blank">{{ old('minute') }}</textarea>
                </div>
                @if($me->hasSignature())
                    <div>
                        <label class="form-label" for="grant-secret">{{ $me->hasSigningPin() ? 'Signing PIN (or your password)' : 'Your password' }}</label>
                        <input id="grant-secret" name="signing_secret" type="password" class="form-input max-w-xs" autocomplete="off" required @if($me->hasSigningPin()) inputmode="numeric" @endif>
                        @error('signing_secret')<p class="form-error">{{ $message }}</p>@enderror
                    </div>
                    @error('grant')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn bg-teal-600 text-white hover:bg-teal-700">Grant and sign</button>
                @else
                    <p class="text-sm text-red-700">Add your signature under <a href="{{ route('profile.edit') }}#signature" class="underline">My profile</a> before granting leave.</p>
                @endif
            </form>
        @endif
    </div>
@endif

{{-- Forward --}}
<form x-show="panel === 'forward'" method="POST" action="{{ route('documents.act', $document) }}" enctype="multipart/form-data" class="card-body space-y-3">
    @csrf <input type="hidden" name="action" value="forward">
    <div>
        <label class="form-label">Send to</label>
        <x-picker name="to_user_id" :options="$recipientOptions" :selected="old('action') === 'forward' ? old('to_user_id') : null" />
        @if($suggested)
            <p class="mt-1 text-xs">Suggested: <button type="button" class="font-medium text-brand-700 underline" @click="$dispatch('picker-set', { name: 'to_user_id', id: {{ $suggested->id }} })">{{ $suggested->name }}</button> ({{ $suggested->designation ?: $suggested->rank->label() }})</p>
        @endif
        @error('to_user_id')<p class="form-error">{{ $message }}</p>@enderror
    </div>
    <div>
        <label class="form-label" for="fw-minute">Minute</label>
        <textarea id="fw-minute" name="minute" rows="3" class="form-input" maxlength="5000" placeholder="e.g. Please treat. / For your kind attention.">{{ old('action') === 'forward' ? old('minute') : '' }}</textarea>
    </div>
    <input type="file" name="attachments[]" multiple accept="{{ $fileAccept }}" class="block w-full text-sm">
    <button class="btn-primary w-full sm:w-auto">Forward</button>
</form>

{{-- Approve --}}
@if($approvalNeedsPrincipal)
    <div x-show="panel === 'approve'" class="card-body text-sm text-gray-700">
        Approval places a signature, so <strong>{{ $principal->name }}</strong> must approve it in person.
        You can still minute and forward it, or return it.
    </div>
@elseif($canApprove)
    @php $me = auth()->user(); @endphp
    <form x-show="panel === 'approve'" method="POST" action="{{ route('documents.act', $document) }}" enctype="multipart/form-data" class="card-body space-y-3">
        @csrf <input type="hidden" name="action" value="approve">
        <div>
            <label class="form-label" for="ap-minute">Minute</label>
            <textarea id="ap-minute" name="minute" rows="2" class="form-input" maxlength="5000" placeholder="e.g. Approved as requested.">{{ old('action') === 'approve' ? old('minute') : '' }}</textarea>
        </div>
        <div>
            <label class="form-label">Then forward to (optional)</label>
            <x-picker name="to_user_id" :options="$recipientOptions" />
            <p class="form-help">
                @if($principal->isEc()) Your approval is final and the office stamp is applied. Forward it to whoever should carry it out, or keep it and close it later.
                @else Forward it up for further approval (e.g. to the ED or EC), or leave empty to approve at your level.
                @endif
            </p>
        </div>
        @if($me->hasSignature())
            <div class="rounded-md border border-brand-200 bg-brand-50 p-3">
                <div class="flex items-center gap-3">
                    <img src="{{ route('profile.signature.show') }}" alt="Your signature" class="h-10 max-w-[8rem] object-contain">
                    <p class="text-xs text-brand-900">Your signature will be placed on the signed PDF and the content locked.</p>
                </div>
                <label class="form-label mt-2" for="ap-secret">{{ $me->hasSigningPin() ? 'Signing PIN (or your password)' : 'Your password' }} <span class="text-red-600">*</span></label>
                <input id="ap-secret" name="signing_secret" type="password" class="form-input max-w-xs" required autocomplete="off" @if($me->hasSigningPin()) inputmode="numeric" @endif>
                @error('signing_secret')<p class="form-error">{{ $message }}</p>@enderror
            </div>
            <button class="btn-primary w-full sm:w-auto">Sign and approve</button>
        @else
            <div class="rounded-md border border-gold-300 bg-gold-50 p-3 text-sm text-gold-900">
                You need a signature before you can approve.
                <a href="{{ route('profile.edit') }}#signature" class="font-semibold underline">Add your signature</a> (upload or draw it), then come back.
            </div>
        @endif
    </form>
@endif

{{-- Return / Clarify --}}
@foreach(['return' => 'Reason for returning', 'clarify' => 'What needs clarifying?'] as $act => $label)
    <form x-show="panel === '{{ $act }}'" method="POST" action="{{ route('documents.act', $document) }}" enctype="multipart/form-data" class="card-body space-y-3">
        @csrf <input type="hidden" name="action" value="{{ $act }}">
        <x-form.select name="to_user_id" label="To" :options="$earlierOptions" placeholder="Choose…" required id="{{ $act }}-to" />
        <div>
            <label class="form-label" for="{{ $act }}-minute">{{ $label }} <span class="text-red-600">*</span></label>
            <textarea id="{{ $act }}-minute" name="minute" rows="3" class="form-input" required maxlength="5000">{{ old('action') === $act ? old('minute') : '' }}</textarea>
            @if(old('action') === $act)@error('minute')<p class="form-error">{{ $message }}</p>@enderror @endif
        </div>
        <button class="btn-primary w-full sm:w-auto">{{ $act === 'return' ? 'Return' : 'Send request' }}</button>
    </form>
@endforeach

{{-- Reject --}}
@if($canApprove)
    <form x-show="panel === 'reject'" method="POST" action="{{ route('documents.act', $document) }}" class="card-body space-y-3"
          data-confirm="Reject this {{ strtolower($document->type->label()) }}? This ends its journey.">
        @csrf <input type="hidden" name="action" value="reject">
        <div>
            <label class="form-label" for="rj-minute">Reason for rejection <span class="text-red-600">*</span></label>
            <textarea id="rj-minute" name="minute" rows="3" class="form-input" required maxlength="5000">{{ old('action') === 'reject' ? old('minute') : '' }}</textarea>
        </div>
        <p class="text-xs text-gray-500">The author is notified. To send it back for changes instead, use "Return".</p>
        <button class="btn-danger w-full sm:w-auto">Reject</button>
    </form>
@endif

{{-- Note / Close --}}
@foreach(['note' => ['Noted', 'Mark as noted: you have dealt with it and it needs no further movement.'], 'close' => ['Close and file', 'Closes the matter. It stays on record and in search.']] as $act => [$button, $help])
    <form x-show="panel === '{{ $act }}'" method="POST" action="{{ route('documents.act', $document) }}" class="card-body space-y-3">
        @csrf <input type="hidden" name="action" value="{{ $act }}">
        <p class="text-sm text-gray-600">{{ $help }}</p>
        <textarea name="minute" rows="2" class="form-input" maxlength="5000" placeholder="Minute (optional)"></textarea>
        @if($act === 'close' && ! $document->file_id)
            @php($fileRequired = \App\Models\Setting::requireFile())
            <div>
                <label class="form-label">Put it in a file @if($fileRequired)<span class="text-red-600">*</span>@else(optional)@endif</label>
                <x-file-picker name="file_id" :confidential="$document->is_confidential" :required="$fileRequired" />
                @if($fileRequired)<p class="form-help">Nothing is closed until it is in a file.</p>@endif
                @error('file_id')<p class="form-error">{{ $message }}</p>@enderror
            </div>
        @endif
        <button class="btn-primary w-full sm:w-auto">{{ $button }}</button>
    </form>
@endforeach
