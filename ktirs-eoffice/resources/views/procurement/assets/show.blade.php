<x-app-layout :title="$asset->tag">
    <x-slot name="header">{{ $asset->name }}</x-slot>
    @include('procurement.partials.nav')
    @php $status = $asset->status->value; @endphp

    <div class="mb-4 flex flex-wrap items-center gap-2">
        <span class="font-mono text-sm text-gray-600">{{ $asset->tag }}</span>
        <span class="badge {{ $asset->status->badgeClasses() }}">{{ $asset->status->label() }}</span>
        <span class="badge {{ $asset->condition->badgeClasses() }}">{{ $asset->condition->label() }}</span>
        @if($officer && $status !== 'disposed')<a href="{{ route('procurement.assets.edit', $asset) }}" class="btn-secondary btn-sm ml-auto"><x-icon name="pencil" class="h-4 w-4" /> Correct details</a>@endif
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            <section class="card">
                <dl class="card-body grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
                    <div><dt class="text-gray-500">Category</dt><dd>{{ $asset->category->label() }}</dd></div>
                    <div><dt class="text-gray-500">Make and model</dt><dd>{{ $asset->make_model ?: '—' }}@if($asset->serial_number)<div class="text-xs text-gray-500">Serial {{ $asset->serial_number }}</div>@endif</dd></div>
                    <div><dt class="text-gray-500">Where</dt><dd>{{ $asset->whereabouts() ?: '—' }}</dd></div>
                    <div><dt class="text-gray-500">Custodian</dt><dd>{{ $asset->custodian?->name ?? '—' }}</dd></div>
                    <div><dt class="text-gray-500">Acquired</dt><dd>{{ $asset->acquired_on?->format('j M Y') ?? '—' }}{{ $asset->cost !== null ? ' · ₦'.number_format((float) $asset->cost, 2) : '' }}</dd></div>
                    <div><dt class="text-gray-500">Supplier</dt><dd>{{ $asset->supplier?->name ?? '—' }}@if($asset->order)<div class="text-xs"><a href="{{ route('procurement.orders.show', $asset->order) }}" class="font-mono text-brand-700 hover:underline">{{ $asset->order->number }}</a></div>@endif</dd></div>
                    @if($asset->notes)<div class="sm:col-span-2"><dt class="text-gray-500">Notes</dt><dd class="whitespace-pre-line">{{ $asset->notes }}</dd></div>@endif
                    @if($asset->disposal_reason)<div class="sm:col-span-2"><dt class="text-gray-500">Disposal</dt><dd>{{ $asset->disposal_reason }}<div class="text-xs text-gray-500">Asked by {{ $asset->requester?->name }}@if($status === 'disposed'); {{ $asset->disposal_method?->label() }} on {{ $asset->disposed_on?->format('j M Y') }}{{ $asset->disposal_value !== null ? ' for ₦'.number_format((float) $asset->disposal_value, 2) : '' }}, approved by {{ $asset->disposalApprover?->name }}@endif</div></dd></div>@endif
                </dl>
            </section>

            @include('assets.partials.maintenance', ['asset' => $asset])
            @include('procurement.partials.papers', ['attachments' => $asset->attachments, 'route' => 'procurement.assets.attachment', 'owner' => $asset])
            @include('procurement.partials.trail', ['events' => $asset->events])

            <form method="POST" action="{{ route('procurement.assets.comment', $asset) }}" class="card card-body space-y-2 text-sm">@csrf
                <label for="body" class="form-label">Add a note to the history</label>
                <textarea id="body" name="body" rows="2" required maxlength="5000" class="form-input">{{ old('body') }}</textarea>
                @error('body')<p class="form-error">{{ $message }}</p>@enderror
                <div><button class="btn-secondary btn-sm">Add</button></div>
            </form>
        </div>

        <aside class="order-first min-w-0 space-y-4 lg:order-none">
            @if($officer && in_array($status, ['in_use', 'under_repair'], true))
                <form method="POST" action="{{ route('procurement.assets.transfer', $asset) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Move it</p>
                    @include('procurement.partials.place', ['asset' => $asset])
                    <textarea name="note" rows="2" required maxlength="2000" placeholder="Why, and on whose instruction" aria-label="Why it is moved" class="form-input"></textarea>
                    @error('note')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-secondary btn-sm">Record the move</button>
                </form>

                <form method="POST" action="{{ route('procurement.assets.repair', $asset) }}" class="card card-body space-y-2 text-sm">@csrf
                    @if($status === 'in_use')
                        <p class="font-semibold">Repair and condition</p>
                        <select name="action" aria-label="What to record" class="form-input"><option value="send">Sent for repair</option><option value="condition">Condition seen on inspection</option></select>
                    @else
                        <p class="font-semibold">Back from repair</p>
                        <input type="hidden" name="action" value="back">
                    @endif
                    <select name="condition" aria-label="Condition" class="form-input">@foreach($conditions as $v => $l)<option value="{{ $v }}" @selected($asset->condition->value === $v)>{{ $l }}</option>@endforeach</select>
                    <textarea name="note" rows="2" maxlength="2000" placeholder="{{ $status === 'in_use' ? 'What is wrong and who is repairing it' : 'What was done' }}" aria-label="Note" class="form-input"></textarea>
                    @error('condition')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-secondary btn-sm">Record</button>
                </form>
            @endif

            @if($canAskDisposal && in_array($status, ['in_use', 'under_repair'], true))
                <form method="POST" action="{{ route('procurement.assets.disposal', $asset) }}" class="card card-body space-y-2 text-sm">@csrf
                    <input type="hidden" name="action" value="request">
                    <p class="font-semibold">Ask for disposal</p>
                    <textarea name="reason" rows="2" required maxlength="2000" placeholder="Why it should go (for example beyond economic repair)" aria-label="Why it should be disposed of" class="form-input"></textarea>
                    @error('reason')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-secondary btn-sm">Ask the head of Procurement</button>
                </form>
            @endif

            @if($manager && $status === 'disposal_requested')
                <form method="POST" action="{{ route('procurement.assets.disposal', $asset) }}" class="card card-body space-y-2 text-sm">@csrf
                    <input type="hidden" name="action" value="approve">
                    <p class="font-semibold">Approve and record the disposal</p>
                    <select name="disposal_method" required aria-label="How it was disposed of" class="form-input">@foreach($methods as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach</select>
                    <input name="disposed_on" type="date" required value="{{ today()->toDateString() }}" aria-label="Date" class="form-input">
                    <input name="disposal_value" type="number" min="0" step="0.01" placeholder="Sum realised (₦), if sold" aria-label="Sum realised" class="form-input">
                    <textarea name="note" rows="2" maxlength="2000" placeholder="Note (approval reference, buyer)" aria-label="Note" class="form-input"></textarea>
                    @error('disposal_method')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-primary btn-sm">Record the disposal</button>
                </form>
                <form method="POST" action="{{ route('procurement.assets.disposal', $asset) }}" class="card card-body space-y-2 text-sm">@csrf
                    <input type="hidden" name="action" value="reject">
                    <p class="font-semibold">Keep it</p>
                    <textarea name="note" rows="2" required maxlength="2000" placeholder="Why it is kept" aria-label="Why it is kept" class="form-input"></textarea>
                    <button class="btn-secondary btn-sm">Do not dispose</button>
                </form>
            @endif

            <section class="card card-body text-sm text-gray-600">Entered by {{ $asset->creator?->name }} on {{ $asset->created_at->format('j M Y') }}.</section>
        </aside>
    </div>
</x-app-layout>
