<?php

namespace App\Http\Controllers\Travel;

use App\Http\Controllers\Controller;
use App\Models\TravelDayBand;
use App\Models\TravelReason;
use App\Support\TravelAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The day trip rules, kept on the rates page by Finance & Accounts and the EC: the share of the night rate
 * paid by kilometres covered, and the reasons for travel with the share of that a day trip for each carries.
 */
class TravelDayRuleController extends Controller
{
    public function storeBand(Request $request): RedirectResponse
    {
        $this->authorizeEdit($request);
        $band = TravelDayBand::create($this->band($request, null));
        activity('travel')->causedBy($request->user())->performedOn($band)->event('day_band_added')->log('Added the day trip band '.$band->rangeLabel());

        return back()->with('status', 'Distance band added.');
    }

    public function updateBand(Request $request, TravelDayBand $band): RedirectResponse
    {
        $this->authorizeEdit($request);
        $band->update($this->band($request, $band));
        activity('travel')->causedBy($request->user())->performedOn($band)->event('day_band_changed')
            ->withProperties($band->getChanges())->log('Changed the day trip band '.$band->rangeLabel());

        return back()->with('status', 'Distance band '.$band->rangeLabel().' saved. It applies to requests made from now on.');
    }

    public function destroyBand(Request $request, TravelDayBand $band): RedirectResponse
    {
        $this->authorizeEdit($request);
        activity('travel')->causedBy($request->user())->event('day_band_removed')->log('Removed the day trip band '.$band->rangeLabel());
        $band->delete();

        return back()->with('status', 'Distance band removed.');
    }

    public function storeReason(Request $request): RedirectResponse
    {
        $this->authorizeEdit($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('travel_reasons', 'name')],
            'day_share' => ['required', 'integer', 'min:0', 'max:100'],
        ]);
        $reason = TravelReason::create($data + ['active' => true]);
        activity('travel')->causedBy($request->user())->performedOn($reason)->event('reason_added')->log('Added the travel reason '.$reason->name);

        return back()->with('status', 'Reason added.');
    }

    public function updateReason(Request $request, TravelReason $reason): RedirectResponse
    {
        $this->authorizeEdit($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('travel_reasons', 'name')->ignore($reason->id)],
            'day_share' => ['required', 'integer', 'min:0', 'max:100'], 'active' => ['nullable', 'boolean'],
        ]);
        $reason->update(['name' => $data['name'], 'day_share' => $data['day_share'], 'active' => (bool) ($data['active'] ?? false)]);
        activity('travel')->causedBy($request->user())->performedOn($reason)->event('reason_changed')
            ->withProperties($reason->getChanges())->log('Changed the travel reason '.$reason->name);

        return back()->with('status', 'Reason "'.$reason->name.'" saved.');
    }

    private function authorizeEdit(Request $request): void
    {
        abort_unless(TravelAccess::isFinance($request->user()) || $request->user()->isEc(), 403);
    }

    private function band(Request $request, ?TravelDayBand $band): array
    {
        $data = $request->validate([
            'km_from' => ['required', 'integer', 'min:0', 'max:100000'], 'km_to' => ['nullable', 'integer', 'min:0', 'max:100000', 'gte:km_from'],
            'share' => ['required', 'integer', 'min:0', 'max:100'],
        ], ['km_to.gte' => 'The band must end at or above where it starts.']);
        $data['km_to'] = $data['km_to'] ?? null;
        $to = $data['km_to'] ?? PHP_INT_MAX;
        $overlap = TravelDayBand::where('km_from', '<=', $to)->where(fn ($q) => $q->whereNull('km_to')->orWhere('km_to', '>=', $data['km_from']))
            ->when($band, fn ($q) => $q->whereKeyNot($band->id))->first();
        if ($overlap) {
            throw ValidationException::withMessages(['km_from' => 'Those kilometres overlap the band '.$overlap->rangeLabel().'.']);
        }

        return $data;
    }
}
