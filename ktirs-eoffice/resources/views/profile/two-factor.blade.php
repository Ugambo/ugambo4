<x-app-layout title="Two-step sign-in">
    <x-slot name="header">Two-step sign-in</x-slot>

    <div class="mx-auto max-w-3xl space-y-6">
        <p class="text-sm"><a href="{{ route('profile.edit') }}" class="text-brand-700 underline hover:text-brand-900">← My profile</a></p>

        @if ($codes)
            <div class="card border-2 border-gold-400" x-data>
                <div class="card-header flex items-center justify-between gap-3">
                    <h2 class="font-semibold">Your recovery codes</h2>
                    <button type="button" class="btn-secondary btn-sm print:hidden" x-on:click="window.print()">Print</button>
                </div>
                <div class="card-body space-y-3 text-sm">
                    <p>If you lose your phone, each of these codes lets you sign in <strong>once</strong>. Print them or write them down and keep them somewhere safe, away from your phone. <strong>They will not be shown again.</strong></p>
                    <ul class="grid grid-cols-2 gap-2 font-mono text-base sm:grid-cols-4">
                        @foreach ($codes as $c)
                            <li class="rounded border border-gray-200 bg-gray-50 px-2 py-1 text-center">{{ \App\Support\TwoFactor::display($c) }}</li>
                        @endforeach
                    </ul>
                    <p class="text-xs text-gray-500">{{ $user->name }} · {{ $user->staff_id }} · made {{ now()->format('j M Y, H:i') }}</p>
                </div>
            </div>
        @endif

        @if ($on)
            <div class="card">
                <div class="card-header flex items-center justify-between gap-3">
                    <h2 class="font-semibold">Two-step sign-in is on</h2>
                    <span class="rounded-full bg-brand-100 px-2 py-0.5 text-xs font-medium text-brand-800">On since {{ $user->two_factor_confirmed_at->format('j M Y') }}</span>
                </div>
                <div class="card-body space-y-4 text-sm">
                    <p>When you sign in, after your password you type the 6-digit code from the authenticator app on your phone.</p>
                    <p>Recovery codes left: <strong class="{{ $codesLeft <= 2 ? 'text-red-700' : '' }}">{{ $codesLeft }}</strong> of {{ \App\Support\TwoFactor::RECOVERY_CODES }}.</p>
                    <div class="flex flex-wrap gap-3">
                        <form method="POST" action="{{ route('profile.two-factor.codes') }}">
                            @csrf
                            <button class="btn-secondary btn-sm">Make new recovery codes</button>
                        </form>
                        <form method="POST" action="{{ route('profile.two-factor.destroy') }}"
                              onsubmit="return confirm('{{ $required ? 'Set up two-step sign-in again on a new phone? The app on your old phone will stop working.' : 'Turn off two-step sign-in?' }}')">
                            @csrf
                            @method('DELETE')
                            <button class="btn-secondary btn-sm">{{ $required ? 'Move to a new phone' : 'Turn off' }}</button>
                        </form>
                    </div>
                    <p class="text-xs text-gray-500">You will be asked for your password first.@if ($required) Two-step sign-in is required for your post, so it cannot be turned off.@endif</p>
                </div>
            </div>
        @else
            <div class="card">
                <div class="card-header"><h2 class="font-semibold">Set up two-step sign-in</h2></div>
                <div class="card-body space-y-5 text-sm">
                    @if ($required)
                        <p class="rounded-md border border-gold-400 bg-gold-50 px-3 py-2 text-gold-900">Your post requires two-step sign-in. You can use the e-Office once it is set up.</p>
                    @elseif ($expected)
                        <p class="rounded-md border border-gray-200 bg-gray-50 px-3 py-2">Two-step sign-in will be required for your post on the live system. You can set it up now.</p>
                    @else
                        <p>Two-step sign-in protects your account even if someone learns your password: signing in also needs a code from your phone.</p>
                    @endif

                    <ol class="list-decimal space-y-4 pl-5">
                        <li>
                            <p>Install an authenticator app on your phone, such as <strong>Google Authenticator</strong>, <strong>Microsoft Authenticator</strong> or <strong>Authy</strong> (free from the app store).</p>
                        </li>
                        <li>
                            <p>In the app, add an account and scan this code:</p>
                            <div class="mt-2 flex flex-wrap items-center gap-4">
                                <img src="{{ $qr }}" alt="QR code for the authenticator app" class="h-48 w-48 rounded border border-gray-200" width="192" height="192">
                                <div class="text-xs text-gray-600">
                                    <p>Cannot scan? Type this key instead (time-based):</p>
                                    <p class="mt-1 select-all break-all font-mono text-sm text-gray-900">{{ $secret }}</p>
                                </div>
                            </div>
                        </li>
                        <li>
                            <p>Type the 6-digit code the app now shows:</p>
                            <form method="POST" action="{{ route('profile.two-factor.store') }}" class="mt-2 flex flex-wrap items-start gap-3">
                                @csrf
                                <div>
                                    <input name="code" type="text" inputmode="numeric" pattern="[0-9 ]*" maxlength="7" autocomplete="one-time-code" required
                                           class="form-input w-40 text-center font-mono text-lg tracking-widest" aria-label="Code from the app">
                                    <x-input-error :messages="$errors->get('code')" class="mt-2" />
                                </div>
                                <button class="btn-primary">Turn on</button>
                            </form>
                        </li>
                    </ol>
                    <p class="text-xs text-gray-500">The code changes every 30 seconds. If it is refused, check that the date and time on your phone are set automatically.</p>
                </div>
            </div>
        @endif
    </div>
</x-app-layout>
