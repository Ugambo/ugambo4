<?php

namespace Database\Seeders;

use App\Models\GateEntry;
use App\Models\PrRequest;
use App\Models\SecurityKey;
use App\Models\User;
use App\Services\PublicRelations\PrService;
use App\Services\Security\SecurityService;
use App\Support\SecurityAccess;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Sample Public Relations and Security records for the DEMO users.
 *
 * Public Relations (head DEMO-0068, officer DEMO-0069): requests from units (one not taken up in time, one taken up,
 * one answered by an issued press release); a press release waiting for the EC and a draft; a campaign running with
 * its publication calendar (one past item not recorded) and another waiting for the EC; coverage, one story negative
 * and waiting for a response.
 *
 * Security (head DEMO-0070, officers DEMO-0071 and DEMO-0072): the keys register with a key not returned last night;
 * today's gate log with visitors still inside; gate passes waiting for approval (DEMO-0051), approved, out past the
 * return date (DEMO-0035) and returned; incidents closed, under investigation and a serious one just reported.
 * Names, outlets and facts are fictitious.
 */
class DemoPrSecuritySeeder extends Seeder
{
    private CarbonImmutable $now;

    private mixed $previousTestNow = null;

    public function run(PrService $pr, SecurityService $security): void
    {
        if (PrRequest::exists() || SecurityKey::exists()) {
            return;
        }
        $ids = ['DEMO-0001', 'DEMO-0011', 'DEMO-0013', 'DEMO-0016', 'DEMO-0031', 'DEMO-0035', 'DEMO-0048', 'DEMO-0051', 'DEMO-0052', 'DEMO-0055',
            'DEMO-0068', 'DEMO-0069', 'DEMO-0070', 'DEMO-0071', 'DEMO-0072'];
        $p = User::whereIn('staff_id', $ids)->get()->keyBy('staff_id');
        if ($p->count() < count($ids)) {
            return;
        }
        config(['queue.default' => 'sync', 'mail.default' => 'log']);
        $this->now = CarbonImmutable::now();
        $this->previousTestNow = Carbon::getTestNow();

        $this->publicRelations($pr, $p);
        $this->security($security, $p);
    }

    private function publicRelations(PrService $pr, $p): void
    {
        [$ec, $head, $officer] = [$p['DEMO-0001'], $p['DEMO-0068'], $p['DEMO-0069']];

        // A press release asked for by Administration, approved by the EC and issued three weeks ago
        $asked = $this->at(25, fn () => $pr->request(['kind' => 'press_release', 'subject' => 'New opening hours of the headquarters cash office',
            'details' => "From the first of next month the cash office at headquarters opens 8:00 am to 4:00 pm, Monday to Friday.\nPlease let the public know through the usual outlets.",
            'needed_by' => $this->now->subDays(18)->toDateString()], $p['DEMO-0016']));
        $issued = $this->at(24, fn () => $pr->draftRelease(['title' => 'KTIRS announces new opening hours of its cash office',
            'body' => '<div>Katsina, '.$this->now->subDays(21)->format('j F Y').': The Katsina State Internal Revenue Service (KTIRS) informs taxpayers and the general public that, with effect from the first of next month, its cash office at the headquarters will open from 8:00 am to 4:00 pm, Monday to Friday.</div><div><br></div><div>Taxpayers are reminded that payments can also be made at any of the designated banks and through the approved online channels. Receipts should be collected for every payment.</div><div><br></div><div>The Service thanks the public for its continued cooperation.</div>'],
            $officer, $asked));
        $this->at(23, fn () => $pr->submitRelease($issued, $officer));
        $this->at(22, fn () => $pr->decideRelease($issued->fresh(), true, null, $ec));
        $this->at(21, fn () => $pr->issueRelease($issued->fresh(), ['Radio Katsina', 'Vision FM', 'Katsina State Television', 'KTIRS website and social media'], null, $officer));

        // A request not taken up within two working days, and one taken up
        $this->at(5, fn () => $pr->request(['kind' => 'publicity', 'subject' => 'Publicity for the PAYE annual returns deadline',
            'details' => 'Employers should be reminded to file their annual PAYE returns before 31 January. Jingles on radio in English and Hausa, and posts on social media, please.',
            'needed_by' => $this->now->addDays(10)->toDateString()], $p['DEMO-0013']));
        $forum = $this->at(3, fn () => $pr->request(['kind' => 'event_coverage', 'subject' => "Coverage of the taxpayers' forum at Funtua",
            'details' => "The Taxpayer Service Directorate holds a taxpayers' forum at the Funtua area office. Photographs, a short report for the website and an invitation to two radio stations.",
            'needed_by' => $this->now->addDays(6)->toDateString()], $p['DEMO-0048']));
        $this->at(2, fn () => $pr->takeUp($forum, $officer, $head));

        // A release waiting for the EC, and a draft
        $waiting = $this->at(3, fn () => $pr->draftRelease(['title' => 'KTIRS reminds employers of the PAYE annual returns deadline',
            'body' => '<div>Katsina, '.$this->now->format('j F Y').': The Katsina State Internal Revenue Service reminds all employers of labour in the State that annual returns of Pay As You Earn (PAYE) for the last year are due on or before 31 January.</div><div><br></div><div>Employers who fail to file by the due date are liable to the penalties provided by law.</div>'], $officer));
        $this->at(2, fn () => $pr->submitRelease($waiting, $officer));
        $pr->draftRelease(['title' => 'KTIRS to hold taxpayers\' forum in Funtua', 'body' => '<div>Katsina: The Service will hold a forum with taxpayers in Funtua and its environs ...</div>'], $officer, $forum);

        // A campaign running, with its calendar
        $campaign = $this->at(20, fn () => $pr->createCampaign(['title' => 'Pay your Personal Income Tax on time',
            'objective' => "Remind self-employed persons and employers of the deadlines for Personal Income Tax and PAYE.\nMessage: \"Your tax, your State: pay on time and collect your receipt.\"",
            'audience' => 'Traders and employers in Katsina, Funtua and Daura', 'channels' => ['radio', 'social_media', 'newspaper'],
            'starts_on' => $this->now->subDays(10)->toDateString(), 'ends_on' => $this->now->addDays(20)->toDateString(), 'budget' => 1850000], $head));
        $this->at(18, fn () => $pr->submitCampaign($campaign, $head));
        $this->at(16, fn () => $pr->decideCampaign($campaign->fresh(), true, 'Approved. Include Hausa jingles.', $ec));
        $item = fn (int $days, string $time, string $channel, string $title, string $outlet) => $this->at(15, fn () => $pr->addItem([
            'happens_on' => $this->now->addDays($days)->toDateString(), 'time' => $time, 'channel' => $channel, 'title' => $title, 'outlet' => $outlet,
            'campaign_id' => $campaign->id, 'assigned_to' => $officer->id], $head));
        $done = $item(-8, '08:15', 'radio', 'Jingle (Hausa): pay your tax on time', 'Radio Katsina');
        $pr->recordItem($done, 'done', 'Aired 8:15 am and 6:30 pm');
        $item(-2, '10:00', 'social_media', 'Post: how to get your receipt', 'KTIRS social media');
        $item(1, '08:15', 'radio', 'Jingle (English): PAYE deadline', 'Vision FM');
        $item(5, '17:00', 'newspaper', 'Advert: PAYE returns deadline', 'A daily newspaper');
        $item(9, '09:00', 'radio', 'Phone-in programme with the Director, Personal Income Tax', 'Radio Katsina');

        // A campaign waiting for the EC
        $schools = $this->at(4, fn () => $pr->createCampaign(['title' => 'Know your TIN: secondary schools',
            'objective' => 'Talks in ten secondary schools on what a Tax Identification Number is and why taxes matter.', 'audience' => 'Senior secondary students and teachers',
            'channels' => ['event', 'print'], 'starts_on' => $this->now->addDays(14)->toDateString(), 'ends_on' => $this->now->addDays(45)->toDateString(), 'budget' => 650000], $head));
        $this->at(3, fn () => $pr->submitCampaign($schools, $head));

        // Coverage
        $this->at(20, fn () => $pr->recordCoverage(['published_on' => $this->now->subDays(20)->toDateString(), 'outlet' => 'Radio Katsina', 'medium' => 'radio',
            'headline' => 'KTIRS changes cash office hours', 'summary' => 'News bulletin item reading the press release in full.', 'tone' => 'neutral', 'press_release_id' => $issued->id], false, [], $officer));
        $this->at(19, fn () => $pr->recordCoverage(['published_on' => $this->now->subDays(19)->toDateString(), 'outlet' => 'A daily newspaper', 'medium' => 'newspaper',
            'headline' => 'Longer hours at revenue office welcomed by traders', 'summary' => 'Traders at the central market welcome the new opening hours.', 'tone' => 'positive', 'press_release_id' => $issued->id], false, [], $officer));
        $this->at(1, fn () => $pr->recordCoverage(['published_on' => $this->now->subDays(1)->toDateString(), 'outlet' => 'An online news site', 'medium' => 'online',
            'headline' => 'Traders complain of multiple levies at a Katsina market', 'summary' => 'Traders say they are asked to pay several levies by different collectors. KTIRS is named, though the levies mentioned are not State taxes.',
            'tone' => 'negative', 'campaign_id' => $campaign->id], true, [], $officer));
    }

    private function security(SecurityService $security, $p): void
    {
        [$sHead, $nasiru, $rabi] = [$p['DEMO-0070'], $p['DEMO-0071'], $p['DEMO-0072']];

        // Keys register
        $keys = collect([
            ['K-001', 'Main entrance, Block A', 'Block A, ground floor', 2], ['K-002', 'Registry and file store', 'Block A, ground floor', 2],
            ['K-003', 'ICT server room', 'Block B, first floor', 2], ['K-004', 'Cash office', 'Block A, ground floor', 1],
            ['K-005', 'Stores', 'Annex', 2], ['K-006', 'Conference room', 'Block B, second floor', 3],
            ['K-007', "Executive Chairman's office suite", 'Block A, second floor', 1], ['K-008', 'Generator house', 'Back yard', 2],
        ])->mapWithKeys(fn ($k) => [$k[0] => $security->saveKey(null, ['tag' => $k[0], 'label' => $k[1], 'location' => $k[2], 'copies' => $k[3],
            'spare_held_by' => $k[3] > 1 ? 'Head of Security' : null, 'is_active' => true])]);
        // Last night: the stores key went home with the store officer
        $this->at(1, fn () => $security->issueKey($keys['K-005'], $p['DEMO-0035'], null, 'Stock count', $nasiru));
        $returned = $this->at(1, fn () => $security->issueKey($keys['K-006'], $p['DEMO-0031'], null, null, $rabi));
        $this->at(1, fn () => $security->returnKey($returned, $rabi));
        $security->issueKey($keys['K-003'], $p['DEMO-0052'], null, 'Server maintenance', $nasiru);

        // Gate log: yesterday and today
        $gates = SecurityAccess::gates();
        $in = fn (int $hoursAgo, array $data, $by) => $this->atTime($this->now->subHours($hoursAgo), fn () => $security->signIn($data + ['gate' => $gates[0]], $by));
        $out = fn (GateEntry $e, int $hoursAgo, $by) => $this->atTime($this->now->subHours($hoursAgo), fn () => $security->signOut($e, null, $by));
        $y1 = $in(26, ['kind' => 'visitor', 'name' => 'Hauwa Ibrahim', 'organisation' => 'A firm of tax consultants', 'phone' => '0803 000 0001', 'host_id' => $p['DEMO-0013']->id, 'purpose' => 'Meeting on a client\'s assessment', 'tag_no' => 'V-03'], $nasiru);
        $out($y1, 24, $nasiru);
        $y2 = $in(25, ['kind' => 'delivery', 'name' => 'Bala Tanko', 'organisation' => 'A stationery supplier', 'plate_number' => 'KTN 123 AB', 'host_id' => $p['DEMO-0035']->id, 'purpose' => 'Delivery of stationery', 'items' => '40 cartons of A4 paper'], $nasiru);
        $out($y2, 24, $nasiru);
        $t1 = $in(3, ['kind' => 'visitor', 'name' => 'Ibrahim Sule', 'organisation' => 'A construction company', 'phone' => '0803 000 0002', 'host_id' => $p['DEMO-0048']->id, 'purpose' => 'Enquiry about a tax clearance certificate', 'tag_no' => 'V-01'], $rabi);
        $out($t1, 2, $rabi);
        $in(2, ['kind' => 'contractor', 'name' => 'Kabiru Aliyu', 'organisation' => 'An air-conditioning contractor', 'plate_number' => 'DRA 456 KT', 'host_id' => $p['DEMO-0016']->id, 'purpose' => 'Servicing of air conditioners, Block B', 'items' => 'Tool box, gas cylinder', 'tag_no' => 'C-02'], $rabi);
        $in(1, ['kind' => 'visitor', 'name' => 'Amina Yusuf', 'phone' => '0803 000 0003', 'host_id' => $p['DEMO-0011']->id, 'purpose' => 'Personal visit', 'tag_no' => 'V-02'], $rabi);

        // Gate passes
        $security->requestPass(['items' => "HP LaserJet printer, tag KTIRS/ICT/0117\nHP LaserJet printer, tag KTIRS/ICT/0121", 'reason' => 'repair',
            'destination' => "Vendor's workshop, IBB Way", 'returnable' => true, 'expected_return_on' => $this->now->addDays(7)->toDateString()], $p['DEMO-0052']);
        $overdue = $this->at(9, fn () => $security->requestPass(['items' => 'Two folding tables and twenty plastic chairs', 'reason' => 'loan',
            'destination' => 'Funtua area office (taxpayers\' forum)', 'carrier_name' => 'Driver, Funtua area office', 'returnable' => true, 'expected_return_on' => $this->now->subDays(3)->toDateString()], $p['DEMO-0035']));
        $this->at(9, fn () => $security->decidePass($overdue->fresh(), true, null, $overdue->approver));
        $this->at(8, fn () => $security->passOut($overdue->fresh(), 'Loaded on the Funtua pick-up', $nasiru));
        $approved = $this->at(1, fn () => $security->requestPass(['items' => 'Projector, tag KTIRS/ICT/0204, with screen', 'reason' => 'official_use',
            'destination' => 'Government House (presentation)', 'returnable' => true, 'expected_return_on' => $this->now->addDay()->toDateString()], $p['DEMO-0055']));
        $this->at(1, fn () => $security->decidePass($approved->fresh(), true, null, $approved->approver));
        $back = $this->at(14, fn () => $security->requestPass(['items' => 'Laptop, tag KTIRS/ICT/0231', 'reason' => 'repair', 'destination' => 'Authorised service centre',
            'returnable' => true, 'expected_return_on' => $this->now->subDays(7)->toDateString()], $p['DEMO-0052']));
        $this->at(14, fn () => $security->decidePass($back->fresh(), true, null, $back->approver));
        $this->at(13, fn () => $security->passOut($back->fresh(), null, $rabi));
        $this->at(8, fn () => $security->passReturned($back->fresh(), 'Laptop back, repaired', $rabi));

        // Incidents
        $theft = $this->at(30, fn () => $security->report(['kind' => 'theft', 'severity' => 'low', 'occurred_at' => $this->now->subDays(30)->setTime(13, 20)->format('Y-m-d H:i:s'),
            'location' => 'Staff canteen', 'description' => 'A phone left on a table in the canteen during lunch was missing when the owner returned ten minutes later.',
            'persons_involved' => 'Owner: Halima Yusuf (Procurement)'], [], $p['DEMO-0031']));
        $this->at(29, fn () => $security->assign($theft->fresh(), $nasiru, $sHead));
        $this->at(26, fn () => $security->close($theft->fresh(), 'The phone was handed in to the security post by a cleaner the next morning.', 'Phone returned to the owner against her signature. Staff reminded to keep valuables with them.', $sHead));
        $damage = $this->at(4, fn () => $security->report(['kind' => 'damage', 'severity' => 'medium', 'occurred_at' => $this->now->subDays(4)->setTime(15, 45)->format('Y-m-d H:i:s'),
            'location' => 'Car park, Block B', 'description' => 'An official car (KTIRS 12) was found with a broken rear light and a dent on the bumper. The driver did not see how it happened.',
            'property_involved' => 'Toyota Corolla, KTIRS 12'], [], $p['DEMO-0055']));
        $this->at(3, fn () => $security->assign($damage->fresh(), $rabi, $sHead));
        $this->at(3, fn () => $security->comment($damage->fresh(), 'Gate log checked: two delivery lorries used the Block B car park that afternoon. Suppliers contacted.', null, $rabi));
        $this->atTime($this->now->subHours(6), fn () => $security->report(['kind' => 'trespass', 'severity' => 'high', 'occurred_at' => $this->now->subHours(9)->format('Y-m-d H:i:s'),
            'location' => 'Back fence, near the generator house', 'description' => 'At about 2 am the night guard saw two men climb the back fence. They ran off when he raised the alarm. Nothing appears to be missing; the fence wire is cut in one place.',
            'persons_involved' => 'Night guard on duty'], [], $nasiru));
    }

    private function at(int $daysAgo, callable $fn): mixed
    {
        return $this->atTime($this->now->subDays($daysAgo)->setTime(10, 0), $fn);
    }

    private function atTime(CarbonImmutable $when, callable $fn): mixed
    {
        Carbon::setTestNow($when);
        try {
            return $fn();
        } finally {
            Carbon::setTestNow($this->previousTestNow);
        }
    }
}
