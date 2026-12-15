<x-app-layout :title="$incident->number">
    <x-slot name="header">{{ $incident->kind->label() }}: {{ $incident->location }}</x-slot>
    @include('security.nav')
    @php $status = $incident->status->value; @endphp

    <div class="mb-4 flex flex-wrap items-center gap-2">
        <span class="font-mono text-sm text-gray-600">{{ $incident->number }}</span>
        <span class="badge {{ $incident->severity->badgeClasses() }}">{{ $incident->severity->label() }}</span>
        <span class="badge {{ $incident->status->badgeClasses() }}">{{ $incident->status->label() }}</span>
        @if($incident->police_informed)<span class="badge bg-sky-100 text-sky-800">Police informed</span>@endif
        <a href="{{ route('security.incidents.pdf', $incident) }}" class="btn-secondary btn-sm ml-auto"><x-icon name="document" class="h-4 w-4" /> Print the report</a>
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            <section class="card">
                <dl class="card-body grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
                    <div><dt class="text-gray-500">When</dt><dd>{{ $incident->occurred_at->format('l j M Y, H:i') }}</dd></div>
                    <div><dt class="text-gray-500">Where</dt><dd>{{ $incident->location }}</dd></div>
                    <div><dt class="text-gray-500">Reported by</dt><dd>{{ $incident->reporter?->name }}<div class="text-xs text-gray-500">{{ $incident->created_at->format('j M Y, H:i') }}</div></dd></div>
                    <div><dt class="text-gray-500">Investigated by</dt><dd>{{ $incident->assignee?->name ?? 'Not yet assigned' }}</dd></div>
                    <div class="sm:col-span-2"><dt class="text-gray-500">What happened</dt><dd class="whitespace-pre-line">{{ $incident->description }}</dd></div>
                    @if($incident->persons_involved)<div><dt class="text-gray-500">People involved</dt><dd class="whitespace-pre-line">{{ $incident->persons_involved }}</dd></div>@endif
                    @if($incident->property_involved)<div><dt class="text-gray-500">Property involved</dt><dd class="whitespace-pre-line">{{ $incident->property_involved }}</dd></div>@endif
                    @if($incident->police_informed)<div class="sm:col-span-2"><dt class="text-gray-500">Police</dt><dd>{{ $incident->police_station ?: 'Informed' }}{{ $incident->police_reference ? ', reference '.$incident->police_reference : '' }}</dd></div>@endif
                    @if($incident->findings)<div class="border-t border-gray-100 pt-3 sm:col-span-2"><dt class="text-gray-500">Findings</dt><dd class="whitespace-pre-line">{{ $incident->findings }}</dd></div>@endif
                    @if($incident->action_taken)<div class="sm:col-span-2"><dt class="text-gray-500">Action taken · closed {{ $incident->closed_at?->format('j M Y') }} by {{ $incident->closer?->name }}</dt><dd class="whitespace-pre-line">{{ $incident->action_taken }}</dd></div>@endif
                </dl>
            </section>
            @include('partials.unit-papers', ['attachments' => $incident->attachments, 'route' => 'security.incidents.attachment', 'owner' => $incident])
            @include('procurement.partials.trail', ['events' => $incident->events])
            @if($status !== 'closed')
                <form method="POST" action="{{ route('security.incidents.comment', $incident) }}" enctype="multipart/form-data" class="card card-body space-y-2 text-sm">@csrf
                    <label for="cbody" class="form-label">{{ $officer ? 'Add an investigation note' : 'Add something to your report' }}</label>
                    <textarea id="cbody" name="body" rows="2" required maxlength="5000" class="form-input">{{ old('body') }}</textarea>
                    @error('body')<p class="form-error">{{ $message }}</p>@enderror
                    <input name="attachments[]" type="file" multiple aria-label="Papers" class="block w-full text-sm">
                    <div><button class="btn-secondary btn-sm">Add</button></div>
                </form>
            @endif
        </div>

        <aside class="order-first min-w-0 space-y-4 lg:order-none">
            @if($officer && $status !== 'closed')
                <form method="POST" action="{{ route('security.incidents.assign', $incident) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">{{ $incident->assigned_to ? 'Reassign' : 'Assign the investigation' }}</p>
                    <select name="assigned_to" aria-label="Officer" class="form-input">@foreach($officers as $o)<option value="{{ $o->id }}" @selected(($incident->assigned_to ?? auth()->id()) === $o->id)>{{ $o->name }}</option>@endforeach</select>
                    @error('assigned_to')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-primary btn-sm">Assign</button>
                </form>
                <form method="POST" action="{{ route('security.incidents.police', $incident) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Police</p>
                    <x-form.checkbox name="police_informed" label="The police were informed" :checked="$incident->police_informed" />
                    <input name="police_station" maxlength="150" value="{{ old('police_station', $incident->police_station) }}" aria-label="Police station" placeholder="Police station or division" class="form-input">
                    <input name="police_reference" maxlength="100" value="{{ old('police_reference', $incident->police_reference) }}" aria-label="Police reference" placeholder="Their reference (e.g. extract number)" class="form-input">
                    <button class="btn-secondary btn-sm">Save</button>
                </form>
            @endif
            @if($manager && $status !== 'closed')
                <form method="POST" action="{{ route('security.incidents.close', $incident) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Close</p>
                    <textarea name="findings" rows="4" required maxlength="10000" aria-label="Findings" placeholder="Findings" class="form-input">{{ old('findings') }}</textarea>
                    <textarea name="action_taken" rows="3" required maxlength="10000" aria-label="Action taken" placeholder="Action taken (the reporter is told this)" class="form-input">{{ old('action_taken') }}</textarea>
                    @error('findings')<p class="form-error">{{ $message }}</p>@enderror @error('action_taken')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-primary btn-sm">Close the incident</button>
                </form>
            @elseif($officer && $status !== 'closed')
                <section class="card card-body text-sm text-gray-600">The head of Security closes the incident with the findings and the action taken.</section>
            @endif
            @if($manager && $status === 'closed')
                <form method="POST" action="{{ route('security.incidents.reopen', $incident) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Reopen</p>
                    <textarea name="note" rows="2" required maxlength="2000" aria-label="Why" placeholder="Why it is reopened" class="form-input"></textarea>
                    <button class="btn-secondary btn-sm">Reopen</button>
                </form>
            @endif
        </aside>
    </div>
</x-app-layout>
