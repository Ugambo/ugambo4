<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Models\User;
use App\Services\DocumentPdfService;
use App\Support\CsvReader;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Spatie\Activitylog\Models\Activity;
use Symfony\Component\HttpFoundation\Response;

/**
 * The audit log (administrators with audit rights, auditors and the EC):
 * sign-ins, views of confidential items, every action, download and admin
 * change. Filtered lists can be exported to Excel (CSV) or PDF; the export
 * itself is recorded.
 */
class AuditLogController extends Controller
{
    private const PDF_LIMIT = 2000;

    public function index(Request $request): View|Response
    {
        abort_unless($request->user()->canViewAuditLog(), 403);

        $filters = $request->validate([
            'log' => ['nullable', 'string', 'max:40'],
            'event' => ['nullable', 'string', 'max:60'],
            'user' => ['nullable', 'integer'],
            'q' => ['nullable', 'string', 'max:100'],
            'ip' => ['nullable', 'string', 'max:45'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'export' => ['nullable', 'in:csv,pdf'],
        ]);

        $query = $this->query($filters);

        if ($export = $filters['export'] ?? null) {
            activity('admin')->causedBy($request->user())->event('audit_export')
                ->withProperties(['format' => $export, 'filters' => array_filter(collect($filters)->except('export')->all()), 'ip' => $request->ip()])
                ->log('Exported the audit log');

            return $export === 'csv' ? $this->csv($query) : $this->pdf($query, $filters, $request->user());
        }

        return view('admin.audit-log.index', [
            'activities' => $query->with(['causer', 'subject'])->paginate(50)->withQueryString(),
            'filters' => $filters,
            'logs' => Activity::query()->distinct()->orderBy('log_name')->pluck('log_name'),
            'events' => Activity::query()->whereNotNull('event')->when($filters['log'] ?? null, fn ($q, $l) => $q->where('log_name', $l))
                ->distinct()->orderBy('event')->pluck('event'),
            'users' => User::orderBy('name')->get(['id', 'name', 'staff_id']),
        ]);
    }

    private function query(array $filters): Builder
    {
        return Activity::query()
            ->when($filters['log'] ?? null, fn ($q, $log) => $q->where('log_name', $log))
            ->when($filters['event'] ?? null, fn ($q, $e) => $q->where('event', $e))
            ->when($filters['user'] ?? null, fn ($q, $id) => $q->where('causer_type', (new User)->getMorphClass())->where('causer_id', $id))
            ->when($filters['q'] ?? null, fn ($q, $term) => $q->where(fn ($w) => $w->where('description', 'like', "%{$term}%")->orWhere('properties', 'like', "%{$term}%")))
            ->when($filters['ip'] ?? null, fn ($q, $ip) => $q->where('properties', 'like', '%"ip":"'.str_replace(['%', '_'], ['\%', '\_'], $ip).'%'))
            ->when($filters['from'] ?? null, fn ($q, $d) => $q->whereDate('created_at', '>=', $d))
            ->when($filters['to'] ?? null, fn ($q, $d) => $q->whereDate('created_at', '<=', $d))
            ->latest('id');
    }

    /** One readable line per entry: what it was about. */
    public static function subjectLabel(Activity $a): ?string
    {
        $s = $a->subject;
        if (! $s) {
            return $a->subject_type ? class_basename($a->subject_type).' #'.$a->subject_id : null;
        }

        return class_basename($s).': '.($s->reference ?? $s->file_number ?? $s->dispatch_number ?? $s->name ?? $s->title ?? $s->key ?? '#'.$s->getKey());
    }

    /** Details without the IP and browser, which have their own columns. */
    public static function details(Activity $a): string
    {
        $props = $a->properties?->toArray() ?? [];
        unset($props['ip'], $props['user_agent']);

        return $props ? json_encode($props, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : '';
    }

    private function csv(Builder $query): Response
    {
        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['When', 'Who', 'Staff ID', 'Category', 'Event', 'What', 'About', 'IP address', 'Details']);
            $query->with(['causer', 'subject'])->chunk(1000, function ($rows) use ($out) {
                foreach ($rows as $a) {
                    fputcsv($out, array_map([CsvReader::class, 'safe'], [
                        $a->created_at->format('Y-m-d H:i:s'), $a->causer?->name ?? 'System / not signed in', $a->causer?->staff_id,
                        $a->log_name, $a->event, $a->description, self::subjectLabel($a), $a->properties['ip'] ?? '', self::details($a),
                    ]));
                }
            });
            fclose($out);
        }, 'audit-log-'.now()->format('Y-m-d-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function pdf(Builder $query, array $filters, User $user): Response
    {
        $total = (clone $query)->count();

        return Pdf::loadView('pdf.audit-log', [
            'activities' => $query->with(['causer', 'subject'])->limit(self::PDF_LIMIT)->get(),
            'total' => $total,
            'limit' => self::PDF_LIMIT,
            'filters' => array_filter(collect($filters)->except('export')->all()),
            'org' => ['name' => Setting::get('org_name'), 'short' => Setting::get('org_short_name')],
            'logo' => app(DocumentPdfService::class)->logoDataUri(),
            'printedBy' => $user,
        ])->setPaper('a4', 'landscape')->setOption(['isRemoteEnabled' => false])
            ->download('audit-log-'.now()->format('Y-m-d-His').'.pdf');
    }
}
