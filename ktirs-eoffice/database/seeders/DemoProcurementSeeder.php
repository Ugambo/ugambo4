<?php

namespace Database\Seeders;

use App\Enums\AssetCondition;
use App\Enums\SupplierStatus;
use App\Models\BudgetLine;
use App\Models\Department;
use App\Models\Directorate;
use App\Models\PurchaseRequest;
use App\Models\StockItem;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Finance\BudgetService;
use App\Services\Procurement\FixedAssetService;
use App\Services\Procurement\PurchaseOrderService;
use App\Services\Procurement\PurchaseRequestService;
use App\Services\Procurement\SupplierService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Sample procurement records for the DEMO users: a suppliers register (one suspended, one
 * blacklisted); purchase requests at every stage — waiting for a recommendation, for approval,
 * for the needs check, collecting quotations, an award above the approved sum waiting for the ED,
 * one not approved; orders: furniture delivered and entered in the fixed-asset register with its
 * payment voucher drafted, stationery part delivered into the Main Store, a generator service
 * certified with no voucher yet, and roof repairs running late; and a fixed-asset register of
 * buildings, generators, air conditioners and office equipment, one under repair and one put up
 * for disposal. Head of Procurement: DEMO-0064; procurement officer: DEMO-0065. Names of suppliers,
 * facts and amounts are fictitious.
 */
class DemoProcurementSeeder extends Seeder
{
    private CarbonImmutable $now;

    private mixed $previousTestNow = null;

    public function run(PurchaseRequestService $requests, PurchaseOrderService $orders, SupplierService $suppliers, FixedAssetService $assets, BudgetService $budget): void
    {
        if (Supplier::exists()) {
            return;
        }
        config(['queue.default' => 'sync', 'mail.default' => 'log']);
        $this->now = CarbonImmutable::now();
        $this->previousTestNow = Carbon::getTestNow();

        $ids = ['DEMO-0002', 'DEMO-0003', 'DEMO-0010', 'DEMO-0013', 'DEMO-0014', 'DEMO-0016', 'DEMO-0017', 'DEMO-0018', 'DEMO-0019', 'DEMO-0020',
            'DEMO-0035', 'DEMO-0037', 'DEMO-0040', 'DEMO-0041', 'DEMO-0054', 'DEMO-0055', 'DEMO-0064', 'DEMO-0065'];
        $p = User::whereIn('staff_id', $ids)->get()->keyBy('staff_id');
        if ($p->count() < count($ids)) {
            return;
        }
        [$edRev, $edCorp, $fodHead, $pitHead, $pitStaff, $agsHead, $agsA, $agsB, $fadHead, $fadStaff, $keeper, $accounts, $funtuaHead, $funtuaStaff, $trnHead, $trnStaff, $head, $officer]
            = array_map(fn ($id) => $p[$id], $ids);
        $dir = fn (string $code) => Directorate::where('abbreviation', $code)->first();
        $year = (int) $this->now->format('Y');

        // Budget lines the requests are charged to (added to those Finance already holds)
        $line = function (string $code, string $name, string $category, string $abbr, int $amount) use ($dir, $budget, $accounts, $year) {
            $l = BudgetLine::firstOrCreate(['code' => $code, 'directorate_id' => $dir($abbr)->id], ['name' => $name, 'category' => $category, 'sort_order' => 50, 'is_active' => true]);
            $budget->setAllocation($l, $year, $amount, $accounts);

            return $l;
        };
        $furnitureAgs = BudgetLine::where('code', '23010112')->where('directorate_id', $dir('AGSD')->id)->first()
            ?? $line('23010112', 'Purchase of office furniture and fittings', 'capital', 'AGSD', 25_000_000);
        $maintAgs = $line('22020402', 'Maintenance of office buildings, plant and vehicles', 'overhead', 'AGSD', 12_000_000);
        $stationeryAgs = $line('22020302', 'Office stationery for the central store', 'overhead', 'AGSD', 6_000_000);
        $furnitureFod = $line('23010112', 'Purchase of office furniture and fittings', 'capital', 'FOD', 3_000_000);
        $equipFad = $line('23010119', 'Purchase of office equipment', 'capital', 'FAD', 2_500_000);
        $printPit = BudgetLine::where('code', '22020301')->where('directorate_id', $dir('PITD')->id)->first() ?? $line('22020301', 'Printing of non-security documents', 'overhead', 'PITD', 5_000_000);

        // ---- Suppliers ----
        $sup = fn (array $d, array $cats) => $this->at(200, fn () => $suppliers->create($d + ['categories' => $cats], $officer));
        $furnitureCo = $sup(['name' => 'Sample Office Furniture Ltd', 'registration_number' => 'RC 900101', 'tin' => '90010101-0001', 'address' => 'No. 12 Sample Road, Katsina',
            'phone' => '0800 000 0101', 'contact_person' => 'Sales Manager', 'bank_name' => 'Sample Bank', 'bank_account' => '0000000101'], ['goods']);
        $woodCo = $sup(['name' => 'Demo Woodworks Enterprises', 'registration_number' => 'BN 900102', 'address' => 'Demo Furniture Market, Katsina',
            'phone' => '0800 000 0102', 'bank_name' => 'Demo Bank', 'bank_account' => '0000000102'], ['goods']);
        $officeCo = $sup(['name' => 'Example Office Supplies Ltd', 'registration_number' => 'RC 900103', 'tin' => '90010103-0001', 'address' => 'Example Plaza, IBB Way, Katsina',
            'phone' => '0800 000 0103', 'bank_name' => 'Sample Bank', 'bank_account' => '0000000103'], ['goods']);
        $stationCo = $sup(['name' => 'Demo Stationers Nigeria Ltd', 'registration_number' => 'RC 900104', 'tin' => '90010104-0001', 'address' => 'No. 3 Demo Street, Kano',
            'phone' => '0800 000 0104', 'bank_name' => 'Demo Bank', 'bank_account' => '0000000104'], ['goods']);
        $powerCo = $sup(['name' => 'Example Power Systems Ltd', 'registration_number' => 'RC 900105', 'tin' => '90010105-0001', 'address' => 'Example Industrial Layout, Katsina',
            'phone' => '0800 000 0105', 'contact_person' => 'Service Engineer', 'bank_name' => 'Sample Bank', 'bank_account' => '0000000105'], ['goods', 'services']);
        $coolCo = $sup(['name' => 'Sample Cooling and Electricals', 'registration_number' => 'BN 900106', 'address' => 'Sample Electrical Market, Katsina',
            'phone' => '0800 000 0106', 'bank_name' => 'Demo Bank', 'bank_account' => '0000000106'], ['goods', 'services']);
        $worksCo = $sup(['name' => 'Model Works and Construction Ltd', 'registration_number' => 'RC 900107', 'tin' => '90010107-0001', 'address' => 'Model Estate, Daura Road, Katsina',
            'phone' => '0800 000 0107', 'bank_name' => 'Sample Bank', 'bank_account' => '0000000107'], ['works']);
        $buildCo = $sup(['name' => 'Specimen Builders Nigeria Ltd', 'registration_number' => 'RC 900108', 'address' => 'Specimen House, Katsina',
            'phone' => '0800 000 0108', 'bank_name' => 'Demo Bank', 'bank_account' => '0000000108'], ['works']);
        $cleanCo = $sup(['name' => 'Specimen Cleaning Services', 'registration_number' => 'BN 900109', 'address' => 'Katsina', 'phone' => '0800 000 0109'], ['services']);
        $printCo = $sup(['name' => 'Test Prints Enterprises', 'registration_number' => 'BN 900110', 'address' => 'Katsina', 'phone' => '0800 000 0110'], ['goods']);
        $this->at(90, fn () => $suppliers->setStatus($cleanCo, SupplierStatus::Suspended, 'Tax clearance certificate expired; to be reinstated when a current one is produced.', $head));
        $this->at(150, fn () => $suppliers->setStatus($printCo, SupplierStatus::Blacklisted, 'Delivered short and did not replace the goods after two letters (sample).', $head));

        $raise = fn (User $by, string $kind, string $title, string $why, ?BudgetLine $bl, array $lines, int $daysAgo, ?int $neededIn = null) => $this->at($daysAgo, fn () => $requests->raise([
            'kind' => $kind, 'title' => $title, 'justification' => $why, 'budget_line_id' => $bl?->id,
            'needed_by' => $neededIn ? $this->now->subDays($daysAgo)->addDays($neededIn)->toDateString() : null,
        ], $lines, $by));
        $quote = fn (PurchaseRequest $pr, Supplier $s, array $prices, int $daysAgo, ?int $days = null, ?string $ref = null) => $this->at($daysAgo, fn () => $requests->addQuotation($pr->fresh(), [
            'supplier_id' => $s->id, 'reference' => $ref ?? 'Q/'.$year.'/'.str_pad((string) ($s->id * 7 + $pr->id), 3, '0', STR_PAD_LEFT), 'quoted_on' => $this->now->subDays($daysAgo)->toDateString(),
            'prices' => array_combine($pr->lines->pluck('id')->all(), $prices), 'delivery_days' => $days,
        ], $officer));
        $lowest = fn (PurchaseRequest $pr) => $pr->fresh()->quotations()->orderBy('total')->value('id');

        // ---- A: office furniture, delivered, entered as assets, voucher drafted ----
        $a = $raise($agsA, 'goods', 'Office chairs and tables for the open registry', 'The registry moved to the larger hall on the ground floor; officers are sharing chairs and have no tables for sorting mail.',
            $furnitureAgs, [['description' => 'Office chair, high back, with arms', 'unit' => 'each', 'quantity' => 20, 'estimated_unit_cost' => 45_000],
                ['description' => 'Office table, 1.5 m, with drawers', 'unit' => 'each', 'quantity' => 4, 'estimated_unit_cost' => 120_000]], 75, 45);
        $this->at(73, fn () => $requests->approve($a->fresh(), 'Approved.', $edCorp));
        $this->at(72, fn () => $requests->check($a->fresh(), 'procure', 'Stores holds no chairs or tables.', $officer));
        $quote($a, $furnitureCo, [42_500, 115_000], 68, 14);
        $quote($a, $woodCo, [44_000, 118_000], 67, 21);
        $quote($a, $officeCo, [47_000, 125_000], 66, 10);
        $this->at(64, fn () => $requests->award($a->fresh(), $lowest($a), null, $head));
        $aOrder = $a->fresh()->order;
        $this->at(52, fn () => $orders->receive($aOrder->fresh(), ['store_id' => Store::where('code', 'MAIN')->value('id'), 'received_on' => $this->now->subDays(52)->toDateString(),
            'delivery_note' => 'DN 4471', 'notes' => 'Inspected: all chairs and tables in good condition.'], $aOrder->lines->mapWithKeys(fn ($l) => [$l->id => ['quantity' => $l->quantity]])->all(), $keeper));
        $registry = Department::where('directorate_id', $dir('AGSD')->id)->where('name', 'like', '%Registry%')->value('id');
        foreach ($aOrder->fresh()->lines as $l) {
            $this->at(50, fn () => $assets->register(['name' => str_contains($l->description, 'chair') ? 'Office chair, high back' : 'Office table, 1.5 m', 'category' => 'furniture',
                'quantity' => (int) $l->quantity, 'acquired_on' => $this->now->subDays(52)->toDateString(), 'cost' => $l->unit_price, 'supplier_id' => $aOrder->supplier_id,
                'purchase_order_id' => $aOrder->id, 'directorate_id' => $dir('AGSD')->id, 'department_id' => $registry, 'location' => 'Headquarters, ground floor, open registry',
                'condition' => 'good'], $officer));
        }
        $this->at(48, fn () => $orders->prepareVoucher($aOrder->fresh(), $officer));

        // ---- B: stationery for the store, part delivered into the Main Store ----
        $b = $raise($agsB, 'goods', 'A4 paper and envelopes to restock the Main Store', 'The Main Store is below the reorder level for A4 paper and A4 envelopes ahead of the filing season.',
            $stationeryAgs, [['description' => 'A4 paper, 80gsm', 'unit' => 'ream', 'quantity' => 100, 'estimated_unit_cost' => 4_600],
                ['description' => 'Envelopes, A4 brown (pack of 50)', 'unit' => 'pack', 'quantity' => 40, 'estimated_unit_cost' => 4_300]], 28, 21);
        $this->at(27, fn () => $requests->approve($b->fresh(), null, $edCorp));
        $this->at(26, fn () => $requests->check($b->fresh(), 'procure', 'Stock is below the reorder level; buy as asked.', $officer));
        $quote($b, $stationCo, [4_450, 4_150], 22, 7);
        $quote($b, $officeCo, [4_700, 4_400], 22, 10);
        $quote($b, $woodCo, [4_900, 4_500], 21, 14);
        $this->at(18, fn () => $requests->award($b->fresh(), $lowest($b), null, $head));
        $bOrder = $b->fresh()->order;
        $paper = StockItem::where('code', 'STN-001')->value('id');
        $envelopes = StockItem::where('code', 'STN-004')->value('id');
        [$l1, $l2] = [$bOrder->lines[0], $bOrder->lines[1]];
        $this->at(4, fn () => $orders->receive($bOrder->fresh(), ['store_id' => Store::where('code', 'MAIN')->value('id'), 'received_on' => $this->now->subDays(4)->toDateString(),
            'delivery_note' => 'DS/0932', 'notes' => 'First delivery: 60 reams; the rest of the paper and the envelopes promised next week.'],
            [$l1->id => ['quantity' => 60, 'stock_item_id' => $paper], $l2->id => ['quantity' => 0, 'stock_item_id' => $envelopes]], $keeper));

        // ---- C: roof repairs, a works contract running late ----
        $c = $raise($agsA, 'works', 'Repairs to the leaking roof of the headquarters annex', 'The roof of the annex leaks over the records room; files have had to be moved twice this rainy season.',
            $maintAgs, [['description' => 'Replace damaged roofing sheets and purlins, annex block', 'unit' => 'job', 'quantity' => 1, 'estimated_unit_cost' => 1_800_000]], 70, 30);
        $this->at(68, fn () => $requests->approve($c->fresh(), 'Approved; the records room must be protected before the next rains.', $edCorp));
        $this->at(67, fn () => $requests->check($c->fresh(), 'procure', null, $officer));
        $quote($c, $worksCo, [1_720_000], 60, 30);
        $quote($c, $buildCo, [1_790_000], 59, 35);
        $this->at(56, fn () => $requests->award($c->fresh(), $lowest($c), 'Only two roofing contractors are on the register; the work could not wait for a third.', $head));
        $cOrder = $c->fresh()->order;
        $this->at(20, fn () => $orders->comment($cOrder->fresh(), 'Site visited: about half the sheets replaced; the contractor says the rest of the materials arrive next week.', null, $officer));

        // ---- D: generator service, certified, no voucher yet ----
        $d = $raise($agsA, 'services', 'Servicing of the 100 kVA generator at headquarters', 'The generator is due for its 500-hour service (oil, filters, belts and a load test).',
            $maintAgs, [['description' => 'Full service of the 100 kVA generator, parts included', 'unit' => 'job', 'quantity' => 1, 'estimated_unit_cost' => 180_000]], 30, 10);
        $this->at(29, fn () => $requests->approve($d->fresh(), null, $agsHead));
        $this->at(29, fn () => $requests->check($d->fresh(), 'procure', null, $officer));
        $quote($d, $powerCo, [175_000], 27, 3);
        $quote($d, $coolCo, [192_000], 27, 5);
        $this->at(25, fn () => $requests->award($d->fresh(), $lowest($d), 'Only two firms on the register service generators of this size.', $head));
        $dOrder = $d->fresh()->order;
        $this->at(20, fn () => $orders->certify($dOrder->fresh(), 'Generator serviced and load-tested on site; running well.', $agsHead));

        // ---- E: filing cabinets at Funtua, recommended, waiting for the Director's approval ----
        $e = $raise($funtuaStaff, 'goods', 'Two steel filing cabinets for the Funtua area office', 'Assessment files are kept in cartons on the floor of the records room at the Funtua office.',
            $furnitureFod, [['description' => 'Steel filing cabinet, 4 drawers', 'unit' => 'each', 'quantity' => 2, 'estimated_unit_cost' => 95_000]], 8, 30);
        $this->at(7, fn () => $requests->recommend($e->fresh(), 'Recommended. The files are at risk.', $funtuaHead));

        // ---- F: toner, approved, waiting for Procurement's needs check (Stores holds it) ----
        $f = $raise($pitStaff, 'goods', 'Toner cartridges for the assessment office printers', 'Both printers in the assessment office are out of toner.',
            $printPit, [['description' => 'Toner cartridge, 85A', 'unit' => 'piece', 'quantity' => 4, 'estimated_unit_cost' => 29_000]], 3, 7);
        $this->at(2, fn () => $requests->approve($f->fresh(), null, $pitHead));

        // ---- G: shredder for Finance, collecting quotations ----
        $g = $raise($fadStaff, 'goods', 'Heavy-duty paper shredder for the Finance office', 'Spoilt cheques, payment schedules and old payroll printouts must be destroyed in the office, not thrown away.',
            $equipFad, [['description' => 'Paper shredder, cross-cut, heavy duty', 'unit' => 'each', 'quantity' => 1, 'estimated_unit_cost' => 350_000]], 12, 30);
        $this->at(11, fn () => $requests->approve($g->fresh(), null, $edCorp));
        $this->at(10, fn () => $requests->check($g->fresh(), 'procure', null, $officer));
        $quote($g, $officeCo, [338_000], 6, 7);
        $quote($g, $furnitureCo, [365_000], 5, 10);

        // ---- H: air conditioners, award above the approved sum waiting for the ED ----
        $h = $raise($agsB, 'goods', 'Air conditioners for the conference room', 'The two units in the conference room have broken down; management meetings are held in the heat.',
            $furnitureAgs, [['description' => 'Split air conditioner, 2 HP, installed', 'unit' => 'each', 'quantity' => 3, 'estimated_unit_cost' => 450_000]], 20, 30);
        $this->at(19, fn () => $requests->approve($h->fresh(), null, $edCorp));
        $this->at(18, fn () => $requests->check($h->fresh(), 'procure', null, $officer));
        $quote($h, $coolCo, [540_000], 12, 7);
        $quote($h, $powerCo, [565_000], 12, 10);
        $quote($h, $officeCo, [590_000], 11, 14);
        $this->at(9, fn () => $requests->award($h->fresh(), $lowest($h), 'Prices have risen since the estimate; the lowest of three quotations.', $head));

        // ---- I: not approved ----
        $i = $raise($pitStaff, 'goods', 'Television set for the reception', 'For taxpayers waiting at the reception.',
            $printPit, [['description' => 'LED television, 43 inch, with wall bracket', 'unit' => 'each', 'quantity' => 1, 'estimated_unit_cost' => 230_000]], 40);
        $this->at(38, fn () => $requests->reject($i->fresh(), 'Not a priority this year, and not a printing expense. Raise it again under the right budget line next year.', $pitHead));

        // ---- J: tyres, waiting for the head of Transport to recommend ----
        $raise($trnStaff, 'goods', 'Tyres for two pool vehicles', 'Two pool vehicles have worn tyres and failed the safety check; they are grounded.',
            $maintAgs, [['description' => 'Tyre, 195/65 R15', 'unit' => 'each', 'quantity' => 8, 'estimated_unit_cost' => 62_000]], 2, 7);

        // ---- Fixed assets already held ----
        $reg = fn (array $data, int $daysAgo = 120) => $this->at($daysAgo, fn () => $assets->register($data + ['condition' => 'good'], $officer)->first());
        $reg(['name' => 'Headquarters office building', 'category' => 'building', 'acquired_on' => '2016-03-01', 'cost' => 450_000_000,
            'location' => 'Headquarters, Katsina', 'notes' => 'Three floors and an annex. Title documents with Legal Services (sample).']);
        $reg(['name' => 'Funtua area office building', 'category' => 'building', 'acquired_on' => '2019-07-15', 'cost' => 85_000_000,
            'directorate_id' => $dir('FOD')->id, 'location' => 'Funtua']);
        $gen = $reg(['name' => 'Diesel generator, 100 kVA', 'category' => 'generator', 'make_model' => 'Sample Power 100', 'serial_number' => 'SP100-0001',
            'acquired_on' => '2021-02-10', 'cost' => 14_500_000, 'supplier_id' => $powerCo->id, 'directorate_id' => $dir('AGSD')->id, 'location' => 'Headquarters, generator house',
            'custodian_id' => $agsB->id]);
        $reg(['name' => 'Diesel generator, 60 kVA', 'category' => 'generator', 'make_model' => 'Sample Power 60', 'serial_number' => 'SP60-0042', 'acquired_on' => '2019-08-01',
            'cost' => 8_200_000, 'directorate_id' => $dir('FOD')->id, 'location' => 'Funtua area office, generator house', 'custodian_id' => $funtuaHead->id]);
        $old = $reg(['name' => 'Diesel generator, 40 kVA (old)', 'category' => 'generator', 'acquired_on' => '2012-05-20', 'cost' => 4_800_000,
            'directorate_id' => $dir('AGSD')->id, 'location' => 'Headquarters, behind the annex']);
        $ac = $reg(['name' => 'Split air conditioner, 1.5 HP', 'category' => 'plant', 'quantity' => 6, 'acquired_on' => '2022-11-01', 'cost' => 380_000,
            'directorate_id' => $dir('FAD')->id, 'location' => 'Headquarters, first floor, Finance offices']);
        $reg(['name' => 'Fireproof safe', 'category' => 'office_equipment', 'make_model' => 'Demo Safe 900', 'acquired_on' => '2020-01-15', 'cost' => 1_250_000,
            'directorate_id' => $dir('FAD')->id, 'location' => 'Headquarters, cash office', 'custodian_id' => $fadHead->id]);
        $reg(['name' => 'Conference table, 16 seats', 'category' => 'furniture', 'acquired_on' => '2018-06-01', 'cost' => 2_400_000, 'location' => 'Headquarters, conference room',
            'directorate_id' => $dir('AGSD')->id]);
        $reg(['name' => 'Office desk, executive', 'category' => 'furniture', 'acquired_on' => '2020-09-01', 'cost' => 350_000, 'location' => 'Headquarters, second floor',
            'directorate_id' => $dir('PITD')->id, 'custodian_id' => $pitHead->id]);
        $this->at(15, fn () => $assets->sendForRepair($ac, 'Not cooling; gas leak suspected. With Sample Cooling and Electricals.', $officer));
        $this->at(60, fn () => $assets->setCondition($old, AssetCondition::Unserviceable, 'Engine seized; parts no longer available.', $officer));
        $this->at(6, fn () => $assets->requestDisposal($old->fresh(), 'Beyond economic repair; occupying space behind the annex. Recommend sale at the next auction.', $officer));
        $this->at(30, fn () => $assets->transfer($gen->fresh(), ['directorate_id' => $dir('AGSD')->id, 'location' => 'Headquarters, generator house', 'custodian_id' => $trnHead->id],
            'The head of Transport keeps the generator log and the fuel issued to it.', $officer));
    }

    private function at(int $daysAgo, callable $fn): mixed
    {
        Carbon::setTestNow($this->now->subDays($daysAgo)->setTime(10, 0));
        try {
            return $fn();
        } finally {
            Carbon::setTestNow($this->previousTestNow);
        }
    }
}
