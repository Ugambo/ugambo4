<?php

namespace Database\Seeders;

use App\Models\AppointmentRequest;
use App\Models\DiaryEntry;
use App\Models\Document;
use App\Models\User;
use App\Models\Visitor;
use App\Services\Diary\DiaryService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Sample office diaries for the DEMO users, around the week the demo is built:
 *  - the EC's office (P.A. DEMO-0032): a briefing with the EDs (held), a courtesy visit and a review of
 *    the IGR returns today, a stakeholders' forum, an appointment booked from a Director's request,
 *    two days away in Abuja next week, a cancelled meeting; requests waiting, booked and declined;
 *    visitors seen, waiting and sent to a Director;
 *  - the ED Revenue Operations' office (P.A. DEMO-0033): the Area Revenue Controllers' review, a
 *    request waiting, a visitor seen, and one signed in at Registry's front desk (DEMO-0031), waiting.
 * The EC's committee meetings show in the diary by themselves. All visitors are fictitious.
 */
class DemoDiarySeeder extends Seeder
{
    public function run(DiaryService $diary): void
    {
        if (DiaryEntry::exists()) {
            return;
        }
        config(['queue.default' => 'sync', 'mail.default' => 'log']);
        $ids = ['DEMO-0001', 'DEMO-0002', 'DEMO-0003', 'DEMO-0004', 'DEMO-0005', 'DEMO-0010', 'DEMO-0011', 'DEMO-0013', 'DEMO-0016', 'DEMO-0031', 'DEMO-0032', 'DEMO-0033', 'DEMO-0040'];
        $p = User::whereIn('staff_id', $ids)->get()->keyBy('staff_id');
        if ($p->count() < count($ids)) {
            return;
        }
        [$ec, $edRo, $paEc, $paRo] = [$p['DEMO-0001'], $p['DEMO-0002'], $p['DEMO-0032'], $p['DEMO-0033']];

        // Today, or the next working day when the demo is built at a weekend; the days around it
        $d0 = today();
        while ($d0->isWeekend()) {
            $d0->addDay();
        }
        $d1 = $d0->copy()->addDay();
        while ($d1->isWeekend()) {
            $d1->addDay();
        }
        $past = $d0->copy()->subDay();
        while ($past->isWeekend()) {
            $past->subDay();
        }
        $at = fn (Carbon $day, string $time) => $day->toDateString().' '.$time.':00';
        // The demo may be built on any day: book even where a committee meeting falls at the same time
        $book = fn (int $office, array $data, User $by) => $diary->schedule($office, $data + ['anyway' => true], $by);
        $invitation = Document::where('subject', 'Invitation to taxpayer sensitisation workshop')->first();

        // ---------------------------------------------------------------- the EC's office
        $briefing = $book($ec->id, ['kind' => 'meeting', 'title' => 'Weekly briefing with the Executive Directors',
            'starts_at' => $at($past, '08:30'), 'ends_at' => $at($past, '09:15'), 'location' => "EC's conference room",
            'attendees' => [$p['DEMO-0002']->id, $p['DEMO-0003']->id, $p['DEMO-0004']->id, $p['DEMO-0005']->id]], $paEc);
        $briefing->update(['status' => DiaryEntry::HELD]);

        $courtesy = $book($ec->id, ['kind' => 'appointment', 'title' => 'Courtesy visit by the Katsina Traders Association',
            'starts_at' => $at($d0, '10:00'), 'ends_at' => $at($d0, '10:45'), 'location' => "EC's office",
            'with_whom' => 'The Chairman and executives, Katsina Traders Association (sample)', 'contact' => '0800 000 0001',
            'notes' => 'They will raise the market levy and the sensitisation workshop. The Director, Field Operations sits in.',
            'attendees' => [$p['DEMO-0010']->id], 'document_id' => $invitation?->id], $paEc);

        $book($ec->id, ['kind' => 'meeting', 'title' => 'Review of the area offices\' monthly IGR returns',
            'starts_at' => $at($d0, '14:00'), 'ends_at' => $at($d0, '15:00'), 'location' => "EC's conference room",
            'attendees' => [$edRo->id, $p['DEMO-0010']->id, $p['DEMO-0013']->id]], $paEc);

        $book($ec->id, ['kind' => 'event', 'title' => 'Stakeholders\' forum on the State revenue code',
            'starts_at' => $at($d1, '11:00'), 'ends_at' => $at($d1, '13:00'), 'location' => 'Banquet hall, Government House, Katsina',
            'with_whom' => 'Sample State Ministry of Finance', 'notes' => 'The EC gives the goodwill message. Speech draft with the P.A.'], $paEc);

        $nextWed = $d0->copy()->next(Carbon::WEDNESDAY);
        if ($d0->diffInDays($nextWed) < 5) {
            $nextWed->addWeek();
        }
        $book($ec->id, ['kind' => 'away', 'title' => 'Joint Tax Board meeting',
            'starts_at' => $nextWed->toDateString().' 00:00:00', 'ends_at' => $nextWed->copy()->addDays(2)->toDateString().' 00:00:00',
            'location' => 'Abuja', 'notes' => 'Travelling with the ED, Revenue Operations. Flight details with Protocol.'], $paEc);

        $cancelled = $book($ec->id, ['kind' => 'meeting', 'title' => 'Meeting with the revenue consultants',
            'starts_at' => $at($d1, '15:00'), 'ends_at' => $at($d1, '16:00'), 'with_whom' => 'Sample Revenue Consultants Ltd'], $paEc);
        $diary->cancel($cancelled, 'The consultants asked to come after the Joint Tax Board meeting. To be booked again.', $paEc);

        // Requests: one waiting, one booked, one declined
        $diary->requestAppointment(['office_id' => $ec->id, 'subject' => 'Briefing on the objections backlog',
            'purpose' => 'To brief the EC on the 14 objections to additional assessments still open, and to agree how to clear them before the year end.',
            'preferred_on' => $d1->toDateString(), 'preferred_time' => 'afternoon', 'minutes' => 30], $p['DEMO-0013']);
        $asked = $diary->requestAppointment(['office_id' => $ec->id, 'subject' => 'Approval of the vehicle maintenance plan',
            'purpose' => 'To present the 2027 vehicle maintenance plan for approval before it goes to Finance.', 'preferred_time' => 'morning', 'minutes' => 30], $p['DEMO-0016']);
        $diary->book($asked, ['starts_at' => $at($d1, '09:00'), 'ends_at' => $at($d1, '09:30'), 'location' => "EC's office",
            'response' => 'Please bring six copies.', 'anyway' => true], $paEc);
        $declined = $diary->requestAppointment(['office_id' => $ec->id, 'subject' => 'Request for transfer',
            'purpose' => 'I would like to discuss a transfer to an area office nearer my family.', 'minutes' => 15], $p['DEMO-0011']);
        $diary->decline($declined, 'Transfers go through your Director and Human Capital Management. Please write to them first.', $paEc);

        // Visitors: yesterday's, and today's (seen for the courtesy visit, sent to a Director, waiting)
        $log = fn (User $office, User $by, array $v) => Visitor::create($v + ['office_id' => $office->id, 'logged_by' => $by->id]);
        $log($ec, $paEc, ['name' => 'Ibrahim Danladi', 'organisation' => 'Sample Microfinance Bank', 'phone' => '0800 000 0011', 'purpose' => 'Delivered an invitation to the bank\'s anniversary',
            'arrived_at' => $at($past, '11:10'), 'outcome' => 'seen', 'left_at' => $at($past, '11:25'), 'tag_no' => 'V-03']);
        $log($ec, $paEc, ['name' => 'Maryam Garba', 'organisation' => 'Sample Radio Katsina', 'purpose' => 'Interview request on the new revenue code',
            'arrived_at' => $at($past, '14:40'), 'outcome' => 'left', 'left_at' => $at($past, '15:30'), 'note' => 'The EC was in a meeting; she will call to book.']);
        $log($ec, $paEc, ['name' => 'Alhaji Sule Kankia', 'organisation' => 'Katsina Traders Association (sample)', 'phone' => '0800 000 0001', 'purpose' => 'Courtesy visit',
            'arrived_at' => $at($d0, '09:50'), 'outcome' => 'seen', 'diary_entry_id' => $courtesy->id, 'tag_no' => 'V-01']);
        $log($ec, $paEc, ['name' => 'Musa Bako', 'organisation' => 'Bako & Sons Enterprises (sample)', 'phone' => '0800 000 0012', 'purpose' => 'Complaint about an additional assessment',
            'arrived_at' => $at($d0, '10:05'), 'outcome' => 'referred', 'referred_to' => $p['DEMO-0013']->id, 'note' => 'Sent to the Director, Personal Income Tax.', 'tag_no' => 'V-02']);
        $log($ec, $paEc, ['name' => 'Zainab Idris', 'organisation' => 'Sample State House of Assembly', 'purpose' => 'Hand-delivered letter from the Committee on Finance',
            'arrived_at' => $at($d0, '10:20'), 'outcome' => 'waiting', 'tag_no' => 'V-04']);

        // ---------------------------------------------------------------- the ED Revenue Operations' office
        $book($edRo->id, ['kind' => 'meeting', 'title' => 'Area Revenue Controllers\' monthly review',
            'starts_at' => $at($d0, '11:00'), 'ends_at' => $at($d0, '12:30'), 'location' => 'Revenue Operations conference room',
            'attendees' => [$p['DEMO-0010']->id, $p['DEMO-0040']->id]], $paRo);
        $diary->requestAppointment(['office_id' => $edRo->id, 'subject' => 'Enforcement drive in Funtua market',
            'purpose' => 'To agree the dates and the vehicles for the enforcement drive in Funtua market.', 'preferred_on' => $d1->toDateString(), 'minutes' => 30], $p['DEMO-0040']);
        $log($edRo, $paRo, ['name' => 'Garba Yusuf', 'organisation' => 'Sample Transporters Union', 'purpose' => 'Road tax for union buses',
            'arrived_at' => $at($d0, '09:15'), 'outcome' => 'seen', 'left_at' => $at($d0, '09:40')]);
        // Signed in at Registry's front desk, waiting for the ED's office
        $log($edRo, $p['DEMO-0031'], ['name' => 'Hassan Abdu', 'organisation' => 'Sample Construction Ltd', 'phone' => '0800 000 0013',
            'purpose' => 'Delivery of the company\'s reply to the assessment', 'arrived_at' => $at($d0, '10:30'), 'outcome' => 'waiting', 'tag_no' => 'F-07']);

        AppointmentRequest::query()->where('status', AppointmentRequest::PENDING)->update(['created_at' => $past->copy()->setTime(15, 0)]);
    }
}
