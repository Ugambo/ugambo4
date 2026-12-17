@php
    $orgName = \App\Models\Setting::get('org_name');
    $orgShort = \App\Models\Setting::get('org_short_name');
    $state = \App\Models\Setting::get('state_name') ?: 'Katsina State Government';
    $loginBg = (bool) \App\Models\Setting::get('login_background_path');
    $landing = (bool) (int) \App\Models\Setting::get('landing_enabled', '1');
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $orgShort }} e-Office</title>
    <link rel="icon" type="image/png" href="{{ route('branding.logo') }}">
    @include('partials.app-install-head')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="font-sans text-gray-900 antialiased">
<div class="flex min-h-screen">
    {{-- Left: the Service, as on the earlier KTIRS-DAS sign-in page --}}
    <section class="relative hidden w-1/2 flex-col justify-center overflow-hidden bg-gradient-to-br from-brand-700 via-brand-800 to-brand-950 px-12 py-10 text-white lg:flex xl:px-16">
        @if($loginBg)
            <img src="{{ route('branding.login-background') }}" alt="" aria-hidden="true" class="pointer-events-none absolute inset-0 h-full w-full object-cover opacity-25 mix-blend-luminosity">
        @endif
        <div aria-hidden="true" class="pointer-events-none absolute -right-24 -top-28 h-96 w-96 rounded-full bg-white/5"></div>
        <div aria-hidden="true" class="pointer-events-none absolute -bottom-40 right-10 h-[28rem] w-[28rem] rounded-full bg-gold-400/10"></div>
        <div class="relative max-w-lg">
            <img src="{{ route('branding.logo') }}" alt="" class="h-20 w-20 rounded-xl bg-white object-contain p-1.5 shadow-lg">
            <h1 class="mt-6 text-3xl font-bold leading-tight tracking-tight">{{ $orgName }}</h1>
            <p class="mt-2 font-medium text-brand-100">e-Office · Paperless Office System</p>
            <p class="mt-5 leading-relaxed text-brand-100/90">A secure, paperless office for memos, letters, files, approvals and staff records, with every action recorded.</p>
            <ul class="mt-6 divide-y divide-white/10 border-y border-white/10 text-sm">
                @foreach(['Role-based access, every action recorded', 'Memos, minutes and approvals on file', 'Signed documents with a QR check', 'Verifiable staff identity cards'] as $point)
                    <li class="flex items-center gap-3 py-2.5"><x-icon name="check" class="h-4 w-4 text-gold-300" /> {{ $point }}</li>
                @endforeach
            </ul>
            <p class="mt-8 text-[11px] uppercase tracking-[0.2em] text-brand-200">{{ $state }} <span class="mx-3 text-brand-400">·</span> Secured access portal</p>
        </div>
    </section>

    {{-- Right: the form --}}
    <section class="flex w-full flex-col items-center justify-center bg-white px-4 py-10 lg:w-1/2">
        <div class="w-full max-w-sm">
            <div class="mb-6 flex flex-col items-center text-center">
                <img src="{{ route('branding.logo') }}" alt="{{ $orgShort }} logo" class="h-16 w-16 rounded-xl bg-white object-contain p-1 shadow ring-1 ring-gray-100">
                <p class="mt-3 text-xs font-semibold uppercase tracking-wider text-brand-700 lg:hidden">{{ $orgName }}</p>
            </div>

            {{ $slot }}

            <div class="mt-4 flex flex-col items-center text-center"><x-install-app class="inline-flex justify-center" /></div>

            <p class="mt-4 rounded-lg bg-gray-50 px-4 py-3 text-xs text-gray-600">For authorised {{ $orgShort }} staff only. Protected by session security, sign-in limits and a full audit log.</p>
        </div>
        @if($landing)
            <a href="{{ route('home') }}" class="mt-6 text-sm font-medium text-brand-700 hover:underline">← Back to the {{ $orgShort }} home page</a>
        @endif
        <p class="mt-8 px-4 text-center text-xs text-gray-400">© {{ now()->year }} {{ $orgName }} — {{ $state }}</p>
    </section>
</div>
</body>
</html>
