<x-app-layout title="Settings">
    <x-slot name="header">Settings</x-slot>

    <form method="POST" action="{{ route('admin.settings.update') }}" enctype="multipart/form-data" class="mx-auto max-w-4xl space-y-6">
        @csrf
        @method('PUT')

        @foreach($groups as $group => $defs)
            <div class="card">
                <div class="card-header"><h2 class="font-semibold">{{ $group }}</h2></div>
                <div class="card-body grid grid-cols-1 gap-4 sm:grid-cols-2">
                    @foreach($defs as $key => $def)
                        @php [$label, $type] = $def; $help = $def[4] ?? null; @endphp
                        @if($type === 'textarea')
                            <div class="sm:col-span-2">
                                <label for="{{ $key }}" class="form-label">{{ $label }}</label>
                                <textarea id="{{ $key }}" name="{{ $key }}" rows="3" class="form-input">{{ old($key, $values[$key]) }}</textarea>
                                @error($key)<p class="form-error">{{ $message }}</p>@enderror
                            </div>
                        @elseif($type === 'select')
                            <x-form.select :name="$key" :label="$label" :options="$def[5]" :value="$values[$key]" :help="$help" required />
                        @else
                            <x-form.input :name="$key" :label="$label" :type="$type === 'int' ? 'number' : 'text'" :value="$values[$key]" :help="$help" :required="in_array('required', $def[2])" />
                        @endif
                    @endforeach
                </div>
            </div>
        @endforeach

        <div class="card">
            <div class="card-header"><h2 class="font-semibold">Logo, office stamp and ID card signature</h2></div>
            <div class="card-body grid grid-cols-1 gap-6 sm:grid-cols-2">
                <div>
                    <label for="logo" class="form-label">Logo (PNG or JPG, max 2 MB)</label>
                    <img src="{{ route('branding.logo') }}" alt="Current logo" class="my-2 h-20 w-20 rounded border border-gray-200 bg-white object-contain">
                    <input id="logo" name="logo" type="file" accept="image/png,image/jpeg" class="block w-full text-sm">
                    <p class="form-help">Shown on screens and on PDF letterheads. {{ $hasLogo ? 'Currently an uploaded logo.' : 'Currently the KTIRS logo bundled with the e-Office.' }}</p>
                    @if($hasLogo)<x-form.checkbox name="remove_logo" label="Go back to the bundled KTIRS logo" />@endif
                    @error('logo')<p class="form-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="stamp" class="form-label">Office stamp (transparent PNG preferred)</label>
                    @if($hasStamp)
                        <img src="{{ route('admin.settings.stamp') }}" alt="Current stamp" class="my-2 h-20 w-20 rounded border border-gray-200 bg-white object-contain">
                    @else
                        <p class="my-2 text-sm text-gray-500">No stamp uploaded yet.</p>
                    @endif
                    <input id="stamp" name="stamp" type="file" accept="image/png,image/jpeg" class="block w-full text-sm">
                    <p class="form-help">Placed on documents at final EC approval (Phase 3). Stored privately.</p>
                    @if($hasStamp)<x-form.checkbox name="remove_stamp" label="Remove the stamp" />@endif
                    @error('stamp')<p class="form-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="id_card_signature" class="form-label">Signature on ID cards (transparent PNG preferred)</label>
                    @if($hasCardSignature)
                        <img src="{{ route('admin.settings.card-signature') }}" alt="Current signature" class="my-2 h-16 w-40 rounded border border-gray-200 bg-white object-contain">
                    @else
                        <p class="my-2 text-sm text-gray-500">No signature uploaded yet. Cards then say “Signature not configured”.</p>
                    @endif
                    <input id="id_card_signature" name="id_card_signature" type="file" accept="image/png,image/jpeg" class="block w-full text-sm">
                    <p class="form-help">Printed on the back of every staff ID card, above the name set under “ID card design”. Stored privately.</p>
                    @if($hasCardSignature)<x-form.checkbox name="remove_id_card_signature" label="Remove the signature" />@endif
                    @error('id_card_signature')<p class="form-error">{{ $message }}</p>@enderror
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h2 class="font-semibold">Pictures for the landing and sign-in pages</h2></div>
            <div class="card-body grid grid-cols-1 gap-6 sm:grid-cols-3">
                <div>
                    <label for="government_logo" class="form-label">State Government logo (PNG or JPG, max 2 MB)</label>
                    @if($hasGovLogo)
                        <img src="{{ route('branding.government-logo') }}" alt="Current State Government logo" class="my-2 h-20 w-20 rounded border border-gray-200 bg-white object-contain">
                    @else
                        <p class="my-2 text-sm text-gray-500">None uploaded. The landing page then shows the Service's logo alone.</p>
                    @endif
                    <input id="government_logo" name="government_logo" type="file" accept="image/png,image/jpeg" class="block w-full text-sm">
                    <p class="form-help">Shown beside the Service's logo at the top of the landing page.</p>
                    @if($hasGovLogo)<x-form.checkbox name="remove_government_logo" label="Remove it" />@endif
                    @error('government_logo')<p class="form-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="landing_hero" class="form-label">Landing page banner photo (JPG, PNG or WebP, max 4 MB)</label>
                    @if($hasHero)
                        <img src="{{ route('branding.hero') }}" alt="Current banner photo" class="my-2 h-20 w-36 rounded border border-gray-200 bg-white object-cover">
                    @else
                        <p class="my-2 text-sm text-gray-500">None uploaded. The banner is then plain green.</p>
                    @endif
                    <input id="landing_hero" name="landing_hero" type="file" accept="image/png,image/jpeg,image/webp" class="block w-full text-sm">
                    <p class="form-help">A wide photo, e.g. of the head office, at least 1600 pixels across. It is darkened so the heading stays readable.</p>
                    @if($hasHero)<x-form.checkbox name="remove_landing_hero" label="Remove it" />@endif
                    @error('landing_hero')<p class="form-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="login_background" class="form-label">Sign-in page photo (JPG, PNG or WebP, max 4 MB)</label>
                    @if($hasLoginBg)
                        <img src="{{ route('branding.login-background') }}" alt="Current sign-in photo" class="my-2 h-20 w-36 rounded border border-gray-200 bg-white object-cover">
                    @else
                        <p class="my-2 text-sm text-gray-500">None uploaded. The sign-in page keeps its green panel.</p>
                    @endif
                    <input id="login_background" name="login_background" type="file" accept="image/png,image/jpeg,image/webp" class="block w-full text-sm">
                    <p class="form-help">Shown behind the green panel beside the sign-in form.</p>
                    @if($hasLoginBg)<x-form.checkbox name="remove_login_background" label="Remove it" />@endif
                    @error('login_background')<p class="form-error">{{ $message }}</p>@enderror
                </div>
            </div>
        </div>

        <button class="btn-primary">Save settings</button>
    </form>
</x-app-layout>
