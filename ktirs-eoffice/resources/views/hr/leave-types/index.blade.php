<x-app-layout title="Leave types">
    <x-slot name="header">Types of leave and entitlements</x-slot>

    <div class="mx-auto max-w-5xl space-y-6">
        <p class="text-sm text-gray-600">Junior / senior entitlements apply below / from grade level {{ \App\Models\Setting::get('senior_grade_level', 7) }} (set in Admin → Settings → HR). 0 days means no fixed yearly limit ("as approved").</p>

        @foreach($types as $t)
            <form method="POST" action="{{ route('hr.leave-types.update', $t) }}" class="card" x-data="{ open: false }">
                @csrf @method('PUT')
                <div class="card-header">
                    <div>
                        <h2 class="font-semibold">{{ $t->name }} <span class="ml-1 font-mono text-xs text-gray-500">{{ $t->code }}</span>@unless($t->is_active)<span class="badge ml-2 bg-gray-100 text-gray-600">Not offered</span>@endunless</h2>
                        <p class="text-xs text-gray-500">{{ $t->describeEntitlement() }}@if($t->gender) · {{ $t->gender }} staff only @endif @if($t->requires_document) · needs a supporting document @endif · {{ $t->records_count }} record(s)</p>
                    </div>
                    <button type="button" class="btn-secondary btn-sm" @click="open = !open" x-text="open ? 'Close' : 'Edit'"></button>
                </div>
                <div x-show="open" x-cloak class="card-body grid grid-cols-2 gap-3 sm:grid-cols-4">
                    @include('hr.leave-types.fields', ['t' => $t])
                    <div class="col-span-2 sm:col-span-4"><button class="btn-primary btn-sm">Save</button></div>
                </div>
            </form>
        @endforeach

        <form method="POST" action="{{ route('hr.leave-types.store') }}" class="card">
            @csrf
            <div class="card-header"><h2 class="font-semibold">Add a type of leave</h2></div>
            <div class="card-body grid grid-cols-2 gap-3 sm:grid-cols-4">
                @include('hr.leave-types.fields', ['t' => new \App\Models\LeaveType(['working_days' => true, 'is_active' => true])])
                <div class="col-span-2 sm:col-span-4"><button class="btn-primary btn-sm">Add</button></div>
            </div>
        </form>
    </div>
</x-app-layout>
