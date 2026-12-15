@php use App\Enums\DisposalStatus; @endphp
<x-app-layout :title="$disposal->reference">
    <x-slot name="header">Disposal {{ $disposal->reference }}</x-slot>
    @include('records.nav')

    <div class="mb-4 flex flex-wrap items-center gap-2">
        <span class="badge {{ $disposal->status->badgeClasses() }}">{{ $disposal->status->label() }}</span>
        @if(in_array($disposal->status, [DisposalStatus::Approved, DisposalStatus::Destroyed], true))
            <a href="{{ route('records.disposals.certificate', $disposal) }}" class="btn-secondary btn-sm ml-auto"><x-icon name="document" class="h-3 w-3" /> {{ $disposal->status === DisposalStatus::Destroyed ? 'Certificate of destruction' : 'Approved list' }} (PDF)</a>
        @endif
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <section class="card">
                <div class="card-header"><h2 class="font-semibold">{{ $disposal->files->count() }} file(s)</h2></div>
                <div class="overflow-x-auto">
                    <table class="table">
                        <thead><tr><th>File</th><th>Kind</th><th>Office</th><th>Closed</th><th>Folios</th></tr></thead>
                        <tbody>
                            @foreach($disposal->files as $f)
                                <tr>
                                    <td><a href="{{ route('files.show', $f) }}" class="font-medium text-brand-800 hover:underline">{{ $f->file_number }}</a><span class="block text-xs text-gray-600">{{ $f->title }}</span></td>
                                    <td class="text-sm">{{ $f->category->label() }}</td>
                                    <td class="text-sm">{{ $f->directorate?->abbreviation }}</td>
                                    <td class="text-sm">{{ $f->closed_on?->format('j M Y') }}</td>
                                    <td class="text-sm">{{ $f->last_folio }}</td>
                                </tr>
                            @endforeach
                            @if($disposal->files->isEmpty())
                                <tr><td colspan="5" class="py-4 text-center text-sm text-gray-500">The files went back to the register when the list was not approved.</td></tr>
                            @endif
                        </tbody>
                    </table>
                </div>
            </section>
        </div>

        <div class="space-y-6">
            <section class="card">
                <dl class="grid grid-cols-[6rem_1fr] gap-x-3 gap-y-2 p-4 text-sm">
                    <dt class="text-gray-500">Proposed</dt><dd>{{ $disposal->proposed_at->format('j M Y') }} by {{ $disposal->proposer?->name }}</dd>
                    <dt class="text-gray-500">Reason</dt><dd>{{ $disposal->reason }}</dd>
                    <dt class="text-gray-500">Method</dt><dd>{{ $disposal->method->label() }}</dd>
                    @if($disposal->decided_at)
                        <dt class="text-gray-500">Decision</dt><dd>{{ $disposal->status === DisposalStatus::Rejected ? 'Not approved' : 'Approved' }} by {{ $disposal->decider?->name }}, {{ $disposal->decided_at->format('j M Y') }}{{ $disposal->decision_note ? ': '.$disposal->decision_note : '' }}</dd>
                    @endif
                    @if($disposal->destroyed_on)
                        <dt class="text-gray-500">Destroyed</dt><dd>{{ $disposal->destroyed_on->format('j M Y') }} by {{ $disposal->destroyer?->name }}, witnessed by {{ $disposal->witness_name }}</dd>
                    @endif
                </dl>
            </section>

            @if($approves && $disposal->status === DisposalStatus::Proposed)
                <form method="POST" action="{{ route('records.disposals.decide', $disposal) }}" class="card card-body space-y-3">
                    @csrf
                    <h2 class="font-semibold">Your decision</h2>
                    <textarea name="note" rows="2" maxlength="1000" class="form-input" placeholder="Note (needed if not approved)">{{ old('note') }}</textarea>
                    @error('note')<p class="form-error">{{ $message }}</p>@enderror
                    <div class="flex gap-2">
                        <button name="decision" value="approve" class="btn-primary">Approve destruction</button>
                        <button name="decision" value="reject" class="btn-secondary">Do not approve</button>
                    </div>
                </form>
            @endif

            @if($manages && $disposal->status === DisposalStatus::Approved)
                <form method="POST" action="{{ route('records.disposals.destroyed', $disposal) }}" class="card card-body space-y-3">
                    @csrf
                    <h2 class="font-semibold">Record the destruction</h2>
                    <x-form.input name="destroyed_on" label="Date destroyed" type="date" :value="today()->toDateString()" :max="today()->toDateString()" required />
                    <x-form.input name="witness_name" label="Witnessed by" maxlength="150" required />
                    <button class="btn-primary">Record</button>
                </form>
            @endif
        </div>
    </div>
</x-app-layout>
