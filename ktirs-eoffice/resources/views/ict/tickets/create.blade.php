<x-app-layout title="New ICT request">
    <x-slot name="header">New ICT request</x-slot>
    @include('ict.partials.nav')

    <form method="POST" action="{{ route('ict.tickets.store') }}" class="card mx-auto max-w-3xl">@csrf
        <div class="card-body grid grid-cols-1 gap-4 sm:grid-cols-2 [&>*]:min-w-0">
            @if($officer)
                <div class="sm:col-span-2"><label for="requester_id" class="form-label">For (a caller or someone who came to ICT)</label>
                    <select id="requester_id" name="requester_id" class="form-input"><option value="">Me</option>
                        @foreach($people as $p)<option value="{{ $p->id }}" @selected((int) old('requester_id') === $p->id)>{{ $p->name }} ({{ $p->staff_id }})</option>@endforeach</select>
                    @error('requester_id')<p class="form-error">{{ $message }}</p>@enderror</div>
            @endif
            <div><label for="category" class="form-label">What is it about</label>
                <select id="category" name="category" class="form-input">@foreach($categories as $v => $l)<option value="{{ $v }}" @selected(old('category') === $v)>{{ $l }}</option>@endforeach</select></div>
            <div><label for="priority" class="form-label">How urgent</label>
                <select id="priority" name="priority" class="form-input">@foreach($priorities as $v => $l)<option value="{{ $v }}" @selected(old('priority', 'normal') === $v)>{{ $l }}</option>@endforeach</select>
                <p class="mt-1 text-xs text-gray-500">Critical: a whole office or a system everyone uses is down. High: you cannot work.</p></div>
            <div class="sm:col-span-2"><label for="subject" class="form-label">In a few words</label><input id="subject" name="subject" required maxlength="255" value="{{ old('subject') }}" placeholder="e.g. Printer shows paper jam" class="form-input">@error('subject')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div class="sm:col-span-2"><label for="details" class="form-label">What happens, any error message, and where you are</label><textarea id="details" name="details" rows="5" required maxlength="5000" class="form-input">{{ old('details') }}</textarea>@error('details')<p class="form-error">{{ $message }}</p>@enderror</div>
            @if($officer)
                <div class="sm:col-span-2"><label for="ict_asset_id" class="form-label">Equipment (optional)</label>
                    <select id="ict_asset_id" name="ict_asset_id" class="form-input"><option value="">None</option>
                        @foreach($assets as $a)<option value="{{ $a->id }}" @selected((int) old('ict_asset_id', request('asset')) === $a->id)>{{ $a->tag }} — {{ trim($a->make.' '.$a->model) }}{{ $a->holder ? ' ('.$a->holder->name.')' : '' }}</option>@endforeach</select>
                    @error('ict_asset_id')<p class="form-error">{{ $message }}</p>@enderror</div>
                <div class="sm:col-span-2"><label class="flex items-center gap-2 text-sm"><input type="checkbox" name="take" value="1" @checked(old('take')) class="rounded border-gray-300"> I will handle it myself</label></div>
            @elseif($myAssets->isNotEmpty())
                <div class="sm:col-span-2"><label for="ict_asset_id" class="form-label">Which equipment (optional)</label>
                    <select id="ict_asset_id" name="ict_asset_id" class="form-input"><option value="">None or not listed</option>
                        @foreach($myAssets as $a)<option value="{{ $a->id }}" @selected((int) old('ict_asset_id', request('asset')) === $a->id)>{{ $a->tag }} — {{ trim($a->make.' '.$a->model) }}{{ $a->assigned_to ? '' : ' (shared)' }}</option>@endforeach</select>
                    @error('ict_asset_id')<p class="form-error">{{ $message }}</p>@enderror</div>
            @endif
            <p class="text-xs text-gray-500 sm:col-span-2">Never write your password here. ICT will not ask for it.</p>
        </div>
        <div class="flex gap-2 border-t border-gray-100 px-4 py-3">
            <button class="btn-primary">Send to the help desk</button>
            <a href="{{ route('ict.tickets.index') }}" class="btn-secondary">Cancel</a>
        </div>
    </form>
</x-app-layout>
