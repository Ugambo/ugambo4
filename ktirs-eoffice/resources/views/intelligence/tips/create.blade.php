<x-app-layout title="Give information">
    <x-slot name="header">Give information to Intelligence &amp; Investigation</x-slot>
    @include('intelligence.nav')

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <form method="POST" action="{{ route('intelligence.tips.store') }}" enctype="multipart/form-data" class="card space-y-4 p-6 lg:col-span-2">
            @csrf
            <div><label for="subject" class="form-label">In a few words</label><input id="subject" name="subject" value="{{ old('subject') }}" maxlength="200" required class="form-input">@error('subject')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label for="about" class="form-label">Who or what it concerns (a person, business or TIN, optional)</label><input id="about" name="about" value="{{ old('about') }}" maxlength="200" class="form-input"></div>
            <div><label for="details" class="form-label">What you know</label><textarea id="details" name="details" rows="7" maxlength="10000" required class="form-input">{{ old('details') }}</textarea>
                <p class="form-help">What happened, when, where, who was involved and how you came to know.</p>@error('details')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label for="papers" class="form-label">Papers or pictures (optional)</label><input id="papers" type="file" name="papers[]" multiple class="form-input">@error('papers.*')<p class="form-error">{{ $message }}</p>@enderror</div>
            <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="hide_name" value="1" @checked(old('hide_name')) class="mt-0.5 rounded border-gray-300">
                <span>Keep my name from the investigators. Only the head of Intelligence &amp; Investigation and the Executive Chairman will know it came from me.</span></label>
            <button class="btn-primary">Send</button>
        </form>
        <aside class="card h-fit p-5 text-sm text-gray-700">
            <h2 class="font-semibold">What happens next</h2>
            <p class="mt-2">The head of Intelligence &amp; Investigation looks into it and either opens a case or files it. You can see on this e-Office that it was dealt with, but not what a case found.</p>
            <p class="mt-2">Nobody else, including your own head of department, can see what you send.</p>
        </aside>
    </div>
</x-app-layout>
