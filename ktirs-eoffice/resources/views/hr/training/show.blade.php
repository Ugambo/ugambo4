<x-app-layout :title="$programme->title">
    <x-slot name="header">{{ $programme->title }}</x-slot>
    @include('hr.training.nav')
    @php $open = $programme->status->value === 'open'; $editable = $manager && in_array($programme->status->value, ['planned', 'open'], true) && $programme->plan->status->value !== 'submitted'; @endphp

    <div class="mb-4 flex flex-wrap items-center gap-2">
        <span class="font-mono text-sm text-gray-600">{{ $programme->number }}</span>
        <span class="badge {{ $programme->status->badgeClasses() }}">{{ $programme->stageLabel() }}</span>
        <span class="badge bg-gray-100 text-gray-700">{{ $programme->kind->label() }}</span>
        @if($programme->added_after_approval)<span class="badge bg-gold-100 text-gold-900">Added after approval</span>@endif
        <a href="{{ route('hr.training.index', ['year' => $programme->plan->year]) }}" class="ml-auto text-sm text-brand-700 hover:underline">Training plan {{ $programme->plan->year }}</a>
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            <section class="card">
                <dl class="card-body grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
                    <div><dt class="text-gray-500">Dates</dt><dd>{{ $programme->dates() }}</dd></div>
                    <div><dt class="text-gray-500">Venue</dt><dd>{{ $programme->venue ?: '—' }}</dd></div>
                    <div><dt class="text-gray-500">Provider</dt><dd>{{ $programme->provider ?: 'In-house' }}</dd></div>
                    <div><dt class="text-gray-500">For</dt><dd>{{ $programme->target ?: 'Any officer' }}</dd></div>
                    <div><dt class="text-gray-500">Places</dt><dd>{{ $taken }} taken{{ $programme->places ? ' of '.$programme->places : '' }}</dd></div>
                    <div><dt class="text-gray-500">Cost per head</dt><dd>{{ $programme->cost_per_head !== null ? '₦'.number_format((float) $programme->cost_per_head, 2) : '—' }}</dd></div>
                    <div><dt class="text-gray-500">HR coordinator</dt><dd>{{ $programme->coordinator?->name ?? '—' }}</dd></div>
                    @if($programme->objectives)<div class="sm:col-span-2"><dt class="text-gray-500">What it covers</dt><dd class="whitespace-pre-line">{{ $programme->objectives }}</dd></div>@endif
                    @if($programme->cancel_note)<div class="sm:col-span-2"><dt class="text-gray-500">Why it was cancelled</dt><dd>{{ $programme->cancel_note }}</dd></div>@endif
                </dl>
            </section>

            @if($attendance->isNotEmpty())
                <form method="POST" action="{{ route('hr.training.programmes.attendance', $programme) }}" class="card">@csrf
                    <div class="card-header"><h2 class="font-semibold">Record attendance</h2></div>
                    <div class="overflow-x-auto"><table class="table">
                        <thead><tr><th>Officer</th><th>Attended</th><th>Absent</th><th>Not yet</th></tr></thead>
                        <tbody>
                        @foreach($attendance as $n)
                            <tr><td>{{ $n->staff?->displayName() }}<div class="text-xs text-gray-500">{{ $n->staff?->file_number }}</div></td>
                                <td><input type="radio" name="marks[{{ $n->id }}]" value="attended" aria-label="Attended" checked></td>
                                <td><input type="radio" name="marks[{{ $n->id }}]" value="absent" aria-label="Absent"></td>
                                <td><input type="radio" name="marks[{{ $n->id }}]" value="" aria-label="Not yet"></td></tr>
                        @endforeach
                        </tbody>
                    </table></div>
                    @error('marks')<p class="form-error px-4">{{ $message }}</p>@enderror
                    <div class="px-4 py-3 text-sm"><button class="btn-primary btn-sm">Save attendance</button>
                        <span class="ml-2 text-xs text-gray-500">Those who attended are asked for a report back. The programme is marked held once its last day has passed and everyone is marked.</span></div>
                </form>
            @endif

            <section class="card">
                <div class="card-header"><h2 class="font-semibold">Participants</h2></div>
                <div class="overflow-x-auto"><table class="table">
                    <thead><tr><th>Officer</th><th>Department</th><th>Put forward by</th><th>Status</th></tr></thead>
                    <tbody>
                    @forelse($nominations as $n)
                        <tr>
                            <td class="min-w-44"><a href="{{ route('hr.training.nominations.show', $n) }}" class="text-brand-700 hover:underline">{{ $n->staff?->displayName() }}</a><div class="text-xs text-gray-500">{{ $n->staff?->file_number }} · {{ $n->staff?->designation }}</div></td>
                            <td class="min-w-36">{{ $n->staff?->directorate?->abbreviation ?? $n->staff?->directorate?->name }}</td>
                            <td class="min-w-32">{{ $n->requested_by === $n->user_id ? 'Asked to attend' : ($n->requester?->name ?? '—') }}</td>
                            <td class="min-w-32"><span class="badge whitespace-normal {{ $n->status->badgeClasses() }}">{{ $n->status->label() }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="py-6 text-center text-gray-500">No one yet.</td></tr>
                    @endforelse
                    </tbody>
                </table></div>
            </section>

            @include('procurement.partials.trail', ['events' => $programme->events])
        </div>

        <aside class="order-first min-w-0 space-y-4 lg:order-none">
            @if($own)
                <section class="card card-body text-sm"><p class="font-semibold">Your place</p>
                    <p><span class="badge {{ $own->status->badgeClasses() }}">{{ $own->status->label() }}</span></p>
                    <a href="{{ route('hr.training.nominations.show', $own) }}" class="text-brand-700 hover:underline">Open</a></section>
            @elseif($canAsk)
                <form method="POST" action="{{ route('hr.training.programmes.ask', $programme) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Ask to attend</p>
                    <p class="text-gray-600">Your head of unit recommends, then HR approves.</p>
                    <textarea name="reason" rows="3" maxlength="2000" placeholder="How it would help your work (optional)" aria-label="Reason" class="form-input">{{ old('reason') }}</textarea>
                    @error('reason')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-primary btn-sm">Send the request</button>
                </form>
            @endif

            @if($nominable->isNotEmpty())
                @php $options = $nominable->map(fn ($s) => ['id' => $s->id, 'name' => trim(($s->title ? $s->title.' ' : '').$s->displayName()), 'detail' => trim($s->file_number.' · '.$s->designation, ' ·')])->values(); @endphp
                <form method="POST" action="{{ route('hr.training.programmes.nominate', $programme) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Nominate an officer</p>
                    <p class="text-gray-600">{{ $manager ? 'Nominated by HR: approved at once.' : 'HR is told and approves the place.' }}</p>
                    <x-picker name="staff_record_id" :options="$options" :selected="old('staff_record_id')" placeholder="Type a name or file number…" />
                    @error('staff_record_id')<p class="form-error">{{ $message }}</p>@enderror
                    <textarea name="reason" rows="2" maxlength="2000" placeholder="Why this officer (optional)" aria-label="Reason" class="form-input">{{ old('reason') }}</textarea>
                    @if(! $canAsk || $own)@error('reason')<p class="form-error">{{ $message }}</p>@enderror @endif
                    <button class="btn-primary btn-sm">Nominate</button>
                </form>
            @endif

            @if($editable)
                <section class="card card-body space-y-2 text-sm">
                    <a href="{{ route('hr.training.programmes.edit', $programme) }}" class="btn-secondary btn-sm">Change the details</a>
                    @if($programme->status->value === 'planned' && $programme->plan->status->value === 'draft')
                        <form method="POST" action="{{ route('hr.training.programmes.destroy', $programme) }}" onsubmit="return confirm('Remove this programme from the plan?')">@csrf @method('DELETE')
                            <button class="btn-secondary btn-sm w-full">Remove from the plan</button></form>
                    @endif
                    @error('programme')<p class="form-error">{{ $message }}</p>@enderror
                </section>
                @if($programme->plan->status->value === 'approved')
                    <form method="POST" action="{{ route('hr.training.programmes.cancel', $programme) }}" class="card card-body space-y-2 text-sm">@csrf
                        <p class="font-semibold">Cancel the programme</p>
                        <textarea name="note" rows="2" required maxlength="2000" placeholder="Why" aria-label="Why it is cancelled" class="form-input"></textarea>
                        @error('note')<p class="form-error">{{ $message }}</p>@enderror
                        <button class="btn-secondary btn-sm">Cancel the programme</button>
                    </form>
                @endif
            @endif
        </aside>
    </div>
</x-app-layout>
