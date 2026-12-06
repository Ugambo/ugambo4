<?php

namespace Database\Seeders;

use App\Enums\DocumentType;
use App\Enums\StockVoucherKind;
use App\Enums\Urgency;
use App\Models\Directorate;
use App\Models\Document;
use App\Models\StockItem;
use App\Models\Store;
use App\Models\User;
use App\Services\DocumentWorkflow;
use App\Services\Stores\StoreService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Sample stores for the DEMO users: a Main Store kept by the storekeeper
 * (DEMO-0035) under Administration & General Services, and a Plate Store (Road Taxes); a catalogue with opening
 * balances, supplier receipts, a requisition issued in part and confirmed, one
 * waiting to be issued, and a write-off waiting for the Director of Administration & General Services. All content,
 * suppliers and prices are fictitious.
 */
class DemoStoresSeeder extends Seeder
{
    public function run(StoreService $stores, DocumentWorkflow $flow): void
    {
        if (Store::exists()) {
            return;
        }
        config(['queue.default' => 'sync', 'mail.default' => 'log']);

        $u = fn (string $staffId) => User::where('staff_id', $staffId)->first();
        $keeper = $u('DEMO-0035');
        $dirA = $u('DEMO-0010');
        $staffA = $u('DEMO-0011');
        $dirB = $u('DEMO-0013');
        $staffB2 = $u('DEMO-0014');
        if (! $keeper || ! $dirA || ! $staffA || ! $dirB || ! $staffB2) {
            return;
        }
        $at = function (int $daysAgo, callable $fn) {
            Carbon::setTestNow(now()->subDays($daysAgo)->setTime(10, 30));
            try {
                return $fn();
            } finally {
                Carbon::setTestNow();
            }
        };
        $dir = fn (string $abbr) => Directorate::where('abbreviation', $abbr)->value('id');

        $main = Store::create(['name' => 'Main Store', 'code' => 'MAIN', 'location' => 'Headquarters, ground floor, room G12', 'directorate_id' => $dir('AGSD'), 'keeper_id' => $keeper->id, 'is_active' => true]);
        $plates = Store::create(['name' => 'Plate Store', 'code' => 'PLT', 'location' => 'Motor licensing office, secure room', 'directorate_id' => $dir('RTD'), 'keeper_id' => $keeper->id, 'is_active' => true]);

        // code, name, category, unit, reorder level, opening qty, unit cost (₦)
        $catalogue = [
            ['STN-001', 'A4 paper, 80gsm', 'stationery', 'ream', 20, 60, 4500],
            ['STN-002', 'Ruled foolscap', 'stationery', 'ream', 5, 25, 3800],
            ['STN-003', 'Ballpoint pens, blue (box of 50)', 'stationery', 'box', 4, 12, 3500],
            ['STN-004', 'Envelopes, A4 brown (pack of 50)', 'stationery', 'pack', 5, 18, 4200],
            ['STN-005', 'Flat files', 'stationery', 'piece', 50, 300, 250],
            ['STN-006', 'Staples 24/6 (box)', 'stationery', 'box', 10, 40, 600],
            ['PRT-001', 'Revenue receipt booklets (50 leaves)', 'printed_forms', 'booklet', 100, 450, 1800],
            ['PRT-002', 'Direct assessment forms (pad)', 'printed_forms', 'pad', 20, 60, 2500],
            ['ICT-010', 'Toner cartridge, 85A', 'ict_consumables', 'piece', 4, 6, 28000],
            ['ICT-020', 'Flash drive, 32 GB', 'ict_consumables', 'piece', 5, 15, 6500],
            ['CLN-001', 'Liquid detergent (5 litres)', 'cleaning', 'gallon', 4, 10, 7500],
            ['CLN-002', 'Toilet tissue (pack of 12)', 'cleaning', 'pack', 6, 20, 5400],
        ];
        $items = [];
        $opening = [];
        foreach ($catalogue as [$code, $name, $cat, $unit, $reorder, $qty, $cost]) {
            $items[$code] = StockItem::create(['code' => $code, 'name' => $name, 'category' => $cat, 'unit' => $unit, 'reorder_level' => $reorder, 'is_active' => true]);
            $opening[] = ['stock_item_id' => $items[$code]->id, 'quantity' => $qty, 'unit_cost' => $cost];
        }
        $items['NP-001'] = StockItem::create(['code' => 'NP-001', 'name' => 'Number plate blank, private', 'category' => 'number_plates', 'unit' => 'pair', 'reorder_level' => 200, 'is_active' => true]);
        $items['NP-002'] = StockItem::create(['code' => 'NP-002', 'name' => 'Number plate blank, commercial', 'category' => 'number_plates', 'unit' => 'pair', 'reorder_level' => 100, 'is_active' => true]);

        $at(45, fn () => $stores->record(StockVoucherKind::Opening, $main, ['notes' => 'Opening balances from the stock count before go-live.'], $opening, $keeper));
        $at(45, fn () => $stores->record(StockVoucherKind::Opening, $plates, ['notes' => 'Opening balances from the plate register.'], [
            ['stock_item_id' => $items['NP-001']->id, 'quantity' => 900, 'unit_cost' => 1200],
            ['stock_item_id' => $items['NP-002']->id, 'quantity' => 150, 'unit_cost' => 1500],
        ], $keeper));

        // Supplier deliveries
        $at(20, fn () => $stores->record(StockVoucherKind::Receipt, $main, [
            'supplier' => 'Sample Stationers Ltd', 'supplier_reference' => 'INV/2026/0412', 'order_reference' => 'LPO/KTIRS/2026/033',
            'inspected_by' => 'Store receipt committee (sample)', 'occurred_at' => now(),
        ], [
            ['stock_item_id' => $items['STN-001']->id, 'quantity' => 40, 'unit_cost' => 4800],
            ['stock_item_id' => $items['STN-004']->id, 'quantity' => 10, 'unit_cost' => 4200],
        ], $keeper));
        $at(12, fn () => $stores->record(StockVoucherKind::Receipt, $main, [
            'supplier' => 'Sample Print Works', 'supplier_reference' => 'DN-7781', 'order_reference' => 'LPO/KTIRS/2026/041', 'occurred_at' => now(),
        ], [['stock_item_id' => $items['PRT-001']->id, 'quantity' => 300, 'unit_cost' => 1750]], $keeper));

        // A requisition from Field Operations: approved, issued in part, received by the requester
        $req = $this->requisition($staffA, $dirA, $main, 'Stationery and toner for the tax audit team', [
            ['STN-001', 'A4 paper, 80gsm', 'ream', 30], ['ICT-010', 'Toner cartridge, 85A', 'piece', 4], ['STN-005', 'Flat files', 'piece', 40],
        ]);
        $at(6, fn () => $flow->send($req, $staffA, $staffA, $dirA, 'For your approval.'));
        $at(5, fn () => $flow->approve($req->fresh(), $dirA, $dirA, 'Approved. Store to issue.'));
        $lines = $req->items()->orderBy('line_no')->get();
        $siv = $at(4, fn () => $stores->issue($req->fresh(), $main, [
            ['document_item_id' => $lines[0]->id, 'stock_item_id' => $items['STN-001']->id, 'quantity' => 30],
            ['document_item_id' => $lines[1]->id, 'stock_item_id' => $items['ICT-010']->id, 'quantity' => 3],
            ['document_item_id' => $lines[2]->id, 'stock_item_id' => $items['STN-005']->id, 'quantity' => 40],
        ], $keeper, $staffA, null, 'One toner outstanding; more are on order.'));
        $at(4, fn () => $stores->acknowledge($siv, $staffA));

        // A requisition from Personal Income Tax: approved and waiting for the store
        $req = $this->requisition($staffB2, $dirB, $main, 'Cleaning materials for the Personal Income Tax offices', [
            ['CLN-001', 'Liquid detergent (5 litres)', 'gallon', 3], ['CLN-002', 'Toilet tissue (pack of 12)', 'pack', 4],
        ]);
        $at(2, fn () => $flow->send($req, $staffB2, $staffB2, $dirB, 'Please approve.'));
        $at(1, fn () => $flow->approve($req->fresh(), $dirB, $dirB, 'Approved.'));

        // A write-off waiting for the Director of Administration & General Services, who is over the Main Store
        $at(1, fn () => $stores->record(StockVoucherKind::Adjustment, $main, ['reason' => 'damaged', 'notes' => 'Two reams soaked by a roof leak in room G12; seen by the Head of Admin (sample).', 'occurred_at' => now()],
            [['stock_item_id' => $items['STN-001']->id, 'quantity' => -2]], $keeper));

        // The earlier stationery requisition (returned for clarification) now names the Main Store and its items
        if ($old = Document::where('subject', 'Requisition for office stationery (second quarter)')->first()) {
            $meta = (array) $old->meta;
            $old->forceFill(['store_id' => $main->id, 'meta' => ['store_id' => $main->id, 'store' => $main->name] + $meta])->save();
            $old->items()->where('line_no', 1)->update(['item_code' => 'STN-001']);
            $old->items()->where('line_no', 2)->update(['item_code' => 'ICT-010']);
        }
    }

    private function requisition(User $author, User $to, Store $store, string $subject, array $lines): Document
    {
        $doc = new Document([
            'type' => DocumentType::StoreRequisition, 'subject' => $subject, 'body' => '', 'urgency' => Urgency::Normal, 'is_confidential' => false,
            'addressed_to_id' => $to->id, 'meta' => ['store_id' => $store->id, 'store' => $store->name, 'needed_by' => now()->addDays(5)->toDateString()],
        ]);
        $doc->forceFill(['created_by' => $author->id, 'composed_by' => $author->id, 'directorate_id' => $author->directorate_id,
            'department_id' => $author->department_id, 'store_id' => $store->id])->save();
        foreach ($lines as $i => [$code, $name, $unit, $qty]) {
            $doc->items()->create(['line_no' => $i + 1, 'item_code' => $code, 'description' => $name, 'unit' => $unit, 'quantity' => $qty]);
        }

        return $doc;
    }
}
