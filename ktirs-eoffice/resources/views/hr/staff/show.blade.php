@php
    use App\Enums\HistoryKind;
    use App\Models\Posting;

    $deptMap = $directorates->mapWithKeys(fn ($d) => [$d->id => $d->departments->map(fn ($dp) => ['id' => $dp->id, 'name' => $dp->name])->values()]);
    $timeline = collect();
    foreach ($staff->history as $h) {
        $timeline->push(['date' => $h->event_date, 'sort' => $h->event_date->timestamp.'.'.$h->id, 'dot' => $h->kind->dotClasses(), 'label' => $h->kind->label(),
            'title' => $h->title, 'details' => $h->details, 'ref' => $h->reference, 'by' => $h->recorder?->name, 'history' => $h]);
    }
    foreach ($staff->postings as $p) {
        $timeline->push(['date' => $p->effective_date, 'sort' => $p->effective_date->timestamp.'.'.$p->id, 'dot' => 'bg-violet-500',
            'label' => 'Posting'.($p->status !== 'applied' ? ' ('.$p->status.')' : ''),
            'title' => Posting::unitLabel($p->fromDirectorate, $p->fromDepartment).' → '.Posting::unitLabel($p->toDirectorate, $p->toDepartment),
            'details' => collect([$p->new_designation ? 'New designation: '.$p->new_designation : null, $p->head_of ? 'Head of the '.$p->head_of : null, $p->reason,
                $p->items_handed_over ? $p->items_handed_over.' open item(s) handed over to '.$p->handoverTo?->name : null])->filter()->join(' · '),
            'ref' => $p->reference, 'by' => $p->recorder?->name, 'posting' => $p]);
    }
    $timeline = $timeline->sortByDesc('sort')->values();
    $tabs = ['overview' => 'Overview', 'family' => 'Next of kin & qualifications', 'history' => 'Career & postings', 'leave' => 'Leave'] + ($sensitive ? ['file' => 'Personnel file'] : []);
    $openTab = collect(['kin_name' => 'family', 'qualification' => 'family', 'kind' => 'history', 'to_directorate_id' => 'history', 'effective_date' => 'history',
        'new_grade_level' => 'history', 'leave_type_id' => 'leave', 'start_date' => 'leave', 'end_date' => 'leave', 'files' => 'file', 'category' => 'file'])
        ->first(fn ($tab, $field) => $errors->has($field));
@endphp
<x-app-layout :title="$staff->displayName()">
    <x-slot name="header">Staff record</x-slot>

    <div x-data="staffTabs(@jsv($openTab), @jsv($errors->has('status') || $errors->has('handover_to_id') || $errors->has('status_date') ? 'status' : null))">

        {{-- Header card --}}
        <div class="card mb-4 p-4">
            <div class="flex flex-wrap items-start gap-4">
                <x-hr.avatar :staff="$staff" size="h-20 w-20 text-2xl" />
                <div class="min-w-0 flex-1">
                    <h2 class="text-xl font-semibold text-gray-900">{{ trim($staff->title.' '.$staff->formalName()) }}</h2>
                    <p class="text-sm text-gray-600">{{ $staff->designation ?: $staff->rank->label() }} · {{ $staff->gradeLabel() }}</p>
                    <p class="text-sm text-gray-600">{{ $staff->unitLabel() }}@if($staff->date_posted_to_current) · since {{ $staff->date_posted_to_current->format('j M Y') }}@endif</p>
                    <div class="mt-2 flex flex-wrap items-center gap-2">
                        <span class="badge {{ $staff->status->badgeClasses() }}">{{ $staff->status->label() }}@if($staff->status_date && $staff->status->value !== 'active') · {{ $staff->status_date->format('j M Y') }}@endif</span>
                        <span class="badge bg-gray-100 font-mono text-gray-700">{{ $staff->file_number }}</span>
                        @if($staff->attendance_pin)<span class="badge bg-gray-100 text-gray-700" title="User ID on the fingerprint clocks">Device ID <span class="font-mono">{{ $staff->attendance_pin }}</span></span>@endif
                        @if($staff->user)
                            <span class="badge {{ $staff->user->is_active ? 'bg-brand-50 text-brand-800' : 'bg-gray-100 text-gray-600' }}">Login: {{ $staff->user->is_active ? 'active' : 'closed' }}</span>
                        @elseif(! $staff->hasLeft())
                            <span class="badge bg-gold-100 text-gold-900">No login yet</span>
                        @endif
                        @if($current = $staff->leaveRecords->first(fn ($l) => $l->status === 'granted' && $l->start_date->lte(today()) && $l->end_date->gte(today())))
                            <span class="badge bg-teal-100 text-teal-800">On {{ strtolower($current->type->name) }} until {{ $current->end_date->format('j M') }}</span>
                        @endif
                        @if($pendingPosting)
                            <span class="badge bg-violet-100 text-violet-800">Posting to {{ $pendingPosting->toDirectorate?->abbreviation ?? 'Office of the EC' }} on {{ $pendingPosting->effective_date->format('j M Y') }}</span>
                        @endif
                    </div>
                </div>
                <div class="flex w-full flex-wrap gap-2 sm:w-auto">
                    @if($canManage)
                        <a href="{{ route('hr.staff.edit', $staff) }}" class="btn-secondary btn-sm"><x-icon name="pencil" class="h-4 w-4" /> Edit</a>
                        <button type="button" class="btn-secondary btn-sm" @click="modal = 'status'">Change status</button>
                    @endif
                    @if(\App\Support\DisciplineAccess::canIssue(auth()->user(), $staff))
                        <a href="{{ route('hr.discipline.create', ['staff' => $staff->id]) }}" class="btn-secondary btn-sm"><x-icon name="shield" class="h-4 w-4" /> Issue a query</a>
                    @endif
                    @can('manage users')
                        @if($staff->user)
                            <a href="{{ route('admin.users.show', $staff->user) }}" class="btn-secondary btn-sm">Login account</a>
                        @elseif(! $staff->hasLeft())
                            <a href="{{ route('admin.users.create', ['staff' => $staff->id]) }}" class="btn-primary btn-sm">Create login</a>
                        @endif
                    @endcan
                </div>
            </div>
        </div>

        {{-- Tabs --}}
        <nav class="mb-4 flex gap-1 overflow-x-auto border-b border-gray-200" aria-label="Record sections">
            @foreach($tabs as $key => $label)
                <a href="#{{ $key }}" @click="tab = '{{ $key }}'"
                   :class="tab === '{{ $key }}' ? 'border-brand-700 text-brand-800' : 'border-transparent text-gray-500 hover:text-gray-800'"
                   class="shrink-0 border-b-2 px-3 py-2 text-sm font-medium">{{ $label }}</a>
            @endforeach
        </nav>

        {{-- OVERVIEW --}}
        <section x-show="tab === 'overview'" class="grid grid-cols-1 gap-6 lg:grid-cols-3">
            <div class="card lg:col-span-2">
                <div class="card-header"><h3 class="font-semibold">Employment</h3></div>
                <dl class="card-body grid grid-cols-1 gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
                    <div><dt class="text-gray-500">Type</dt><dd class="font-medium">{{ $staff->employment_type?->label() ?? '—' }}</dd></div>
                    <div><dt class="text-gray-500">Cadre</dt><dd class="font-medium">{{ $staff->cadre ?: '—' }}</dd></div>
                    <div><dt class="text-gray-500">Rank (e-Office)</dt><dd class="font-medium">{{ $staff->rank->label() }}</dd></div>
                    <div><dt class="text-gray-500">Grade level / step</dt><dd class="font-medium">{{ $staff->gradeLabel() }}</dd></div>
                    <div><dt class="text-gray-500">First appointment</dt><dd class="font-medium">{{ $staff->date_of_first_appointment?->format('j M Y') ?? '—' }}@if($staff->yearsOfService() !== null) <span class="text-gray-500">({{ $staff->yearsOfService() }} yrs)</span>@endif</dd></div>
                    <div><dt class="text-gray-500">Present appointment</dt><dd class="font-medium">{{ $staff->date_of_present_appointment?->format('j M Y') ?? '—' }}</dd></div>
                    <div><dt class="text-gray-500">Confirmed</dt><dd class="font-medium">{{ $staff->date_of_confirmation?->format('j M Y') ?? 'Not recorded' }}</dd></div>
                    <div><dt class="text-gray-500">Phone / email</dt><dd class="font-medium">{{ $staff->phone ?: '—' }}@if($staff->email)<br><span class="font-normal">{{ $staff->email }}</span>@endif</dd></div>
                    @if($sensitive)
                        @php $retire = $staff->retirementDate(); @endphp
                        <div><dt class="text-gray-500">Statutory retirement</dt>
                            <dd class="font-medium">{{ $retire?->format('j M Y') ?? 'Needs date of birth / first appointment' }}
                                @if($retire && ! $staff->hasLeft())<span @class(['text-xs', 'text-red-700' => $staff->daysToRetirement() < 183, 'text-gray-500' => $staff->daysToRetirement() >= 183])> ({{ $retire->isPast() ? 'overdue' : $retire->diffForHumans(['parts' => 2]) }})</span>@endif
                            </dd></div>
                    @endif
                    @if($staff->status_note)<div class="sm:col-span-2"><dt class="text-gray-500">Status note</dt><dd>{{ $staff->status_note }}</dd></div>@endif
                </dl>
            </div>

            <div class="space-y-6">
                @if($sensitive)
                    <div class="card">
                        <div class="card-header"><h3 class="font-semibold">Personal</h3><span class="text-[11px] text-gray-500">HR & self only</span></div>
                        <dl class="card-body space-y-2 text-sm">
                            <div class="flex justify-between gap-3"><dt class="text-gray-500">Gender</dt><dd>{{ ucfirst($staff->gender) }}</dd></div>
                            <div class="flex justify-between gap-3"><dt class="text-gray-500">Date of birth</dt><dd>{{ $staff->date_of_birth?->format('j M Y') ?? '—' }}@if($staff->age()) ({{ $staff->age() }})@endif</dd></div>
                            <div class="flex justify-between gap-3"><dt class="text-gray-500">Marital status</dt><dd>{{ ucfirst((string) $staff->marital_status) ?: '—' }}</dd></div>
                            <div class="flex justify-between gap-3"><dt class="text-gray-500">Blood group</dt><dd>{{ $staff->blood_group ?: '—' }}</dd></div>
                            <div class="flex justify-between gap-3"><dt class="text-gray-500">State / LGA</dt><dd class="text-right">{{ $staff->state_of_origin ?: '—' }}{{ $staff->lga ? ' / '.$staff->lga : '' }}</dd></div>
                            <div class="flex justify-between gap-3"><dt class="text-gray-500">NIN</dt><dd class="font-mono">{{ $staff->nin ?: '—' }}</dd></div>
                            <div class="flex justify-between gap-3"><dt class="text-gray-500">Other phone</dt><dd>{{ $staff->alt_phone ?: '—' }}</dd></div>
                            <div><dt class="text-gray-500">Address</dt><dd>{{ $staff->residential_address ?: '—' }}</dd></div>
                            <div class="border-t pt-2"></div>
                            <div class="flex justify-between gap-3"><dt class="text-gray-500">PFA</dt><dd class="text-right">{{ $staff->pfa_name ?: '—' }}</dd></div>
                            <div class="flex justify-between gap-3"><dt class="text-gray-500">RSA PIN</dt><dd class="font-mono">{{ $staff->rsa_pin ?: '—' }}</dd></div>
                            <div class="flex justify-between gap-3"><dt class="text-gray-500">Bank</dt><dd class="text-right">{{ $staff->bank_name ?: '—' }}@if($staff->bank_account_number)<br><span class="font-mono">{{ $staff->bank_account_number }}</span>@endif</dd></div>
                        </dl>
                    </div>
                @else
                    <div class="card card-body text-sm text-gray-600">Personal, pension and bank details are visible only to HR and to {{ $staff->first_name }}.</div>
                @endif
                @if($sensitive)
                    @php
                        $appraisals = $staff->appraisals()->with('cycle')->where('status', 'completed')->latest('id')->limit(5)->get();
                        $idCard = $staff->idCards()->whereIn('status', ['requested', 'approved', 'printed', 'issued'])->first();
                    @endphp
                    <div class="card">
                        <div class="card-header"><h3 class="font-semibold">Appraisal and ID card</h3></div>
                        <dl class="card-body space-y-2 text-sm">
                            @forelse($appraisals as $a)
                                <div class="flex justify-between gap-3"><dt class="text-gray-500">{{ $a->cycle->year }} appraisal</dt>
                                    <dd>@if(\App\Support\AppraisalAccess::canSee(auth()->user(), $a))<a href="{{ route('hr.appraisals.show', $a) }}" class="text-brand-700 hover:underline">{{ number_format((float) $a->score, 2) }}, {{ $a->rating?->label() }}</a>@else{{ $a->rating?->label() }}@endif</dd></div>
                            @empty
                                <div class="text-gray-500">No appraisal completed yet.</div>
                            @endforelse
                            <div class="flex justify-between gap-3 border-t pt-2"><dt class="text-gray-500">ID card</dt>
                                <dd class="text-right">@if($idCard)<a href="{{ route('hr.id-cards.show', $idCard) }}" class="text-brand-700 hover:underline">{{ $idCard->number ?? $idCard->kind->label() }}</a><br><span class="text-xs text-gray-500">{{ $idCard->status->value === 'issued' ? $idCard->standing() : $idCard->status->label() }}</span>@else<span class="text-gray-500">None in use</span>@endif</dd></div>
                        </dl>
                    </div>
                @endif
                <p class="text-xs text-gray-500">
                    Registered {{ $staff->created_at->format('j M Y') }}@if($staff->creator) by {{ $staff->creator->name }}@endif.
                    @if($staff->updater && $staff->updated_at->ne($staff->created_at)) Last updated {{ $staff->updated_at->format('j M Y') }} by {{ $staff->updater->name }}.@endif
                </p>
            </div>
        </section>

        {{-- NEXT OF KIN & QUALIFICATIONS --}}
        <section x-show="tab === 'family'" x-cloak class="grid grid-cols-1 gap-6 lg:grid-cols-2">
            <div class="card">
                <div class="card-header"><h3 class="font-semibold">Next of kin</h3></div>
                <div class="card-body space-y-3 text-sm">
                    @forelse($staff->nextOfKin as $kin)
                        <div class="flex items-start justify-between gap-3 rounded-md border border-gray-100 p-3">
                            <div>
                                <p class="font-medium">{{ $kin->name }} <span class="font-normal text-gray-500">({{ $kin->relationship }})</span></p>
                                @if($sensitive)<p class="text-gray-600">{{ $kin->phone }}@if($kin->address)<br>{{ $kin->address }}@endif</p>@endif
                            </div>
                            @if($canManage)
                                <form method="POST" action="{{ route('hr.staff.kin.destroy', [$staff, $kin]) }}" data-confirm="Remove this next of kin?">@csrf @method('DELETE')<button class="text-xs text-red-700 hover:underline">Remove</button></form>
                            @endif
                        </div>
                    @empty
                        <p class="text-gray-500">None recorded.</p>
                    @endforelse
                    @if($canManage)
                        <form method="POST" action="{{ route('hr.staff.kin.store', $staff) }}" class="grid grid-cols-1 gap-3 rounded-md bg-gray-50 p-3 sm:grid-cols-2">
                            @csrf
                            <input name="name" class="form-input mt-0" placeholder="Full name" required maxlength="150" aria-label="Next of kin name" value="{{ old('name') }}">
                            <input name="relationship" class="form-input mt-0" placeholder="Relationship (e.g. Wife)" required maxlength="50" aria-label="Relationship" list="relationships">
                            <datalist id="relationships">@foreach(['Wife', 'Husband', 'Son', 'Daughter', 'Father', 'Mother', 'Brother', 'Sister', 'Uncle', 'Guardian'] as $r)<option value="{{ $r }}">@endforeach</datalist>
                            <input name="phone" class="form-input mt-0" placeholder="Phone" maxlength="30" aria-label="Phone">
                            <input name="address" class="form-input mt-0" placeholder="Address" maxlength="300" aria-label="Address">
                            <button class="btn-secondary btn-sm sm:col-span-2 sm:justify-self-start">Add next of kin</button>
                        </form>
                    @endif
                </div>
            </div>

            <div class="card">
                <div class="card-header"><h3 class="font-semibold">Qualifications</h3></div>
                <div class="card-body space-y-3 text-sm">
                    @forelse($staff->qualifications as $q)
                        <div class="flex items-start justify-between gap-3 rounded-md border border-gray-100 p-3">
                            <div>
                                <p class="font-medium">{{ $q->qualification }}@if($q->course) — {{ $q->course }}@endif</p>
                                <p class="text-gray-600">{{ $q->institution ?: 'Institution not recorded' }}@if($q->year_obtained), {{ $q->year_obtained }}@endif</p>
                            </div>
                            @if($canManage)
                                <form method="POST" action="{{ route('hr.staff.qualifications.destroy', [$staff, $q]) }}" data-confirm="Remove this qualification?">@csrf @method('DELETE')<button class="text-xs text-red-700 hover:underline">Remove</button></form>
                            @endif
                        </div>
                    @empty
                        <p class="text-gray-500">None recorded.</p>
                    @endforelse
                    @if($canManage)
                        <form method="POST" action="{{ route('hr.staff.qualifications.store', $staff) }}" class="grid grid-cols-1 gap-3 rounded-md bg-gray-50 p-3 sm:grid-cols-2">
                            @csrf
                            <input name="qualification" class="form-input mt-0" placeholder="Qualification" required maxlength="100" list="qualifications" aria-label="Qualification">
                            <datalist id="qualifications">@foreach(\App\Http\Controllers\Hr\StaffDetailsController::QUALIFICATIONS as $q)<option value="{{ $q }}">@endforeach</datalist>
                            <input name="course" class="form-input mt-0" placeholder="Course (e.g. Accounting)" maxlength="150" aria-label="Course">
                            <input name="institution" class="form-input mt-0" placeholder="Institution" maxlength="150" aria-label="Institution">
                            <input name="year_obtained" type="number" min="1950" max="{{ now()->year }}" class="form-input mt-0" placeholder="Year" aria-label="Year obtained">
                            @error('qualification')<p class="form-error sm:col-span-2">{{ $message }}</p>@enderror
                            <button class="btn-secondary btn-sm sm:col-span-2 sm:justify-self-start">Add qualification</button>
                        </form>
                    @endif
                </div>
            </div>
        </section>

        {{-- CAREER & POSTINGS --}}
        <section x-show="tab === 'history'" x-cloak class="grid grid-cols-1 gap-6 lg:grid-cols-5">
            <div class="card lg:col-span-3">
                <div class="card-header"><h3 class="font-semibold">Career history</h3></div>
                <div class="card-body">
                    @if($timeline->isEmpty())
                        <p class="text-sm text-gray-500">Nothing recorded yet.</p>
                    @else
                        <ol class="relative space-y-5 border-l border-gray-200 pl-5">
                            @foreach($timeline as $e)
                                <li class="relative">
                                    <span class="absolute -left-[26px] top-1 h-3 w-3 rounded-full ring-4 ring-white {{ $e['dot'] }}"></span>
                                    <p class="text-xs text-gray-500">{{ $e['date']->format('j M Y') }} · {{ $e['label'] }}@if($e['ref']) · Ref. {{ $e['ref'] }}@endif</p>
                                    <p class="text-sm font-medium text-gray-900">{{ $e['title'] }}</p>
                                    @if($e['details'])<p class="text-sm text-gray-600">{{ $e['details'] }}</p>@endif
                                    <p class="text-[11px] text-gray-400">@if($e['by'])Recorded by {{ $e['by'] }}@endif</p>
                                    @if($canManage && isset($e['posting']) && $e['posting']->status === 'scheduled')
                                        <div class="mt-1 flex gap-3 text-xs">
                                            <form method="POST" action="{{ route('hr.postings.apply', $e['posting']) }}" data-confirm="Apply this posting now, before its date?">@csrf<button class="text-brand-700 hover:underline">Apply now</button></form>
                                            <form method="POST" action="{{ route('hr.postings.cancel', $e['posting']) }}" data-confirm="Cancel this posting?">@csrf<button class="text-red-700 hover:underline">Cancel posting</button></form>
                                        </div>
                                    @endif
                                    @if($canManage && isset($e['history']) && ! in_array($e['history']->kind, [HistoryKind::Promotion, HistoryKind::Status], true))
                                        <form method="POST" action="{{ route('hr.staff.history.destroy', [$staff, $e['history']]) }}" data-confirm="Remove this entry?" class="mt-1">@csrf @method('DELETE')<button class="text-xs text-red-700 hover:underline">Remove</button></form>
                                    @endif
                                </li>
                            @endforeach
                        </ol>
                    @endif
                </div>
            </div>

            @if($canManage)
                <div class="space-y-6 lg:col-span-2">
                    @unless($staff->hasLeft())
                        <form method="POST" action="{{ route('hr.staff.postings.store', $staff) }}" class="card"
                              x-data="unitChooser(@jsv((string) old('to_directorate_id', '')), @jsv((string) old('to_department_id', '')), @jsv((object) collect($deptMap)->all()))">
                            @csrf
                            <div class="card-header"><h3 class="font-semibold">Post / redeploy</h3></div>
                            <div class="card-body space-y-3">
                                @if($pendingPosting)
                                    <p class="rounded-md bg-violet-50 p-2 text-sm text-violet-900">A posting is already waiting to take effect on {{ $pendingPosting->effective_date->format('j M Y') }}. Cancel it in the history first to record another.</p>
                                @endif
                                <div>
                                    <label for="to_directorate_id" class="form-label">New department</label>
                                    <select id="to_directorate_id" name="to_directorate_id" class="form-input" x-model="dir" @change="changedDirectorate()">
                                        <option value="">None (Office of the EC)</option>
                                        @foreach($directorates as $d)<option value="{{ $d->id }}">{{ $d->name }} ({{ $d->abbreviation }})</option>@endforeach
                                    </select>
                                    @error('to_directorate_id')<p class="form-error">{{ $message }}</p>@enderror
                                </div>
                                <div>
                                    <label for="to_department_id" class="form-label">Unit / Area Revenue Office</label>
                                    <select id="to_department_id" name="to_department_id" class="form-input" x-model="dept" :disabled="!dir">
                                        <option value="">None</option>
                                        <template x-for="d in units" :key="d.id"><option :value="d.id" x-text="d.name" :selected="$str(d.id) === dept"></option></template>
                                    </select>
                                    @error('to_department_id')<p class="form-error">{{ $message }}</p>@enderror
                                </div>
                                <div class="grid grid-cols-2 gap-3">
                                    <x-form.input name="effective_date" label="Effective date" type="date" :value="today()->toDateString()" required />
                                    <x-form.input name="reference" label="Posting letter ref." />
                                </div>
                                <x-form.input name="new_designation" label="New designation (optional)" />
                                <div class="grid grid-cols-2 gap-3">
                                    <x-form.select name="new_rank" label="New rank (optional)" :options="\App\Enums\Rank::options()" placeholder="No change" />
                                    <x-form.select name="head_of" label="Will head" :options="['directorate' => 'The department (as Director)', 'department' => 'The unit (as Head of Unit or Area Revenue Controller)']" placeholder="Neither" />
                                </div>
                                <div>
                                    <label class="form-label">Hand over open items to</label>
                                    <x-picker name="handover_to_id" :options="$userOptions" :selected="old('handover_to_id')" placeholder="Choose the officer who takes over…" />
                                    <p class="form-help">
                                        @if($staff->user){{ $openItems }} open item(s) with {{ $staff->first_name }} now. Each moves with a recorded minute when the posting takes effect.
                                        @else No login yet, so nothing to hand over.@endif
                                    </p>
                                    @error('handover_to_id')<p class="form-error">{{ $message }}</p>@enderror
                                </div>
                                <x-form.input name="reason" label="Reason / remarks" />
                                <p class="text-xs text-gray-500">From the effective date their dashboard, register and any headship follow the new unit. Documents stay with the unit they were written in; {{ $staff->first_name }} keeps access to work they wrote or handled.</p>
                                <button class="btn-primary" @disabled($pendingPosting)>Record posting</button>
                            </div>
                        </form>
                    @endunless

                    <form method="POST" action="{{ route('hr.staff.history.store', $staff) }}" class="card" x-data="{ kind: @jsv(old('kind', 'promotion')) }">
                        @csrf
                        <div class="card-header"><h3 class="font-semibold">Add to history</h3></div>
                        <div class="card-body space-y-3">
                            <x-form.select name="kind" label="Kind" :options="$historyKinds" x-model="kind" />
                            <div class="grid grid-cols-2 gap-3">
                                <x-form.input name="event_date" label="Date" type="date" :value="today()->toDateString()" required />
                                <x-form.input name="reference" label="Letter ref." />
                            </div>
                            <div x-show="kind === 'promotion'" class="grid grid-cols-2 gap-3 rounded-md bg-brand-50 p-3">
                                <x-form.input name="new_grade_level" label="New grade level" type="number" min="1" max="17" :value="$staff->grade_level ? min(17, $staff->grade_level + 1) : null" />
                                <x-form.input name="new_step" label="Step" type="number" min="1" max="15" value="1" />
                                <x-form.input name="new_designation" label="New designation" :value="$staff->designation" class="col-span-2" />
                                <x-form.select name="new_rank" label="New rank (if it changes)" :options="\App\Enums\Rank::options()" placeholder="No change" class="col-span-2" />
                            </div>
                            <x-form.input name="title" label="Title" x-bind:placeholder="kind === 'promotion' ? 'Filled in automatically if left blank' : 'e.g. Tax Audit course, ICAN workshop'" />
                            <div>
                                <label for="details" class="form-label">Details</label>
                                <textarea id="details" name="details" rows="2" class="form-input" maxlength="3000">{{ old('details') }}</textarea>
                            </div>
                            <button class="btn-secondary">Add</button>
                        </div>
                    </form>
                </div>
            @endif
        </section>

        {{-- LEAVE --}}
        <section x-show="tab === 'leave'" x-cloak class="grid grid-cols-1 gap-6 lg:grid-cols-5">
            <div class="space-y-6 lg:col-span-3">
                <div class="card">
                    <div class="card-header"><h3 class="font-semibold">Balances for {{ $year }}</h3><span class="text-xs text-gray-500">{{ $staff->isSenior() ? 'Senior' : 'Junior' }} staff entitlement</span></div>
                    <div class="overflow-x-auto">
                        <table class="table">
                            <thead><tr><th>Leave</th><th class="text-right">Entitled</th><th class="text-right">Taken</th><th class="text-right">Left</th></tr></thead>
                            <tbody>
                            @foreach($balances as $b)
                                <tr>
                                    <td>{{ $b['type']->name }}</td>
                                    <td class="text-right">{{ $b['entitlement'] ?? '—' }}</td>
                                    <td class="text-right">{{ $b['taken'] }}</td>
                                    <td class="text-right font-semibold">{{ $b['balance'] ?? 'As approved' }}</td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="card">
                    <div class="card-header"><h3 class="font-semibold">Leave taken</h3></div>
                    <div class="overflow-x-auto">
                        <table class="table">
                            <thead><tr><th>Leave</th><th>Dates</th><th class="text-right">Days</th><th class="hidden sm:table-cell">Application</th><th></th></tr></thead>
                            <tbody>
                            @forelse($staff->leaveRecords as $l)
                                <tr @class(['opacity-60' => $l->status === 'cancelled'])>
                                    <td>{{ $l->type->name }}@if($l->status === 'cancelled')<div class="text-xs text-red-700">Cancelled</div>@endif</td>
                                    <td class="whitespace-nowrap">{{ $l->start_date->format('j M') }} – {{ $l->end_date->format('j M Y') }}<div class="text-xs text-gray-500">Resume {{ $l->resumption_date->format('D j M') }}</div></td>
                                    <td class="text-right">{{ $l->days }}</td>
                                    <td class="hidden sm:table-cell">@if($l->document)<a href="{{ route('documents.show', $l->document) }}" class="text-brand-700 hover:underline">{{ $l->document->reference }}</a>@else<span class="text-xs text-gray-500">Recorded by HR</span>@endif</td>
                                    <td class="text-right">
                                        @if($canManage && $l->status === 'granted')
                                            <form method="POST" action="{{ route('hr.leave.cancel', $l) }}" data-prompt="Reason for cancelling this leave?" data-prompt-field="reason">
                                                @csrf <input type="hidden" name="reason"><button class="text-xs text-red-700 hover:underline">Cancel</button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="py-4 text-center text-gray-500">No leave recorded.</td></tr>
                            @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            @if($canManage && $staff->status->allowsLogin())
                <form method="POST" action="{{ route('hr.staff.leave.store', $staff) }}" class="card lg:col-span-2">
                    @csrf
                    <div class="card-header"><h3 class="font-semibold">Record leave</h3></div>
                    <div class="card-body space-y-3">
                        <p class="text-xs text-gray-500">Staff with a login apply through <em>New document → Leave application</em>; HR grants it from the application. Use this form for leave approved on paper or for staff without a login.</p>
                        <x-form.select name="leave_type_id" label="Type of leave" :options="$leaveTypes->pluck('name', 'id')->all()" required />
                        <div class="grid grid-cols-2 gap-3">
                            <x-form.input name="start_date" label="First day" type="date" required />
                            <x-form.input name="end_date" label="Last day" type="date" required />
                        </div>
                        <div>
                            <label class="form-label">Relief officer (optional)</label>
                            <x-picker name="relief_user_id" :options="$userOptions" :selected="old('relief_user_id')" />
                        </div>
                        <x-form.input name="note" label="Note" />
                        <button class="btn-primary">Record leave</button>
                    </div>
                </form>
            @endif
        </section>

        {{-- PERSONNEL FILE --}}
        @if($sensitive)
            <section x-show="tab === 'file'" x-cloak class="grid grid-cols-1 gap-6 lg:grid-cols-5">
                <div class="card lg:col-span-3">
                    <div class="card-header"><h3 class="font-semibold">Personnel file</h3></div>
                    <ul class="divide-y divide-gray-100">
                        @forelse($staff->attachments as $a)
                            <li class="flex flex-wrap items-center gap-3 px-4 py-3 text-sm">
                                <span class="badge bg-gray-100 text-gray-700">{{ $a->categoryLabel() }}</span>
                                <a href="{{ route('hr.staff.documents.show', [$staff, $a, 'inline' => 1]) }}" target="_blank" rel="noopener" class="font-medium text-brand-800 hover:underline">{{ $a->original_name }}</a>
                                <span class="text-xs text-gray-500">{{ $a->humanSize() }} · {{ $a->created_at->format('j M Y') }}@if($a->uploader) · {{ $a->uploader->name }}@endif</span>
                                <span class="ml-auto flex gap-3 text-xs">
                                    <a href="{{ route('hr.staff.documents.show', [$staff, $a]) }}" class="text-brand-700 hover:underline">Download</a>
                                    @if($canManage)
                                        <form method="POST" action="{{ route('hr.staff.documents.destroy', [$staff, $a]) }}" data-confirm="Remove this document from the file?">@csrf @method('DELETE')<button class="text-red-700 hover:underline">Remove</button></form>
                                    @endif
                                </span>
                            </li>
                        @empty
                            <li class="px-4 py-6 text-center text-sm text-gray-500">No documents in the file yet.</li>
                        @endforelse
                    </ul>
                </div>
                @if($canManage)
                    <form method="POST" action="{{ route('hr.staff.documents.store', $staff) }}" enctype="multipart/form-data" class="card lg:col-span-2">
                        @csrf
                        <div class="card-header"><h3 class="font-semibold">Add to the file</h3></div>
                        <div class="card-body space-y-3">
                            <x-form.select name="category" label="Kind of document" :options="$categories" required />
                            <div>
                                <label for="files" class="form-label">Scanned files</label>
                                <input id="files" name="files[]" type="file" multiple required class="mt-1 block w-full text-sm">
                                @error('files')<p class="form-error">{{ $message }}</p>@enderror
                                @error('files.*')<p class="form-error">{{ $message }}</p>@enderror
                            </div>
                            <button class="btn-primary"><x-icon name="upload" class="h-4 w-4" /> Upload</button>
                        </div>
                    </form>
                @endif
            </section>
        @endif

        {{-- Status change dialog --}}
        @if($canManage)
            <div x-cloak x-show="modal === 'status'" class="fixed inset-0 z-50 flex items-end justify-center bg-gray-900/50 p-4 sm:items-center" @click.self="modal = null">
                <form method="POST" action="{{ route('hr.staff.status', $staff) }}" class="card w-full max-w-lg">
                    @csrf @method('PATCH')
                    <div class="card-header"><h3 class="font-semibold">Change status</h3><button type="button" @click="modal = null" aria-label="Close"><x-icon name="x" /></button></div>
                    <div class="card-body space-y-3">
                        <x-form.select name="status" label="New status" :options="collect(\App\Enums\StaffStatus::options())->except($staff->status->value)->all()" required />
                        <x-form.input name="status_date" label="With effect from" type="date" :value="today()->toDateString()" required />
                        <x-form.input name="status_note" label="Note (e.g. letter reference, reason)" />
                        @if($staff->user)
                            <div>
                                <label class="form-label">Hand over open items to</label>
                                <x-picker name="handover_to_id" :options="$userOptions" :selected="old('handover_to_id')" />
                                <p class="form-help">{{ $openItems }} open item(s) with {{ $staff->first_name }}. Required if they are leaving or suspended and hold any.</p>
                                @error('handover_to_id')<p class="form-error">{{ $message }}</p>@enderror
                            </div>
                            <p class="text-xs text-gray-500">Any status other than "In service" closes the login straight away (their records are kept) and ends their delegations. Returning to service reopens it.</p>
                        @endif
                        <button class="btn-primary">Save status</button>
                    </div>
                </form>
            </div>
        @endif
    </div>
</x-app-layout>
