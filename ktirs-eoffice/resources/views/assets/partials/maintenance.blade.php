{{-- The maintenance log and service schedule of a fixed asset or ICT equipment. Needs $asset. --}}
@php
    $me = auth()->user();
    $canRecord = \App\Support\MaintenanceAccess::canRecord($me, $asset) && ! $asset->disposed_on;
    $costs = \App\Support\MaintenanceAccess::seesCosts($me, $asset);
    $prefix = $asset instanceof \App\Models\IctAsset ? 'ict' : 'procurement';
    $entries = $asset->maintenance()->with('recorder', 'attachments')->get();
@endphp
<section class="card" id="maintenance">
    <div class="card-header flex flex-wrap items-center justify-between gap-2">
        <h2 class="font-semibold">Maintenance</h2>
        <span class="text-xs text-gray-500">
            @if($asset->service_interval_months)Serviced every {{ $asset->service_interval_months }} month(s)@else No service schedule @endif
            @if($asset->next_service_on) · next <span @class(['font-semibold', 'text-red-700' => $asset->isServiceLate(), 'text-gold-800' => ! $asset->isServiceLate() && $asset->isServiceDue()])>{{ $asset->next_service_on->format('j M Y') }}</span>@endif
            @if($costs && $entries->isNotEmpty()) · ₦{{ number_format((float) $entries->sum('cost'), 2) }} spent in all @endif
        </span>
    </div>
    @if($entries->isEmpty())
        <p class="card-body text-sm text-gray-500">No maintenance recorded.</p>
    @else
        <ol class="divide-y divide-gray-100 text-sm">
            @foreach($entries as $m)
                <li class="flex gap-3 px-4 py-2.5">
                    <span class="w-24 shrink-0 text-gray-500">{{ $m->done_on->format('j M Y') }}</span>
                    <div class="min-w-0 flex-1">
                        <span class="font-medium">{{ $m->kindLabel() }}</span>@if($m->done_by)<span class="text-gray-600"> · {{ $m->done_by }}</span>@endif
                        @if($costs && $m->cost !== null)<span class="text-gray-600"> · ₦{{ number_format((float) $m->cost, 2) }}</span>@endif
                        <div class="whitespace-pre-line text-gray-700">{{ $m->description }}</div>
                        @foreach($m->attachments as $a)<a href="{{ route('maintenance.attachment', [$m, $a]) }}" class="mr-2 text-xs text-brand-700 hover:underline">{{ $a->original_name }}</a>@endforeach
                        <div class="text-xs text-gray-500">{{ $m->recorder?->name }}@if($m->next_due_on) · next due {{ $m->next_due_on->format('j M Y') }}@endif</div>
                    </div>
                </li>
            @endforeach
        </ol>
    @endif
    @if($canRecord)
        <div class="grid grid-cols-1 gap-0 border-t border-gray-100 sm:grid-cols-2 sm:divide-x sm:divide-gray-100">
            <details class="px-4 py-3 text-sm" @if($errors->has('description') || $errors->has('done_on') || $errors->has('next_due_on')) open @endif>
                <summary class="cursor-pointer font-medium text-brand-700">Record maintenance</summary>
                <form method="POST" action="{{ route($prefix.'.assets.maintenance', $asset) }}" enctype="multipart/form-data" class="mt-3 space-y-2">@csrf
                    <div class="grid grid-cols-2 gap-2">
                        <select name="kind" aria-label="Kind of work" class="form-input">@foreach(\App\Models\AssetMaintenance::KINDS as $v => $l)<option value="{{ $v }}" @selected(old('kind') === $v)>{{ $l }}</option>@endforeach</select>
                        <input type="date" name="done_on" required max="{{ today()->toDateString() }}" value="{{ old('done_on', today()->toDateString()) }}" aria-label="Date done" class="form-input">
                    </div>
                    <textarea name="description" rows="2" required maxlength="5000" placeholder="What was done (parts changed, readings, faults found)" aria-label="What was done" class="form-input">{{ old('description') }}</textarea>
                    <div class="grid grid-cols-2 gap-2">
                        <input name="done_by" maxlength="200" value="{{ old('done_by') }}" placeholder="Done by (firm or technician)" aria-label="Done by" class="form-input">
                        <input name="cost" type="number" min="0" step="0.01" value="{{ old('cost') }}" placeholder="Cost (₦)" aria-label="Cost" class="form-input">
                    </div>
                    <label class="block text-xs text-gray-600">Next service due (blank: {{ $asset->service_interval_months ? 'in '.$asset->service_interval_months.' month(s) after a routine service' : 'as now' }})
                        <input type="date" name="next_due_on" value="{{ old('next_due_on') }}" class="form-input mt-1"></label>
                    <input type="file" name="attachments[]" multiple aria-label="Job card or invoice" class="form-input">
                    @foreach(['kind', 'done_on', 'description', 'cost', 'next_due_on', 'attachments', 'attachments.*'] as $f)@error($f)<p class="form-error">{{ $message }}</p>@enderror @endforeach
                    <button class="btn-primary btn-sm">Record</button>
                </form>
            </details>
            <details class="px-4 py-3 text-sm" @if($errors->has('service_interval_months') || $errors->has('next_service_on')) open @endif>
                <summary class="cursor-pointer font-medium text-brand-700">Service schedule</summary>
                <form method="POST" action="{{ route($prefix.'.assets.schedule', $asset) }}" class="mt-3 space-y-2">@csrf
                    <label class="block text-xs text-gray-600">Serviced every (months; blank for none)
                        <input name="service_interval_months" type="number" min="1" max="120" value="{{ old('service_interval_months', $asset->service_interval_months) }}" class="form-input mt-1"></label>
                    <label class="block text-xs text-gray-600">Next service (blank: worked out from the last service)
                        <input type="date" name="next_service_on" min="{{ today()->toDateString() }}" value="{{ old('next_service_on', $asset->next_service_on?->toDateString()) }}" class="form-input mt-1"></label>
                    @error('service_interval_months')<p class="form-error">{{ $message }}</p>@enderror @error('next_service_on')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-secondary btn-sm">Save</button>
                </form>
            </details>
        </div>
    @endif
</section>
