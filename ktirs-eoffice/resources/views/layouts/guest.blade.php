<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ \App\Models\Setting::get('org_short_name') }} e-Office</title>
    <link rel="icon" type="image/png" href="{{ route('branding.logo') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="font-sans text-gray-900 antialiased">
<div class="flex min-h-screen flex-col items-center justify-center bg-gradient-to-b from-brand-900 to-brand-700 px-4 py-8">
    <div class="mb-6 flex flex-col items-center text-center">
        <img src="{{ route('branding.logo') }}" alt="{{ \App\Models\Setting::get('org_short_name') }} logo" class="h-20 w-20 rounded-full bg-white object-contain p-1 shadow">
        <h1 class="mt-3 text-sm font-bold uppercase tracking-wider text-white">{{ \App\Models\Setting::get('org_name') }}</h1>
        <p class="text-sm text-gold-300">e-Office · Paperless Office System</p>
    </div>

    <div class="w-full max-w-md rounded-lg bg-white px-6 py-6 shadow-xl">
        {{ $slot }}
    </div>

    <p class="mt-6 text-center text-xs text-brand-200">For authorised {{ \App\Models\Setting::get('org_short_name') }} staff only. All activity is logged.</p>
</div>
</body>
</html>
