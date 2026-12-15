<x-app-layout title="Annual plans">
    <x-slot name="header">Annual plans</x-slot>
    @include('planning.nav')

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <section class="card lg:col-span-2">
            <div class="overflow-x-auto"><table class="table">
                <thead><tr><th>Year</th><th>Plan</th><th>Activities</th><th>Status</th></tr></thead>
                <tbody>
                @forelse($plans as $p)
                    <tr>
                        <td class="font-medium">{{ $p->year }}</td>
                        <td><a href="{{ route('planning.plans.show', $p) }}" class="text-brand-700 hover:underline">{{ $p->title }}</a></td>
                        <td>{{ $p->activities_count }}</td>
                        <td><span class="badge {{ $p->status->badgeClasses() }}">{{ $p->status->label() }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="py-6 text-center text-gray-500">No plan yet.</td></tr>
                @endforelse
                </tbody>
            </table></div>
        </section>
        @if($officer)
            <form method="POST" action="{{ route('planning.plans.store') }}" class="card card-body space-y-3 text-sm">@csrf
                <p class="font-semibold">Start a plan</p>
                <x-form.input name="year" type="number" label="Year" :value="today()->month >= 9 ? today()->year + 1 : today()->year" required />
                <x-form.input name="title" label="Title" :value="'KTIRS Annual Plan '.(today()->month >= 9 ? today()->year + 1 : today()->year)" maxlength="255" required />
                <div><label for="summary" class="form-label">Summary</label><textarea id="summary" name="summary" rows="4" maxlength="10000" class="form-input">{{ old('summary') }}</textarea></div>
                <button class="btn-primary btn-sm">Start</button>
            </form>
        @endif
    </div>
</x-app-layout>
