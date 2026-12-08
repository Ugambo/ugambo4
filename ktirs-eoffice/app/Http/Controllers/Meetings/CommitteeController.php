<?php

namespace App\Http\Controllers\Meetings;

use App\Http\Controllers\Controller;
use App\Models\Committee;
use App\Models\OfficeFile;
use App\Models\Setting;
use App\Services\Meetings\MeetingService;
use App\Support\MeetingAccess;
use App\Support\Roles;
use App\Support\UserOptions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Committees: who chairs, who is secretary, who are members, and the file the minutes go into. */
class CommitteeController extends Controller
{
    public function __construct(private MeetingService $service) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $committees = MeetingAccess::scopeCommittees(Committee::query(), $user)->with('chair', 'secretary', 'file')->withCount('members', 'meetings')
            ->orderByDesc('is_active')->orderBy('name')->get();

        return view('meetings.committees.index', ['committees' => $committees, 'canCreate' => MeetingAccess::canCreateCommittee($user)]);
    }

    public function create(Request $request): View
    {
        abort_unless(MeetingAccess::canCreateCommittee($request->user()), 403);

        return $this->form(new Committee(['chair_id' => $request->user()->id, 'is_active' => true]));
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(MeetingAccess::canCreateCommittee($request->user()), 403);
        [$data, $members] = $this->validated($request, null);
        $committee = $this->service->saveCommittee(null, $data, $members, $request->user());

        return redirect()->route('meetings.committees.index')->with('status', $committee->name.' set up. Its chair or secretary can now call a meeting.');
    }

    public function edit(Request $request, Committee $committee): View
    {
        abort_unless(MeetingAccess::canEditCommittee($request->user(), $committee), 403);

        return $this->form($committee->load('members', 'file'));
    }

    public function update(Request $request, Committee $committee): RedirectResponse
    {
        abort_unless(MeetingAccess::canEditCommittee($request->user(), $committee), 403);
        [$data, $members] = $this->validated($request, $committee);
        $this->service->saveCommittee($committee, $data, $members, $request->user());

        return redirect()->route('meetings.committees.index')->with('status', 'Committee saved.');
    }

    private function form(Committee $committee): View
    {
        return view('meetings.committees.form', ['committee' => $committee, 'userOptions' => UserOptions::active(), 'requireFile' => Setting::requireFile()]);
    }

    private function validated(Request $request, ?Committee $committee): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150', Rule::unique('committees', 'name')->ignore($committee?->id)],
            'code' => ['required', 'string', 'max:20', 'regex:/^[A-Za-z0-9\-]+$/', Rule::unique('committees', 'code')->ignore($committee?->id)],
            'description' => ['nullable', 'string', 'max:2000'],
            'chair_id' => ['required', 'integer', 'exists:users,id'], 'secretary_id' => ['required', 'integer', 'exists:users,id'],
            'member_ids' => ['nullable', 'array'], 'member_ids.*' => ['integer', 'exists:users,id'],
            'file_id' => [Setting::requireFile() ? 'required' : 'nullable', 'integer', 'exists:files,id'],
            'is_active' => ['nullable', 'boolean'],
        ], ['code.regex' => 'Letters, numbers and hyphens only, e.g. EXCOM.', 'file_id.required' => 'Choose the file the minutes go into.']);
        $user = $request->user();
        if (! $committee && ! $user->can(Roles::MANAGE_ORG) && (int) $data['chair_id'] !== $user->id && (int) $data['secretary_id'] !== $user->id) {
            throw ValidationException::withMessages(['chair_id' => 'You set up committees that you chair or are secretary of.']);
        }
        if (! empty($data['file_id']) && (int) $data['file_id'] !== (int) $committee?->file_id) {
            $file = OfficeFile::findOrFail($data['file_id']);
            if (! $user->can('addDocument', $file)) {
                throw ValidationException::withMessages(['file_id' => 'You cannot put papers into '.$file->file_number.'.']);
            }
        }

        return [$data, $data['member_ids'] ?? []];
    }
}
