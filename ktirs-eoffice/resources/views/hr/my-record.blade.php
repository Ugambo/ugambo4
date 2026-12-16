<x-app-layout title="My HR record">
    <x-slot name="header">My HR record</x-slot>

    @if(! $staff)
        <div class="mx-auto max-w-2xl rounded-md border border-gold-300 bg-gold-50 p-4 text-sm text-gold-900">
            Your login is not yet linked to an HR record. Please contact HR so they can register you (or link your existing record).
        </div>
    @else
        <div class="mx-auto max-w-5xl space-y-6">
            <div class="card flex flex-wrap items-center gap-4 p-4">
                <x-hr.avatar :staff="$staff" size="h-16 w-16 text-xl" />
                <div class="min-w-0 flex-1">
                    <h2 class="text-lg font-semibold">{{ trim($staff->title.' '.$staff->formalName()) }}</h2>
                    <p class="text-sm text-gray-600">{{ $staff->designation ?: $staff->rank->label() }} · {{ $staff->gradeLabel() }} · {{ $staff->unitLabel() }}</p>
                    <p class="text-xs text-gray-500">File number {{ $staff->file_number }}</p>
                </div>
                <div class="flex w-full flex-wrap gap-2 sm:w-auto">
                    <a href="{{ route('documents.create', ['type' => 'leave']) }}" class="btn-primary"><x-icon name="calendar" class="h-4 w-4" /> Apply for leave</a>
                    <a href="{{ route('documents.create', ['type' => 'hr_request', 'kind' => 'record_update']) }}" class="btn-secondary">Ask HR to correct my record</a>
                </div>
            </div>

            <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
                <section class="card">
                    <div class="card-header"><h3 class="font-semibold">Leave balances {{ $year }}</h3></div>
                    <table class="table">
                        <thead><tr><th>Leave</th><th class="text-right">Entitled</th><th class="text-right">Taken</th><th class="text-right">Left</th></tr></thead>
                        <tbody>
                        @foreach($balances as $b)
                            <tr><td>{{ $b['type']->name }}</td><td class="text-right">{{ $b['entitlement'] ?? '—' }}</td><td class="text-right">{{ $b['taken'] }}</td><td class="text-right font-semibold">{{ $b['balance'] ?? 'As approved' }}</td></tr>
                        @endforeach
                        </tbody>
                    </table>
                </section>

                <section class="card">
                    <div class="card-header"><h3 class="font-semibold">My applications and requests</h3></div>
                    <ul class="divide-y divide-gray-100 text-sm">
                        @forelse($applications as $doc)
                            <li class="flex flex-wrap items-center gap-2 px-4 py-2.5">
                                <span class="badge {{ $doc->type->badgeClasses() }}">{{ $doc->type->label() }}</span>
                                <a href="{{ route('documents.show', $doc) }}" class="text-brand-800 hover:underline">{{ $doc->subject }}</a>
                                <span class="ml-auto badge {{ $doc->status->badgeClasses() }}">{{ $doc->status->label() }}</span>
                                @if($doc->holder)<span class="w-full text-xs text-gray-500">With {{ $doc->holder->name }}</span>@endif
                            </li>
                        @empty
                            <li class="px-4 py-6 text-center text-gray-500">None yet.</li>
                        @endforelse
                    </ul>
                </section>
            </div>

            <section class="card">
                <div class="card-header"><h3 class="font-semibold">My details</h3><span class="text-xs text-gray-500">Kept by HR. Something wrong? Use "Ask HR to correct my record".</span></div>
                <dl class="card-body grid grid-cols-1 gap-x-6 gap-y-3 text-sm sm:grid-cols-3">
                    <div><dt class="text-gray-500">Date of birth</dt><dd class="font-medium">{{ $staff->date_of_birth?->format('j M Y') ?? '—' }}</dd></div>
                    <div><dt class="text-gray-500">State / LGA</dt><dd class="font-medium">{{ $staff->state_of_origin ?: '—' }}{{ $staff->lga ? ' / '.$staff->lga : '' }}</dd></div>
                    <div><dt class="text-gray-500">Phone</dt><dd class="font-medium">{{ $staff->phone ?: '—' }}</dd></div>
                    <div><dt class="text-gray-500">Blood group</dt><dd class="font-medium">{{ $staff->blood_group ?: 'Not recorded' }}</dd></div>
                    <div><dt class="text-gray-500">First appointment</dt><dd class="font-medium">{{ $staff->date_of_first_appointment?->format('j M Y') ?? '—' }}</dd></div>
                    <div><dt class="text-gray-500">Present appointment</dt><dd class="font-medium">{{ $staff->date_of_present_appointment?->format('j M Y') ?? '—' }}</dd></div>
                    <div><dt class="text-gray-500">Confirmed</dt><dd class="font-medium">{{ $staff->date_of_confirmation?->format('j M Y') ?? 'Not recorded' }}
                        @foreach($confirmations as $cf)<div class="text-xs font-normal"><a href="{{ route('hr.confirmations.letter', $cf) }}" class="text-brand-700 hover:underline">{{ $cf->decisionLabel() }} · letter {{ $cf->number }}</a></div>@endforeach
                        @if($confirmationRunning)<div class="text-xs font-normal text-gray-500">Confirmation under way</div>@endif</dd></div>
                    <div><dt class="text-gray-500">PFA / RSA PIN</dt><dd class="font-medium">{{ $staff->pfa_name ?: '—' }}{{ $staff->rsa_pin ? ' · '.$staff->rsa_pin : '' }}</dd></div>
                    <div><dt class="text-gray-500">Salary account</dt><dd class="font-medium">{{ $staff->bank_name ?: '—' }}{{ $staff->bank_account_number ? ' · '.$staff->bank_account_number : '' }}</dd></div>
                    <div><dt class="text-gray-500">Statutory retirement</dt><dd class="font-medium">{{ $staff->retirementDate()?->format('j M Y') ?? '—' }}</dd></div>
                    <div class="sm:col-span-3"><dt class="text-gray-500">Next of kin</dt><dd class="font-medium">{{ $staff->nextOfKin->map(fn ($k) => $k->name.' ('.$k->relationship.')')->join(', ') ?: 'None recorded' }}</dd></div>
                    <div class="sm:col-span-3"><dt class="text-gray-500">Qualifications</dt><dd class="font-medium">{{ $staff->qualifications->map(fn ($q) => $q->qualification.($q->year_obtained ? ' ('.$q->year_obtained.')' : ''))->join(', ') ?: 'None recorded' }}</dd></div>
                </dl>
            </section>

            <a href="{{ route('hr.staff.show', $staff) }}" class="text-sm text-brand-700 hover:underline">Open my full record (career history, postings, personnel file) →</a>
        </div>
    @endif
</x-app-layout>
