<?php

namespace Tests\Feature\Stores;

use App\Enums\DocumentType;
use App\Enums\MovementAction;
use App\Enums\Rank;
use App\Enums\StockVoucherKind;
use App\Enums\StockVoucherStatus;
use App\Enums\StoreRequisitionStatus;
use App\Models\Document;
use App\Models\StockItem;
use App\Models\StockLevel;
use App\Models\StockMovement;
use App\Models\StockVoucher;
use App\Models\Store;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Services\Stores\StoreService;
use App\Support\Roles;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;
use Tests\Feature\Documents\DocumentTestCase;

/** Stores: catalogue, receipts, issues against approved requisitions, adjustments, counts, transfers, reports. */
class StoresTest extends DocumentTestCase
{
    protected User $keeper;

    protected Store $main;

    protected StockItem $paper;

    protected StockItem $toner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->keeper = $this->userOfRank(Rank::Staff, ['name' => 'Store Keeper', 'directorate_id' => $this->b->id])->assignRole(Roles::STOREKEEPER);
        // Directorate B's Director approves the main store's adjustments
        $this->main = Store::create(['name' => 'Main Store', 'code' => 'MAIN', 'directorate_id' => $this->b->id, 'keeper_id' => $this->keeper->id, 'is_active' => true]);
        $this->paper = StockItem::create(['code' => 'STN-001', 'name' => 'A4 paper', 'category' => 'stationery', 'unit' => 'ream', 'reorder_level' => 10, 'is_active' => true]);
        $this->toner = StockItem::create(['code' => 'ICT-010', 'name' => 'Toner 85A', 'category' => 'ict_consumables', 'unit' => 'piece', 'reorder_level' => 2, 'is_active' => true]);
    }

    private function stores(): StoreService
    {
        return app(StoreService::class);
    }

    private function receive(StockItem $item, float $qty, float $cost, ?Store $store = null): StockVoucher
    {
        return $this->stores()->record(StockVoucherKind::Receipt, $store ?? $this->main, ['supplier' => 'Sample Supplies Ltd'],
            [['stock_item_id' => $item->id, 'quantity' => $qty, 'unit_cost' => $cost]], $this->keeper);
    }

    private function level(StockItem $item, ?Store $store = null): StockLevel
    {
        return StockLevel::where('store_id', ($store ?? $this->main)->id)->where('stock_item_id', $item->id)->sole();
    }

    /** Staff A asks for paper and toner; Director A approves it. */
    private function approvedRequisition(array $lines = [['STN-001', 'A4 paper', 'ream', 30], ['ICT-010', 'Toner 85A', 'piece', 2]]): Document
    {
        $this->actingAs($this->staffA)->post(route('documents.store'), $this->composePayload([
            'type' => 'store_requisition', 'subject' => 'Stationery for the assessment unit', 'body' => '',
            'meta' => ['store_id' => $this->main->id, 'needed_by' => now()->addWeek()->toDateString()],
            'items' => array_map(fn ($l) => ['item_code' => $l[0], 'description' => $l[1], 'unit' => $l[2], 'quantity' => $l[3]], $lines),
        ]))->assertSessionHasNoErrors();
        $doc = Document::where('type', DocumentType::StoreRequisition->value)->latest('id')->first();
        $this->flow()->approve($doc, $this->dirA, $this->dirA, 'Approved. Issue.');

        return $doc->fresh();
    }

    public function test_a_requisition_is_issued_in_parts_and_the_requester_confirms(): void
    {
        Notification::fake();
        $this->receive($this->paper, 40, 4500);
        $this->receive($this->toner, 1, 28000);

        $doc = $this->approvedRequisition();
        $this->assertSame($this->main->id, $doc->store_id);
        $this->assertSame('Main Store', $doc->meta['store']);
        $this->assertSame(StoreRequisitionStatus::Awaiting, $doc->store_status);
        Notification::assertSentTo($this->keeper, OfficeNotice::class, fn ($n) => $n->headline === 'Store requisition approved: please issue');

        // The issue form matches the lines to the catalogue and suggests what can be issued now
        $this->actingAs($this->keeper)->get(route('stores.requisitions.issue', $doc))->assertOk()
            ->assertSee('outstanding 30')->assertSee('STN-001 — A4 paper');
        $items = $doc->items()->orderBy('line_no')->get();

        // Cannot issue more than is outstanding, nor more than the store holds
        $this->actingAs($this->keeper)->post(route('stores.requisitions.issue.store', $doc), [
            'store_id' => $this->main->id, 'issued_to_id' => $this->staffA->id,
            'lines' => [['document_item_id' => $items[0]->id, 'stock_item_id' => $this->paper->id, 'quantity' => 31]],
        ])->assertSessionHasErrors('lines');
        $this->actingAs($this->keeper)->post(route('stores.requisitions.issue.store', $doc), [
            'store_id' => $this->main->id, 'issued_to_id' => $this->staffA->id,
            'lines' => [['document_item_id' => $items[1]->id, 'stock_item_id' => $this->toner->id, 'quantity' => 2]],
        ])->assertSessionHasErrors(['lines' => 'Main Store has only 1 piece of Toner 85A (ICT-010).']);
        $this->assertSame(0, StockVoucher::where('kind', 'issue')->count());

        // First issue: all the paper, one toner
        $this->actingAs($this->keeper)->post(route('stores.requisitions.issue.store', $doc), [
            'store_id' => $this->main->id, 'issued_to_id' => $this->staffA->id, 'collected_by' => 'Office messenger',
            'lines' => [
                ['document_item_id' => $items[0]->id, 'stock_item_id' => $this->paper->id, 'quantity' => 30],
                ['document_item_id' => $items[1]->id, 'stock_item_id' => $this->toner->id, 'quantity' => 1],
            ],
        ])->assertSessionHasNoErrors();
        $siv = StockVoucher::where('kind', 'issue')->sole();
        $this->assertMatchesRegularExpression('#/STR/SIV/\d{4}/0001$#', $siv->number);
        $this->assertSame(StoreRequisitionStatus::PartIssued, $doc->fresh()->store_status);
        $this->assertSame('10.00', $this->level($this->paper)->quantity);
        $this->assertSame('0.00', $this->level($this->toner)->quantity);
        $this->assertSame(30 * 4500 + 28000.0, (float) $siv->total_value);
        $this->assertSame($this->a->id, $siv->directorate_id);
        $this->assertTrue($doc->movements()->where('action', MovementAction::StoreIssued->value)->exists());
        Notification::assertSentTo($this->staffA, OfficeNotice::class, fn ($n) => $n->headline === 'Store items issued to you');
        // Paper fell to its reorder level: the keeper is told
        Notification::assertSentTo($this->keeper, OfficeNotice::class, fn ($n) => $n->headline === 'Low stock: A4 paper');

        // The requester sees and confirms the issue; a colleague cannot open it
        $this->actingAs($this->staffA)->get(route('dashboard'))->assertSee($siv->number);
        $this->actingAs($this->staffA)->get(route('documents.show', $doc))->assertSee('Partly issued')->assertSee($siv->number);
        $this->actingAs($this->staffA2)->get(route('stores.vouchers.show', $siv))->assertForbidden();
        $this->actingAs($this->staffA)->get(route('stores.vouchers.show', $siv))->assertOk()->assertSee('I received these items');
        $this->actingAs($this->staffA)->post(route('stores.vouchers.acknowledge', $siv))->assertSessionHasNoErrors();
        $this->assertNotNull($siv->fresh()->acknowledged_at);
        $pdf = $this->actingAs($this->staffA)->get(route('stores.vouchers.pdf', $siv))->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());

        // The rest of the toner arrives and is issued: the requisition is issued in full
        $this->receive($this->toner, 5, 30000);
        $this->stores()->issue($doc->fresh(), $this->main, [['document_item_id' => $items[1]->id, 'stock_item_id' => $this->toner->id, 'quantity' => 1]], $this->keeper);
        $this->assertSame(StoreRequisitionStatus::Issued, $doc->fresh()->store_status);
        $this->actingAs($this->keeper)->get(route('stores.requisitions.issue', $doc))->assertRedirect(route('documents.show', $doc));
    }

    public function test_requisitions_name_their_store_and_unapproved_ones_cannot_be_issued(): void
    {
        $this->actingAs($this->staffA)->post(route('documents.store'), $this->composePayload([
            'type' => 'store_requisition', 'subject' => 'Paper', 'body' => '',
            'items' => [['item_code' => 'STN-001', 'description' => 'A4 paper', 'unit' => 'ream', 'quantity' => 5]],
        ]))->assertSessionHasErrors(['meta.store_id' => 'Choose the store you are requesting from.']);

        $this->actingAs($this->staffA)->get(route('documents.create', ['type' => 'store_requisition']))->assertOk()
            ->assertSee('Main Store')->assertSee('stock-catalogue', false)->assertSee('STN-001');

        $this->actingAs($this->staffA)->post(route('documents.store'), $this->composePayload([
            'type' => 'store_requisition', 'subject' => 'Paper', 'body' => '', 'meta' => ['store_id' => $this->main->id],
            'items' => [['item_code' => 'STN-001', 'description' => 'A4 paper', 'unit' => 'ream', 'quantity' => 5]],
        ]))->assertSessionHasNoErrors();
        $doc = Document::sole();
        $this->assertNull($doc->store_status);
        $this->actingAs($this->keeper)->get(route('stores.requisitions.issue', $doc))->assertRedirect();
        $this->expectException(ValidationException::class);
        $this->stores()->issue($doc, $this->main, [['document_item_id' => $doc->items()->value('id'), 'stock_item_id' => $this->paper->id, 'quantity' => 1]], $this->keeper);
    }

    public function test_the_store_closes_what_it_cannot_supply(): void
    {
        Notification::fake();
        $doc = $this->approvedRequisition();
        $this->actingAs($this->keeper)->post(route('stores.requisitions.close', $doc), ['reason' => 'Out of stock until the next supply in March.'])->assertSessionHasNoErrors();
        $this->assertSame(StoreRequisitionStatus::Closed, $doc->fresh()->store_status);
        $this->assertSame('Out of stock until the next supply in March.', $doc->movements()->where('action', MovementAction::StoreClosed->value)->value('minute'));
        Notification::assertSentTo($this->staffA, OfficeNotice::class, fn ($n) => $n->headline === 'Store requisition closed by the store');
    }

    public function test_receipts_set_the_weighted_average_cost_and_the_ledger_keeps_a_running_balance(): void
    {
        $this->receive($this->paper, 10, 100);
        $this->receive($this->paper, 10, 200);
        $level = $this->level($this->paper);
        $this->assertSame(['20.00', '150.00'], [$level->quantity, $level->average_cost]);
        $this->assertSame(3000.0, $level->value());

        // A return comes back at the average cost and does not change it
        $this->stores()->record(StockVoucherKind::Return, $this->main, ['party_user_id' => $this->staffB->id, 'notes' => 'Not needed'],
            [['stock_item_id' => $this->paper->id, 'quantity' => 2]], $this->keeper);
        $this->assertSame(['22.00', '150.00'], [$this->level($this->paper)->quantity, $this->level($this->paper)->average_cost]);

        $this->assertSame(['10.00', '20.00', '22.00'], StockMovement::orderBy('id')->pluck('balance_after')->all());

        // The bin card lists every movement with its running balance, and exports
        $this->actingAs($this->keeper)->get(route('stores.items.bin-card', ['item' => $this->paper, 'store' => $this->main->id]))->assertOk()
            ->assertSee('Sample Supplies Ltd')->assertSee('Returned by Staff B')->assertSee('22');
        $csv = $this->actingAs($this->keeper)->get(route('stores.items.bin-card', ['item' => $this->paper, 'export' => 'csv']))->assertOk()->streamedContent();
        $this->assertStringContainsString('Bin card: STN-001 A4 paper', $csv);

        // A receipt needs a supplier and a unit cost, through the form
        $this->actingAs($this->keeper)->post(route('stores.vouchers.store', 'receipt'), [
            'store_id' => $this->main->id, 'occurred_at' => now()->subMinute()->format('Y-m-d H:i'), 'supplier' => 'X Ltd',
            'lines' => [['stock_item_id' => $this->paper->id, 'quantity' => 5]],
        ])->assertSessionHasErrors('lines');
        $this->actingAs($this->keeper)->post(route('stores.vouchers.store', 'receipt'), [
            'store_id' => $this->main->id, 'occurred_at' => now()->subMinute()->format('Y-m-d H:i'), 'supplier' => 'X Ltd', 'supplier_reference' => 'INV-77',
            'lines' => [['stock_item_id' => $this->paper->id, 'quantity' => 5, 'unit_cost' => 150]],
            'attachments' => [UploadedFile::fake()->create('delivery-note.pdf', 40, 'application/pdf')],
        ])->assertSessionHasNoErrors();
        $this->assertSame(1, StockVoucher::where('supplier_reference', 'INV-77')->sole()->attachments()->count());
    }

    public function test_adjustments_wait_for_the_stores_director_and_never_take_stock_below_zero(): void
    {
        Notification::fake();
        $this->receive($this->paper, 10, 100);

        $this->actingAs($this->keeper)->post(route('stores.vouchers.store', 'adjustment'), [
            'store_id' => $this->main->id, 'occurred_at' => now()->subMinute()->format('Y-m-d H:i'), 'reason' => 'damaged', 'notes' => 'Rain through the roof',
            'lines' => [['stock_item_id' => $this->paper->id, 'quantity' => -3]],
        ])->assertSessionHasNoErrors();
        $adj = StockVoucher::where('kind', 'adjustment')->sole();
        $this->assertSame(StockVoucherStatus::Pending, $adj->status);
        $this->assertSame('10.00', $this->level($this->paper)->quantity, 'Stock is unchanged until approved');
        Notification::assertSentTo($this->dirB, OfficeNotice::class);

        // Not the recorder, not another Director
        $this->actingAs($this->keeper)->post(route('stores.vouchers.approve', $adj))->assertSessionHasErrors('decision');
        $this->actingAs($this->dirA)->post(route('stores.vouchers.approve', $adj))->assertSessionHasErrors('decision');
        $this->actingAs($this->dirB)->get(route('stores.vouchers.show', $adj))->assertOk()->assertSee('Your decision');
        $this->actingAs($this->dirB)->post(route('stores.vouchers.approve', $adj), ['decision_note' => 'Write off.'])->assertSessionHasNoErrors();
        $this->assertSame('7.00', $this->level($this->paper)->quantity);
        $this->assertSame(StockVoucherStatus::Posted, $adj->fresh()->status);

        // A rejected adjustment changes nothing; one that would go below zero cannot be approved
        $big = $this->stores()->record(StockVoucherKind::Adjustment, $this->main, ['reason' => 'lost', 'notes' => 'Missing'], [['stock_item_id' => $this->paper->id, 'quantity' => -8]], $this->keeper);
        $this->actingAs($this->dirB)->post(route('stores.vouchers.approve', $big))->assertSessionHasErrors('lines');
        $this->assertSame(StockVoucherStatus::Pending, $big->fresh()->status);
        $this->actingAs($this->dirB)->post(route('stores.vouchers.reject', $big), ['decision_note' => 'Count again first.'])->assertSessionHasNoErrors();
        $this->assertSame(StockVoucherStatus::Rejected, $big->fresh()->status);
        $this->assertSame('7.00', $this->level($this->paper)->quantity);
        // The EC may approve for any store
        $this->assertTrue($this->stores()->canDecide($this->stores()->record(StockVoucherKind::Adjustment, $this->main, ['reason' => 'found', 'notes' => 'Found'],
            [['stock_item_id' => $this->paper->id, 'quantity' => 1]], $this->keeper), $this->ec));
    }

    public function test_a_stock_count_posts_its_differences_when_approved(): void
    {
        $this->receive($this->paper, 10, 100);
        $this->receive($this->toner, 4, 1000);

        $this->actingAs($this->keeper)->get(route('stores.count.create'))->assertOk()->assertSee('A4 paper')->assertSee('Toner 85A');
        $this->actingAs($this->keeper)->post(route('stores.count.store'), ['store_id' => $this->main->id, 'counted' => [$this->paper->id => 8, $this->toner->id => 4]])
            ->assertSessionHasNoErrors();
        $count = StockVoucher::where('kind', 'count')->sole();
        $this->assertSame(StockVoucherStatus::Pending, $count->status);
        $this->assertSame(['-2.00', '0.00'], $count->lines()->orderBy('stock_item_id')->pluck('quantity')->all());

        $this->stores()->approve($count, $this->dirB, null);
        $this->assertSame('8.00', $this->level($this->paper)->quantity);
        $this->assertSame('4.00', $this->level($this->toner)->quantity);

        // A count that agrees with the records is posted at once
        $agree = $this->stores()->count($this->main, [$this->paper->id => 8], $this->keeper);
        $this->assertSame(StockVoucherStatus::Posted, $agree->status);
    }

    public function test_transfers_move_stock_between_stores_at_cost(): void
    {
        $annex = Store::create(['name' => 'Annex Store', 'code' => 'ANX', 'is_active' => true]);
        $this->receive($this->paper, 10, 100);
        $this->actingAs($this->keeper)->post(route('stores.vouchers.store', 'transfer'), [
            'store_id' => $this->main->id, 'to_store_id' => $annex->id, 'occurred_at' => now()->subMinute()->format('Y-m-d H:i'),
            'lines' => [['stock_item_id' => $this->paper->id, 'quantity' => 4]],
        ])->assertSessionHasNoErrors();
        $this->assertSame('6.00', $this->level($this->paper)->quantity);
        $this->assertSame(['4.00', '100.00'], [$this->level($this->paper, $annex)->quantity, $this->level($this->paper, $annex)->average_cost]);
        // The annex has no Director: the EC approves its adjustments
        $this->assertTrue($annex->approver()->is($this->ec));
    }

    public function test_who_may_see_and_keep_the_stores(): void
    {
        $auditor = User::factory()->create()->assignRole(Roles::AUDITOR);
        foreach ([$this->keeper, $auditor, $this->ec, $this->dirB] as $u) {
            $this->actingAs($u)->get(route('stores.index'))->assertOk();
        }
        foreach ([$this->staffA, $this->dirA, $this->hr] as $u) {
            $this->actingAs($u)->get(route('stores.index'))->assertForbidden();
            $this->actingAs($u)->get(route('stores.items.index'))->assertForbidden();
        }
        $this->actingAs($auditor)->get(route('stores.vouchers.create', 'receipt'))->assertForbidden();
        $this->actingAs($this->dirB)->post(route('stores.items.store'), ['code' => 'X-1', 'name' => 'X', 'category' => 'other', 'unit' => 'piece', 'reorder_level' => 0])->assertForbidden();
        $this->actingAs($this->keeper)->get(route('stores.vouchers.create', 'issue'))->assertNotFound();

        $this->actingAs($this->keeper)->get(route('dashboard'))->assertSee('Stores overview');
        $this->actingAs($this->staffA)->get(route('dashboard'))->assertDontSee('Stores overview');
    }

    public function test_store_and_catalogue_set_up_and_import_with_opening_balances(): void
    {
        $this->actingAs($this->keeper)->post(route('stores.store'), ['name' => 'Plate Store', 'code' => 'plt', 'keeper_id' => $this->keeper->id, 'is_active' => '1'])
            ->assertRedirect(route('stores.setup'));
        $plates = Store::where('code', 'PLT')->sole();

        $this->receive($this->paper, 5, 100);
        $csv = "code,name,category,unit,reorder_level,description,store_code,opening_quantity,unit_cost\n"
            ."stn-002,Ruled foolscap,stationery,ream,5,,PLT,40,2500\n"
            ."STN-001,A4 paper 80gsm,Stationery,ream,12,,MAIN,99,100\n"
            ."NP-001,Number plate blank,number_plates,piece,100,,PLT,500,1200\n";
        $this->actingAs($this->keeper)->post(route('stores.items.import.store'), ['csv' => UploadedFile::fake()->createWithContent('items.csv', $csv)])
            ->assertSessionHasNoErrors()->assertRedirect(route('stores.items.index'));

        $this->assertSame('A4 paper 80gsm', $this->paper->fresh()->name);
        $this->assertSame('5.00', $this->level($this->paper)->quantity, 'An item already stocked keeps its balance');
        $foolscap = StockItem::where('code', 'STN-002')->sole();
        $this->assertSame(['40.00', '2500.00'], [$this->level($foolscap, $plates)->quantity, $this->level($foolscap, $plates)->average_cost]);
        $opening = StockVoucher::where('kind', StockVoucherKind::Opening->value)->sole();
        $this->assertSame(40 * 2500 + 500 * 1200.0, (float) $opening->total_value);
        $this->assertTrue(Activity::where('event', 'catalogue_import')->exists());

        $this->actingAs($this->keeper)->post(route('stores.items.import.store'), ['csv' => UploadedFile::fake()->createWithContent('bad.csv', "code,name,unit,opening_quantity\nX,Y,piece,5\n")])
            ->assertSessionHasErrors('csv');
        // An item with stock cannot be taken out of the catalogue
        $this->actingAs($this->keeper)->put(route('stores.items.update', $foolscap), ['code' => 'STN-002', 'name' => 'Ruled foolscap', 'category' => 'stationery', 'unit' => 'ream', 'reorder_level' => 5, 'is_active' => '0'])
            ->assertSessionHasErrors('is_active');
    }

    public function test_stores_reports_and_exports(): void
    {
        $this->receive($this->paper, 40, 100);
        $doc = $this->approvedRequisition([['STN-001', 'A4 paper', 'ream', 35]]);
        $this->stores()->issue($doc, $this->main, [['document_item_id' => $doc->items()->value('id'), 'stock_item_id' => $this->paper->id, 'quantity' => 35]], $this->keeper);

        $this->actingAs($this->keeper)->get(route('stores.reports', 'position'))->assertOk()->assertSee('STN-001')->assertSee('Reorder');
        $this->actingAs($this->keeper)->get(route('stores.reports', 'reorder'))->assertOk()->assertSee('A4 paper');
        $this->actingAs($this->keeper)->get(route('stores.reports', 'consumption'))->assertOk()->assertSee('Directorate A')->assertSee('₦3,500.00');
        $this->actingAs($this->keeper)->get(route('stores.reports', 'receipts'))->assertOk()->assertSee('Sample Supplies Ltd');
        $this->actingAs($this->keeper)->get(route('stores.reports', 'reconciliation'))->assertOk()->assertSee('STN-001');
        $this->actingAs($this->keeper)->get(route('stores.reports', 'requisitions'))->assertOk()->assertSee('100%');

        $csv = $this->actingAs($this->keeper)->get(route('stores.reports', ['report' => 'reconciliation', 'export' => 'csv']))->assertOk()->streamedContent();
        $this->assertStringContainsString('STN-001,"A4 paper",ream,0,40,35,0,0,5', $csv);
        $pdf = $this->actingAs($this->keeper)->get(route('stores.reports', ['report' => 'position', 'export' => 'pdf']))->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $this->assertSame(2, Activity::where('log_name', 'stores')->where('event', 'export')->count());
        $this->actingAs($this->keeper)->get('/stores/reports/nonsense')->assertNotFound();
    }

    public function test_store_screens_render(): void
    {
        $v = $this->receive($this->paper, 10, 100);
        foreach ([route('stores.index'), route('stores.setup'), route('stores.create'), route('stores.edit', $this->main), route('stores.items.index'),
            route('stores.items.show', $this->paper), route('stores.items.create'), route('stores.items.edit', $this->paper), route('stores.items.import'),
            route('stores.requisitions.index'), route('stores.vouchers.index'), route('stores.vouchers.show', $v), route('stores.reports'),
            route('stores.vouchers.create', 'receipt'), route('stores.vouchers.create', 'return'), route('stores.vouchers.create', 'adjustment'),
            route('stores.vouchers.create', 'transfer'), route('stores.vouchers.create', 'opening')] as $url) {
            $this->actingAs($this->keeper)->get($url)->assertOk();
        }
        $this->actingAs($this->keeper)->get(route('stores.items.template'))->assertOk();
    }
}
