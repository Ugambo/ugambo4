<x-guest-layout>
    <div x-data="{ recovery: {{ $errors->has('recovery_code') ? 'true' : 'false' }} }">
        <h2 class="mb-1 text-lg font-semibold text-gray-900">Two-step sign-in</h2>

        <div x-show="! recovery">
            <p class="mb-4 text-sm text-gray-500">Open the authenticator app on your phone and type the 6-digit code shown for KTIRS e-Office.</p>
            <form method="POST" action="{{ route('two-factor.challenge') }}" class="space-y-4">
                @csrf
                <div>
                    <x-input-label for="code" value="Code" />
                    <x-text-input id="code" class="mt-1 block w-full text-center font-mono text-lg tracking-[0.4em]" type="text" name="code" inputmode="numeric" pattern="[0-9 ]*" maxlength="7" autocomplete="one-time-code" required autofocus />
                    <x-input-error :messages="$errors->get('code')" class="mt-2" />
                </div>
                <div class="flex items-center justify-between gap-3 pt-1">
                    <button type="button" class="text-sm text-brand-700 underline hover:text-brand-900" x-on:click="recovery = true; $nextTick(() => $refs.rc.focus())">Lost your phone? Use a recovery code</button>
                    <x-primary-button>Continue</x-primary-button>
                </div>
            </form>
        </div>

        <div x-show="recovery" x-cloak>
            <p class="mb-4 text-sm text-gray-500">Type one of the recovery codes you were given when you set up two-step sign-in. Each code works once.</p>
            <form method="POST" action="{{ route('two-factor.challenge') }}" class="space-y-4">
                @csrf
                <div>
                    <x-input-label for="recovery_code" value="Recovery code" />
                    <x-text-input id="recovery_code" x-ref="rc" class="mt-1 block w-full font-mono uppercase" type="text" name="recovery_code" autocomplete="off" autocapitalize="characters" spellcheck="false" placeholder="XXXXX-XXXXX" />
                    <x-input-error :messages="$errors->get('recovery_code')" class="mt-2" />
                </div>
                <div class="flex items-center justify-between gap-3 pt-1">
                    <button type="button" class="text-sm text-brand-700 underline hover:text-brand-900" x-on:click="recovery = false">Use the app code</button>
                    <x-primary-button>Continue</x-primary-button>
                </div>
            </form>
            <p class="mt-4 text-xs text-gray-500">No recovery codes either? Ask ICT (Super Admin) to reset your two-step sign-in.</p>
        </div>

        <form method="POST" action="{{ route('two-factor.cancel') }}" class="mt-6 border-t border-gray-100 pt-3 text-center">
            @csrf
            <button class="text-xs text-gray-500 underline hover:text-gray-700">Not you? Start again</button>
        </form>
    </div>
</x-guest-layout>
