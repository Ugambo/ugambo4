<x-app-layout :title="$supplier->name">
    <x-slot name="header">{{ $supplier->name }}</x-slot>
    @include('procurement.partials.nav')

    <div class="mb-4 flex flex-wrap items-center gap-2">
        <span class="badge {{ $supplier->status->badgeClasses() }}">{{ $supplier->status->label() }}</span>
        @if($officer)<a href="{{ route('procurement.suppliers.edit', $supplier) }}" class="btn-secondary btn-sm ml-auto"><x-icon name="pencil" class="h-4 w-4" /> Edit</a>@endif
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            <section class="card">
                <dl class="card-body grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
                    <div><dt class="text-gray-500">RC/BN number</dt><dd>{{ $supplier->registration_number ?: '—' }}</dd></div>
                    <div><dt class="text-gray-500">TIN</dt><dd>{{ $supplier->tin ?: '—' }}</dd></div>
                    <div><dt class="text-gray-500">Supplies</dt><dd>{{ $supplier->categoryLabels() ?: '—' }}</dd></div>
                    <div><dt class="text-gray-500">Contact</dt><dd>{{ $supplier->contact_person ?: '—' }}<div class="text-xs text-gray-500">{{ collect([$supplier->phone, $supplier->email])->filter()->implode(' · ') }}</div></dd></div>
                    <div><dt class="text-gray-500">Address</dt><dd class="whitespace-pre-line">{{ $supplier->address ?: '—' }}</dd></div>
                    <div><dt class="text-gray-500">Bank</dt><dd>{{ $supplier->bank_name ?: '—' }}<div class="font-mono text-xs">{{ $supplier->bank_account }}</div></dd></div>
                    @if($supplier->status_note)<div class="sm:col-span-2"><dt class="text-gray-500">Status note</dt><dd>{{ $supplier->status_note }}</dd></div>@endif
                    @if($supplier->notes)<div class="sm:col-span-2"><dt class="text-gray-500">Notes</dt><dd class="whitespace-pre-line">{{ $supplier->notes }}</dd></div>@endif
                </dl>
            </section>

            <section class="card">
                <div class="card-header"><h2 class="font-semibold">Orders and contracts</h2></div>
                <div class="overflow-x-auto"><table class="table">
                    <thead><tr><th>Order</th><th>For</th><th>Due</th><th class="text-right">Value (₦)</th><th>Status</th></tr></thead>
                    <tbody>
                    @forelse($orders as $o)
                        <tr><td class="whitespace-nowrap"><a href="{{ route('procurement.orders.show', $o) }}" class="font-mono text-xs text-brand-700 hover:underline">{{ $o->number }}</a></td>
                            <td class="min-w-48">{{ $o->request?->title }}<div class="text-xs text-gray-500">{{ $o->request?->directorate?->name }}</div></td>
                            <td @class(['whitespace-nowrap', 'font-medium text-red-700' => $o->isLate()])>{{ $o->due_on->format('j M Y') }}</td>
                            <td class="text-right">{{ number_format((float) $o->total, 2) }}</td><td><span class="badge whitespace-normal {{ $o->status->badgeClasses() }}">{{ $o->status->label() }}</span></td></tr>
                    @empty
                        <tr><td colspan="5" class="py-4 text-center text-gray-500">No orders yet.</td></tr>
                    @endforelse
                    </tbody>
                </table></div>
            </section>

            @if($quotations->isNotEmpty())
                <section class="card">
                    <div class="card-header"><h2 class="font-semibold">Recent quotations</h2></div>
                    <ul class="divide-y divide-gray-100 text-sm">
                        @foreach($quotations as $q)
                            <li class="flex flex-wrap justify-between gap-2 px-4 py-2"><a href="{{ route('procurement.requests.show', $q->request) }}" class="text-brand-700 hover:underline">{{ $q->request->number }}: {{ $q->request->title }}</a>
                                <span>₦{{ number_format((float) $q->total, 2) }}{{ $q->request->awarded_quotation_id === $q->id ? ' · awarded' : '' }}</span></li>
                        @endforeach
                    </ul>
                </section>
            @endif

            @include('procurement.partials.papers', ['attachments' => $supplier->attachments, 'route' => 'procurement.suppliers.attachment', 'owner' => $supplier])
            @include('procurement.partials.trail', ['events' => $supplier->events])
        </div>

        <aside class="order-first min-w-0 space-y-4 lg:order-none">
            @if($manager)
                <form method="POST" action="{{ route('procurement.suppliers.status', $supplier) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Status</p>
                    <select name="status" aria-label="Status" class="form-input">@foreach($statuses as $v => $l)@if($v !== $supplier->status->value)<option value="{{ $v }}">{{ $v === 'active' ? 'Reinstate' : $l }}</option>@endif @endforeach</select>
                    <textarea name="note" rows="2" required maxlength="2000" placeholder="Why" aria-label="Why" class="form-input"></textarea>
                    @error('status')<p class="form-error">{{ $message }}</p>@enderror
                    <p class="text-xs text-gray-500">A suspended or blacklisted supplier cannot be asked for quotations or awarded.</p>
                    <button class="btn-secondary btn-sm">Change</button>
                </form>
            @endif
            <section class="card card-body text-sm text-gray-600">Entered by {{ $supplier->creator?->name }} on {{ $supplier->created_at->format('j M Y') }}.</section>
        </aside>
    </div>
</x-app-layout>
