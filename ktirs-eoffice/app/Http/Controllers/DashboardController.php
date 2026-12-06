<?php

namespace App\Http\Controllers;

use App\Models\Delegation;
use App\Models\Directorate;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Phase 1 shell. Work-item figures (awaiting action, pending, overdue,
 * circulars) are wired to real data when the memo module lands in Phase 2.
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $user = $request->user()->load('directorate', 'department');

        $myWork = [
            ['label' => 'Awaiting my action', 'value' => 0, 'route' => 'inbox.index', 'tone' => 'brand'],
            ['label' => 'Sent by me, pending', 'value' => 0, 'route' => 'sent.index', 'tone' => 'slate'],
            ['label' => 'Overdue (over '.Setting::get('sla_working_days').' working days)', 'value' => 0, 'route' => 'inbox.index', 'tone' => 'red'],
            ['label' => 'Unread circulars', 'value' => 0, 'route' => 'circulars.index', 'tone' => 'gold'],
        ];

        $orgWide = null;
        if ($user->isExecutive()) {
            $orgWide = Directorate::active()->ordered()->with('head')->get()
                ->map(fn ($d) => ['directorate' => $d, 'pending' => 0, 'overdue' => 0]);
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

        return view('dashboard', [
            'user' => $user,
            'myWork' => $myWork,
            'orgWide' => $orgWide,
            'admin' => $admin,
            'actingFor' => $user->currentPrincipals(),
        ]);
    }
}
