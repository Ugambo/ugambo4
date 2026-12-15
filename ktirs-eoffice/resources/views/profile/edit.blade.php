<x-app-layout title="My profile">
    <x-slot name="header">My profile</x-slot>

    <div class="mx-auto max-w-4xl space-y-6">
        <div class="card">
            <div class="card-header"><h2 class="font-semibold">Official details</h2></div>
            <dl class="card-body grid grid-cols-1 gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
                <div><dt class="text-gray-500">Name</dt><dd class="font-medium">{{ $user->name }}</dd></div>
                <div><dt class="text-gray-500">Staff ID</dt><dd class="font-medium">{{ $user->staff_id }}</dd></div>
                <div><dt class="text-gray-500">Email</dt><dd class="font-medium">{{ $user->email }}</dd></div>
                <div><dt class="text-gray-500">Rank</dt><dd class="font-medium">{{ $user->rank->label() }}</dd></div>
                <div><dt class="text-gray-500">Designation</dt><dd class="font-medium">{{ $user->designation ?: '—' }}</dd></div>
                <div><dt class="text-gray-500">Department / Unit</dt><dd class="font-medium">{{ $user->directorate?->name ?? '—' }}{{ $user->department ? ' / '.$user->department->name : '' }}</dd></div>
                @if($user->roles->isNotEmpty())
                    <div><dt class="text-gray-500">Functional roles</dt><dd class="font-medium">{{ $user->roles->map(fn ($r) => \App\Support\Roles::label($r->name))->join(', ') }}</dd></div>
                @endif
            </dl>
            <p class="border-t border-gray-100 px-4 py-2 text-xs text-gray-500">To correct these details, contact ICT (Super Admin).</p>
        </div>

        <div class="card">
            <div class="card-header"><h2 class="font-semibold">Contact and notifications</h2></div>
            <form method="POST" action="{{ route('profile.update') }}" class="card-body space-y-4">
                @csrf
                @method('PATCH')
                <div class="max-w-sm">
                    <label for="phone" class="form-label">Phone number</label>
                    <input id="phone" name="phone" type="tel" class="form-input" value="{{ old('phone', $user->phone) }}" autocomplete="tel">
                    <x-input-error :messages="$errors->get('phone')" class="mt-2" />
                </div>
                <label class="flex items-start gap-2 text-sm">
                    <input type="hidden" name="email_notifications" value="0">
                    <input type="checkbox" name="email_notifications" value="1" class="mt-0.5 rounded border-gray-300 text-brand-700 focus:ring-brand-600" @checked(old('email_notifications', $user->email_notifications))>
                    <span>Also send me notifications by email<span class="block text-xs text-gray-500">In-app notifications are always on.</span></span>
                </label>
                <label class="flex items-start gap-2 text-sm">
                    <input type="hidden" name="sms_alerts" value="0">
                    <input type="checkbox" name="sms_alerts" value="1" class="mt-0.5 rounded border-gray-300 text-brand-700 focus:ring-brand-600" @checked(old('sms_alerts', $user->sms_alerts))>
                    <span>Text me (SMS) for what cannot wait<span class="block text-xs text-gray-500">Urgent and very urgent documents arriving in your inbox, a visitor waiting to see you, and serious security incidents. Sent to the phone number above.</span></span>
                </label>
                <div class="flex items-center gap-3">
                    <button class="btn-primary">Save</button>
                </div>
            </form>
        </div>

        <div class="card">
            <div class="card-body max-w-xl">
                @include('profile.partials.update-password-form')
            </div>
        </div>

        <div class="card">
            <div class="card-header flex items-center justify-between gap-3">
                <h2 class="font-semibold">Two-step sign-in</h2>
                @if (\App\Support\TwoFactor::isOn($user))
                    <span class="rounded-full bg-brand-100 px-2 py-0.5 text-xs font-medium text-brand-800">On</span>
                @else
                    <span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-600">Off</span>
                @endif
            </div>
            <div class="card-body flex flex-wrap items-center justify-between gap-3 text-sm">
                <p class="max-w-xl text-gray-600">After your password, a 6-digit code from an authenticator app on your phone.@if (\App\Support\TwoFactor::isExpectedOf($user)) Required for your post on the live system.@endif</p>
                <a href="{{ route('profile.two-factor') }}" class="btn-secondary btn-sm">{{ \App\Support\TwoFactor::isOn($user) ? 'Manage' : 'Set up' }}</a>
            </div>
        </div>

        @include('profile.partials.signature')
    </div>
</x-app-layout>
