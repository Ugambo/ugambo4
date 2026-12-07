<?php

namespace App\Http\Controllers\TaxpayerServices;

use App\Enums\OutreachKind;
use App\Http\Controllers\Controller;
use App\Models\OutreachEvent;
use App\Support\TaxpayerServiceAccess;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Taxpayer education and outreach: workshops, radio programmes, market visits and the like. */
class OutreachController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->canSeeTaxpayerService(), 403);
        $filters = $request->validate(['kind' => ['nullable', Rule::enum(OutreachKind::class)], 'year' => ['nullable', 'integer', 'min:2000', 'max:2100']]);
        $year = (int) ($filters['year'] ?? today()->year);
        $events = TaxpayerServiceAccess::scope(OutreachEvent::query(), $user)->with('office', 'creator')
            ->whereBetween('held_on', ["{$year}-01-01", "{$year}-12-31"])
            ->when($filters['kind'] ?? null, fn ($q, $k) => $q->where('kind', $k))
            ->latest('held_on')->latest('id')->paginate(25)->withQueryString();

        return view('taxpayer-service.outreach.index', [
            'events' => $events, 'filters' => ['year' => $year] + $filters, 'kinds' => OutreachKind::options(),
            'canAdd' => TaxpayerServiceAccess::canRecord($user), 'isManager' => TaxpayerServiceAccess::isManager($user),
        ]);
    }

    public function create(Request $request): View
    {
        abort_unless(TaxpayerServiceAccess::canRecord($request->user()), 403);

        return $this->form($request, new OutreachEvent(['held_on' => today()]));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $event = OutreachEvent::create($data + ['created_by' => $request->user()->id]);
        activity('taxpayer_service')->causedBy($request->user())->performedOn($event)->event('outreach_recorded')->log('Recorded outreach: '.$event->title);

        return redirect()->route('taxpayer-service.outreach.index', ['year' => $event->held_on->year])->with('status', 'Outreach recorded.');
    }

    public function edit(Request $request, OutreachEvent $outreach): View
    {
        $this->mustEdit($request, $outreach);

        return $this->form($request, $outreach);
    }

    public function update(Request $request, OutreachEvent $outreach): RedirectResponse
    {
        $this->mustEdit($request, $outreach);
        $outreach->update($this->validated($request));
        activity('taxpayer_service')->causedBy($request->user())->performedOn($outreach)->event('outreach_updated')->log('Updated outreach: '.$outreach->title);

        return redirect()->route('taxpayer-service.outreach.index', ['year' => $outreach->held_on->year])->with('status', 'Outreach updated.');
    }

    public function destroy(Request $request, OutreachEvent $outreach): RedirectResponse
    {
        abort_unless(TaxpayerServiceAccess::isManager($request->user()), 403);
        activity('taxpayer_service')->causedBy($request->user())->event('outreach_deleted')->withProperties(['title' => $outreach->title, 'held_on' => $outreach->held_on->toDateString()])
            ->log('Deleted outreach record: '.$outreach->title);
        $outreach->delete();

        return redirect()->route('taxpayer-service.outreach.index')->with('status', 'Outreach record deleted.');
    }

    private function form(Request $request, OutreachEvent $event): View
    {
        $user = $request->user();

        return view('taxpayer-service.outreach.form', [
            'event' => $event, 'kinds' => OutreachKind::options(), 'offices' => TaxpayerServiceAccess::workOffices($user), 'atHq' => TaxpayerServiceAccess::worksAtHq($user),
            'isManager' => TaxpayerServiceAccess::isManager($user),
        ]);
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'], 'kind' => ['required', Rule::enum(OutreachKind::class)], 'held_on' => ['required', 'date', 'before_or_equal:today'],
            'place' => ['required', 'string', 'max:255'], 'audience' => ['nullable', 'string', 'max:255'], 'attendance' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'revenue_centre_id' => ['nullable', 'integer', 'exists:revenue_centres,id'], 'notes' => ['nullable', 'string', 'max:5000'],
        ], ['held_on.before_or_equal' => 'Record outreach once it has taken place.']);
        $data['revenue_centre_id'] = ($data['revenue_centre_id'] ?? null) ? (int) $data['revenue_centre_id'] : null;
        if (! TaxpayerServiceAccess::canWorkAt($request->user(), $data['revenue_centre_id'])) {
            throw ValidationException::withMessages(['revenue_centre_id' => 'You do not work on taxpayer service at this office.']);
        }

        return $data;
    }

    /** The person who recorded it, the desk at its office, or a manager. */
    private function mustEdit(Request $request, OutreachEvent $event): void
    {
        $user = $request->user();
        if (! ($event->created_by === $user->id || TaxpayerServiceAccess::canWorkAt($user, $event->revenue_centre_id))) {
            throw new AuthorizationException('You cannot change this record.');
        }
    }
}
