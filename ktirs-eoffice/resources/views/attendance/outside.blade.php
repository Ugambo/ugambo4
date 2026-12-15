<x-app-layout title="Outside duty">
    <x-slot name="header">Official duty outside the office</x-slot>
    @include('attendance.nav')

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            <section class="card">
                <div class="card-header"><h2 class="font-semibold">To confirm @if($pending->count())<span class="badge bg-gold-100 text-gold-900">{{ $pending->count() }}</span>@endif</h2></div>
                <ul class="divide-y divide-gray-100">
                    @forelse($pending as $duty)
                        <li class="px-5 py-3 text-sm">
                            <div class="flex flex-wrap justify-between gap-2">
                                <div><strong>{{ $duty->staff->formalName() }}</strong> <span class="text-xs text-gray-500">{{ $duty->staff->directorate?->abbreviation }}</span></div>
                                <span class="text-gray-600">{{ $duty->datesLabel() }}</span>
                            </div>
                            <p class="mt-1">{{ $duty->place }}: {{ $duty->reason }}</p>
                            @if($duty->confirmer && $duty->confirmer_id !== auth()->id())<p class="text-xs text-gray-500">Sent to {{ $duty->confirmer->name }}</p>@endif
                            <form method="POST" action="{{ route('attendance.outside.decide', $duty) }}" class="mt-2 flex flex-wrap items-center gap-2">
                                @csrf
                                <label for="n{{ $duty->id }}" class="sr-only">Note</label>
                                <input id="n{{ $duty->id }}" name="note" maxlength="500" class="form-input min-w-0 flex-1" placeholder="Note (needed if not confirmed)">
                                <button name="decision" value="confirm" class="btn-primary btn-sm">Confirm</button>
                                <button name="decision" value="decline" class="btn-secondary btn-sm">Not confirmed</button>
                            </form>
                        </li>
                    @empty
                        <li class="px-5 py-4 text-sm text-gray-500">Nothing waiting for you.</li>
                    @endforelse
                </ul>
            </section>

            <section class="card">
                <div class="card-header"><h2 class="font-semibold">Mine</h2></div>
                <div class="overflow-x-auto">
                    <table class="table">
                        <thead><tr><th>Dates</th><th>Where</th><th>Status</th><th></th></tr></thead>
                        <tbody>
                        @forelse($mine as $duty)
                            <tr>
                                <td class="whitespace-nowrap">{{ $duty->datesLabel() }}</td>
                                <td>{{ $duty->place }}<div class="text-xs text-gray-500">{{ $duty->reason }}</div></td>
                                <td><span class="badge {{ $duty->badgeClasses() }}">{{ $duty->statusLabel() }}</span>@if($duty->decision_note)<div class="text-xs text-gray-500">{{ $duty->decision_note }}</div>@endif
                                    @if($duty->status === 'pending' && $duty->confirmer)<div class="text-xs text-gray-500">With {{ $duty->confirmer->name }}</div>@endif</td>
                                <td class="text-right">@if($duty->status === 'pending' && $duty->requested_by === auth()->id())<form method="POST" action="{{ route('attendance.outside.cancel', $duty) }}">@csrf<button class="text-xs text-red-700 hover:underline">Cancel</button></form>@endif</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="py-4 text-center text-gray-500">None.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </section>

            @if($recent->isNotEmpty())
                <section class="card">
                    <div class="card-header"><h2 class="font-semibold">Recently decided</h2></div>
                    <div class="overflow-x-auto">
                        <table class="table">
                            <thead><tr><th>Officer</th><th>Dates</th><th>Where</th><th>Decision</th></tr></thead>
                            <tbody>
                            @foreach($recent as $duty)
                                <tr>
                                    <td>{{ $duty->staff?->formalName() }}</td>
                                    <td class="whitespace-nowrap">{{ $duty->datesLabel() }}</td>
                                    <td>{{ $duty->place }}</td>
                                    <td><span class="badge {{ $duty->badgeClasses() }}">{{ $duty->statusLabel() }}</span><div class="text-xs text-gray-500">{{ $duty->decider?->name }}</div></td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
            @endif
        </div>

        <aside>
            <section class="card p-5">
                <h2 class="font-semibold">Record official duty</h2>
                <p class="mt-1 text-xs text-gray-500">For days spent on official work away from the office. Up to 31 days at a time; up to 30 days back.</p>
                @include('attendance.partials.outside-form', ['people' => $people])
            </section>
        </aside>
    </div>
</x-app-layout>
