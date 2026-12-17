@php
    $initials = fn (?string $name) => collect(preg_split('/\s+/', trim((string) $name)))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('');
    $stateShort = trim(str_replace(' Government', '', $state));
    $nav = ['#about' => 'About'];
    if ($governor || $chairman || $directors->isNotEmpty()) { $nav['#leadership'] = 'Leadership'; }
    if ($structure->isNotEmpty()) { $nav['#structure'] = 'Directorates'; }
    $nav['#services'] = 'Online Services';
    if ($taxAssistance) { $nav['#assistance'] = 'Tax Assistance'; }
    $nav['#contact'] = 'Contact';
    $capabilities = [
        ['envelope', 'Memos and approvals', 'Internal memos, minutes and approvals routed through each office, with every step on record.'],
        ['inbox', 'Registry and correspondence', 'Incoming and outgoing letters registered, assigned, answered and dispatched on time.'],
        ['folder', 'Files and records', 'Every document in a file, with file movements, retention and full-text search.'],
        ['users', 'Staff and HR', 'Staff records, postings, leave, confirmation, training and discipline.'],
        ['clock', 'Attendance', 'Daily attendance from fingerprint clocks at the head office and area offices.'],
        ['megaphone', 'Directives and tasks', 'Directives from management with deadlines, progress and completion evidence.'],
        ['id-card', 'Staff identity cards', 'Printed ID cards that anyone can check by scanning the QR code.'],
        ['banknotes', 'Finance, stores and procurement', 'Budgets, payment vouchers, stores, assets and purchases with approvals.'],
        ['chart', 'Reports', 'Revenue, HR and operational reports for each office and for management.'],
    ];
    $security = [
        'Each member of staff sees only what their office and role allow',
        'Two-step sign-in for senior officers, and limits on wrong passwords',
        'Signed documents carry a QR code that anyone can check',
        'Every action is recorded in an audit log',
        'Encrypted backups every night',
    ];
@endphp
<!DOCTYPE html>
<html lang="en" class="scroll-smooth">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $orgName }} — {{ $orgShort }} e-Office</title>
    <meta name="description" content="{{ $heroSubtitle ?: $orgName }}">
    <link rel="icon" type="image/png" href="{{ route('branding.logo') }}">
    @include('partials.app-install-head')
    @vite(['resources/css/app.css', 'resources/js/landing.js'])
</head>
<body class="bg-white font-sans text-gray-800 antialiased">
<a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:left-2 focus:top-2 focus:z-50 focus:rounded focus:bg-white focus:px-3 focus:py-2">Skip to content</a>

{{-- Government strip --}}
<div class="bg-brand-950 text-[11px] uppercase tracking-[0.18em] text-brand-100">
    <div class="mx-auto flex max-w-7xl items-center justify-between gap-4 px-4 py-1.5 sm:px-6">
        <span>{{ $state }} — Official Portal</span>
        <span class="hidden items-center gap-1.5 sm:flex"><x-icon name="lock" class="h-3.5 w-3.5 text-gold-300" /> Secure Government Service</span>
    </div>
</div>

{{-- Header --}}
<header id="top" data-landing-header class="sticky top-0 z-40 border-b border-gray-100 bg-white/95 backdrop-blur transition-shadow">
    <div class="mx-auto flex max-w-7xl items-center justify-between gap-4 px-4 py-3 sm:px-6">
        <a href="#top" class="flex min-w-0 items-center gap-3">
            @if($hasGovLogo)
                <img src="{{ route('branding.government-logo') }}" alt="{{ $state }} logo" class="h-11 w-11 shrink-0 object-contain">
            @endif
            <img src="{{ route('branding.logo') }}" alt="{{ $orgShort }} logo" class="h-11 w-11 shrink-0 object-contain">
            <span class="min-w-0">
                <span class="block truncate text-sm font-bold leading-tight text-brand-900 sm:text-base">{{ $orgName }}</span>
                <span class="block truncate text-xs text-gray-500">{{ $orgShort }} e-Office · {{ $state }}</span>
            </span>
        </a>
        <nav id="landing-nav" data-landing-nav aria-label="Main" class="absolute inset-x-0 top-full hidden border-b border-gray-100 bg-white px-4 pb-4 shadow-lg lg:static lg:block lg:border-0 lg:p-0 lg:shadow-none">
            <ul class="flex flex-col gap-1 lg:flex-row lg:items-center lg:gap-1">
                @foreach($nav as $href => $label)
                    <li><a href="{{ $href }}" class="block rounded-md px-3 py-2 text-sm font-medium text-gray-700 hover:bg-brand-50 hover:text-brand-800">{{ $label }}</a></li>
                @endforeach
            </ul>
        </nav>
        <div class="flex shrink-0 items-center gap-2">
            @auth
                <a href="{{ route('dashboard') }}" class="btn-primary"><x-icon name="home" class="h-4 w-4" /> My dashboard</a>
            @else
                <a href="{{ route('login') }}" class="btn-primary"><x-icon name="lock" class="h-4 w-4" /> Staff login</a>
            @endauth
            <button type="button" data-landing-toggle aria-controls="landing-nav" aria-expanded="false" aria-label="Open navigation menu" class="rounded-md p-2 text-brand-900 hover:bg-brand-50 lg:hidden">
                <x-icon name="menu" class="h-6 w-6" />
            </button>
        </div>
    </div>
</header>

<main id="main">
    {{-- Hero --}}
    <section class="relative overflow-hidden bg-gradient-to-br from-brand-800 via-brand-900 to-brand-950 text-white">
        @if($hasHero)
            <img src="{{ route('branding.hero') }}" alt="" aria-hidden="true" class="absolute inset-0 h-full w-full object-cover">
            <div aria-hidden="true" class="absolute inset-0 bg-gradient-to-r from-brand-950/95 via-brand-950/80 to-brand-900/40"></div>
        @else
            <div aria-hidden="true" class="pointer-events-none absolute -right-32 -top-32 h-[30rem] w-[30rem] rounded-full bg-white/5"></div>
            <div aria-hidden="true" class="pointer-events-none absolute -bottom-48 right-24 h-[34rem] w-[34rem] rounded-full bg-gold-400/10"></div>
        @endif
        <div class="relative mx-auto max-w-7xl px-4 py-20 sm:px-6 lg:py-28">
            <div class="max-w-3xl">
                <span class="inline-flex items-center gap-2 rounded-full border border-white/20 bg-white/10 px-3 py-1 text-xs font-semibold uppercase tracking-wider text-gold-200">
                    <x-icon name="shield" class="h-3.5 w-3.5" /> {{ $stateShort }} · Official Revenue Service
                </span>
                <h1 class="mt-6 text-4xl font-extrabold leading-tight tracking-tight sm:text-5xl">{{ $heroTitle }}</h1>
                @if($heroSubtitle)<p class="mt-3 text-lg font-semibold text-gold-300 sm:text-xl">{{ $heroSubtitle }}</p>@endif
                @if($heroText)<p class="mt-5 max-w-2xl text-base leading-relaxed text-brand-100 sm:text-lg">{{ $heroText }}</p>@endif
                <div class="mt-8 flex flex-wrap gap-3">
                    @auth
                        <a href="{{ route('dashboard') }}" class="btn bg-gold-400 px-5 py-2.5 text-brand-950 hover:bg-gold-300 focus:ring-gold-300"><x-icon name="home" class="h-4 w-4" /> Go to my dashboard</a>
                    @else
                        <a href="{{ route('login') }}" class="btn bg-gold-400 px-5 py-2.5 text-brand-950 hover:bg-gold-300 focus:ring-gold-300"><x-icon name="lock" class="h-4 w-4" /> Staff access</a>
                    @endauth
                    <a href="#services" class="btn border border-white/40 px-5 py-2.5 text-white hover:bg-white/10 focus:ring-white">Explore online services</a>
                </div>
                <ul class="mt-10 flex flex-wrap gap-x-6 gap-y-2 text-sm text-brand-100">
                    <li class="flex items-center gap-2"><x-icon name="check" class="h-4 w-4 text-gold-300" /> Official taxpayer portals</li>
                    <li class="flex items-center gap-2"><x-icon name="check" class="h-4 w-4 text-gold-300" /> Secure staff services</li>
                    <li class="flex items-center gap-2"><x-icon name="check" class="h-4 w-4 text-gold-300" /> Verified {{ $orgShort }} information</li>
                </ul>
            </div>
        </div>
    </section>

    {{-- Shortcuts --}}
    @php $shortcuts = $services->where('show_in_shortcuts', true); @endphp
    @if($shortcuts->isNotEmpty())
        <section aria-label="Go directly to" class="border-b border-gray-100 bg-brand-50">
            <div class="mx-auto flex max-w-7xl flex-col gap-3 px-4 py-4 sm:px-6 md:flex-row md:items-center">
                <span class="text-xs font-bold uppercase tracking-wider text-brand-800">Go directly to</span>
                <div class="flex flex-wrap gap-2">
                    @foreach($shortcuts as $s)
                        <a href="{{ $s->url }}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-2 rounded-full border border-brand-200 bg-white px-4 py-1.5 text-sm font-medium text-brand-800 hover:border-brand-400 hover:bg-brand-100">
                            <x-icon :name="$s->icon" class="h-4 w-4" /> {{ $s->name }} <x-icon name="external" class="h-3.5 w-3.5 text-brand-500" />
                        </a>
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    {{-- About --}}
    <section id="about" class="scroll-mt-20 py-20">
        <div class="mx-auto grid max-w-7xl gap-12 px-4 sm:px-6 lg:grid-cols-5">
            <div class="lg:col-span-3">
                <p class="text-xs font-bold uppercase tracking-wider text-gold-600">About us</p>
                <h2 class="mt-2 text-3xl font-bold tracking-tight text-brand-900">{{ $orgName }}</h2>
                <div class="mt-5 space-y-4 leading-relaxed text-gray-600">
                    @if($about)
                        @foreach(preg_split('/\R{2,}/', $about) as $para)<p>{{ $para }}</p>@endforeach
                    @else
                        <p>The {{ $orgName }} assesses, collects and accounts for the revenue of {{ $state }}. Its {{ $orgShort }} e-Office brings the Service's memos, letters, files, approvals and staff records onto one secure, paperless system.</p>
                    @endif
                </div>
                <ul class="mt-6 grid gap-3 sm:grid-cols-2">
                    @foreach(['Paperless memos, letters and files', 'Approvals routed through each office', 'Signed documents anyone can verify', 'Staff records and attendance in one place'] as $point)
                        <li class="flex items-start gap-2 text-sm text-gray-700"><x-icon name="check" class="mt-0.5 h-4 w-4 shrink-0 text-brand-600" /> {{ $point }}</li>
                    @endforeach
                </ul>
            </div>
            @if($structure->isNotEmpty())
                <aside class="rounded-2xl border border-brand-100 bg-brand-50/60 p-6 lg:col-span-2">
                    <h3 class="flex items-center gap-2 font-semibold text-brand-900"><x-icon name="building" class="h-5 w-5 text-brand-600" /> Organisational structure</h3>
                    <ul class="mt-4 space-y-3">
                        @foreach($structure as $ed)
                            <li class="flex items-start justify-between gap-3 rounded-lg bg-white px-4 py-3 shadow-sm ring-1 ring-brand-100">
                                <span class="text-sm font-medium text-gray-800">{{ $ed->name }}</span>
                                <span class="shrink-0 rounded-full bg-brand-100 px-2 py-0.5 text-xs font-semibold text-brand-800">{{ $ed->departments->count() }} {{ Str::plural('department', $ed->departments->count()) }}</span>
                            </li>
                        @endforeach
                        @if($areaOffices->isNotEmpty())
                            <li class="flex items-start justify-between gap-3 rounded-lg bg-white px-4 py-3 shadow-sm ring-1 ring-brand-100">
                                <span class="text-sm font-medium text-gray-800">Area revenue offices</span>
                                <span class="shrink-0 rounded-full bg-gold-100 px-2 py-0.5 text-xs font-semibold text-gold-800">{{ $areaOffices->count() }}</span>
                            </li>
                        @endif
                    </ul>
                </aside>
            @endif
        </div>
    </section>

    {{-- Leadership --}}
    @if($governor || $chairman || $directors->isNotEmpty())
        <section id="leadership" class="scroll-mt-20 bg-gray-50 py-20">
            <div class="mx-auto max-w-7xl space-y-16 px-4 sm:px-6">
                @if($governor)
                    <div>
                        <p class="text-center text-xs font-bold uppercase tracking-wider text-gold-600">{{ $state }}</p>
                        <h2 class="mt-2 text-center text-3xl font-bold tracking-tight text-brand-900">Government of {{ $stateShort }}</h2>
                        <div class="mx-auto mt-8 grid max-w-5xl items-center gap-8 rounded-2xl bg-white p-6 shadow-sm ring-1 ring-gray-200 md:grid-cols-3 md:p-8">
                            <div class="mx-auto w-full max-w-[220px]">
                                @if($governor->photo_path)
                                    <img src="{{ route('branding.leader', $governor->slot) }}" alt="{{ $governor->full_name }}" class="aspect-[4/5] w-full rounded-xl object-cover shadow">
                                @else
                                    <div class="flex aspect-[4/5] w-full items-center justify-center rounded-xl bg-brand-100 text-4xl font-bold text-brand-700">{{ $initials($governor->full_name) }}</div>
                                @endif
                            </div>
                            <div class="md:col-span-2">
                                <p class="text-sm font-semibold uppercase tracking-wide text-brand-700">{{ $governor->displayTitle() }}</p>
                                <h3 class="mt-1 text-2xl font-bold text-gray-900">{{ $governor->full_name }}</h3>
                                @if($governor->short_profile)<p class="mt-4 leading-relaxed text-gray-600">{{ $governor->short_profile }}</p>@endif
                                @if($governor->message)
                                    <blockquote class="mt-5 border-l-4 border-gold-400 pl-4 italic leading-relaxed text-gray-700">{{ $governor->message }}</blockquote>
                                @endif
                            </div>
                        </div>
                    </div>
                @endif

                @if($chairman)
                    <div>
                        <p class="text-center text-xs font-bold uppercase tracking-wider text-gold-600">Leadership</p>
                        <h2 class="mt-2 text-center text-3xl font-bold tracking-tight text-brand-900">Office of the Executive Chairman</h2>
                        <div class="mx-auto mt-8 grid max-w-5xl items-start gap-8 rounded-2xl bg-white p-6 shadow-sm ring-1 ring-gray-200 md:grid-cols-3 md:p-8">
                            <div class="mx-auto w-full max-w-[220px]">
                                @if($chairman->photo_path)
                                    <img src="{{ route('branding.leader', $chairman->slot) }}" alt="{{ $chairman->full_name }}" class="aspect-[4/5] w-full rounded-xl object-cover shadow">
                                @else
                                    <div class="flex aspect-[4/5] w-full items-center justify-center rounded-xl bg-brand-100 text-4xl font-bold text-brand-700">{{ $initials($chairman->full_name) }}</div>
                                @endif
                            </div>
                            <div class="md:col-span-2">
                                <p class="text-sm font-semibold uppercase tracking-wide text-brand-700">{{ $chairman->displayTitle() }}</p>
                                <h3 class="mt-1 text-2xl font-bold text-gray-900">{{ $chairman->full_name }}</h3>
                                @if($chairman->short_profile)<p class="mt-4 leading-relaxed text-gray-600">{{ $chairman->short_profile }}</p>@endif
                                @if($chairman->message)
                                    <div class="mt-6 rounded-xl bg-brand-50 p-5">
                                        <h4 class="flex items-center gap-2 font-semibold text-brand-900"><x-icon name="chat" class="h-5 w-5 text-brand-600" /> Chairman's message</h4>
                                        <p class="mt-2 whitespace-pre-line leading-relaxed text-gray-700">{{ $chairman->message }}</p>
                                    </div>
                                @endif
                            </div>
                        </div>
                    </div>
                @endif

                @if($directors->isNotEmpty())
                    <div>
                        <h2 class="text-center text-3xl font-bold tracking-tight text-brand-900">Our Executive Directors</h2>
                        <div class="mx-auto mt-8 grid max-w-6xl gap-6 sm:grid-cols-2 lg:grid-cols-4">
                            @foreach($directors as $ed)
                                <article class="overflow-hidden rounded-2xl bg-white text-center shadow-sm ring-1 ring-gray-200">
                                    @if($ed->photo_path)
                                        <img src="{{ route('branding.leader', $ed->slot) }}" alt="{{ $ed->full_name }}" class="aspect-[4/5] w-full object-cover">
                                    @else
                                        <div class="flex aspect-[4/5] w-full items-center justify-center bg-brand-100 text-4xl font-bold text-brand-700">{{ $initials($ed->full_name) }}</div>
                                    @endif
                                    <div class="p-5">
                                        <h3 class="font-bold text-gray-900">{{ $ed->full_name }}</h3>
                                        <p class="mt-1 text-sm text-brand-700">{{ $ed->displayTitle() }}</p>
                                        @if($ed->executiveDirectorate)<p class="mt-2 text-xs text-gray-500">{{ $ed->executiveDirectorate->name }}</p>@endif
                                        @if($ed->short_profile)<p class="mt-3 text-left text-sm leading-relaxed text-gray-600">{{ $ed->short_profile }}</p>@endif
                                    </div>
                                </article>
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>
        </section>
    @endif

    {{-- Directorates and units --}}
    @if($structure->isNotEmpty())
        <section id="structure" class="scroll-mt-20 py-20">
            <div class="mx-auto max-w-7xl px-4 sm:px-6">
                <p class="text-center text-xs font-bold uppercase tracking-wider text-gold-600">Structure</p>
                <h2 class="mt-2 text-center text-3xl font-bold tracking-tight text-brand-900">Directorates, departments and units</h2>
                <div class="mt-10 grid gap-6 md:grid-cols-2">
                    @foreach($structure as $ed)
                        <article class="rounded-2xl border border-gray-200 p-6 shadow-sm">
                            <header class="flex items-start justify-between gap-3 border-b border-gray-100 pb-3">
                                <h3 class="font-bold text-brand-900">{{ $ed->name }}</h3>
                                @if($ed->abbreviation)<span class="rounded bg-brand-700 px-2 py-0.5 text-xs font-bold text-white">{{ $ed->abbreviation }}</span>@endif
                            </header>
                            <ul class="mt-4 space-y-3">
                                @foreach($ed->departments as $dept)
                                    <li>
                                        <p class="flex items-center gap-2 text-sm font-semibold text-gray-800"><x-icon name="folder" class="h-4 w-4 text-brand-600" /> {{ $dept->name }}</p>
                                        @if($dept->topUnits->isNotEmpty())
                                            <div class="ml-6 mt-1.5 flex flex-wrap gap-1.5">
                                                @foreach($dept->topUnits as $unit)
                                                    <span class="rounded-full bg-gray-100 px-2.5 py-0.5 text-xs text-gray-700">{{ $unit->name }}</span>
                                                @endforeach
                                            </div>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        </article>
                    @endforeach
                </div>
                @if($areaOffices->isNotEmpty())
                    <div class="mt-8 rounded-2xl border border-gold-200 bg-gold-50 p-6">
                        <h3 class="flex items-center gap-2 font-bold text-brand-900"><x-icon name="map-pin" class="h-5 w-5 text-gold-600" /> Area revenue offices</h3>
                        <div class="mt-3 flex flex-wrap gap-2">
                            @foreach($areaOffices as $office)
                                <span class="rounded-full bg-white px-3 py-1 text-xs font-medium text-gray-700 ring-1 ring-gold-200">{{ $office->name }}</span>
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>
        </section>
    @endif

    {{-- What the e-Office does --}}
    <section class="bg-gray-50 py-20">
        <div class="mx-auto max-w-7xl px-4 sm:px-6">
            <p class="text-center text-xs font-bold uppercase tracking-wider text-gold-600">Capabilities</p>
            <h2 class="mt-2 text-center text-3xl font-bold tracking-tight text-brand-900">The {{ $orgShort }} e-Office</h2>
            <p class="mx-auto mt-3 max-w-2xl text-center text-gray-600">For {{ $orgShort }} staff. Each part opens only to the officers whose role needs it.</p>
            <div class="mt-10 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                @foreach($capabilities as [$icon, $title, $text])
                    <div class="rounded-2xl bg-white p-6 shadow-sm ring-1 ring-gray-200">
                        <span class="inline-flex h-11 w-11 items-center justify-center rounded-xl bg-brand-100 text-brand-700"><x-icon :name="$icon" class="h-6 w-6" /></span>
                        <h3 class="mt-4 font-semibold text-gray-900">{{ $title }}</h3>
                        <p class="mt-2 text-sm leading-relaxed text-gray-600">{{ $text }}</p>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    {{-- Online services --}}
    <section id="services" class="scroll-mt-20 py-20">
        <div class="mx-auto max-w-7xl px-4 sm:px-6">
            <p class="text-center text-xs font-bold uppercase tracking-wider text-gold-600">Official services</p>
            <h2 class="mt-2 text-center text-3xl font-bold tracking-tight text-brand-900">{{ $orgShort }} online services</h2>
            <p class="mx-auto mt-3 max-w-2xl text-center text-gray-600">The official online services and public portals of the {{ $orgName }}.</p>
            @if($services->isEmpty())
                <p class="mt-10 text-center text-sm text-gray-500">No online services are listed yet.</p>
            @else
                <div class="mt-10 grid gap-6 sm:grid-cols-2 lg:grid-cols-4">
                    @foreach($services as $s)
                        <div class="flex flex-col rounded-2xl border border-gray-200 p-6 shadow-sm transition hover:-translate-y-0.5 hover:shadow-md">
                            <span class="inline-flex h-11 w-11 items-center justify-center rounded-xl bg-gold-100 text-gold-700"><x-icon :name="$s->icon" class="h-6 w-6" /></span>
                            <h3 class="mt-4 font-semibold text-gray-900">{{ $s->name }}</h3>
                            @if($s->description)<p class="mt-2 flex-1 text-sm leading-relaxed text-gray-600">{{ $s->description }}</p>@else<div class="flex-1"></div>@endif
                            <a href="{{ $s->url }}" target="_blank" rel="noopener noreferrer" class="btn-secondary mt-5" aria-label="Open {{ $s->name }} in a new tab">Open service <x-icon name="external" class="h-4 w-4" /></a>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </section>

    {{-- Tax assistance: answers from a fixed list in the visitor's browser; nothing is sent or saved --}}
    @if($taxAssistance)
        <section id="assistance" class="scroll-mt-20 bg-brand-50 py-20">
            <div class="mx-auto max-w-3xl px-4 sm:px-6">
                <p class="text-center text-xs font-bold uppercase tracking-wider text-gold-600">Support</p>
                <h2 class="mt-2 text-center text-3xl font-bold tracking-tight text-brand-900">Tax assistance</h2>
                <p class="mt-3 text-center text-gray-600">Ask where to go for a {{ $orgShort }} service.</p>
                <div data-tax-assistant data-portals='@json($portals)' data-org="{{ $orgShort }}" class="mt-8 overflow-hidden rounded-2xl bg-white shadow-lg ring-1 ring-brand-100">
                    <div class="flex items-center justify-between gap-3 bg-brand-800 px-5 py-3 text-white">
                        <div class="flex items-center gap-3">
                            <span class="inline-flex h-9 w-9 items-center justify-center rounded-full bg-white/15"><x-icon name="chat" class="h-5 w-5" /></span>
                            <div>
                                <p class="font-semibold">{{ $orgShort }} tax assistance</p>
                                <p class="text-xs text-brand-200">Answers on this page only: nothing you type is sent or saved</p>
                            </div>
                        </div>
                        <button type="button" data-ta-clear class="rounded-md border border-white/30 px-2.5 py-1 text-xs font-medium hover:bg-white/10">Clear chat</button>
                    </div>
                    <p class="border-b border-gold-200 bg-gold-50 px-5 py-2.5 text-xs text-gold-900">General guidance only. Do not type your TIN, payment references or other personal details here. For a decision on your own case, contact {{ $orgShort }} through the official portal.</p>
                    <div data-ta-messages role="log" aria-live="polite" class="h-80 space-y-3 overflow-y-auto px-5 py-4"></div>
                    <div data-ta-suggested class="flex flex-wrap gap-2 border-t border-gray-100 px-5 py-3">
                        @foreach(['How can I get my TIN?' => 'Get a TIN', 'How do I file my annual return?' => 'File annual return', 'How can I pay tax?' => 'Pay tax', 'How do I get a tax clearance certificate?' => 'Tax clearance', 'How do I verify a tax document?' => 'Verify a document', 'Where can I access vehicle services?' => 'Vehicle services', 'What online services are available?' => 'Online services'] as $q => $label)
                            <button type="button" data-q="{{ $q }}" class="rounded-full border border-brand-200 bg-brand-50 px-3 py-1 text-xs font-medium text-brand-800 hover:bg-brand-100">{{ $label }}</button>
                        @endforeach
                    </div>
                    <form data-ta-form class="flex gap-2 border-t border-gray-100 p-3" autocomplete="off">
                        <label for="ta-input" class="sr-only">Your question</label>
                        <input id="ta-input" data-ta-input type="text" maxlength="300" placeholder="Type your question…" class="form-input flex-1">
                        <button type="submit" class="btn-primary"><x-icon name="send" class="h-4 w-4" /> Send</button>
                    </form>
                </div>
            </div>
        </section>
    @endif

    {{-- Security --}}
    <section class="bg-brand-900 py-20 text-white">
        <div class="mx-auto grid max-w-7xl items-center gap-10 px-4 sm:px-6 lg:grid-cols-2">
            <div>
                <p class="text-xs font-bold uppercase tracking-wider text-gold-300">Trust</p>
                <h2 class="mt-2 text-3xl font-bold tracking-tight">Security and accountability</h2>
                <ul class="mt-6 space-y-3">
                    @foreach($security as $point)
                        <li class="flex items-start gap-3 text-brand-100"><x-icon name="shield" class="mt-0.5 h-5 w-5 shrink-0 text-gold-300" /> {{ $point }}</li>
                    @endforeach
                </ul>
            </div>
            <div class="rounded-2xl bg-white/5 p-8 ring-1 ring-white/10">
                <h3 class="flex items-center gap-2 text-lg font-semibold"><x-icon name="archive" class="h-6 w-6 text-gold-300" /> Records that last</h3>
                <p class="mt-3 leading-relaxed text-brand-100">Documents are kept on file with their history and signatures, backed up each night, and can be checked by anyone holding a signed copy.</p>
                <a href="{{ route('verify.index') }}" class="btn mt-6 border border-white/40 text-white hover:bg-white/10 focus:ring-white"><x-icon name="check" class="h-4 w-4" /> Verify a signed document</a>
            </div>
        </div>
    </section>

    {{-- Contact --}}
    <section id="contact" class="scroll-mt-20 py-20">
        <div class="mx-auto grid max-w-7xl gap-8 px-4 sm:px-6 lg:grid-cols-3">
            <div class="lg:col-span-2">
                <p class="text-xs font-bold uppercase tracking-wider text-gold-600">Get in touch</p>
                <h2 class="mt-2 text-3xl font-bold tracking-tight text-brand-900">Contact and support</h2>
                <dl class="mt-8 grid gap-6 sm:grid-cols-2">
                    @if($address)
                        <div class="flex gap-3"><x-icon name="map-pin" class="mt-0.5 h-5 w-5 shrink-0 text-brand-600" /><div><dt class="text-sm font-semibold text-gray-900">Address</dt><dd class="mt-1 text-sm text-gray-600">{{ $address }}</dd></div></div>
                    @endif
                    @if($email)
                        <div class="flex gap-3"><x-icon name="envelope" class="mt-0.5 h-5 w-5 shrink-0 text-brand-600" /><div><dt class="text-sm font-semibold text-gray-900">Email</dt><dd class="mt-1 text-sm"><a href="mailto:{{ $email }}" class="text-brand-700 hover:underline">{{ $email }}</a></dd></div></div>
                    @endif
                    @if($phone)
                        <div class="flex gap-3"><x-icon name="phone" class="mt-0.5 h-5 w-5 shrink-0 text-brand-600" /><div><dt class="text-sm font-semibold text-gray-900">Phone</dt><dd class="mt-1 text-sm"><a href="tel:{{ preg_replace('/[^0-9+]/', '', $phone) }}" class="text-brand-700 hover:underline">{{ $phone }}</a></dd></div></div>
                    @endif
                    @if($officeHours)
                        <div class="flex gap-3"><x-icon name="clock" class="mt-0.5 h-5 w-5 shrink-0 text-brand-600" /><div><dt class="text-sm font-semibold text-gray-900">Office hours</dt><dd class="mt-1 text-sm text-gray-600">{{ $officeHours }}</dd></div></div>
                    @endif
                </dl>
                <div class="mt-8 flex flex-wrap gap-3">
                    @if($email)<a href="mailto:{{ $email }}" class="btn-primary"><x-icon name="envelope" class="h-4 w-4" /> Send an email</a>@endif
                    @if($website)<a href="{{ Str::startsWith($website, 'http') ? $website : 'https://'.$website }}" target="_blank" rel="noopener noreferrer" class="btn-secondary"><x-icon name="globe" class="h-4 w-4" /> Official website</a>@endif
                </div>
            </div>
            <aside class="rounded-2xl bg-brand-800 p-8 text-white shadow-lg">
                <span class="inline-flex h-12 w-12 items-center justify-center rounded-xl bg-white/15"><x-icon name="lock" class="h-6 w-6 text-gold-300" /></span>
                <h3 class="mt-4 text-xl font-bold">Staff access</h3>
                <p class="mt-2 text-sm leading-relaxed text-brand-100">For {{ $orgShort }} staff only. Sign in with the staff ID and password given to you by ICT.</p>
                <div class="mt-6 flex flex-col gap-3">
                    @auth
                        <a href="{{ route('dashboard') }}" class="btn bg-gold-400 text-brand-950 hover:bg-gold-300 focus:ring-gold-300">My dashboard</a>
                    @else
                        <a href="{{ route('login') }}" class="btn bg-gold-400 text-brand-950 hover:bg-gold-300 focus:ring-gold-300">Staff login</a>
                    @endauth
                    <a href="{{ route('verify.index') }}" class="btn border border-white/40 text-white hover:bg-white/10 focus:ring-white">Verify a document</a>
                </div>
                <p class="mt-4 text-xs text-brand-200">To check a staff ID card, scan the QR code on its back.</p>
            </aside>
        </div>
    </section>
</main>

{{-- Footer --}}
<footer class="bg-brand-950 text-brand-100">
    <div class="mx-auto grid max-w-7xl gap-10 px-4 py-14 sm:px-6 md:grid-cols-2 lg:grid-cols-4">
        <div class="lg:col-span-1">
            <div class="flex items-center gap-3">
                <img src="{{ route('branding.logo') }}" alt="" class="h-12 w-12 rounded-lg bg-white object-contain p-1">
                <p class="font-bold leading-tight text-white">{{ $orgName }}</p>
            </div>
            @if($footerText)<p class="mt-4 text-sm leading-relaxed text-brand-200">{{ $footerText }}</p>@endif
        </div>
        <div>
            <h3 class="text-sm font-semibold uppercase tracking-wider text-white">Contact</h3>
            <ul class="mt-4 space-y-2 text-sm text-brand-200">
                @if($address)<li>{{ $address }}</li>@endif
                @if($email)<li><a href="mailto:{{ $email }}" class="hover:text-white">{{ $email }}</a></li>@endif
                @if($phone)<li>{{ $phone }}</li>@endif
            </ul>
        </div>
        <div>
            <h3 class="text-sm font-semibold uppercase tracking-wider text-white">Quick links</h3>
            <ul class="mt-4 space-y-2 text-sm">
                @foreach($nav as $href => $label)
                    <li><a href="{{ $href }}" class="text-brand-200 hover:text-white">{{ $label }}</a></li>
                @endforeach
                <li><a href="{{ route('login') }}" class="text-brand-200 hover:text-white">Staff login</a></li>
                <li class="-mx-3"><x-install-app tone="dark" class="flex w-full" /></li>
            </ul>
        </div>
        <div>
            <h3 class="text-sm font-semibold uppercase tracking-wider text-white">Official portals</h3>
            <ul class="mt-4 space-y-2 text-sm">
                @forelse($services->where('show_in_footer', true) as $s)
                    <li><a href="{{ $s->url }}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1 text-brand-200 hover:text-white">{{ $s->name }} <x-icon name="external" class="h-3 w-3" /></a></li>
                @empty
                    <li class="text-brand-300">None listed.</li>
                @endforelse
            </ul>
        </div>
    </div>
    <div class="border-t border-white/10">
        <p class="mx-auto max-w-7xl px-4 py-5 text-center text-xs text-brand-300 sm:px-6">© {{ now()->year }} {{ $orgName }} — {{ $state }}. All rights reserved.</p>
    </div>
</footer>

<button type="button" data-to-top aria-label="Back to top" class="invisible fixed bottom-6 right-6 z-40 rounded-full bg-brand-700 p-3 text-white opacity-0 shadow-lg transition hover:bg-brand-800">
    <x-icon name="arrow-up" class="h-5 w-5" />
</button>
</body>
</html>
