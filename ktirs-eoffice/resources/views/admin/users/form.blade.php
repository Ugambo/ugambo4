@php
    $editing = $user->exists;
    $deptMap = $directorates->mapWithKeys(fn ($d) => [$d->id => $d->departments->map(fn ($dp) => ['id' => $dp->id, 'name' => $dp->name])->values()]);
@endphp
<x-app-layout :title="$editing ? 'Edit '.$user->name : 'New login account'">
    <x-slot name="header">{{ $editing ? 'Edit user: '.$user->name : 'New login account' }}</x-slot>

    <form method="POST" action="{{ $editing ? route('admin.users.update', $user) : route('admin.users.store') }}" class="mx-auto max-w-4xl space-y-6"
          x-data="unitChooser(@jsv((string) old('directorate_id', $user->directorate_id)), @jsv((string) old('department_id', $user->department_id)), @jsv((object) collect($deptMap)->all()))">
        @csrf
        @if($editing) @method('PUT') @endif

        @if($staff)
            @unless($editing)<input type="hidden" name="staff_record_id" value="{{ $staff->id }}">@endunless
            <div class="card">
                <div class="card-header">
                    <h2 class="font-semibold">From the HR record</h2>
                    @can('view', $staff)<a href="{{ route('hr.staff.show', $staff) }}" class="text-sm text-brand-700 hover:underline">Open HR record</a>@endcan
                </div>
                <dl class="card-body grid grid-cols-1 gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
                    <div><dt class="text-gray-500">Name</dt><dd class="font-medium">{{ $staff->displayName() }}</dd></div>
                    <div><dt class="text-gray-500">Staff ID (file number)</dt><dd class="font-mono font-medium">{{ $staff->file_number }}</dd></div>
                    <div><dt class="text-gray-500">Rank / designation</dt><dd class="font-medium">{{ $staff->rank->label() }}{{ $staff->designation ? ' · '.$staff->designation : '' }}</dd></div>
                    <div><dt class="text-gray-500">Posting</dt><dd class="font-medium">{{ $staff->unitLabel() }}</dd></div>
                    <div><dt class="text-gray-500">Phone</dt><dd class="font-medium">{{ $staff->phone ?: '—' }}</dd></div>
                    <div><dt class="text-gray-500">HR status</dt><dd class="font-medium">{{ $staff->status->label() }}</dd></div>
                </dl>
                <p class="px-4 pb-4 text-xs text-gray-500">These are kept by HR and update the account automatically (postings, promotions, exits).</p>
            </div>
            <div class="card">
                <div class="card-header"><h2 class="font-semibold">Sign-in</h2></div>
                <div class="card-body grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <x-form.input name="email" label="Login email (optional)" type="email" :value="$user->email" help="Without an email the person signs in with their staff ID." />
                </div>
            </div>
        @else
        <div class="card">
            <div class="card-header"><h2 class="font-semibold">Identity</h2></div>
            <div class="card-body grid grid-cols-1 gap-4 sm:grid-cols-2">
                <x-form.input name="name" label="Full name" :value="$user->name" required />
                <x-form.input name="staff_id" label="Staff ID" :value="$user->staff_id" required help="Letters, numbers, / - _ ." />
                <x-form.input name="email" label="Official email" type="email" :value="$user->email" required />
                <x-form.input name="phone" label="Phone" type="tel" :value="$user->phone" />
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h2 class="font-semibold">Rank and posting</h2></div>
            <div class="card-body grid grid-cols-1 gap-4 sm:grid-cols-2">
                <x-form.select name="rank" label="Rank" :options="$ranks" :value="$user->rank" required />
                <x-form.input name="designation" label="Designation / title" :value="$user->designation" placeholder="e.g. Senior Revenue Officer" />
                <div>
                    <label for="directorate_id" class="form-label">Department</label>
                    <select id="directorate_id" name="directorate_id" class="form-input" x-model="dir" @change="dept = ''">
                        <option value="">None (e.g. Office of the EC)</option>
                        @foreach($directorates as $d)<option value="{{ $d->id }}">{{ $d->name }} ({{ $d->abbreviation }})</option>@endforeach
                    </select>
                    @error('directorate_id')<p class="form-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="department_id" class="form-label">Unit / Area Revenue Office</label>
                    <select id="department_id" name="department_id" class="form-input" x-model="dept" :disabled="!dir">
                        <option value="">None</option>
                        <template x-for="d in units" :key="d.id">
                            <option :value="d.id" x-text="d.name" :selected="$str(d.id) === dept"></option>
                        </template>
                    </select>
                    @error('department_id')<p class="form-error">{{ $message }}</p>@enderror
                </div>
            </div>
        </div>
        <p class="rounded-md border border-gold-300 bg-gold-50 px-4 py-3 text-sm text-gold-900">This account is not linked to an HR record. Link it from the user's page once HR has registered them; HR's details then apply.</p>
        @endif

        <div class="card">
            <div class="card-header"><h2 class="font-semibold">Functional roles and access</h2></div>
            <div class="card-body space-y-4">
                <fieldset>
                    <legend class="form-label">Roles</legend>
                    <div class="mt-2 grid grid-cols-1 gap-2 sm:grid-cols-2">
                        @foreach($roles as $value => $label)
                            <label class="flex items-center gap-2 text-sm">
                                <input type="checkbox" name="roles[]" value="{{ $value }}" class="rounded border-gray-300 text-brand-700 focus:ring-brand-600" @checked(in_array($value, old('roles', $userRoles)))>
                                {{ $label }}
                            </label>
                        @endforeach
                    </div>
                    @error('roles')<p class="form-error">{{ $message }}</p>@enderror
                </fieldset>
                <div>
                    <label for="pa_to_id" class="form-label">P.A. to</label>
                    <select id="pa_to_id" name="pa_to_id" class="form-input">
                        <option value="">Not a P.A.</option>
                        @foreach($principals as $p)
                            <option value="{{ $p->id }}" @selected((string) old('pa_to_id', $user->pa_to_id) === (string) $p->id)>{{ $p->name }} — {{ $p->designation ?: $p->rank->label() }}</option>
                        @endforeach
                    </select>
                    <p class="form-help">A P.A. to the Executive Chairman or an Executive Director logs and dispatches that office's letters and keeps its files. An ED's office covers the departments of their Directorate.</p>
                    @error('pa_to_id')<p class="form-error">{{ $message }}</p>@enderror
                </div>
                <x-form.checkbox name="audit_confidential" label="May audit confidential documents" :checked="$canAuditConfidential"
                                 help="Special permission. Without it, nobody outside a confidential memo's trail (except the EC) can open it, administrators included." />
                <x-form.checkbox name="email_notifications" label="Send email notifications" :checked="$user->email_notifications" />
                <x-form.checkbox name="is_active" label="Account active (can sign in)" :checked="$user->is_active" />
                @error('is_active')<p class="form-error">{{ $message }}</p>@enderror
            </div>
        </div>

        @unless($editing)
            <p class="text-sm text-gray-600">A temporary password will be generated and shown once on the next screen. The user must change it at first sign-in.</p>
        @endunless

        <div class="flex gap-2">
            <button class="btn-primary">{{ $editing ? 'Save changes' : 'Create login' }}</button>
            <a href="{{ $editing ? route('admin.users.show', $user) : route('admin.accounts.index') }}" class="btn-secondary">Cancel</a>
        </div>
    </form>
</x-app-layout>
