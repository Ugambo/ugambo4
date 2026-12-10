<x-app-layout title="Issue a query">
    <x-slot name="header">Issue a query</x-slot>
    @include('hr.discipline.nav')
    @php
        $options = $staff->map(fn ($s) => ['id' => $s->id, 'name' => trim(($s->title ? $s->title.' ' : '').$s->displayName()), 'detail' => trim($s->file_number.' · '.$s->designation, ' ·')])->values();
    @endphp

    <form method="POST" action="{{ route('hr.discipline.store') }}" enctype="multipart/form-data" class="card card-body max-w-3xl space-y-4 text-sm">@csrf
        <p class="text-gray-600">The officer is told at once and asked to reply in writing within the days you give. The query letter is printed on the HCMD letterhead and a copy goes to their personal file.</p>
        <div><label class="form-label">Officer</label>
            <x-picker name="staff_record_id" :options="$options" :selected="old('staff_record_id', $selected)" placeholder="Type a name or file number…" />
            @error('staff_record_id')<p class="form-error">{{ $message }}</p>@enderror</div>
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
            <div class="sm:col-span-2"><label for="category" class="form-label">Kind of misconduct</label>
                <select id="category" name="category" required class="form-input"><option value="">Choose…</option>
                    @foreach($categories as $v => $l)<option value="{{ $v }}" @selected(old('category') === $v)>{{ $l }}</option>@endforeach</select>
                @error('category')<p class="form-error">{{ $message }}</p>@enderror</div>
            <div><label for="reply_days" class="form-label">Working days to reply</label>
                <input id="reply_days" name="reply_days" type="number" min="1" max="30" value="{{ old('reply_days', $replyDays) }}" class="form-input">
                @error('reply_days')<p class="form-error">{{ $message }}</p>@enderror</div>
        </div>
        <div><label for="subject" class="form-label">Subject</label>
            <input id="subject" name="subject" required maxlength="200" value="{{ old('subject') }}" placeholder="For example: Absence from duty without permission" class="form-input">
            @error('subject')<p class="form-error">{{ $message }}</p>@enderror</div>
        <div><label for="allegation" class="form-label">What happened</label>
            <textarea id="allegation" name="allegation" rows="7" required maxlength="5000" class="form-input" placeholder="State the facts: dates, what was done or not done, and the rule or instruction it goes against. The officer is asked to explain why disciplinary action should not be taken.">{{ old('allegation') }}</textarea>
            @error('allegation')<p class="form-error">{{ $message }}</p>@enderror</div>
        <div><label for="attachments" class="form-label">Papers (optional)</label><input id="attachments" name="attachments[]" type="file" multiple class="block w-full text-sm">
            @error('attachments.*')<p class="form-error">{{ $message }}</p>@enderror</div>
        <div class="flex gap-2"><button class="btn-primary">Issue the query</button><a href="{{ route('hr.discipline.index') }}" class="btn-secondary">Cancel</a></div>
    </form>
</x-app-layout>
