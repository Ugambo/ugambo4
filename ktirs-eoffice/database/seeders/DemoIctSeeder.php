<?php

namespace Database\Seeders;

use App\Enums\Rank;
use App\Models\Department;
use App\Models\Directorate;
use App\Models\IctAsset;
use App\Models\IctLicence;
use App\Models\IctTicket;
use App\Models\User;
use App\Services\Ict\AssetService;
use App\Services\Ict\LicenceService;
use App\Services\Ict\TicketService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Sample ICT records for the DEMO users: equipment issued to staff at headquarters and Funtua
 * (with some old, out of warranty, under repair, faulty and disposed), help desk requests at each
 * stage (fixed and rated, reopened, on hold, overdue, not yet assigned, one closed without
 * confirmation), and licences (one expiring soon, one expired, one renewed, one not renewed).
 * Director of ICT (manager): DEMO-0051; ICT officers: DEMO-0052 and DEMO-0053.
 * All makes, serial numbers, vendors and amounts are fictitious.
 */
class DemoIctSeeder extends Seeder
{
    private CarbonImmutable $now;

    private mixed $previousTestNow = null;

    public function run(AssetService $assets, TicketService $tickets, LicenceService $licences): void
    {
        if (IctAsset::exists() || IctTicket::exists() || IctLicence::exists()) {
            return;
        }
        config(['queue.default' => 'sync', 'mail.default' => 'log']);
        $this->now = CarbonImmutable::now();
        $this->previousTestNow = Carbon::getTestNow();

        $ids = ['DEMO-0051', 'DEMO-0052', 'DEMO-0053', 'DEMO-0010', 'DEMO-0011', 'DEMO-0012', 'DEMO-0013', 'DEMO-0014', 'DEMO-0030', 'DEMO-0031', 'DEMO-0032', 'DEMO-0036', 'DEMO-0037', 'DEMO-0040', 'DEMO-0041', 'DEMO-0050'];
        $p = User::whereIn('staff_id', $ids)->get()->keyBy('staff_id');
        if ($p->count() < count($ids)) {
            return;
        }
        [$director, $yusuf, $maryam] = [$p['DEMO-0051'], $p['DEMO-0052'], $p['DEMO-0053']];
        $ictd = Directorate::where('abbreviation', config('eoffice.ict_department', 'ICTD'))->first();
        $funCol = Department::where('abbreviation', 'FUN-COL')->first();
        $funDesk = Department::where('abbreviation', 'FUN-FDK')->first();

        // ---- Equipment ----
        $add = function (int $ago, string $category, string $make, string $model, string $serial, ?string $acquired, ?int $cost, ?string $warranty, ?User $to, array $extra = []) use ($assets, $yusuf) {
            return $this->at($ago, fn () => $assets->register([
                'category' => $category, 'make' => $make, 'model' => $model, 'serial_number' => $serial, 'acquired_on' => $acquired, 'cost' => $cost,
                'warranty_until' => $warranty, 'supplier' => 'Sample Computers Ltd', 'assigned_to' => $to?->id,
            ] + $extra, $yusuf));
        };
        $y = fn (int $years, int $months = 0) => $this->now->subYears($years)->subMonths($months)->toDateString();
        $w = fn (int $years) => $this->now->addYears($years)->toDateString();

        $add(200, 'laptop', 'SampleBook', 'Pro 14', 'SB14-0001', $y(1), 950000, $w(1), $p['DEMO-0010'], ['description' => 'Core i7, 16 GB, 512 GB SSD', 'purchase_ref' => 'LPO/ICT/2025/014']);
        $add(200, 'laptop', 'SampleBook', 'Pro 14', 'SB14-0002', $y(1), 950000, $w(1), $p['DEMO-0013'], ['description' => 'Core i7, 16 GB, 512 GB SSD', 'purchase_ref' => 'LPO/ICT/2025/014']);
        $add(200, 'laptop', 'SampleBook', 'Pro 14', 'SB14-0003', $y(1), 950000, $w(1), $director, ['description' => 'Core i7, 16 GB, 512 GB SSD', 'purchase_ref' => 'LPO/ICT/2025/014']);
        $d1 = $add(180, 'desktop', 'Sampledesk', 'D500', 'SD5-1101', $y(6), 380000, $y(3), $p['DEMO-0011'], ['description' => 'Core i3, 4 GB, 500 GB HDD']);
        $add(180, 'desktop', 'Sampledesk', 'D700', 'SD7-2201', $y(2), 520000, $w(1), $p['DEMO-0012'], ['description' => 'Core i5, 8 GB, 256 GB SSD']);
        $add(180, 'desktop', 'Sampledesk', 'D700', 'SD7-2202', $y(2), 520000, $w(1), $p['DEMO-0014'], ['description' => 'Core i5, 8 GB, 256 GB SSD']);
        $add(180, 'desktop', 'Sampledesk', 'D700', 'SD7-2203', $y(2), 520000, $w(1), $p['DEMO-0030']);
        $add(180, 'desktop', 'Sampledesk', 'D500', 'SD5-1102', $y(6, 4), 380000, $y(3), $p['DEMO-0031']);
        $add(180, 'desktop', 'Sampledesk', 'D700', 'SD7-2204', $y(2), 520000, $w(1), $p['DEMO-0032']);
        $add(180, 'desktop', 'Sampledesk', 'D700', 'SD7-2205', $y(2), 520000, $w(1), $p['DEMO-0036']);
        $add(180, 'desktop', 'Sampledesk', 'D700', 'SD7-2206', $y(2), 520000, $w(1), $p['DEMO-0037']);
        $add(150, 'laptop', 'SampleBook', 'Air 13', 'SBA-0101', $y(3), 720000, $y(1), $p['DEMO-0040'], ['description' => 'Core i5, 8 GB, 256 GB SSD']);
        $fd1 = $add(150, 'desktop', 'Sampledesk', 'D500', 'SD5-1103', $y(5), 380000, $y(2), $p['DEMO-0041']);
        $add(150, 'desktop', 'Sampledesk', 'D700', 'SD7-2207', $y(2), 520000, $w(1), $p['DEMO-0050']);
        $printerHq = $add(170, 'printer', 'Sampleprint', 'LaserJet 400', 'SP4-7781', $y(4), 410000, $y(1), null, ['directorate_id' => $p['DEMO-0010']->directorate_id, 'location' => 'General office']);
        $add(170, 'printer', 'Sampleprint', 'LaserJet 400', 'SP4-7782', $y(4), 410000, $y(1), null, ['department_id' => $funCol?->id, 'location' => 'Collections hall']);
        $router = $add(160, 'network', 'Samplenet', 'R2000 router', 'SN-R2-0441', $y(3), 290000, $y(1), null, ['department_id' => $funDesk?->id, 'location' => 'Server corner']);
        $add(160, 'ups', 'Samplepower', '3 kVA online UPS', 'SPW-3K-019', $y(2), 650000, $w(1), null, ['directorate_id' => $ictd?->id, 'location' => 'Server room']);
        $add(160, 'server', 'Sampleserve', 'RS-220', 'SRV-220-77', $y(2), 4800000, $w(1), null, ['directorate_id' => $ictd?->id, 'location' => 'Server room', 'description' => 'Hosts the e-Office and the file share']);
        $add(140, 'projector', 'Samplebeam', 'XG-300', 'SBX-30091', $y(5), 350000, $y(3), null, ['directorate_id' => $ictd?->id, 'location' => 'Conference hall']);
        $spare1 = $add(60, 'laptop', 'SampleBook', 'Air 13', 'SBA-0102', $y(0, 2), 760000, $w(2), null, ['purchase_ref' => 'Store receipt SRV/2026/031']);
        $add(60, 'laptop', 'SampleBook', 'Air 13', 'SBA-0103', $y(0, 2), 760000, $w(2), null, ['purchase_ref' => 'Store receipt SRV/2026/031']);
        $old = $add(190, 'desktop', 'Sampledesk', 'D300', 'SD3-0907', $y(9), 210000, $y(6), null, ['description' => 'Core 2 Duo, 2 GB']);
        $this->at(120, fn () => $assets->markFaulty($old->fresh(), 'Motherboard failed; not worth repairing.', $yusuf));
        // Disposals are proposed by an ICT manager and approved by the EC (the default) before they are carried out
        $ec = User::where('rank', Rank::ExecutiveChairman->value)->first();
        $this->at(116, fn () => $assets->proposeDisposal($old->fresh(), 'scrapped', 'Motherboard failed; a replacement costs more than the machine is worth.', $director));
        $this->at(113, fn () => $assets->decideDisposal($old->fresh(), true, 'Send it to the e-waste recycler with the others.', $ec));
        $this->at(110, fn () => $assets->dispose($old->fresh(), 'scrapped', $this->now->subDays(110)->toDateString(), 'Collected by the e-waste recycler; certificate of destruction on file.', $director));
        $tired = $add(190, 'desktop', 'Sampledesk', 'D300', 'SD3-0911', $y(9), 210000, $y(6), null, ['description' => 'Core 2 Duo, 2 GB']);
        $this->at(9, fn () => $assets->markFaulty($tired->fresh(), 'Will not start; power supply and board both failed.', $yusuf));
        $this->at(3, fn () => $assets->proposeDisposal($tired->fresh(), 'auction', 'Beyond economic repair; parts may fetch something at the next auction.', $director));

        // ---- Help desk ----
        $raise = function (int $ago, User $who, string $category, string $priority, string $subject, string $details, ?IctAsset $asset = null, ?User $by = null) use ($tickets) {
            return $this->at($ago, fn () => $tickets->raise(['category' => $category, 'priority' => $priority, 'subject' => $subject, 'details' => $details,
                'ict_asset_id' => $asset?->id, 'requester_id' => $who->id], $by ?? $who));
        };
        $step = fn (int $ago, callable $fn) => $this->at($ago, $fn);

        // Fixed, confirmed and rated
        $t = $raise(45, $p['DEMO-0030'], 'account', 'high', 'Locked out of my e-Office account', 'Typed the wrong password several times and now it says the account is locked.');
        $step(45, fn () => $tickets->assign($t->fresh(), $maryam, null, $maryam));
        $step(45, fn () => $tickets->resolve($t->fresh(), 'Unlocked the account and sent a password reset link to the officer\'s email. Reminded them not to share the password.', $maryam));
        $step(45, fn () => $tickets->close($t->fresh(), 5, 'Sorted within the hour. Thank you.', $p['DEMO-0030']));

        $t = $raise(38, $p['DEMO-0012'], 'printer', 'normal', 'Printer shows paper jam but there is no paper inside', 'The Field Operations printer stops every few pages.', $printerHq);
        $step(38, fn () => $tickets->assign($t->fresh(), $yusuf, 'Check the rollers.', $director));
        $step(36, fn () => $tickets->resolve($t->fresh(), 'Cleaned the pick-up rollers and removed a torn piece of paper from the fuser. Printed 50 test pages.', $yusuf));
        $step(35, fn () => $tickets->close($t->fresh(), 4, null, $p['DEMO-0012']));

        $t = $raise(31, $p['DEMO-0037'], 'software', 'normal', 'Spreadsheet program will not open', 'Shows an activation error since this morning.');
        $step(31, fn () => $tickets->assign($t->fresh(), $maryam, null, $maryam));
        $step(26, fn () => $tickets->resolve($t->fresh(), 'Re-activated the office suite under the organisation licence.', $maryam));
        $step(25, fn () => $tickets->close($t->fresh(), 3, 'Took a week; I had to use another computer meanwhile.', $p['DEMO-0037']));

        // Critical at Funtua, fixed the same day
        $t = $raise(28, $p['DEMO-0040'], 'network', 'critical', 'No internet at the Funtua office', 'None of the computers can reach the e-Office since 8 am. The router lights are red.', $router, $yusuf);
        $step(28, fn () => $tickets->assign($t->fresh(), $yusuf, null, $yusuf));
        $step(28, fn () => $tickets->addComment($t->fresh(), 'Called the internet provider: their line to Funtua is down, they promise a technician today.', true, $yusuf));
        $step(28, fn () => $tickets->resolve($t->fresh(), 'The provider repaired the line at 2 pm and the router was restarted. All computers back on line.', $yusuf));
        $step(28, fn () => $tickets->close($t->fresh(), 5, null, $p['DEMO-0040']));

        // Fixed, then reopened by the requester, fixed again
        $t = $raise(24, $p['DEMO-0011'], 'hardware', 'high', 'Computer very slow and switches itself off', 'It takes ten minutes to start and goes off when I open several documents.', $d1);
        $step(24, fn () => $tickets->assign($t->fresh(), $yusuf, null, $director));
        $step(21, fn () => $tickets->resolve($t->fresh(), 'Removed dust and replaced the thermal paste; disk check done.', $yusuf));
        $step(20, fn () => $tickets->reopen($t->fresh(), 'It went off twice again today.', $p['DEMO-0011']));
        $step(19, fn () => $assets->sendForRepair($d1->fresh(), 'Power supply unit failing; sent to Sample Computers Ltd for a replacement.', $yusuf));
        $step(19, fn () => $tickets->hold($t->fresh(), 'Waiting for a new power supply from the supplier. A spare laptop is offered meanwhile.', $yusuf));
        $step(18, fn () => $assets->assign($spare1->fresh(), $p['DEMO-0011'], ['note' => 'On loan while their desktop is repaired.'], $yusuf));

        // Funtua desktop sent for repair and back
        $t = $raise(17, $p['DEMO-0041'], 'hardware', 'normal', 'Keyboard and mouse not working', 'Neither responds after the power went off.', $fd1);
        $step(17, fn () => $tickets->assign($t->fresh(), $yusuf, null, $yusuf));
        $step(17, fn () => $assets->sendForRepair($fd1->fresh(), 'USB ports burnt; motherboard to be checked at headquarters.', $yusuf));
        $step(12, fn () => $assets->backFromRepair($fd1->fresh(), 'USB controller replaced; tested.', $yusuf));
        $step(12, fn () => $tickets->resolve($t->fresh(), 'Repaired at headquarters and returned to Funtua. Advised to use the UPS.', $yusuf));
        // Not confirmed: closes by itself after the days allowed (run below)

        // Resolved recently, waiting for the requester to confirm
        $t = $raise(5, $p['DEMO-0032'], 'email', 'normal', 'Cannot send email with attachments', 'Messages with scanned letters stay in the outbox.');
        $step(5, fn () => $tickets->assign($t->fresh(), $maryam, null, $maryam));
        $step(2, fn () => $tickets->resolve($t->fresh(), 'The scanned files were too large. Set the scanner to save smaller PDFs and showed how to share large files from the file share.', $maryam));

        // Open: in progress, overdue
        $t = $raise(14, $p['DEMO-0036'], 'software', 'high', 'Bank statement import shows an error', 'The CSV from the bank gives "unknown column" when importing in Revenue Accounting.');
        $step(14, fn () => $tickets->assign($t->fresh(), $maryam, 'Check the column headings in the bank\'s file.', $director));
        $step(13, fn () => $tickets->addComment($t->fresh(), 'Please send a copy of the file you tried to import.', false, $maryam));
        $step(13, fn () => $tickets->addComment($t->fresh(), 'Sent by email to ICT.', false, $p['DEMO-0036']));

        // Open: in progress, on time
        $t = $raise(3, $p['DEMO-0013'], 'hardware', 'normal', 'Laptop battery runs down in an hour', 'Battery was fine until last month.', IctAsset::where('serial_number', 'SB14-0002')->first());
        $step(3, fn () => $tickets->assign($t->fresh(), $yusuf, null, $yusuf));

        // Open, nobody has it yet
        $raise(1, $p['DEMO-0050'], 'account', 'normal', 'New staff at the front desk needs an e-Office account', 'A new officer resumed at the Funtua front desk; HR has registered them.');
        $raise(0, $p['DEMO-0031'], 'printer', 'low', 'Scanner in the Registry needs a driver', 'The new scanner is not recognised by my computer.');

        $this->at(0, fn () => $tickets->autoClose());

        // ---- Licences ----
        $lic = fn (int $ago, array $data) => $this->at($ago, fn () => $licences->create($data + ['responsible_id' => $maryam->id], $maryam));
        $lic(300, ['name' => 'Office suite for staff (organisation plan)', 'kind' => 'software', 'vendor' => 'Sample Software Ltd', 'reference' => 'Order SO-2025-118', 'seats' => 150,
            'starts_on' => $this->now->subDays(345)->toDateString(), 'expires_on' => $this->now->addDays(20)->toDateString(), 'cost' => 9000000]);
        $av = $lic(400, ['name' => 'Antivirus for workstations and servers', 'kind' => 'antivirus', 'vendor' => 'Sample Security Ltd', 'reference' => 'Contract AV-77', 'seats' => 200,
            'starts_on' => $this->now->subDays(530)->toDateString(), 'expires_on' => $this->now->subDays(165)->toDateString(), 'cost' => 2400000]);
        $this->at(166, fn () => $licences->renew($av->fresh(), ['starts_on' => $this->now->subDays(164)->toDateString(), 'expires_on' => $this->now->addDays(201)->toDateString(),
            'cost' => 2600000, 'reference' => 'Voucher KTIRS/FAD/PV/2026/0042'], $maryam));
        $lic(250, ['name' => 'KTIRS website domain name', 'kind' => 'domain', 'vendor' => 'Sample Registrar', 'starts_on' => $this->now->subDays(250)->toDateString(),
            'expires_on' => $this->now->addDays(115)->toDateString(), 'cost' => 25000]);
        $lic(200, ['name' => 'Website and e-Office backup hosting', 'kind' => 'hosting', 'vendor' => 'Sample Cloud Ltd', 'starts_on' => $this->now->subDays(200)->toDateString(),
            'expires_on' => $this->now->addDays(165)->toDateString(), 'cost' => 1200000]);
        $lic(360, ['name' => 'Dedicated internet link, headquarters', 'kind' => 'internet', 'vendor' => 'Sample Telecom', 'reference' => 'Account 7700-118', 'starts_on' => $this->now->subDays(368)->toDateString(),
            'expires_on' => $this->now->subDays(3)->toDateString(), 'cost' => 4800000, 'notes' => 'Renewal voucher with Finance for payment.']);
        $ups = $lic(380, ['name' => 'UPS maintenance contract', 'kind' => 'support', 'vendor' => 'Sample Power Services', 'starts_on' => $this->now->subDays(380)->toDateString(),
            'expires_on' => $this->now->subDays(15)->toDateString(), 'cost' => 600000]);
        $this->at(14, fn () => $licences->lapse($ups->fresh(), 'The new UPS is under warranty; the contract will be renewed when the warranty ends.', $yusuf));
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
