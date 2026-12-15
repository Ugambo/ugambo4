@php
    $editing = $staff->exists;
    $deptMap = $directorates->mapWithKeys(fn ($d) => [$d->id => $d->departments->map(fn ($dp) => ['id' => $dp->id, 'name' => $dp->name])->values()]);
    $date = fn ($field) => $staff->{$field}?->toDateString();
@endphp
<x-app-layout :title="$editing ? 'Edit '.$staff->displayName() : 'Register staff'">
    <x-slot name="header">{{ $editing ? 'Edit record: '.$staff->formalName() : 'Register a staff member' }}</x-slot>

    <form method="POST" enctype="multipart/form-data" action="{{ $editing ? route('hr.staff.update', $staff) : route('hr.staff.store') }}" class="mx-auto max-w-4xl space-y-6"
          x-data="unitChooser(@jsv((string) old('directorate_id', $staff->directorate_id)), @jsv((string) old('department_id', $staff->department_id)), @jsv((object) collect($deptMap)->all()))">
        @csrf
        @if($editing) @method('PUT') @endif

        <div class="card">
            <div class="card-header"><h2 class="font-semibold">Identity</h2></div>
            <div class="card-body space-y-4">
                <div class="flex flex-wrap items-center gap-4">
                    @if($editing)<x-hr.avatar :staff="$staff" size="h-20 w-20 text-xl" />@endif
                    <div>
                        <label for="photo" class="form-label">Passport photograph</label>
                        <input id="photo" name="photo" type="file" accept="image/jpeg,image/png" class="mt-1 block text-sm">
                        <p class="form-help">JPG or PNG, up to 3 MB. It is resized and cleaned on upload.</p>
                        @error('photo')<p class="form-error">{{ $message }}</p>@enderror
                        @if($editing && $staff->photo_path)
                            <label class="mt-2 flex items-center gap-2 text-xs"><input type="checkbox" name="remove_photo" value="1" class="rounded border-gray-300"> Remove the current photo</label>
                        @endif
                    </div>
                </div>
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-4">
                    <x-form.input name="file_number" label="File number / staff ID" :value="$staff->file_number" required class="sm:col-span-2" help="Also the staff ID used to sign in." />
                    <x-form.input name="title" label="Title" :value="$staff->title" placeholder="Mal., Hajiya, Dr." />
                    <x-form.select name="gender" label="Gender" :options="['male' => 'Male', 'female' => 'Female']" :value="$staff->gender" placeholder="—" required />
                    <x-form.input name="surname" label="Surname" :value="$staff->surname" required class="sm:col-span-2" />
                    <x-form.input name="first_name" label="First name" :value="$staff->first_name" required />
                    <x-form.input name="other_names" label="Other names" :value="$staff->other_names" />
                    <x-form.input name="phone" label="Phone" type="tel" :value="$staff->phone" class="sm:col-span-2" />
                    <x-form.input name="email" label="Email" type="email" :value="$staff->email" class="sm:col-span-2" help="Official or personal; ICT may use it as the login email." />
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h2 class="font-semibold">Personal details</h2><span class="text-xs text-gray-500">Seen only by HR and the staff member</span></div>
            <div class="card-body grid grid-cols-1 gap-4 sm:grid-cols-4">
                <x-form.input name="date_of_birth" label="Date of birth" type="date" :value="$date('date_of_birth')" />
                <x-form.select name="marital_status" label="Marital status" :options="$marital" :value="$staff->marital_status" placeholder="—" />
                <x-form.select name="blood_group" label="Blood group" :options="$bloodGroups" :value="$staff->blood_group" placeholder="—" help="Printed on the ID card" />
                <x-form.input name="nin" label="NIN" :value="$staff->nin" inputmode="numeric" maxlength="11" />
                <x-form.input name="alt_phone" label="Other phone" type="tel" :value="$staff->alt_phone" />
                <x-form.input name="nationality" label="Nationality" :value="$staff->nationality" />
                <div>
                    <label for="state_of_origin" class="form-label">State of origin</label>
                    <input id="state_of_origin" name="state_of_origin" list="states" value="{{ old('state_of_origin', $staff->state_of_origin) }}" class="form-input">
                    <datalist id="states">@foreach($states as $s)<option value="{{ $s }}">@endforeach</datalist>
                    @error('state_of_origin')<p class="form-error">{{ $message }}</p>@enderror
                </div>
                <x-form.input name="lga" label="LGA" :value="$staff->lga" class="sm:col-span-2" />
                <div class="sm:col-span-4">
                    <label for="residential_address" class="form-label">Residential address</label>
                    <textarea id="residential_address" name="residential_address" rows="2" class="form-input" maxlength="500">{{ old('residential_address', $staff->residential_address) }}</textarea>
                    @error('residential_address')<p class="form-error">{{ $message }}</p>@enderror
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h2 class="font-semibold">Employment</h2></div>
            <div class="card-body grid grid-cols-1 gap-4 sm:grid-cols-4">
                <x-form.select name="employment_type" label="Type of employment" :options="$employmentTypes" :value="$staff->employment_type" required class="sm:col-span-2" />
                <x-form.input name="cadre" label="Cadre" :value="$staff->cadre" placeholder="e.g. Revenue, Accounts, Admin" class="sm:col-span-2" />
                <x-form.input name="grade_level" label="Grade level" type="number" min="1" max="17" :value="$staff->grade_level" />
                <x-form.input name="step" label="Step" type="number" min="1" max="15" :value="$staff->step" />
                <x-form.select name="rank" label="Rank in the e-Office" :options="$ranks" :value="$staff->rank" required class="sm:col-span-2"
                               help="Decides routing and approval rights (Director and above approve)." />
                <x-form.input name="designation" label="Designation" :value="$staff->designation" placeholder="e.g. Senior Revenue Officer" class="sm:col-span-4" />
                <x-form.input name="date_of_first_appointment" label="First appointment" type="date" :value="$date('date_of_first_appointment')" class="sm:col-span-2" />
                <x-form.input name="date_of_present_appointment" label="Present appointment / last promotion" type="date" :value="$date('date_of_present_appointment')" class="sm:col-span-2" />
                <x-form.input name="date_of_confirmation" label="Confirmation of appointment" type="date" :value="$date('date_of_confirmation')" class="sm:col-span-2" />
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h2 class="font-semibold">Posting</h2></div>
            <div class="card-body">
                @if($editing)
                    <p class="text-sm">Currently: <strong>{{ $staff->unitLabel() }}</strong>@if($staff->date_posted_to_current) since {{ $staff->date_posted_to_current->format('j M Y') }}@endif.</p>
                    <p class="form-help">To move this officer, use <a href="{{ route('hr.staff.show', $staff) }}#history" class="text-brand-700 underline">Post / redeploy</a> on their record, so the posting and any handover are recorded.</p>
                @else
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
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
                @endif
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h2 class="font-semibold">Pension and salary account</h2><span class="text-xs text-gray-500">Seen only by HR and the staff member</span></div>
            <div class="card-body grid grid-cols-1 gap-4 sm:grid-cols-2">
                <x-form.input name="pfa_name" label="Pension fund administrator (PFA)" :value="$staff->pfa_name" />
                <x-form.input name="rsa_pin" label="RSA PIN" :value="$staff->rsa_pin" placeholder="PEN…" />
                <x-form.input name="bank_name" label="Bank" :value="$staff->bank_name" />
                <x-form.input name="bank_account_number" label="Account number (NUBAN)" :value="$staff->bank_account_number" inputmode="numeric" maxlength="10" />
            </div>
        </div>

        <div class="flex gap-2">
            <button class="btn-primary">{{ $editing ? 'Save changes' : 'Register staff member' }}</button>
            <a href="{{ $editing ? route('hr.staff.show', $staff) : route('hr.staff.index') }}" class="btn-secondary">Cancel</a>
        </div>
    </form>
</x-app-layout>
