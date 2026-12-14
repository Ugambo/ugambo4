<x-app-layout title="Promotions">
    <x-slot name="header">Promotion exercises</x-slot>
    @include('hr.career-nav')

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <section class="card min-w-0 lg:col-span-2">
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 text-left text-xs uppercase text-gray-500">
                        <tr><th class="px-4 py-2">Year</th><th class="px-4 py-2">Takes effect</th><th class="px-4 py-2">Stage</th><th class="px-4 py-2 text-right">Listed</th><th class="px-4 py-2 text-right">Recommended</th><th class="px-4 py-2 text-right">Promoted</th></tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse($exercises as $e)
                            <tr>
                                <td class="px-4 py-2"><a href="{{ route('hr.promotions.show', $e) }}" class="font-medium text-brand-700 hover:underline">{{ $e->year }}</a></td>
                                <td class="px-4 py-2">{{ $e->effective_on->format('j M Y') }}</td>
                                <td class="px-4 py-2"><span class="badge {{ $e->status->badgeClasses() }}">{{ $e->status->label() }}</span></td>
                                <td class="px-4 py-2 text-right">{{ $e->candidates_count }}</td>
                                <td class="px-4 py-2 text-right">{{ $e->recommended }}</td>
                                <td class="px-4 py-2 text-right">{{ $e->promoted }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-4 py-3 text-gray-500">No promotion exercise yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <aside class="order-first min-w-0 space-y-4 lg:order-none">
            @if($manager)
                <form method="POST" action="{{ route('hr.promotions.store') }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Start a promotion exercise</p>
                    <div><label for="year" class="form-label">Year</label><input id="year" name="year" type="number" required value="{{ old('year', $nextYear) }}" class="form-input w-28"></div>
                    <div><label for="effective_on" class="form-label">Takes effect on</label><input id="effective_on" name="effective_on" type="date" required value="{{ old('effective_on', $nextYear.'-01-01') }}" class="form-input"></div>
                    <div><label for="notes" class="form-label">Notes</label><textarea id="notes" name="notes" rows="2" class="form-input">{{ old('notes') }}</textarea></div>
                    @foreach(['year', 'effective_on'] as $f)@error($f)<p class="form-error">{{ $message }}</p>@enderror @endforeach
                    <button class="btn-primary btn-sm">Start</button>
                </form>
            @endif
            <div class="card card-body text-sm text-gray-600">
                <p class="font-semibold text-gray-800">How it works</p>
                <p class="mt-1">HR lists the officers who have served long enough on their grade, with their recent appraisal scores and any open disciplinary case, records the examination where the new grade needs one, and recommends. The Executive Chairman approves. HR then puts the promotions on the records and the officers get their letters.</p>
                <p class="mt-2">Years needed on grade: {{ \App\Models\Setting::get('promotion_years_junior', 2) }} (GL 1–6), {{ \App\Models\Setting::get('promotion_years_senior', 3) }} (GL 7–13), {{ \App\Models\Setting::get('promotion_years_management', 4) }} (GL 14 and above). Average appraisal score of at least {{ \App\Models\Setting::get('promotion_min_score', 2.5) }}. Examination from GL {{ \App\Models\Setting::get('promotion_exam_from_grade', 7) }}, pass mark {{ \App\Models\Setting::get('promotion_pass_mark', 60) }}.</p>
            </div>
        </aside>
    </div>
</x-app-layout>
