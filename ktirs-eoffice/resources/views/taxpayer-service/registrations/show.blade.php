@php use App\Enums\RegistrationStatus as RS; $editable = $canWork && in_array($reg->status, [RS::Received, RS::Query], true); @endphp
<x-app-layout :title="$reg->number">
    <x-slot name="header">Taxpayer registration · {{ $reg->name }}</x-slot>
    @include('taxpayer-service.partials.nav')

    <div class="mb-4 flex flex-wrap items-center gap-2">
        <span class="font-mono text-sm text-gray-600">{{ $reg->number }}</span>
        <span class="badge {{ $reg->status->badgeClasses() }}">{{ $reg->status->label() }}</span>
        @if($reg->isOverdue())<span class="badge bg-red-100 text-red-800">Overdue since {{ $reg->dueOn()->format('j M') }}</span>@endif
        <span class="ml-auto flex flex-wrap gap-2">
            <a href="{{ route('taxpayer-service.registrations.slip', $reg) }}" class="btn-secondary btn-sm"><x-icon name="document" class="h-4 w-4" /> Acknowledgment slip</a>
            @if($reg->status === RS::Issued)<a href="{{ route('taxpayer-service.registrations.notice', $reg) }}" class="btn-primary btn-sm"><x-icon name="document" class="h-4 w-4" /> TIN notification</a>@endif
        </span>
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            <section class="card">
                <dl class="card-body grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
                    <div><dt class="text-gray-500">Applicant</dt><dd>{{ $reg->name }}<div class="text-xs text-gray-500">{{ $reg->type->label() }}</div></dd></div>
                    <div><dt class="text-gray-500">Registration number</dt><dd>{{ $reg->rc_number ?? '—' }}</dd></div>
                    <div><dt class="text-gray-500">Address</dt><dd>{{ $reg->address ?? '—' }}</dd></div>
                    <div><dt class="text-gray-500">Business or occupation</dt><dd>{{ $reg->business_nature ?? '—' }}</dd></div>
                    <div><dt class="text-gray-500">Phone · email</dt><dd>{{ $reg->phone ?? '—' }}@if($reg->email)<div class="break-all text-xs">{{ $reg->email }}</div>@endif</dd></div>
                    <div><dt class="text-gray-500">Contact person</dt><dd>{{ $reg->contact_person ?? '—' }}</dd></div>
                    <div><dt class="text-gray-500">Received</dt><dd>{{ $reg->received_on->format('j M Y') }} · {{ $reg->creator->name }}<div class="text-xs text-gray-500">{{ $reg->officeName() }}</div></dd></div>
                    <div><dt class="text-gray-500">Tax office</dt><dd>{{ $reg->taxOffice->name }}</dd></div>
                    @if($reg->query_note && $reg->status === RS::Query)<div class="sm:col-span-2 rounded-md bg-gold-50 p-3"><dt class="font-medium text-gold-900">Missing</dt><dd class="whitespace-pre-line">{{ $reg->query_note }}</dd></div>@endif
                    @if($reg->status === RS::Issued)<div class="sm:col-span-2 border-t border-gray-100 pt-3"><dt class="text-gray-500">TIN (from TMS)</dt><dd><span class="font-mono text-base font-semibold">{{ $reg->tin }}</span> · registered on TMS {{ $reg->issued_on->format('j M Y') }}
                        @if($reg->taxpayer)<div class="text-xs">On the register as @if($seesTaxpayers)<a href="{{ route('tax-admin.taxpayers.show', $reg->taxpayer) }}" class="text-brand-700 hover:underline">{{ $reg->taxpayer->label() }}</a>@else{{ $reg->taxpayer->label() }}@endif</div>@endif</dd></div>@endif
                    @if($reg->rejection_reason)<div class="sm:col-span-2 border-t border-gray-100 pt-3"><dt class="text-gray-500">Rejected · {{ $reg->decider?->name }}</dt><dd class="whitespace-pre-line">{{ $reg->rejection_reason }}</dd></div>@endif
                </dl>
            </section>

            @if($reg->status === RS::Issued && empty(array_filter($reg->checks ?? [])))
            <section class="card card-body text-sm text-gray-600">Recorded after the taxpayer was registered on TMS: the papers were checked there. Keep copies under Papers.</section>
            @else
            <form method="POST" action="{{ route('taxpayer-service.registrations.checks', $reg) }}" class="card">@csrf
                <div class="card-header"><h2 class="font-semibold">Papers checked</h2></div>
                <ul class="card-body space-y-2 text-sm">
                    @foreach($checks as $k => $label)
                        <li><label class="flex items-start gap-2"><input type="checkbox" name="checks[{{ $k }}]" value="1" @checked(! empty(($reg->checks ?? [])[$k])) @disabled(! $editable) class="mt-0.5 rounded border-gray-300"> {{ $label }}</label></li>
                    @endforeach
                </ul>
                @error('checks')<p class="form-error px-4">{{ $message }}</p>@enderror
                @if($editable)<div class="border-t border-gray-100 px-4 py-3"><button class="btn-secondary btn-sm">Save the checks</button></div>@endif
            </form>
            @endif

            @if($duplicates->isNotEmpty())
                <section class="card border-gold-300">
                    <div class="card-header"><h2 class="font-semibold text-gold-900">Already on the register?</h2></div>
                    <p class="px-4 pt-3 text-sm text-gray-600">These taxpayers share the phone, registration number or name. If the applicant already has a TIN, give it to them and close this record without registering.</p>
                    <ul class="divide-y divide-gray-100 text-sm">
                        @foreach($duplicates as $d)<li class="flex flex-wrap justify-between gap-2 px-4 py-2"><span>{{ $d->label() }}</span><span class="text-gray-500">{{ $d->phone }}{{ $d->rc_number ? ' · '.$d->rc_number : '' }}</span></li>@endforeach
                    </ul>
                </section>
            @endif

            <section class="card">
                <div class="card-header"><h2 class="font-semibold">Papers</h2></div>
                <ul class="divide-y divide-gray-100 text-sm">
                    @forelse($reg->attachments as $p)
                        <li class="flex flex-wrap justify-between gap-2 px-4 py-2.5"><a href="{{ route('taxpayer-service.registrations.attachment', [$reg, $p]) }}" class="text-brand-700 hover:underline">{{ $p->original_name }}</a><span class="text-xs text-gray-500">{{ $p->created_at->format('j M Y') }}</span></li>
                    @empty
                        <li class="px-4 py-4 text-center text-gray-500">No papers yet.</li>
                    @endforelse
                </ul>
                @if($canWork)
                    <form method="POST" action="{{ route('taxpayer-service.registrations.papers', $reg) }}" enctype="multipart/form-data" class="space-y-2 border-t border-gray-100 p-4 text-sm">@csrf
                        <label for="papers" class="form-label">Add papers (registration form, ID, CAC papers, the TMS printout…)</label><input id="papers" name="papers[]" type="file" multiple required class="form-input">
                        @error('papers')<p class="form-error">{{ $message }}</p>@enderror @error('papers.*')<p class="form-error">{{ $message }}</p>@enderror
                        <button class="btn-secondary btn-sm">Add</button>
                    </form>
                @endif
            </section>

            <section class="card">
                <div class="card-header"><h2 class="font-semibold">History</h2></div>
                <ol class="divide-y divide-gray-100 text-sm">
                    @foreach($history as $h)
                        <li class="flex gap-3 px-4 py-2.5"><span class="w-32 shrink-0 text-gray-500">{{ $h->created_at->format('j M Y, H:i') }}</span><div class="min-w-0">{{ $h->description }}<div class="text-xs text-gray-500">{{ $h->causer?->name }}</div></div></li>
                    @endforeach
                </ol>
            </section>
        </div>

        <aside class="order-first min-w-0 space-y-4 lg:order-none">
            @if($editable)
                <form method="POST" action="{{ route('taxpayer-service.registrations.submit', $reg) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Register on TMS</p>
                    <p class="text-gray-600">Once every check is ticked and saved, register the taxpayer on TMS, then mark it here.</p>
                    <button class="btn-primary btn-sm" @disabled(! $reg->allChecked())>Being registered on TMS</button>
                </form>
                <form method="POST" action="{{ route('taxpayer-service.registrations.query', $reg) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Papers missing</p>
                    <label for="query_note" class="form-label">What the applicant must bring</label>
                    <textarea id="query_note" name="query_note" rows="2" required maxlength="2000" class="form-input">{{ old('query_note', $reg->query_note) }}</textarea>
                    @error('query_note')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-secondary btn-sm">Query the applicant</button>
                </form>
            @endif
            @if($reg->status === RS::Submitted && $canWork)
                <form method="POST" action="{{ route('taxpayer-service.registrations.issue', $reg) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Registered on TMS</p>
                    <label for="tin" class="form-label">TIN given by TMS</label><input id="tin" name="tin" required maxlength="30" value="{{ old('tin') }}" class="form-input font-mono">
                    @error('tin')<p class="form-error">{{ $message }}</p>@enderror
                    <label for="issued_on" class="form-label">Registered on</label><input id="issued_on" name="issued_on" type="date" required value="{{ old('issued_on', today()->toDateString()) }}" min="{{ $reg->received_on->toDateString() }}" max="{{ today()->toDateString() }}" class="form-input">
                    @error('issued_on')<p class="form-error">{{ $message }}</p>@enderror
                    <p class="text-xs text-gray-500">The taxpayer is added to the register, kept by {{ $reg->taxOffice->name }}.</p>
                    <button class="btn-primary btn-sm">Record the TIN</button>
                </form>
            @endif
            @if($reg->status->isOpen() && $canWork)
                <form method="POST" action="{{ route('taxpayer-service.registrations.reject', $reg) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Close without registering</p>
                    <label for="rejection_reason" class="form-label">Reason (e.g. already registered, papers never brought)</label>
                    <textarea id="rejection_reason" name="rejection_reason" rows="2" required maxlength="2000" class="form-input"></textarea>
                    @error('rejection_reason')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-secondary btn-sm">Close the record</button>
                </form>
            @endif
        </aside>
    </div>
</x-app-layout>
