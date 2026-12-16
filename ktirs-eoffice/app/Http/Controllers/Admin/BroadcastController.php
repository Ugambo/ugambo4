<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Rank;
use App\Http\Controllers\Controller;
use App\Models\Broadcast;
use App\Models\Directorate;
use App\Models\ExecutiveDirectorate;
use App\Models\User;
use App\Notifications\OfficeNotice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * A notice from ICT to every active member of staff, or to one directorate, department or rank.
 * It arrives in each person's notifications (and by email for those who asked for email).
 */
class BroadcastController extends Controller
{
    public const AUDIENCES = [
        'all' => 'Everyone',
        'executive_directorate' => 'One directorate',
        'directorate' => 'One department',
        'rank' => 'One rank',
    ];

    public function index(): View
    {
        return view('admin.broadcasts.index', [
            'broadcasts' => Broadcast::with('sender')->latest()->paginate(20),
            'eds' => ExecutiveDirectorate::active()->ordered()->pluck('name', 'id'),
            'departments' => Directorate::active()->ordered()->get()->mapWithKeys(fn ($d) => [$d->id => $d->label()]),
            'ranks' => Rank::options(),
            'audiences' => self::AUDIENCES,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'message' => ['required', 'string', 'max:2000'],
            'audience' => ['required', Rule::in(array_keys(self::AUDIENCES))],
            'executive_directorate_id' => ['nullable', 'required_if:audience,executive_directorate', Rule::exists('executive_directorates', 'id')],
            'directorate_id' => ['nullable', 'required_if:audience,directorate', Rule::exists('directorates', 'id')],
            'rank' => ['nullable', 'required_if:audience,rank', Rule::in(array_keys(Rank::options()))],
        ], [
            'executive_directorate_id.required_if' => 'Choose the directorate.',
            'directorate_id.required_if' => 'Choose the department.',
            'rank.required_if' => 'Choose the rank.',
        ]);

        [$query, $value, $label] = $this->audience($data);
        $recipients = $query->get();
        if ($recipients->isEmpty()) {
            return back()->withInput()->withErrors(['audience' => 'No active member of staff is in that group.']);
        }

        $broadcast = Broadcast::create([
            'title' => $data['title'],
            'message' => $data['message'],
            'audience' => $data['audience'],
            'audience_value' => $value,
            'audience_label' => $label,
            'recipients' => $recipients->count(),
            'sent_by' => $request->user()->id,
        ]);

        Notification::send($recipients, new OfficeNotice(
            $broadcast->title,
            $broadcast->message,
            'notifications.index',
            [],
            'Notice from '.$request->user()->name,
        ));

        activity('admin')->performedOn($broadcast)->causedBy($request->user())
            ->withProperties(['audience' => $label, 'recipients' => $broadcast->recipients])
            ->log('Broadcast sent');

        return redirect()->route('admin.broadcasts.index')
            ->with('status', 'Notice sent to '.number_format($broadcast->recipients).' '.str('member')->plural($broadcast->recipients).' of staff.');
    }

    /** @return array{0: Builder, 1: ?string, 2: string} */
    private function audience(array $data): array
    {
        $query = User::active()->whereNull('deleted_at');

        return match ($data['audience']) {
            'executive_directorate' => [
                $query->whereIn('directorate_id', Directorate::where('executive_directorate_id', $data['executive_directorate_id'])->select('id')),
                (string) $data['executive_directorate_id'],
                ExecutiveDirectorate::find($data['executive_directorate_id'])->name,
            ],
            'directorate' => [
                $query->where('directorate_id', $data['directorate_id']),
                (string) $data['directorate_id'],
                Directorate::find($data['directorate_id'])->label(),
            ],
            'rank' => [
                $query->where('rank', $data['rank']),
                $data['rank'],
                'Rank: '.Rank::options()[$data['rank']],
            ],
            default => [$query, null, 'Everyone'],
        };
    }
}
