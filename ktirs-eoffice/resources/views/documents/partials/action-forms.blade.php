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
@if($canApprove)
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
                @if($principal->isEc()) Your approval is final. Forward it to whoever should carry it out, or keep it and close it later.
                @else Forward it up for further approval (e.g. to the ED or EC), or leave empty to approve at your level.
                @endif
            </p>
        </div>
        <p class="text-xs text-gray-500">Signature and PIN for approvals arrive in Phase 3.</p>
        <button class="btn-primary w-full sm:w-auto">Approve</button>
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
