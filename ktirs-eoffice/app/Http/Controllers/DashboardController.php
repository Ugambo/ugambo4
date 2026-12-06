<?php

namespace App\Http\Controllers;

use App\Enums\CircularStatus;
use App\Enums\DispatchStatus;
use App\Enums\DocumentStatus;
use App\Enums\DocumentType;
use App\Enums\FileRequestStatus;
use App\Models\Circular;
use App\Models\Delegation;
use App\Models\Directorate;
use App\Models\Dispatch;
use App\Models\Document;
use App\Models\FileRequest;
use App\Models\OfficeFile;
use App\Models\Setting;
use App\Models\User;
use App\Support\Office;
use App\Support\WorkingDays;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $user = $request->user()->load('directorate', 'department');
        $sla = (int) Setting::get('sla_working_days', 3);

        $inbox = Document::inboxFor($user);
        $myWork = [
            ['label' => 'Awaiting my action', 'value' => (clone $inbox)->count(), 'route' => 'inbox.index', 'tone' => 'brand'],
            ['label' => 'Sent by me, still moving', 'value' => Document::open()
                ->where(fn ($q) => $q->where('created_by', $user->id)->orWhere('composed_by', $user->id))->count(), 'route' => 'sent.index', 'tone' => 'slate'],
            ['label' => 'Overdue with me (over '.$sla.' working days)', 'value' => (clone $inbox)->where('held_since', '<', WorkingDays::overdueCutoff($sla))->count(), 'route' => 'inbox.index', 'tone' => 'red'],
            ['label' => 'Drafts', 'value' => Document::where('status', DocumentStatus::Draft->value)
                ->where(fn ($q) => $q->where('created_by', $user->id)->orWhere('composed_by', $user->id))->count(), 'route' => 'drafts.index', 'tone' => 'gold'],
        ];

        $awaiting = (clone $inbox)->inboxOrder()->with('holder', 'creator', 'directorate', 'latestTransfer.from')->withCount('attachments')->limit(8)->get();

        $orgWide = null;
        $oldest = null;
        if ($user->isExecutive()) {
            $pending = Document::open()->whereNotNull('directorate_id')
                ->selectRaw('directorate_id, count(*) as n')->groupBy('directorate_id')->pluck('n', 'directorate_id');
            $overdue = Document::overdue($sla)->whereNotNull('directorate_id')
                ->selectRaw('directorate_id, count(*) as n')->groupBy('directorate_id')->pluck('n', 'directorate_id');

            $orgWide = Directorate::active()->ordered()->with('head')->get()
                ->map(fn ($d) => ['directorate' => $d, 'pending' => (int) ($pending[$d->id] ?? 0), 'overdue' => (int) ($overdue[$d->id] ?? 0)]);

            $oldest = Document::overdue($sla)->visibleTo($user)->with('holder', 'directorate')
                ->orderBy('held_since')->limit(8)->get();
        }

        $admin = null;
        if ($user->can('manage users')) {
            $admin = [
                'active_users' => User::active()->count(),
                'inactive_users' => User::where('is_active', false)->count(),
                'awaiting_first_sign_in' => User::active()->where('must_change_password', true)->count(),
                'directorates' => Directorate::count(),
                'current_delegations' => Delegation::current()->count(),
            ];
        }

        $registry = null;
        if ($user->canLogLetters()) {
            $incoming = Document::where('type', DocumentType::Incoming->value)->where('status', '!=', DocumentStatus::Draft->value)
                ->when($user->seesOnlyOwnOffice(), fn ($q) => $q->where(fn ($w) => $w->where('office_id', $user->pa_to_id)->orWhere('created_by', $user->id)));
            $registry = [
                'logged_today' => (clone $incoming)->whereDate('received_at', today())->count(),
                'incoming_overdue' => (clone $incoming)->overdue($sla)->count(),
                'unfiled' => (clone $incoming)->whereNull('file_id')->count(),
                'awaiting_dispatch' => Dispatch::inRegisterOf($user)->where('status', DispatchStatus::Pending->value)->count(),
                'awaiting_delivery' => Dispatch::inRegisterOf($user)->where('status', DispatchStatus::Dispatched->value)->count(),
                'office' => $user->seesOnlyOwnOffice() ? Office::label($user->paTo) : null,
            ];
        }

        // Files: what this person holds, and requests waiting for them as custodian (or Registry)
        $filesPanel = [
            'with_me' => OfficeFile::where('holder_id', $user->id)->orderBy('due_back_on')->limit(6)->get(),
            'to_decide' => FileRequest::where('status', FileRequestStatus::Pending->value)
                ->whereHas('file', fn ($f) => $user->isFileManager() ? $f : $f->where('custodian_id', $user->id))->count(),
            'overdue' => $user->isFileManager() ? OfficeFile::overdue()->count() : null,
        ];
        if ($filesPanel['with_me']->isEmpty() && ! $filesPanel['to_decide'] && ! $user->isFileManager()) {
            $filesPanel = null;
        }

        // Recent circulars to this person (current ones only)
        $circulars = Circular::forUser($user)->where('status', CircularStatus::Published->value)
            ->where(fn ($q) => $q->whereNull('expires_on')->orWhereDate('expires_on', '>=', today()))
            ->with(['issuer', 'reads' => fn ($r) => $r->where('user_id', $user->id)])
            ->orderByDesc('published_at')->limit(5)->get();

        return view('dashboard', [
            'circulars' => $circulars,
            'filesPanel' => $filesPanel,
            'registry' => $registry,
            'user' => $user,
            'myWork' => $myWork,
            'awaiting' => $awaiting,
            'orgWide' => $orgWide,
            'oldest' => $oldest,
            'sla' => $sla,
            'admin' => $admin,
            'actingFor' => $user->currentPrincipals(),
        ]);
    }
}
