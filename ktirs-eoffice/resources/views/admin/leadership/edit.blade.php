<x-app-layout :title="'Landing page: '.$profile->defaultTitle()">
    <x-slot name="header">Landing page: {{ $profile->defaultTitle() }}</x-slot>

    <form method="POST" action="{{ route('admin.leadership.update', $profile->slot) }}" enctype="multipart/form-data" class="card mx-auto max-w-3xl">
        @csrf
        @method('PUT')
        <div class="card-body grid grid-cols-1 gap-4 sm:grid-cols-2">
            <x-form.input name="full_name" label="Full name" :value="$profile->full_name" required maxlength="150" class="sm:col-span-2" help="As it should appear, with any title, e.g. Dr. or Alhaji." />
            <x-form.input name="title" label="Position" :value="$profile->title" maxlength="150" class="sm:col-span-2" :help="'Blank: '.$profile->defaultTitle().'.'" />
            <div class="sm:col-span-2">
                <label for="short_profile" class="form-label">Short profile</label>
                <textarea id="short_profile" name="short_profile" rows="4" maxlength="1500" class="form-input">{{ old('short_profile', $profile->short_profile) }}</textarea>
                <p class="form-help">A few lines on their background and role.</p>
                @error('short_profile')<p class="form-error">{{ $message }}</p>@enderror
            </div>
            @if($profile->slot !== \App\Models\LeadershipProfile::GOVERNOR && ! str_starts_with($profile->slot, 'ed-'))
                <div class="sm:col-span-2">
                    <label for="message" class="form-label">Chairman's message</label>
                    <textarea id="message" name="message" rows="6" maxlength="3000" class="form-input">{{ old('message', $profile->message) }}</textarea>
                    @error('message')<p class="form-error">{{ $message }}</p>@enderror
                </div>
            @elseif($profile->slot === \App\Models\LeadershipProfile::GOVERNOR)
                <div class="sm:col-span-2">
                    <label for="message" class="form-label">Quotation or message</label>
                    <textarea id="message" name="message" rows="3" maxlength="3000" class="form-input">{{ old('message', $profile->message) }}</textarea>
                    @error('message')<p class="form-error">{{ $message }}</p>@enderror
                </div>
            @endif
            <div class="sm:col-span-2">
                <label for="photo" class="form-label">Photo (JPG, PNG or WebP, max 3 MB)</label>
                @if($profile->photo_path)
                    <img src="{{ route('admin.leadership.photo', $profile->slot) }}" alt="Current photo" class="my-2 h-40 w-32 rounded border border-gray-200 object-cover">
                @endif
                <input id="photo" name="photo" type="file" accept="image/png,image/jpeg,image/webp" class="block w-full text-sm">
                <p class="form-help">A portrait photo, taller than it is wide. Without one, the landing page shows the initials.</p>
                @if($profile->photo_path)<x-form.checkbox name="remove_photo" label="Remove the photo" />@endif
                @error('photo')<p class="form-error">{{ $message }}</p>@enderror
            </div>
            <div class="sm:col-span-2">
                <x-form.checkbox name="is_published" label="Show on the landing page" :checked="$profile->exists ? $profile->is_published : true" />
            </div>
        </div>
        <div class="flex gap-2 border-t border-gray-100 px-4 py-3">
            <button class="btn-primary">Save</button>
            <a href="{{ route('admin.leadership.index') }}" class="btn-secondary">Cancel</a>
        </div>
    </form>
</x-app-layout>
