<?php

namespace App\Http\Controllers\Travel;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Models\TravelDayBand;
use App\Models\TravelRate;
use App\Models\TravelReason;
use App\Models\TravelRequest;
use App\Support\TravelAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Travel rates and settings: the allowance per night by grade level band, days to retire, the EC threshold. Everyone reads them; Administration & General Services and Super Admins change them. */
class TravelRateController extends Controller
{
    public function index(Request $request): View
    {
        return view('travel.rates', ['rates' => TravelRate::orderBy('gl_from')->get(), 'dayBands' => TravelDayBand::orderBy('km_from')->get(),
            'reasons' => TravelReason::orderByDesc('active')->orderBy('name')->get(), 'canEdit' => self::canEdit($request),
            'retireDays' => (int) Setting::get('travel_retire_days', 10), 'threshold' => (float) Setting::get('travel_ec_threshold', 1000000)]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(self::canEdit($request), 403);
        $rate = TravelRate::create($this->validated($request, null));
        activity('travel')->causedBy($request->user())->performedOn($rate)->event('rate_added')->log('Added the travel rate band '.$rate->bandLabel());

        return back()->with('status', 'Band added.');
    }

    public function update(Request $request, TravelRate $rate): RedirectResponse
    {
        abort_unless(self::canEdit($request), 403);
        $rate->update($this->validated($request, $rate));
        activity('travel')->causedBy($request->user())->performedOn($rate)->event('rate_changed')
            ->withProperties($rate->getChanges())->log('Changed the travel rate band '.$rate->bandLabel());

        return back()->with('status', 'Rates for '.$rate->label.' saved. They apply to requests made from now on.');
    }

    public function destroy(Request $request, TravelRate $rate): RedirectResponse
    {
        abort_unless(self::canEdit($request), 403);
        activity('travel')->causedBy($request->user())->event('rate_removed')->log('Removed the travel rate band '.$rate->bandLabel());
        $rate->delete();

        return back()->with('status', 'Band removed.');
    }

    /** The two travel settings: working days to retire after return, and the estimate that needs the EC. */
    public function settings(Request $request): RedirectResponse
    {
        abort_unless(self::canEdit($request), 403);
        $data = $request->validate([
            'travel_retire_days' => ['required', 'integer', 'min:1', 'max:60'],
            'travel_ec_threshold' => ['required', 'integer', 'min:0', 'max:1000000000'],
        ]);
        $before = ['travel_retire_days' => (int) Setting::get('travel_retire_days', 10), 'travel_ec_threshold' => (int) Setting::get('travel_ec_threshold', 1000000)];
        foreach ($data as $key => $value) {
            Setting::put($key, (string) $value);
        }
        activity('travel')->causedBy($request->user())->event('travel_settings_changed')->withProperties(['old' => $before, 'new' => $data])
            ->log('Set travel: retire within '.$data['travel_retire_days'].' working days; the EC approves from '.TravelRequest::naira($data['travel_ec_threshold']));

        return back()->with('status', 'Travel settings saved. The EC threshold applies to requests made from now on; the days to retire to every trip not yet retired.');
    }

    private static function canEdit(Request $request): bool
    {
        return TravelAccess::canSetRates($request->user());
    }

    private function validated(Request $request, ?TravelRate $rate): array
    {
        $data = $request->validate([
            'label' => ['required', 'string', 'max:60'], 'gl_from' => ['required', 'integer', 'min:1', 'max:17'],
            'gl_to' => ['required', 'integer', 'min:1', 'max:17', 'gte:gl_from'],
            'within_state' => ['required', 'numeric', 'min:0', 'max:99999999'], 'outside_state' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'abroad' => ['required', 'numeric', 'min:0', 'max:99999999'],
        ], ['gl_to.gte' => 'The band must end at or above where it starts.']);
        $overlap = TravelRate::where('gl_from', '<=', $data['gl_to'])->where('gl_to', '>=', $data['gl_from'])
            ->when($rate, fn ($q) => $q->whereKeyNot($rate->id))->first();
        if ($overlap) {
            throw ValidationException::withMessages(['gl_from' => 'Those grade levels overlap '.$overlap->bandLabel().'.']);
        }

        return $data;
    }
}
