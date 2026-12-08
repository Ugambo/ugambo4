<?php

namespace App\Http\Controllers\RoadTax;

use App\Http\Controllers\Controller;
use App\Models\RoadFee;
use App\Models\RoadListItem;
use App\Support\RoadTaxAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** The fee schedule: the fee and validity of each paper, and each offence's fine, by kind of vehicle (or any). */
class RoadFeeController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->canSeeRoadTaxes(), 403);
        $order = array_flip(array_keys(RoadFee::itemOptions()));

        return view('road-taxes.fees.index', [
            'fees' => RoadFee::all()->sortBy(fn ($f) => sprintf('%03d|%s', $order[$f->item] ?? 999, $f->vehicle_type?->value ?? ''))->values(),
            'items' => RoadFee::itemOptions(), 'types' => RoadListItem::entries(RoadListItem::VEHICLE_TYPE)->map->label()->all(), 'isManager' => RoadTaxAccess::isManager($request->user()),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(RoadTaxAccess::isManager($request->user()), 403);
        $data = $request->validate([
            'item' => ['required', Rule::in(array_keys(RoadFee::itemOptions()))],
            'vehicle_type' => ['nullable', Rule::in(RoadListItem::codes(RoadListItem::VEHICLE_TYPE)), Rule::unique('road_fees')->where(fn ($q) => $q->where('item', $request->input('item'))->where('vehicle_type', $request->input('vehicle_type')))],
            'amount' => ['required', 'numeric', 'min:0', 'max:99999999'], 'validity_months' => ['nullable', 'integer', 'min:1', 'max:120'],
        ], ['vehicle_type.unique' => 'That fee is already in the schedule: change it below.']);
        if (blank($data['vehicle_type'] ?? null) && RoadFee::where('item', $data['item'])->whereNull('vehicle_type')->exists()) {
            return back()->withErrors(['vehicle_type' => 'That fee is already in the schedule: change it below.'])->withInput();
        }
        $fee = RoadFee::create($data);
        $this->log($request, $fee, 'fee_added', 'Added '.$fee->itemLabel().($fee->vehicle_type ? ' ('.$fee->vehicle_type->label().')' : '').': ₦'.number_format((float) $fee->amount, 2));

        return back()->with('status', 'Fee added.');
    }

    public function update(Request $request, RoadFee $fee): RedirectResponse
    {
        abort_unless(RoadTaxAccess::isManager($request->user()), 403);
        $data = $request->validate(['amount' => ['required', 'numeric', 'min:0', 'max:99999999'], 'validity_months' => ['nullable', 'integer', 'min:1', 'max:120']]);
        $old = (float) $fee->amount;
        $fee->update($data);
        $this->log($request, $fee, 'fee_changed', 'Changed '.$fee->itemLabel().($fee->vehicle_type ? ' ('.$fee->vehicle_type->label().')' : '').' from ₦'.number_format($old, 2).' to ₦'.number_format((float) $fee->amount, 2));

        return back()->with('status', 'Fee changed.');
    }

    public function destroy(Request $request, RoadFee $fee): RedirectResponse
    {
        abort_unless(RoadTaxAccess::isManager($request->user()), 403);
        $this->log($request, $fee, 'fee_removed', 'Removed '.$fee->itemLabel().($fee->vehicle_type ? ' ('.$fee->vehicle_type->label().')' : ''));
        $fee->delete();

        return back()->with('status', 'Fee removed.');
    }

    private function log(Request $request, RoadFee $fee, string $event, string $text): void
    {
        activity('road_taxes')->causedBy($request->user())->performedOn($fee)->event($event)->log($text);
    }
}
