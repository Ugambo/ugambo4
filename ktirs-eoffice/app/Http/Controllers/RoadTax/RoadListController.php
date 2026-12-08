<?php

namespace App\Http\Controllers\RoadTax;

use App\Enums\PlateCategory;
use App\Enums\RoadPaperKind;
use App\Http\Controllers\Controller;
use App\Models\OffenceTicket;
use App\Models\RoadFee;
use App\Models\RoadListItem;
use App\Models\RoadPaper;
use App\Models\Vehicle;
use App\Support\RoadTaxAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Road taxes → Lists: the kinds of paper and permit, the offences and the kinds of vehicle. Road Taxes
 * managers add entries, rename them and switch them off. Built-in entries are never removed, and
 * whether a built-in paper is for a person or runs out stays as it is, since the e-Office relies on it.
 */
class RoadListController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->canSeeRoadTaxes(), 403);
        $list = array_key_exists((string) $request->query('list'), RoadListItem::LISTS) ? (string) $request->query('list') : RoadListItem::PAPER;
        $entries = RoadListItem::entries($list);

        return view('road-taxes.lists.index', [
            'list' => $list, 'lists' => RoadListItem::LISTS, 'entries' => $entries, 'used' => $this->used($list),
            'plateCategories' => PlateCategory::options(), 'isManager' => RoadTaxAccess::isManager($request->user()),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(RoadTaxAccess::isManager($request->user()), 403);
        $list = (string) $request->input('list');
        abort_unless(array_key_exists($list, RoadListItem::LISTS), 404);
        $request->merge(['short_code' => filled($request->input('short_code')) ? strtoupper(trim((string) $request->input('short_code'))) : null]);
        $data = $request->validate([
            'label' => ['required', 'string', 'max:120', $this->uniqueLabel($list)],
            ...$this->detailRules($list),
            'for_person' => ['nullable', 'boolean'], 'has_expiry' => ['nullable', 'boolean'],
            'amount' => ['nullable', 'numeric', 'min:0', 'max:99999999'], 'validity_months' => ['nullable', 'integer', 'min:1', 'max:120'],
        ]);

        $entry = DB::transaction(function () use ($list, $data) {
            $entry = new RoadListItem([
                'list' => $list, 'code' => RoadListItem::codeFor($list, $data['label']), 'label' => $data['label'],
                'short_code' => $list === RoadListItem::PAPER ? $this->shortCode($data['short_code'] ?? null, $data['label']) : null,
                'for_person' => $list === RoadListItem::PAPER && ! empty($data['for_person']),
                'has_expiry' => $list === RoadListItem::PAPER && ! empty($data['has_expiry']),
                'plate_category' => $list === RoadListItem::VEHICLE_TYPE ? $data['plate_category'] : null,
                'is_active' => true, 'sort_order' => $data['sort_order'] ?? ((int) RoadListItem::where('list', $list)->max('sort_order') + 10),
            ]);
            $entry->is_builtin = false;
            $entry->save();
            // A paper's fee or an offence's fine can be set at once; otherwise it is added under Fees.
            if ($list !== RoadListItem::VEHICLE_TYPE && filled($data['amount'] ?? null)) {
                RoadFee::create(['item' => $list === RoadListItem::OFFENCE ? $entry->feeItem() : $entry->code, 'vehicle_type' => null, 'amount' => $data['amount'],
                    'validity_months' => $entry->expires() ? ($data['validity_months'] ?? null) : null]);
            }

            return $entry;
        });

        return redirect()->route('road-taxes.lists.index', ['list' => $list])->with('status', $entry->label.' added'.(filled($data['amount'] ?? null) || $list === RoadListItem::VEHICLE_TYPE ? '.' : ': set its '.($list === RoadListItem::OFFENCE ? 'fine' : 'fee').' under Fees.'));
    }

    public function update(Request $request, RoadListItem $entry): RedirectResponse
    {
        abort_unless(RoadTaxAccess::isManager($request->user()), 403);
        $request->merge(['short_code' => filled($request->input('short_code')) ? strtoupper(trim((string) $request->input('short_code'))) : null]);
        $data = $request->validate([
            'label' => ['required', 'string', 'max:120', $this->uniqueLabel($entry->list, $entry->id)],
            ...$this->detailRules($entry->list, $entry),
            'is_active' => ['nullable', 'boolean'], 'for_person' => ['nullable', 'boolean'], 'has_expiry' => ['nullable', 'boolean'],
        ]);

        $active = (bool) ($data['is_active'] ?? false);
        if (! $active && $entry->list === RoadListItem::PAPER && $entry->is(RoadPaperKind::Registration)) {
            return back()->withErrors(['is_active' => 'Registration cannot be switched off: every vehicle added to the register is registered with it.']);
        }
        $entry->fill(['label' => $data['label'], 'is_active' => $active, 'sort_order' => $data['sort_order'] ?? $entry->sort_order]);
        if ($entry->list === RoadListItem::PAPER) {
            // Blank keeps the short code: changing it changes the numbers of papers issued from now on.
            $entry->short_code = filled($data['short_code'] ?? null) ? $data['short_code'] : ($entry->short_code ?: $this->shortCode(null, $data['label']));
            // What a paper is can change only for one added here and not yet issued.
            if (! $entry->is_builtin && ! ($this->used(RoadListItem::PAPER)[$entry->code] ?? 0)) {
                $entry->for_person = ! empty($data['for_person']);
                $entry->has_expiry = ! empty($data['has_expiry']);
            }
        }
        if ($entry->list === RoadListItem::VEHICLE_TYPE) {
            $entry->plate_category = $data['plate_category'];
        }
        $entry->save();

        return redirect()->route('road-taxes.lists.index', ['list' => $entry->list])->with('status', $entry->label.' saved.');
    }

    /** Only an entry added here, and never used, can be removed; any other is switched off instead. */
    public function destroy(Request $request, RoadListItem $entry): RedirectResponse
    {
        abort_unless(RoadTaxAccess::isManager($request->user()), 403);
        if ($entry->is_builtin || ($this->used($entry->list)[$entry->code] ?? 0) > 0) {
            return back()->withErrors(['entry' => $entry->label.' is in use or built in: switch it off instead.']);
        }
        DB::transaction(function () use ($entry) {
            match ($entry->list) {
                RoadListItem::PAPER => RoadFee::where('item', $entry->code)->delete(),
                RoadListItem::OFFENCE => RoadFee::where('item', $entry->feeItem())->delete(),
                default => RoadFee::where('vehicle_type', $entry->code)->delete(),
            };
            $entry->delete();
        });

        return redirect()->route('road-taxes.lists.index', ['list' => $entry->list])->with('status', $entry->label.' removed.');
    }

    /** No two entries of a list with the same name, whatever the capitals. */
    private function uniqueLabel(string $list, ?int $ignore = null): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) use ($list, $ignore) {
            $taken = RoadListItem::where('list', $list)->whereRaw('lower(label) = ?', [mb_strtolower(trim((string) $value))])
                ->when($ignore, fn ($q) => $q->whereKeyNot($ignore))->exists();
            if ($taken) {
                $fail('That name is already in the list.');
            }
        };
    }

    /** @return array<string, array<int, mixed>> */
    private function detailRules(string $list, ?RoadListItem $entry = null): array
    {
        return array_filter([
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'short_code' => $list === RoadListItem::PAPER ? ['nullable', 'string', 'max:6', 'regex:/^[A-Za-z0-9]+$/',
                Rule::unique('road_list_items')->where('list', RoadListItem::PAPER)->ignore($entry?->id)] : null,
            'plate_category' => $list === RoadListItem::VEHICLE_TYPE ? ['required', Rule::enum(PlateCategory::class)] : null,
        ]);
    }

    private function shortCode(?string $given, string $label): string
    {
        if (filled($given)) {
            return $given;
        }
        // Initials of the name, e.g. "Tinted glass permit" → TGP, made unique if needed.
        $base = strtoupper(substr(implode('', array_map(fn ($w) => $w[0], preg_split('/[^A-Za-z0-9]+/', $label, -1, PREG_SPLIT_NO_EMPTY))), 0, 5)) ?: 'P';
        $code = $base;
        for ($i = 2; RoadListItem::where('list', RoadListItem::PAPER)->where('short_code', $code)->exists(); $i++) {
            $code = substr($base, 0, 4).$i;
        }

        return $code;
    }

    /** How many records use each code of a list. @return array<string, int> */
    private function used(string $list): array
    {
        [$query, $column] = match ($list) {
            RoadListItem::PAPER => [RoadPaper::query(), 'kind'],
            RoadListItem::OFFENCE => [OffenceTicket::query(), 'offence'],
            default => [Vehicle::query(), 'vehicle_type'],
        };

        return $query->toBase()->selectRaw($column.' as code, count(*) as n')->groupBy($column)->pluck('n', 'code')->map(fn ($n) => (int) $n)->all();
    }
}
