<x-guest-layout>
    <h2 class="text-center text-2xl font-bold tracking-tight text-brand-900">Staff sign in</h2>
    <p class="mb-6 text-center text-sm text-gray-500">Use your official email address or staff ID.</p>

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

        <div class="text-right">
            <a class="text-sm text-brand-700 underline hover:text-brand-900" href="{{ route('password.request') }}">Forgot your password?</a>
        </div>
        <x-primary-button class="w-full justify-center py-2.5">Sign in</x-primary-button>
    </form>
</x-guest-layout>
