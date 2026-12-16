<x-app-layout title="Broadcast a notice">
    <x-slot name="header">Broadcast a notice</x-slot>

    <div class="grid gap-6 lg:grid-cols-5">
        <form method="POST" action="{{ route('admin.broadcasts.store') }}" class="card lg:col-span-2" x-data="audienceChooser(@jsv((string) old('audience', 'all')))"
              data-confirm="Send this notice now? It cannot be called back.">
            @csrf
            <div class="card-header"><h2 class="font-semibold">New notice</h2></div>
            <div class="card-body space-y-4">
                <p class="text-sm text-gray-600">Goes to the notifications of every active member of staff in the group you choose, and by email to those who asked for email.</p>
                <x-form.input name="title" label="Heading" required maxlength="150" help="e.g. Server maintenance on Saturday" />
                <div>
                    <label for="message" class="form-label">Message<span class="text-red-600"> *</span></label>
                    <textarea id="message" name="message" rows="6" maxlength="2000" required class="form-input">{{ old('message') }}</textarea>
                    @error('message')<p class="form-error">{{ $message }}</p>@enderror
                </div>
                <x-form.select name="audience" label="Send to" :options="$audiences" value="all" required x-model="audience" />
                <div x-show="is('executive_directorate')" x-cloak>
                    <x-form.select name="executive_directorate_id" label="Directorate" :options="$eds" placeholder="Choose…" />
                </div>
                <div x-show="is('directorate')" x-cloak>
                    <x-form.select name="directorate_id" label="Department" :options="$departments" placeholder="Choose…" />
                </div>
                <div x-show="is('rank')" x-cloak>
                    <x-form.select name="rank" label="Rank" :options="$ranks" placeholder="Choose…" />
                </div>
            </div>
            <div class="border-t border-gray-100 px-4 py-3">
                <button class="btn-primary"><x-icon name="megaphone" class="h-4 w-4" /> Send notice</button>
            </div>
        </form>

        <div class="card overflow-x-auto lg:col-span-3">
            <div class="card-header"><h2 class="font-semibold">Notices sent</h2></div>
            <table class="table">
                <thead><tr><th>Sent</th><th>Notice</th><th>To</th><th class="text-right">Staff</th></tr></thead>
                <tbody>
                @forelse($broadcasts as $b)
                    <tr>
                        <td class="whitespace-nowrap text-gray-600">{{ $b->created_at->format('j M Y, H:i') }}<span class="block text-xs">{{ $b->sender?->name }}</span></td>
                        <td><span class="font-medium">{{ $b->title }}</span><span class="block text-xs text-gray-600">{{ Str::limit($b->message, 140) }}</span></td>
                        <td>{{ $b->audience_label }}</td>
                        <td class="text-right">{{ number_format($b->recipients) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="py-6 text-center text-gray-500">No notices sent yet.</td></tr>
                @endforelse
                </tbody>
            </table>
            @if($broadcasts->hasPages())<div class="px-4 py-3">{{ $broadcasts->links() }}</div>@endif
        </div>
    </div>
</x-app-layout>
