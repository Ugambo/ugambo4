<?php

namespace Tests\Feature\Procurement;

use App\Enums\DocumentType;
use App\Enums\FixedAssetStatus;
use App\Enums\PurchaseOrderStatus;
use App\Enums\PurchaseRequestStatus;
use App\Enums\Rank;
use App\Enums\SupplierStatus;
use App\Models\BudgetLine;
use App\Models\Department;
use App\Models\Directorate;
use App\Models\Document;
use App\Models\FixedAsset;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequest;
use App\Models\Setting;
use App\Models\StockItem;
use App\Models\StockLevel;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Services\Finance\BudgetService;
use App\Support\Roles;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Documents\DocumentTestCase;

/**
 * A third department, GSD, stands in for Administration & General Services, with a Procurement unit
 * (GSD-PRC) whose head manages procurement and a procurement officer. Directorate A asks: Staff A
 * is in the Assessment unit (headed by HOD A), Director A heads the department and the ED is over it.
 */
class ProcurementTest extends DocumentTestCase
{
    private Directorate $gsd;

    private User $head;

    private User $officer;

    private User $keeper;

    private BudgetLine $line;

    private Store $store;

    private StockItem $paper;

    /** @var Supplier[] */
    private array $suppliers = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-07 09:00'); // a Monday
        config(['eoffice.procurement_department' => 'GSD', 'eoffice.procurement_unit' => 'GSD-PRC']);
        $this->gsd = Directorate::factory()->create(['name' => 'General Services', 'abbreviation' => 'GSD', 'supervising_ed_id' => $this->ed->id]);
        $unit = Department::factory()->create(['directorate_id' => $this->gsd->id, 'name' => 'Procurement', 'abbreviation' => 'GSD-PRC']);
        $this->head = $this->userOfRank(Rank::HeadOfDepartment, ['name' => 'Head of Procurement', 'directorate_id' => $this->gsd->id, 'department_id' => $unit->id]);
        $unit->update(['head_user_id' => $this->head->id]);
        $this->officer = $this->userOfRank(Rank::Staff, ['name' => 'Procurement Officer', 'directorate_id' => $this->gsd->id, 'department_id' => $unit->id])->assignRole(Roles::PROCUREMENT_OFFICER);
        $this->keeper = $this->userOfRank(Rank::Staff, ['name' => 'Storekeeper', 'directorate_id' => $this->gsd->id])->assignRole(Roles::STOREKEEPER);
        $accounts = $this->userOfRank(Rank::Staff, ['name' => 'Accounts', 'directorate_id' => $this->b->id])->assignRole(Roles::ACCOUNTS);
        $this->line = BudgetLine::create(['code' => '23010112', 'name' => 'Furniture', 'category' => 'capital', 'directorate_id' => $this->a->id, 'is_active' => true]);
        app(BudgetService::class)->setAllocation($this->line, 2026, 1_000_000, $accounts);
        $this->store = Store::create(['name' => 'Main Store', 'code' => 'MAIN', 'location' => 'HQ', 'directorate_id' => $this->gsd->id, 'keeper_id' => $this->keeper->id, 'is_active' => true]);
        $this->paper = StockItem::create(['code' => 'STN-001', 'name' => 'A4 paper', 'category' => 'stationery', 'unit' => 'ream', 'reorder_level' => 10, 'is_active' => true]);
        foreach (['One', 'Two', 'Three'] as $i => $n) {
            $this->suppliers[] = Supplier::create(['name' => 'Supplier '.$n, 'categories' => ['goods', 'services', 'works'], 'status' => 'active',
                'bank_name' => 'Sample Bank', 'bank_account' => '000000000'.$i, 'created_by' => $this->officer->id]);
        }
    }

    private function raise(User $by, array $overrides = [], array $lines = [['description' => 'A4 paper', 'unit' => 'ream', 'quantity' => 50, 'estimated_unit_cost' => 4_000]]): PurchaseRequest
    {
        $this->actingAs($by)->post(route('procurement.requests.store'), array_merge([
            'kind' => 'goods', 'title' => 'Paper for the office', 'justification' => 'Out of paper.', 'budget_line_id' => $this->line->id, 'lines' => $lines,
        ], $overrides))->assertRedirect()->assertSessionHasNoErrors();

        return PurchaseRequest::latest('id')->first();
    }

    /** Raised by Staff A, recommended by HOD A, approved and checked: ready for quotations. */
    private function sourcing(array $lines = [['description' => 'A4 paper', 'unit' => 'ream', 'quantity' => 50, 'estimated_unit_cost' => 4_000]], string $kind = 'goods'): PurchaseRequest
    {
        $pr = $this->raise($this->staffA, ['kind' => $kind], $lines);
        $this->actingAs($this->hodA)->post(route('procurement.requests.recommend', $pr))->assertSessionHasNoErrors();
        $this->actingAs($pr->fresh()->approver)->post(route('procurement.requests.approve', $pr))->assertSessionHasNoErrors();
        $this->actingAs($this->officer)->post(route('procurement.requests.check', $pr), ['outcome' => 'procure'])->assertSessionHasNoErrors();

        return $pr->fresh();
    }

    private function quote(PurchaseRequest $pr, Supplier $s, array $prices): void
    {
        $this->actingAs($this->officer)->post(route('procurement.requests.quotations.store', $pr), [
            'supplier_id' => $s->id, 'quoted_on' => '2026-12-07', 'prices' => array_combine($pr->lines->pluck('id')->all(), $prices), 'delivery_days' => 7,
        ])->assertSessionHasNoErrors();
    }

    public function test_a_request_goes_from_the_unit_through_approval_quotations_and_award_to_an_lpo(): void
    {
        Notification::fake();
        $pr = $this->raise($this->staffA);
        $this->assertSame('KTIRS/DIRA/PRQ/2026/0001', $pr->number);
        $this->assertSame(PurchaseRequestStatus::Recommendation, $pr->status);
        $this->assertSame($this->hodA->id, $pr->recommender_id);
        Notification::assertSentTo($this->hodA, OfficeNotice::class);

        // Only the head of the unit recommends; 200,000 is within the Director's limit
        $this->actingAs($this->staffA2)->post(route('procurement.requests.recommend', $pr))->assertForbidden();
        $this->actingAs($this->hodA)->post(route('procurement.requests.recommend', $pr))->assertSessionHasNoErrors();
        $pr->refresh();
        $this->assertSame([PurchaseRequestStatus::Approval, 'director', $this->dirA->id], [$pr->status, $pr->approval_level, $pr->approver_id]);
        $this->actingAs($this->dirA)->get(route('procurement.requests.show', $pr))->assertOk()->assertSee('₦1,000,000.00 left this year');
        $this->actingAs($this->ed)->post(route('procurement.requests.approve', $pr))->assertForbidden();
        $this->actingAs($this->dirA)->post(route('procurement.requests.approve', $pr))->assertSessionHasNoErrors();
        $this->assertSame(PurchaseRequestStatus::NeedsCheck, $pr->fresh()->status);
        Notification::assertSentTo($this->officer, OfficeNotice::class);

        // Procurement: not held in Store, three quotations, the lowest awarded
        $this->actingAs($this->staffA)->post(route('procurement.requests.check', $pr), ['outcome' => 'procure'])->assertForbidden();
        $this->actingAs($this->officer)->post(route('procurement.requests.check', $pr), ['outcome' => 'procure'])->assertSessionHasNoErrors();
        $pr->refresh();
        $this->quote($pr, $this->suppliers[0], [3_900]);
        $this->quote($pr, $this->suppliers[1], [3_800]);
        $this->quote($pr, $this->suppliers[2], [4_100]);
        $this->actingAs($this->officer)->get(route('procurement.requests.show', $pr))->assertOk()->assertSee('Quotations compared')->assertSee('Lowest');
        $lowest = $pr->quotations()->orderBy('total')->first();
        $this->actingAs($this->officer)->post(route('procurement.requests.award', $pr), ['quotation_id' => $lowest->id])->assertForbidden();
        $this->actingAs($this->head)->post(route('procurement.requests.award', $pr), ['quotation_id' => $lowest->id])->assertRedirect()->assertSessionHasNoErrors();

        $order = PurchaseOrder::firstOrFail();
        $this->assertSame(['KTIRS/PRC/LPO/2026/0001', 'lpo', 190_000.0, '2026-12-14'], [$order->number, $order->kind, (float) $order->total, $order->due_on->toDateString()]);
        $this->assertSame(PurchaseRequestStatus::Ordered, $pr->fresh()->status);
        $this->assertEquals(3_800, $order->lines->first()->unit_price);
        Notification::assertSentTo($this->keeper, OfficeNotice::class);

        $pdf = $this->actingAs($this->staffA)->get(route('procurement.orders.pdf', $order));
        $pdf->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('content-type'));
        $this->actingAs($this->staffB)->get(route('procurement.orders.show', $order))->assertForbidden();
        $this->actingAs($this->staffB)->get(route('procurement.requests.show', $pr))->assertForbidden();
    }

    public function test_goods_are_received_into_the_store_and_a_voucher_is_prepared_for_the_department(): void
    {
        $pr = $this->sourcing([['description' => 'A4 paper', 'unit' => 'ream', 'quantity' => 50, 'estimated_unit_cost' => 4_000],
            ['description' => 'Office chair', 'unit' => 'each', 'quantity' => 2, 'estimated_unit_cost' => 40_000]]);
        foreach ($this->suppliers as $i => $s) {
            $this->quote($pr, $s, [3_800 + $i * 100, 39_000 + $i * 1000]);
        }
        $this->actingAs($this->head)->post(route('procurement.requests.award', $pr), ['quotation_id' => $pr->quotations()->orderBy('total')->value('id')]);
        $order = PurchaseOrder::firstOrFail();
        [$paperLine, $chairLine] = [$order->lines[0], $order->lines[1]];

        // Only a storekeeper receives; no more than was ordered
        $this->actingAs($this->officer)->post(route('procurement.orders.receive', $order), ['store_id' => $this->store->id, 'received_on' => '2026-12-07',
            'lines' => [$paperLine->id => ['quantity' => 10]]])->assertForbidden();
        $this->actingAs($this->keeper)->post(route('procurement.orders.receive', $order), ['store_id' => $this->store->id, 'received_on' => '2026-12-07',
            'lines' => [$paperLine->id => ['quantity' => 60]]])->assertSessionHasErrors("lines.{$paperLine->id}.quantity");

        // Part delivery: 30 reams of paper into stock at the order price
        $this->actingAs($this->keeper)->post(route('procurement.orders.receive', $order), ['store_id' => $this->store->id, 'received_on' => '2026-12-07', 'delivery_note' => 'DN1',
            'lines' => [$paperLine->id => ['quantity' => 30, 'stock_item_id' => $this->paper->id]]])->assertSessionHasNoErrors();
        $this->assertSame(PurchaseOrderStatus::PartDelivered, $order->fresh()->status);
        $level = StockLevel::where('store_id', $this->store->id)->where('stock_item_id', $this->paper->id)->first();
        $this->assertEquals(30, $level->quantity);
        $delivery = $order->deliveries()->first();
        $this->assertSame($order->number, $delivery->stockVoucher->order_reference);
        $this->assertSame($this->paper->id, $paperLine->fresh()->stock_item_id);
        $this->actingAs($this->keeper)->get(route('procurement.orders.show', $order))->assertOk()->assertSee('value="'.$this->paper->id.'" selected', false);

        // The voucher waits for full delivery
        $this->actingAs($this->officer)->post(route('procurement.orders.voucher', $order))->assertSessionHasErrors('order');

        // The rest: paper to stock, chairs as assets
        $this->actingAs($this->keeper)->post(route('procurement.orders.receive', $order), ['store_id' => $this->store->id, 'received_on' => '2026-12-07',
            'lines' => [$paperLine->id => ['quantity' => 20, 'stock_item_id' => $this->paper->id], $chairLine->id => ['quantity' => 2]]])->assertSessionHasNoErrors();
        $this->assertSame(PurchaseOrderStatus::Delivered, $order->fresh()->status);
        $this->assertSame(PurchaseRequestStatus::Completed, $pr->fresh()->status);
        $this->assertEquals(50, $level->fresh()->quantity);

        $this->actingAs($this->officer)->post(route('procurement.orders.voucher', $order))->assertSessionHasNoErrors();
        $voucher = Document::where('type', DocumentType::Voucher->value)->latest('id')->firstOrFail();
        $this->assertSame([$this->staffA->id, $this->officer->id, $this->line->id, 'Supplier One'], [$voucher->created_by, $voucher->composed_by, $voucher->budget_line_id, $voucher->meta['payee_name']]);
        $this->assertEquals((float) $order->total, (float) $voucher->total_amount);
        $this->assertSame(2, $voucher->items()->count());
        $this->assertSame($voucher->id, $order->fresh()->voucher_document_id);
        $this->actingAs($this->officer)->post(route('procurement.orders.voucher', $order))->assertSessionHasErrors('order');

        // Chairs entered as fixed assets from the order line, each with its own tag
        $this->actingAs($this->officer)->get(route('procurement.assets.create', ['order_line' => $chairLine->id]))->assertOk()->assertSee($order->number);
        $this->actingAs($this->officer)->post(route('procurement.assets.store'), ['name' => 'Office chair', 'category' => 'furniture', 'quantity' => 2, 'cost' => 39_000,
            'condition' => 'good', 'purchase_order_id' => $order->id, 'directorate_id' => $this->a->id, 'location' => 'Second floor'])->assertRedirect();
        $this->assertSame(['KTIRS/FA/FUR/0001', 'KTIRS/FA/FUR/0002'], FixedAsset::orderBy('id')->pluck('tag')->all());
    }

    public function test_approval_goes_by_amount_and_never_to_the_requester(): void
    {
        // Staff A2 has no unit: straight to the Director
        $small = $this->raise($this->staffA2);
        $this->assertSame([PurchaseRequestStatus::Approval, $this->dirA->id], [$small->status, $small->approver_id]);
        // Above the Director's limit: the ED
        $mid = $this->raise($this->staffA2, [], [['description' => 'Chairs', 'quantity' => 10, 'estimated_unit_cost' => 40_000]]);
        $this->assertSame(['ed', $this->ed->id], [$mid->approval_level, $mid->approver_id]);
        // The Director's own request goes to the ED; above the ED's limit, the EC
        $own = $this->raise($this->dirA);
        $this->assertSame(['ed', $this->ed->id], [$own->approval_level, $own->approver_id]);
        Setting::put('procurement_ed_limit', '150000');
        $big = $this->raise($this->staffA2, [], [['description' => 'Chairs', 'quantity' => 10, 'estimated_unit_cost' => 40_000]]);
        $this->assertSame(['ec', $this->ec->id], [$big->approval_level, $big->approver_id]);

        // Not approved: closed and the requester is told
        $this->actingAs($this->dirA)->post(route('procurement.requests.reject', $small), ['note' => 'Not now.'])->assertSessionHasNoErrors();
        $this->assertSame(PurchaseRequestStatus::Rejected, $small->fresh()->status);

        // A budget line from another department is refused; the request needs one while lines exist
        $other = BudgetLine::create(['code' => '1', 'name' => 'B line', 'category' => 'overhead', 'directorate_id' => $this->b->id, 'is_active' => true]);
        $this->actingAs($this->staffA2)->post(route('procurement.requests.store'), ['kind' => 'goods', 'title' => 'X', 'justification' => 'Y', 'budget_line_id' => $other->id,
            'lines' => [['description' => 'Pen', 'quantity' => 1, 'estimated_unit_cost' => 100]]])->assertSessionHasErrors('budget_line_id');
        $this->actingAs($this->staffA2)->post(route('procurement.requests.store'), ['kind' => 'goods', 'title' => 'X', 'justification' => 'Y',
            'lines' => [['description' => 'Pen', 'quantity' => 1, 'estimated_unit_cost' => 100]]])->assertSessionHasErrors('budget_line_id');

        // With budget control set to block, a request above what is left cannot be approved
        Setting::put('budget_control', 'block');
        $over = $this->raise($this->staffA2, [], [['description' => 'Desks', 'quantity' => 20, 'estimated_unit_cost' => 60_000]]);
        $this->actingAs($this->ec)->post(route('procurement.requests.approve', $over))->assertSessionHasErrors('note');
        $this->assertSame(PurchaseRequestStatus::Approval, $over->fresh()->status);

        // Who sees what
        $this->actingAs($this->staffB)->get(route('procurement.requests.show', $mid))->assertForbidden();
        $this->actingAs($this->ed)->get(route('procurement.requests.show', $mid))->assertOk();
        $this->actingAs($this->officer)->get(route('procurement.requests.show', $mid))->assertOk();
        $this->actingAs($this->dirA)->get(route('procurement.requests.index', ['status' => 'to_me']))->assertOk()->assertSee($small->number)->assertDontSee($mid->number);
    }

    public function test_award_rules_and_an_award_above_the_approved_sum(): void
    {
        $pr = $this->sourcing();
        $this->quote($pr, $this->suppliers[0], [3_900]);
        $this->quote($pr, $this->suppliers[1], [3_700]);
        $high = $pr->quotations()->reorder('total', 'desc')->first();
        $low = $pr->quotations()->orderBy('total')->first();

        // Fewer than three quotations, or not the lowest: a reason is needed
        $this->actingAs($this->head)->post(route('procurement.requests.award', $pr), ['quotation_id' => $low->id])->assertSessionHasErrors('note');
        Setting::put('procurement_min_quotations', '2');
        $this->actingAs($this->head)->post(route('procurement.requests.award', $pr), ['quotation_id' => $high->id])->assertSessionHasErrors('note');

        // A suspended or blacklisted supplier cannot quote; only a manager changes a supplier's status
        $this->actingAs($this->officer)->post(route('procurement.suppliers.status', $this->suppliers[2]), ['status' => 'blacklisted', 'note' => 'X'])->assertForbidden();
        $this->actingAs($this->head)->post(route('procurement.suppliers.status', $this->suppliers[2]), ['status' => 'blacklisted', 'note' => 'Short delivery.'])->assertSessionHasNoErrors();
        $this->assertSame(SupplierStatus::Blacklisted, $this->suppliers[2]->fresh()->status);
        $this->actingAs($this->officer)->post(route('procurement.requests.quotations.store', $pr), [
            'supplier_id' => $this->suppliers[2]->id, 'quoted_on' => '2026-12-07', 'prices' => [$pr->lines[0]->id => 1_000],
        ])->assertSessionHasErrors('supplier_id');

        // Prices went up: 50 x 4,600 = 230,000 above the 200,000 approved, so the award goes back to the Director
        $this->quote($pr, Supplier::create(['name' => 'Supplier Four', 'categories' => ['goods'], 'status' => 'active', 'created_by' => $this->officer->id]), [4_600]);
        $pr->quotations()->whereIn('id', [$low->id, $high->id])->get()->each->delete();
        $only = $pr->quotations()->firstOrFail();
        $this->actingAs($this->head)->post(route('procurement.requests.award', $pr), ['quotation_id' => $only->id, 'note' => 'Others withdrew their quotations.'])->assertSessionHasNoErrors();
        $pr->refresh();
        $this->assertSame([PurchaseRequestStatus::AwardReview, $this->dirA->id], [$pr->status, $pr->approver_id]);
        $this->assertSame(0, PurchaseOrder::count());

        // Returned once, then approved: the order is issued at the new sum
        $this->actingAs($this->dirA)->post(route('procurement.requests.reject', $pr), ['note' => 'Try again.'])->assertSessionHasNoErrors();
        $this->assertSame(PurchaseRequestStatus::Sourcing, $pr->fresh()->status);
        $this->actingAs($this->head)->post(route('procurement.requests.award', $pr), ['quotation_id' => $only->id, 'note' => 'Still the only quotation.']);
        $this->actingAs($this->dirA)->post(route('procurement.requests.approve', $pr), ['note' => 'Agreed.'])->assertSessionHasNoErrors();
        $this->assertSame(PurchaseRequestStatus::Ordered, $pr->fresh()->status);
        $this->assertEquals(230_000, (float) $pr->fresh()->approved_amount);
        $this->assertEquals(230_000, (float) PurchaseOrder::firstOrFail()->total);
    }

    public function test_works_are_certified_by_the_department_and_an_unfilled_order_can_be_cancelled(): void
    {
        $pr = $this->sourcing([['description' => 'Repair the roof', 'unit' => 'job', 'quantity' => 1, 'estimated_unit_cost' => 180_000]], 'works');
        foreach ($this->suppliers as $i => $s) {
            $this->quote($pr, $s, [170_000 + $i * 5_000]);
        }
        $this->actingAs($this->head)->post(route('procurement.requests.award', $pr), ['quotation_id' => $pr->quotations()->orderBy('total')->value('id')]);
        $order = PurchaseOrder::firstOrFail();
        $this->assertSame(['contract', 'KTIRS/PRC/CON/2026/0001'], [$order->kind, $order->number]);
        $this->actingAs($this->keeper)->post(route('procurement.orders.receive', $order), ['store_id' => $this->store->id, 'received_on' => '2026-12-07',
            'lines' => [$order->lines[0]->id => ['quantity' => 1]]])->assertSessionHasErrors('store_id');

        // Cancelled (nothing received), the request goes back to be awarded again
        $this->actingAs($this->officer)->post(route('procurement.orders.cancel', $order), ['note' => 'X'])->assertForbidden();
        $this->actingAs($this->head)->post(route('procurement.orders.cancel', $order), ['note' => 'Contractor did not mobilise.'])->assertRedirect();
        $this->assertSame([PurchaseOrderStatus::Cancelled, PurchaseRequestStatus::Sourcing], [$order->fresh()->status, $pr->fresh()->status]);

        $this->actingAs($this->head)->post(route('procurement.requests.award', $pr), ['quotation_id' => $pr->quotations()->reorder('total', 'desc')->value('id'), 'note' => 'The lowest did not mobilise.']);
        $order = PurchaseOrder::latest('id')->firstOrFail();
        $this->actingAs($this->officer)->post(route('procurement.orders.certify', $order), ['note' => 'Done.'])->assertForbidden();
        $this->actingAs($this->dirA)->post(route('procurement.orders.certify', $order), ['note' => 'Roof repaired; no leaks after rain.'])->assertSessionHasNoErrors();
        $this->assertSame(PurchaseOrderStatus::Completed, $order->fresh()->status);
        $this->assertSame(PurchaseRequestStatus::Completed, $pr->fresh()->status);
        $this->actingAs($this->head)->post(route('procurement.orders.cancel', $order), ['note' => 'X'])->assertSessionHasErrors('note');
    }

    public function test_needs_check_closes_a_request_supplied_from_store_and_the_requester_can_withdraw(): void
    {
        $pr = $this->raise($this->staffA2);
        $this->actingAs($this->dirA)->post(route('procurement.requests.approve', $pr));
        $this->actingAs($this->officer)->post(route('procurement.requests.check', $pr), ['outcome' => 'store'])->assertSessionHasErrors('note');
        $this->actingAs($this->officer)->post(route('procurement.requests.check', $pr), ['outcome' => 'store', 'note' => 'Main Store holds 60 reams; raise a store requisition.'])->assertSessionHasNoErrors();
        $this->assertSame(PurchaseRequestStatus::FromStore, $pr->fresh()->status);

        $other = $this->raise($this->staffA2);
        $this->actingAs($this->staffB)->post(route('procurement.requests.cancel', $other), ['note' => 'X'])->assertForbidden();
        $this->actingAs($this->staffA2)->post(route('procurement.requests.cancel', $other), ['note' => 'No longer needed.'])->assertSessionHasNoErrors();
        $this->assertSame(PurchaseRequestStatus::Cancelled, $other->fresh()->status);
    }

    public function test_fixed_assets_are_moved_repaired_and_disposed_of_with_a_managers_approval(): void
    {
        $this->actingAs($this->staffA)->get(route('procurement.assets.create'))->assertForbidden();
        $this->actingAs($this->officer)->post(route('procurement.assets.store'), ['name' => 'Generator 60 kVA', 'category' => 'generator', 'condition' => 'good',
            'cost' => 8_000_000, 'directorate_id' => $this->a->id, 'location' => 'Generator house'])->assertRedirect();
        $gen = FixedAsset::firstOrFail();
        $this->assertSame('KTIRS/FA/GEN/0001', $gen->tag);

        // The Director of the department holding it sees it; another department's staff do not
        $this->actingAs($this->dirA)->get(route('procurement.assets.show', $gen))->assertOk();
        $this->actingAs($this->staffB)->get(route('procurement.assets.show', $gen))->assertForbidden();

        $this->actingAs($this->officer)->post(route('procurement.assets.transfer', $gen), ['directorate_id' => $this->b->id, 'custodian_id' => $this->staffB->id,
            'location' => 'Annex', 'note' => 'Moved to the annex.'])->assertSessionHasNoErrors();
        $this->assertSame([$this->b->id, $this->staffB->id], [$gen->fresh()->directorate_id, $gen->fresh()->custodian_id]);
        $this->actingAs($this->staffB)->get(route('procurement.assets.show', $gen))->assertOk();
        $this->actingAs($this->officer)->post(route('procurement.assets.repair', $gen), ['action' => 'send', 'note' => 'Will not start.'])->assertSessionHasNoErrors();
        $this->actingAs($this->officer)->post(route('procurement.assets.repair', $gen), ['action' => 'back', 'condition' => 'poor', 'note' => 'Starter replaced.'])->assertSessionHasNoErrors();
        $this->assertSame([FixedAssetStatus::InUse, 'poor'], [$gen->fresh()->status, $gen->fresh()->condition->value]);

        // Disposal: asked by the head of the department holding it, approved by a manager
        $this->actingAs($this->staffB)->post(route('procurement.assets.disposal', $gen), ['action' => 'request', 'reason' => 'Old.'])->assertForbidden();
        $this->actingAs($this->dirB)->post(route('procurement.assets.disposal', $gen), ['action' => 'request', 'reason' => 'Beyond repair.'])->assertSessionHasNoErrors();
        $this->actingAs($this->officer)->post(route('procurement.assets.disposal', $gen), ['action' => 'approve', 'disposal_method' => 'auction', 'disposed_on' => '2026-12-07'])->assertForbidden();
        $this->actingAs($this->head)->post(route('procurement.assets.disposal', $gen), ['action' => 'approve', 'disposal_method' => 'auction', 'disposed_on' => '2026-12-07', 'disposal_value' => 900_000])->assertSessionHasNoErrors();
        $gen->refresh();
        $this->assertSame([FixedAssetStatus::Disposed, 'auction', null], [$gen->status, $gen->disposal_method->value, $gen->custodian_id]);
        $this->actingAs($this->officer)->post(route('procurement.assets.transfer', $gen), ['location' => 'X', 'note' => 'X'])->assertSessionHasErrors();
    }

    public function test_pages_reports_and_reminders(): void
    {
        $pr = $this->sourcing();
        foreach ($this->suppliers as $i => $s) {
            $this->quote($pr, $s, [3_800 + $i * 100]);
        }
        $this->actingAs($this->head)->post(route('procurement.requests.award', $pr), ['quotation_id' => $pr->quotations()->orderBy('total')->value('id')]);
        $order = PurchaseOrder::firstOrFail();
        $waiting = $this->raise($this->staffA2);

        foreach ([$this->head, $this->officer] as $u) {
            foreach ([route('procurement.requests.index'), route('procurement.requests.create'), route('procurement.orders.index'), route('procurement.orders.show', $order),
                route('procurement.suppliers.index'), route('procurement.suppliers.create'), route('procurement.suppliers.show', $this->suppliers[0]),
                route('procurement.assets.index'), route('procurement.reports'), route('procurement.reports', ['report' => 'spend']),
                route('procurement.reports', ['report' => 'deliveries']), route('procurement.reports', ['report' => 'assets']), route('dashboard')] as $url) {
                $this->actingAs($u)->get($url)->assertOk();
            }
        }
        $this->actingAs($this->officer)->get(route('procurement.reports', ['report' => 'spend', 'export' => 'csv']))->assertOk();
        $this->actingAs($this->staffA)->get(route('procurement.suppliers.index'))->assertForbidden();
        $this->actingAs($this->staffA)->get(route('procurement.reports'))->assertForbidden();
        $this->actingAs($this->dirA)->get(route('procurement.reports'))->assertOk();
        $this->actingAs($this->dirA)->get(route('procurement.reports', ['report' => 'spend']))->assertForbidden();
        $this->actingAs($this->dirA)->get(route('dashboard'))->assertOk()->assertSee('Purchase requests to decide');

        // Ten days on: the Director is chased; Procurement hears of the late order
        Notification::fake();
        $this->travelTo('2026-12-21 08:45');
        $this->artisan('procurement:reminders')->assertSuccessful();
        Notification::assertSentTo($this->dirA, OfficeNotice::class, fn ($n) => str_contains($n->toArray($this->dirA)['subject'], $waiting->number));
        Notification::assertSentTo($this->officer, OfficeNotice::class, fn ($n) => str_contains($n->toArray($this->officer)['subject'], 'past the date'));
        Notification::assertSentTo($this->staffA, OfficeNotice::class); // a Monday: the requester hears their order is late
    }
}
