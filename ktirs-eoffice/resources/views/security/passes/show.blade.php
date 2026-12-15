<x-app-layout :title="$pass->number">
    <x-slot name="header">Gate pass {{ $pass->number }}</x-slot>
    @include('security.nav')
    @php $status = $pass->status->value; @endphp

    <div class="mb-4 flex flex-wrap items-center gap-2">
        <span class="badge {{ $pass->status->badgeClasses() }}">{{ $pass->status->label() }}</span>
        @if($pass->isOverdue())<span class="badge bg-red-100 text-red-800">Was due back {{ $pass->expected_return_on->format('j M') }}</span>@endif
        <a href="{{ route('security.passes.pdf', $pass) }}" class="btn-secondary btn-sm ml-auto"><x-icon name="document" class="h-4 w-4" /> Print the pass</a>
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            <section class="card">
                <dl class="card-body grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
                    <div class="sm:col-span-2"><dt class="text-gray-500">Items</dt><dd class="whitespace-pre-line">{{ $pass->items }}</dd></div>
                    <div><dt class="text-gray-500">Asked by</dt><dd>{{ $pass->requester?->name }}<div class="text-xs text-gray-500">{{ $pass->directorate?->name }} · {{ $pass->created_at->format('j M Y, H:i') }}</div></dd></div>
                    <div><dt class="text-gray-500">Carried by</dt><dd>{{ $pass->carrier_name ?: $pass->requester?->name }}</dd></div>
                    <div><dt class="text-gray-500">Reason</dt><dd>{{ $pass->reason->label() }}{{ $pass->destination ? ', to '.$pass->destination : '' }}</dd></div>
                    <div><dt class="text-gray-500">Coming back</dt><dd>{{ $pass->returnable ? 'Yes'.($pass->expected_return_on ? ', by '.$pass->expected_return_on->format('j M Y') : '') : 'No' }}</dd></div>
                    <div><dt class="text-gray-500">Approver</dt><dd>{{ $pass->approver?->name }}{{ $pass->decided_at ? ' · '.$pass->decided_at->format('j M Y, H:i') : '' }}</dd></div>
                    @if($pass->decision_note)<div><dt class="text-gray-500">Note</dt><dd>{{ $pass->decision_note }}</dd></div>@endif
                    @if($pass->out_at)<div><dt class="text-gray-500">Out at the gate</dt><dd>{{ $pass->out_at->format('j M Y, H:i') }} · {{ $pass->outBy?->name }}</dd></div>@endif
                    @if($pass->returned_at)<div><dt class="text-gray-500">Back in</dt><dd>{{ $pass->returned_at->format('j M Y, H:i') }} · {{ $pass->returnedBy?->name }}{{ $pass->return_note ? ': '.$pass->return_note : '' }}</dd></div>@endif
                </dl>
            </section>
            @include('procurement.partials.trail', ['events' => $pass->events])
        </div>

        <aside class="order-first min-w-0 space-y-4 lg:order-none">
            @if($canDecide)
                <form method="POST" action="{{ route('security.passes.decide', $pass) }}" class="card card-body space-y-2 text-sm" x-data="{ a: 'approve' }">@csrf
                    <p class="font-semibold">Your approval</p>
                    <label class="flex items-center gap-2"><input type="radio" name="decision" value="approve" x-model="a"> Approve</label>
                    <label class="flex items-center gap-2"><input type="radio" name="decision" value="decline" x-model="a"> Do not approve</label>
                    <textarea name="note" rows="2" maxlength="2000" :required="a === 'decline'" aria-label="Note" placeholder="Note (needed if not approved)" class="form-input"></textarea>
                    @error('note')<p class="form-error">{{ $message }}</p>@enderror @error('decision')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-primary btn-sm">Record</button>
                </form>
            @elseif($status === 'requested')
                <section class="card card-body text-sm text-gray-600">Waiting for {{ $pass->approver?->name }} to approve.</section>
            @endif

            @if($officer && $status === 'approved')
                <form method="POST" action="{{ route('security.passes.out', $pass) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Let it out at the gate</p>
                    <p class="text-gray-600">Check the items against the list first.</p>
                    <input name="note" maxlength="1000" aria-label="Note" placeholder="Note (e.g. vehicle plate)" class="form-input">
                    @error('pass')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-primary btn-sm">Checked out</button>
                </form>
            @endif
            @if($officer && $status === 'out')
                <form method="POST" action="{{ route('security.passes.returned', $pass) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Brought back</p>
                    <input name="return_note" maxlength="500" aria-label="Note" placeholder="Note (e.g. all items back)" class="form-input">
                    @error('return_note')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-primary btn-sm">Record the return</button>
                </form>
            @endif
            @if(($mine || $officer) && in_array($status, ['requested', 'approved'], true))
                <form method="POST" action="{{ route('security.passes.cancel', $pass) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">No longer needed?</p>
                    <button class="btn-secondary btn-sm">Cancel the pass</button>
                </form>
            @endif
        </aside>
    </div>
</x-app-layout>
