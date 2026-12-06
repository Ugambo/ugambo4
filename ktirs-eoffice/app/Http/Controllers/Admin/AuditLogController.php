<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Spatie\Activitylog\Models\Activity;

/** Basic audit-log viewer (Admin with audit rights, and the EC). Exports come in Phase 6. */
class AuditLogController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->canViewAuditLog(), 403);

        $filters = $request->validate([
            'log' => ['nullable', 'string', 'max:40'],
            'user' => ['nullable', 'integer'],
            'q' => ['nullable', 'string', 'max:100'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        $activities = Activity::query()
            ->with(['causer', 'subject'])
            ->when($filters['log'] ?? null, fn ($q, $log) => $q->where('log_name', $log))
            ->when($filters['user'] ?? null, fn ($q, $id) => $q->where('causer_type', User::class)->where('causer_id', $id))
            ->when($filters['q'] ?? null, fn ($q, $term) => $q->where(fn ($w) => $w->where('description', 'like', "%{$term}%")->orWhere('properties', 'like', "%{$term}%")))
            ->when($filters['from'] ?? null, fn ($q, $d) => $q->whereDate('created_at', '>=', $d))
            ->when($filters['to'] ?? null, fn ($q, $d) => $q->whereDate('created_at', '<=', $d))
            ->latest('id')
            ->paginate(50)->withQueryString();

        return view('admin.audit-log.index', [
            'activities' => $activities,
            'filters' => $filters,
            'logs' => Activity::query()->distinct()->orderBy('log_name')->pluck('log_name'),
            'users' => User::orderBy('name')->get(['id', 'name', 'staff_id']),
        ]);
    }
}
