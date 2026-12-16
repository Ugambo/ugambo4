<x-guest-layout>
    <h2 class="mb-1 text-lg font-semibold text-gray-900">Choose your own password</h2>
    <p class="mb-4 text-sm text-gray-600">
        Welcome, {{ auth()->user()->name }}. You signed in with a temporary password.
        Please replace it before you continue.
    </p>

    <form method="POST" action="{{ route('password.force.update') }}" class="space-y-4">
        @csrf
        @method('PUT')

        <div>
            <x-input-label for="current_password" value="Temporary password" />
            <x-text-input id="current_password" name="current_password" type="password" class="mt-1 block w-full" required autocomplete="current-password" />
            <x-input-error :messages="$errors->get('current_password')" class="mt-2" />
        </div>

        <div>
            <x-input-label for="password" value="New password" />
            <x-text-input id="password" name="password" type="password" class="mt-1 block w-full" required autocomplete="new-password" />
            <p class="form-help">At least {{ \App\Support\Password::minLength() }} characters, with upper and lower case letters and a number.</p>
            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        <div>
            <x-input-label for="password_confirmation" value="Confirm new password" />
            <x-text-input id="password_confirmation" name="password_confirmation" type="password" class="mt-1 block w-full" required autocomplete="new-password" />
        </div>

        <div class="flex items-center justify-between pt-1">
            <button type="submit" form="logout-form" class="text-sm text-gray-600 underline hover:text-gray-900">Sign out</button>
            <x-primary-button>Save and continue</x-primary-button>
        </div>
    </form>
    <form id="logout-form" method="POST" action="{{ route('logout') }}">@csrf</form>
</x-guest-layout>
