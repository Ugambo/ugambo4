<?php

namespace App\Http\Controllers\Assets;

use App\Http\Controllers\Controller;
use App\Models\AssetMaintenance;
use App\Models\Attachment;
use App\Models\FixedAsset;
use App\Models\IctAsset;
use App\Services\Assets\MaintenanceService;
use App\Support\Attachments;
use App\Support\IctAccess;
use App\Support\MaintenanceAccess;
use App\Support\ProcurementAccess;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** The maintenance log and service schedule of fixed assets (Procurement) and ICT equipment (ICT). */
class MaintenanceController extends Controller
{
    public function __construct(private MaintenanceService $service) {}

    public function storeFixed(Request $request, FixedAsset $asset): RedirectResponse
    {
        return $this->store($request, $asset);
    }

    public function storeIct(Request $request, IctAsset $asset): RedirectResponse
    {
        return $this->store($request, $asset);
    }

    public function scheduleFixed(Request $request, FixedAsset $asset): RedirectResponse
    {
        return $this->schedule($request, $asset);
    }

    public function scheduleIct(Request $request, IctAsset $asset): RedirectResponse
    {
        return $this->schedule($request, $asset);
    }

    /** Procurement's list: fixed assets due for service, and the work done this year. */
    public function fixed(Request $request): View
    {
        abort_unless(ProcurementAccess::isOfficer($request->user()) || ProcurementAccess::seesAll($request->user()), 403);

        return $this->board($request, FixedAsset::class, 'procurement');
    }

    public function ict(Request $request): View
    {
        abort_unless($request->user()->canSeeIctRegister(), 403);

        return $this->board($request, IctAsset::class, 'ict');
    }

    public function attachment(Request $request, AssetMaintenance $entry, Attachment $attachment): Response
    {
        $entry->loadMissing('maintainable');
        abort_unless($entry->maintainable && MaintenanceAccess::canSee($request->user(), $entry->maintainable), 403);
        abort_unless($attachment->attachable_type === $entry->getMorphClass() && (int) $attachment->attachable_id === $entry->id, 404);
        abort_unless(Storage::disk($attachment->disk)->exists($attachment->path), 404);

        return Storage::disk($attachment->disk)->download($attachment->path, $attachment->original_name, [
            'Content-Type' => $attachment->mime, 'Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function store(Request $request, Model $asset): RedirectResponse
    {
        abort_unless(MaintenanceAccess::canRecord($request->user(), $asset), 403);
        if ($asset->disposed_on) {
            return back()->withErrors(['description' => 'This asset has been disposed of.']);
        }
        $data = $request->validate(array_merge([
            'kind' => ['required', Rule::in(array_keys(AssetMaintenance::KINDS))],
            'done_on' => ['required', 'date'],
            'description' => ['required', 'string', 'max:5000'],
            'cost' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'done_by' => ['nullable', 'string', 'max:200'],
            'next_due_on' => ['nullable', 'date'],
        ], Attachments::rules()), Attachments::messages());
        $this->service->record($asset, $data, $request->file('attachments'), $request->user());

        return redirect()->to(MaintenanceAccess::url($asset).'#maintenance')->with('status', 'Maintenance recorded.');
    }

    private function schedule(Request $request, Model $asset): RedirectResponse
    {
        abort_unless(MaintenanceAccess::canRecord($request->user(), $asset), 403);
        $data = $request->validate([
            'service_interval_months' => ['nullable', 'integer', 'min:1', 'max:120'],
            'next_service_on' => ['nullable', 'date', 'after_or_equal:today'],
        ]);
        $this->service->schedule($asset, isset($data['service_interval_months']) ? (int) $data['service_interval_months'] : null, $data['next_service_on'] ?? null, $request->user());

        return redirect()->to(MaintenanceAccess::url($asset).'#maintenance')->with('status', 'Service schedule saved.');
    }

    /** @param class-string<Model> $class */
    private function board(Request $request, string $class, string $module): View
    {
        $user = $request->user();
        $year = (int) $request->input('year', now()->year);
        $base = $module === 'ict' ? IctAccess::scopeAssets($class::query(), $user) : ProcurementAccess::scopeAssets($class::query(), $user);
        $due = (clone $base)->whereNull('disposed_on')->serviceDue()->orderBy('next_service_on')->get();
        $log = AssetMaintenance::where('maintainable_type', (new $class)->getMorphClass())
            ->whereIn('maintainable_id', (clone $base)->select('id'))
            ->whereYear('done_on', $year)->with('maintainable', 'recorder')->orderByDesc('done_on')->orderByDesc('id')->get();

        return view('assets.maintenance', [
            'module' => $module, 'due' => $due, 'log' => $log, 'year' => $year, 'notice' => $class::serviceNoticeDays(),
            'byKind' => $log->groupBy('kind')->map(fn ($g) => ['count' => $g->count(), 'cost' => (float) $g->sum('cost')]),
            'total' => (float) $log->sum('cost'),
        ]);
    }
}
