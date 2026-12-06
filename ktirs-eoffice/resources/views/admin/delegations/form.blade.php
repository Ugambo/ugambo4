<x-app-layout title="New delegation">
    <x-slot name="header">New delegation</x-slot>

    <form method="POST" action="{{ route('admin.delegations.store') }}" class="card mx-auto max-w-3xl">
        @csrf
        <div class="card-body grid grid-cols-1 gap-4 sm:grid-cols-2">
            <x-form.select name="principal_id" label="Principal (who is represented)" required placeholder="Choose…"
                           :options="$principals->mapWithKeys(fn ($u) => [$u->id => $u->name.' — '.($u->designation ?: $u->rank->label())])" />
            <x-form.select name="delegate_id" label="Delegate (who acts for them)" required placeholder="Choose…"
                           :options="$delegates->mapWithKeys(fn ($u) => [$u->id => $u->name.' — '.($u->designation ?: $u->rank->label())])" />
            <x-form.input name="starts_on" label="Starts on" type="date" :value="now()->toDateString()" required />
            <x-form.input name="ends_on" label="Ends on" type="date" help="Leave blank for a standing delegation (e.g. a permanent PA)." />
            <x-form.input name="reason" label="Reason" required class="sm:col-span-2" placeholder="e.g. Secretary to the Executive Chairman; annual leave cover" />
        </div>
        <div class="flex gap-2 border-t border-gray-100 px-4 py-3">
            <button class="btn-primary">Save delegation</button>
            <a href="{{ route('admin.delegations.index') }}" class="btn-secondary">Cancel</a>
        </div>
    </form>
</x-app-layout>
