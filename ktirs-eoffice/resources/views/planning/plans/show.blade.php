<x-app-layout :title="$plan->title">
    <x-slot name="header">{{ $plan->title }}</x-slot>
    @include('planning.nav')

    <div class="mb-4 flex flex-wrap items-center gap-2">
        <span class="badge {{ $plan->status->badgeClasses() }}">{{ $plan->status->label() }}</span>
        @if($plan->isApproved())<span class="text-sm text-gray-600">Approved by {{ $plan->decider?->name }} on {{ $plan->decided_at?->format('j M Y') }}</span>@endif
        @if($all)<a href="{{ route('planning.plans.pdf', $plan) }}" class="btn-secondary btn-sm ml-auto">Print (PDF)</a>@endif
    </div>
    @if($plan->decision_note && ! $plan->isApproved())
        <div class="mb-4 rounded-md bg-red-50 p-3 text-sm text-red-800"><strong>The Executive Chairman:</strong> {{ $plan->decision_note }}</div>
    @endif
    @if($plan->summary)<p class="mb-4 whitespace-pre-line text-sm text-gray-700">{{ $plan->summary }}</p>@endif
    @unless($all)<p class="mb-4 text-sm text-gray-600">You see the activities of the units you head.</p>@endunless

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            @forelse($plan->activities->groupBy('directorate_id') as $list)
                <section class="card">
                    <div class="card-header flex items-center justify-between"><h2 class="font-semibold">{{ $list->first()->directorate?->name }}</h2>
                        <span class="text-xs text-gray-500">{{ $list->count() }} {{ $list->count() === 1 ? 'activity' : 'activities' }} · {{ round($list->avg('progress')) }}% on average</span></div>
                    <ul class="divide-y divide-gray-100 text-sm">
                        @foreach($list as $a)
                            <li class="px-4 py-3" x-data="{ open: false }">
                                <div class="flex flex-wrap items-start justify-between gap-2">
                                    <div class="min-w-0">
                                        <p class="font-medium">{{ $a->title }}</p>
                                        <p class="text-xs text-gray-500">{{ $a->objective }}</p>
                                        <p class="mt-1 text-xs text-gray-600">{{ $a->quarters() }}{{ $a->indicator ? ' · '.$a->indicator : '' }}{{ $a->target ? ' · target: '.$a->target : '' }}{{ $a->budget !== null ? ' · ₦'.number_format((float) $a->budget, 2) : '' }}</p>
                                    </div>
                                    <div class="text-right">
                                        <span class="badge {{ $a->status->badgeClasses() }}">{{ $a->status->label() }}</span>
                                        @if($a->isLate())<span class="badge bg-red-100 text-red-800">Past its quarter</span>@endif
                                        <div class="mt-1 h-1.5 w-32 rounded bg-gray-200"><div class="h-1.5 rounded bg-brand-600" style="width: {{ $a->progress }}%"></div></div>
                                        <div class="text-xs text-gray-500">{{ $a->progress }}%</div>
                                    </div>
                                </div>
                                @if($a->updates->isNotEmpty())
                                    @php $u = $a->updates->first(); @endphp
                                    <p class="mt-2 rounded bg-gray-50 p-2 text-xs text-gray-700"><strong>Q{{ $u->quarter }}, {{ $u->created_at->format('j M') }} ({{ $u->user?->name }}):</strong> {{ $u->note }}
                                        @foreach($u->attachments as $p)<a href="{{ route('planning.progress.attachment', [$u, $p]) }}" class="ml-1 text-brand-700 hover:underline">{{ $p->original_name }}</a>@endforeach</p>
                                @endif
                                <div class="mt-2 flex flex-wrap gap-2">
                                    @if(\App\Support\PlanningAccess::canUpdate($user, $a))<button type="button" class="btn-secondary btn-sm" @click="open = !open">Report progress</button>@endif
                                    @if($a->updates->count() > 1)<details class="text-xs"><summary class="cursor-pointer text-gray-600">Earlier reports</summary>
                                        @foreach($a->updates->skip(1) as $u)<p class="mt-1">Q{{ $u->quarter }}, {{ $u->created_at->format('j M Y') }}: {{ $u->status->label() }}, {{ $u->progress }}%. {{ $u->note }}</p>@endforeach</details>@endif
                                    @if($officer && $plan->isEditable())
                                        <a href="{{ route('planning.plans.show', [$plan, 'edit' => $a->id]) }}" class="btn-secondary btn-sm">Edit</a>
                                        <form method="POST" action="{{ route('planning.activities.destroy', $a) }}" onsubmit="return confirm('Remove this activity?')">@csrf @method('DELETE')<button class="btn-secondary btn-sm">Remove</button></form>
                                    @endif
                                </div>
                                @if(\App\Support\PlanningAccess::canUpdate($user, $a))
                                    <form x-show="open" x-cloak method="POST" action="{{ route('planning.activities.progress', $a) }}" enctype="multipart/form-data" class="mt-3 grid grid-cols-2 gap-2 rounded border border-gray-200 p-3 sm:grid-cols-4">@csrf
                                        <div><label class="form-label" for="q{{ $a->id }}">Quarter</label><select id="q{{ $a->id }}" name="quarter" class="form-input">@foreach([1, 2, 3, 4] as $q)<option value="{{ $q }}" @selected($q === $quarter)>Q{{ $q }}</option>@endforeach</select></div>
                                        <div><label class="form-label" for="s{{ $a->id }}">Where it stands</label><select id="s{{ $a->id }}" name="status" class="form-input">@foreach($statuses as $v => $l)@if($v !== 'not_started')<option value="{{ $v }}" @selected($a->status->value === $v)>{{ $l }}</option>@endif @endforeach</select></div>
                                        <div><label class="form-label" for="p{{ $a->id }}">Progress (%)</label><input id="p{{ $a->id }}" name="progress" type="number" min="0" max="100" value="{{ $a->progress }}" class="form-input"></div>
                                        <div class="col-span-2 sm:col-span-4"><label class="form-label" for="n{{ $a->id }}">What was done</label><textarea id="n{{ $a->id }}" name="note" rows="2" required maxlength="5000" class="form-input"></textarea></div>
                                        <div class="col-span-2 sm:col-span-3"><input name="attachments[]" type="file" multiple aria-label="Evidence" class="block w-full text-sm"></div>
                                        <div><button class="btn-primary btn-sm">Send</button></div>
                                    </form>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </section>
            @empty
                <section class="card card-body text-center text-gray-500">No activities{{ $all ? ' yet' : ' for your units' }}.</section>
            @endforelse
        </div>

        <aside class="order-first min-w-0 space-y-4 lg:order-none">
            @if($user->isEc() && $plan->status->value === 'submitted')
                <form method="POST" action="{{ route('planning.plans.decide', $plan) }}" class="card card-body space-y-2 text-sm" x-data="{ d: 'approve' }">@csrf
                    <p class="font-semibold">Your decision</p>
                    <label class="flex items-center gap-2"><input type="radio" name="decision" value="approve" x-model="d"> Approve the plan</label>
                    <label class="flex items-center gap-2"><input type="radio" name="decision" value="return" x-model="d"> Return it to Planning</label>
                    <textarea name="decision_note" rows="3" maxlength="5000" :required="d === 'return'" aria-label="Note" placeholder="What is to change (needed to return)" class="form-input"></textarea>
                    @error('decision')<p class="form-error">{{ $message }}</p>@enderror
                    @error('decision_note')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-primary btn-sm">Send</button>
                </form>
            @endif

            @if($officer && $plan->isEditable())
                <form method="POST" action="{{ route('planning.plans.submit', $plan) }}" class="card card-body space-y-2 text-sm">@csrf
                    <p class="font-semibold">Ready?</p>
                    <p class="text-gray-600">{{ $plan->activities->count() }} activities in {{ $plan->activities->pluck('directorate_id')->unique()->count() }} units.</p>
                    @error('plan')<p class="form-error">{{ $message }}</p>@enderror
                    <button class="btn-primary btn-sm">Send to the Executive Chairman</button>
                </form>

                <form method="POST" action="{{ $edit ? route('planning.activities.update', $edit) : route('planning.activities.store', $plan) }}" class="card card-body space-y-2 text-sm">@csrf
                    @if($edit) @method('PUT') @endif
                    <p class="font-semibold">{{ $edit ? 'Edit the activity' : 'Add an activity' }}</p>
                    <x-form.select name="directorate_id" label="Unit" :options="$units" :value="$edit?->directorate_id" required />
                    <x-form.input name="objective" label="Objective" :value="$edit?->objective" maxlength="255" required placeholder="e.g. Widen the tax net" />
                    <x-form.input name="title" label="Activity" :value="$edit?->title" maxlength="255" required />
                    <x-form.input name="indicator" label="Indicator" :value="$edit?->indicator" maxlength="255" placeholder="e.g. New taxpayers registered" />
                    <x-form.input name="target" label="Target" :value="$edit?->target" maxlength="255" placeholder="e.g. 5,000" />
                    <div class="grid grid-cols-2 gap-2">
                        <x-form.select name="starts_quarter" label="From" :options="[1 => 'Q1', 2 => 'Q2', 3 => 'Q3', 4 => 'Q4']" :value="$edit?->starts_quarter ?? 1" required />
                        <x-form.select name="ends_quarter" label="To" :options="[1 => 'Q1', 2 => 'Q2', 3 => 'Q3', 4 => 'Q4']" :value="$edit?->ends_quarter ?? 4" required />
                    </div>
                    <x-form.input name="budget" label="Budget (₦, optional)" :value="$edit?->budget" inputmode="decimal" />
                    <div class="flex gap-2"><button class="btn-primary btn-sm">{{ $edit ? 'Save' : 'Add' }}</button>@if($edit)<a href="{{ route('planning.plans.show', $plan) }}" class="btn-secondary btn-sm">Cancel</a>@endif</div>
                </form>

                <form method="POST" action="{{ route('planning.plans.update', $plan) }}" class="card card-body space-y-2 text-sm">@csrf @method('PUT')
                    <p class="font-semibold">Title and summary</p>
                    <x-form.input name="title" label="Title" :value="$plan->title" maxlength="255" required />
                    <textarea name="summary" rows="4" maxlength="10000" aria-label="Summary" class="form-input">{{ old('summary', $plan->summary) }}</textarea>
                    <button class="btn-secondary btn-sm">Save</button>
                </form>
            @elseif($plan->isApproved())
                <section class="card card-body text-sm text-gray-600">Heads of units report progress on their activities at the end of each quarter, within {{ \App\Models\Setting::get('plan_update_days', 10) }} days. A reminder is sent.</section>
            @endif
        </aside>
    </div>
</x-app-layout>
