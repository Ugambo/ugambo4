<x-app-layout title="Confirmation of appointment">
    <x-slot name="header">Confirmation of appointment</x-slot>
    @include('hr.career-nav')

    @if($hr)
        <section class="card mb-6">
            <div class="card-header"><h2 class="font-semibold">Due for confirmation</h2>
                <span class="text-sm text-gray-500">Not yet confirmed, probation ending within {{ \App\Models\Setting::get('hr_confirmation_notice_days', 60) }} days or already ended</span></div>
            <div class="overflow-x-auto"><table class="table">
                <thead><tr><th>Officer</th><th>Department or unit</th><th>First appointed</th><th>Due</th><th>Report from</th><th></th></tr></thead>
                <tbody>
                @forelse($due as $s)
                    @php $dueOn = \App\Services\Hr\ConfirmationService::dueOn($s); $head = \App\Support\HrAccess::immediateHead($s); @endphp
                    <tr>
                        <td class="min-w-44"><a href="{{ route('hr.staff.show', $s) }}" class="text-brand-700 hover:underline">{{ $s->displayName() }}</a><div class="text-xs text-gray-500">{{ $s->designation }}@if($s->file_number) · {{ $s->file_number }}@endif</div></td>
                        <td class="min-w-40">{{ $s->unitLabel() }}</td>
                        <td class="whitespace-nowrap">{{ \Illuminate\Support\Carbon::parse($s->date_of_first_appointment)->format('j M Y') }}</td>
                        <td @class(['whitespace-nowrap', 'font-medium text-red-700' => $dueOn->lt(today())])>{{ $dueOn->format('j M Y') }}</td>
                        <td>{{ $head?->name ?? 'No head on record' }}</td>
                        <td class="whitespace-nowrap">
                            @if($head)
                                <form method="POST" action="{{ route('hr.confirmations.store') }}">@csrf<input type="hidden" name="staff_record_id" value="{{ $s->id }}"><button class="btn-secondary btn-sm">Ask for the report</button></form>
                            @else
                                <span class="text-xs text-gray-500">Open below, naming who reports</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="py-4 text-center text-gray-500">Nobody is due. Officers appear here from their date of first appointment, {{ \App\Models\Setting::get('hr_probation_months', 24) }} months of probation.</td></tr>
                @endforelse
                </tbody>
            </table></div>
            <div class="flex flex-wrap items-start gap-4 border-t border-gray-100 px-4 py-3 text-sm">
                @if($due->isNotEmpty())
                    <form method="POST" action="{{ route('hr.confirmations.open-all') }}" data-confirm="Ask every head listed for a confirmation report?">@csrf<button class="btn-primary btn-sm">Ask all the heads listed</button></form>
                @endif
                <details class="min-w-64 flex-1">
                    <summary class="cursor-pointer font-medium text-brand-700">Open one, naming who reports</summary>
                    <form method="POST" action="{{ route('hr.confirmations.store') }}" class="mt-2 grid gap-2 sm:grid-cols-2">@csrf
                        <div><label for="c_staff" class="form-label">Officer</label>
                            <x-picker name="staff_record_id" id="c_staff" :options="$due->map(fn ($s) => ['id' => $s->id, 'name' => $s->displayName(), 'detail' => $s->unitLabel()])->values()->all()" placeholder="Officer on the due list" /></div>
                        <div><label for="c_reporter" class="form-label">Report from</label>
                            <x-picker name="reporter_id" id="c_reporter" :options="\App\Models\User::active()->with('directorate')->orderBy('name')->get()->map(fn ($u) => ['id' => $u->id, 'name' => $u->name, 'detail' => trim(($u->designation ?? '').' · '.($u->directorate?->name ?? ''), ' ·')])->all()" placeholder="Head or supervisor" /></div>
                        @error('staff_record_id')<p class="form-error sm:col-span-2">{{ $message }}</p>@enderror @error('reporter_id')<p class="form-error sm:col-span-2">{{ $message }}</p>@enderror
                        <div><button class="btn-secondary btn-sm">Open and ask for the report</button></div>
                    </form>
                </details>
                <p class="w-full text-xs text-gray-500">An officer confirmed before the e-Office? Enter the date of confirmation on their staff record and they leave this list.</p>
            </div>
        </section>
    @endif

    <form method="GET" class="card mb-4 grid grid-cols-2 gap-3 p-4 [&>*]:min-w-0 lg:grid-cols-5">
        <div class="col-span-2"><label for="q" class="form-label">Search</label><input id="q" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Number or officer" class="form-input"></div>
        <div><label for="status" class="form-label">Show</label>
            <select id="status" name="status" class="form-input" data-autosubmit>
                <option value="mine" @selected($filters['status'] === 'mine')>Waiting for me</option>
                <option value="open" @selected($filters['status'] === 'open')>All running</option>
                <option value="decided" @selected($filters['status'] === 'decided')>Decided</option>
                <option value="all" @selected($filters['status'] === 'all')>All I can see</option></select></div>
        <div class="flex items-end"><button class="btn-secondary">Show</button></div>
    </form>

    <section class="card">
        <div class="overflow-x-auto"><table class="table">
            <thead><tr><th>Number</th><th>Officer</th><th>Due</th><th>Report from</th><th>Status</th></tr></thead>
            <tbody>
            @forelse($records as $c)
                <tr>
                    <td class="whitespace-nowrap"><a href="{{ route('hr.confirmations.show', $c) }}" class="font-mono text-xs text-brand-700 hover:underline">{{ $c->number }}</a>@if($c->extensions)<div class="text-xs text-gray-500">After {{ $c->extensions }} extension(s)</div>@endif</td>
                    <td class="min-w-44">{{ $c->staff?->displayName() }}<div class="text-xs text-gray-500">{{ $c->staff?->directorate?->name }}</div></td>
                    <td class="whitespace-nowrap">{{ $c->due_on->format('j M Y') }}</td>
                    <td>{{ $c->reporter?->name ?? '—' }}@if($c->isReportOverdue())<div class="text-xs font-medium text-red-700">Report overdue</div>@elseif($c->report_due_on && $c->status->value === 'report_requested')<div class="text-xs text-gray-500">By {{ $c->report_due_on->format('j M Y') }}</div>@endif</td>
                    <td class="whitespace-nowrap"><span class="badge {{ $c->status->badgeClasses() }}">{{ $c->decision ? $c->decisionLabel() : $c->status->label() }}</span></td>
                </tr>
            @empty
                <tr><td colspan="5" class="py-6 text-center text-gray-500">Nothing here.</td></tr>
            @endforelse
            </tbody>
        </table></div>
        <div class="px-4 py-3">{{ $records->links() }}</div>
    </section>
    <p class="mt-3 text-xs text-gray-500">HR recommends; {{ $approverTitle }} decides.</p>
</x-app-layout>
