<x-guest-layout>
    <h2 class="mb-1 text-lg font-semibold text-gray-900">Sign in</h2>
    <p class="mb-4 text-sm text-gray-500">Use your official email address or staff ID.</p>

    <x-auth-session-status class="mb-4" :status="session('status')" />

    <form method="POST" action="{{ route('login') }}" class="space-y-4">
        @csrf

        <div>
            <x-input-label for="login" value="Email or staff ID" />
            <x-text-input id="login" class="mt-1 block w-full" type="text" name="login" :value="old('login')" required autofocus autocomplete="username" autocapitalize="none" spellcheck="false" />
            <x-input-error :messages="$errors->get('login')" class="mt-2" />
        </div>

        <div>
            <x-input-label for="password" value="Password" />
            <x-text-input id="password" class="mt-1 block w-full" type="password" name="password" required autocomplete="current-password" />
            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        <div class="flex items-center justify-between gap-3 pt-1">
            <a class="text-sm text-brand-700 underline hover:text-brand-900" href="{{ route('password.request') }}">Forgot your password?</a>
            <x-primary-button>Sign in</x-primary-button>
        </div>
    </form>
</x-guest-layout>
