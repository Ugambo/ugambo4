@php
    $titles = [
        'forward' => 'Minute and forward', 'approve' => 'Approve', 'return' => 'Return to an earlier person',
        'clarify' => 'Request clarification', 'reject' => 'Reject', 'note' => 'Mark as noted / treated', 'close' => 'Close and file',
    ];
    $earlierOptions = $earlier->mapWithKeys(fn ($u) => [$u->id => $u->name.' — '.($u->designation ?: $u->rank->label())]);
@endphp
<div class="card-header">
    <h2 class="font-semibold" x-text="@js($titles)[panel] ?? ''"></h2>
    <button type="button" class="text-gray-500 hover:text-gray-800" @click="panel = null" aria-label="Close"><x-icon name="x" /></button>
</div>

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
          onsubmit="return confirm('Reject this {{ strtolower($document->type->label()) }}? This ends its journey.')">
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
        <button class="btn-primary w-full sm:w-auto">{{ $button }}</button>
    </form>
@endforeach
