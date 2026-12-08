<?php

namespace Database\Seeders;

use App\Enums\DocumentType;
use App\Enums\Urgency;
use App\Models\Dispatch;
use App\Models\Document;
use App\Models\ReplyTracker;
use App\Models\User;
use App\Services\Correspondence\CorrespondenceService;
use App\Services\DocumentWorkflow;
use App\Services\Registry\RegistryService;
use App\Support\CorrespondenceAccess;
use App\Support\Office;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;

/**
 * Sample correspondence follow-up for the DEMO users, on the Registry samples and a few more letters:
 *  - replies we owe: the Ministry of Finance's request (urgent, overdue, chased), the objection with the
 *    Director of Personal Income Tax (due soon), the House of Assembly committee's request (replied on
 *    time), a forum invitation (closed: answered by phone);
 *  - replies we await: the workshop invitation to the Traders Association (past its date, a reminder
 *    sent), and our request to FIRS (their reply logged with our reference, so linked by itself).
 * All senders and addressees are fictitious.
 */
class DemoCorrespondenceSeeder extends Seeder
{
    private CarbonImmutable $now;

    private mixed $previousTestNow = null;

    public function run(CorrespondenceService $replies, RegistryService $registry, DocumentWorkflow $flow): void
    {
        if (ReplyTracker::exists()) {
            return;
        }
        config(['queue.default' => 'sync', 'mail.default' => 'log']);
        $this->now = CarbonImmutable::now();
        $this->previousTestNow = Carbon::getTestNow();

        $ids = ['DEMO-0001', 'DEMO-0010', 'DEMO-0011', 'DEMO-0013', 'DEMO-0031', 'DEMO-0032'];
        $p = User::whereIn('staff_id', $ids)->get()->keyBy('staff_id');
        $igr = Document::where('subject', 'Request for monthly IGR performance returns')->first();
        $objection = Document::where('subject', 'Objection to additional assessment for 2025')->first();
        $workshop = Document::where('subject', 'Invitation to taxpayer sensitisation workshop')->where('type', DocumentType::Outgoing->value)->first();
        if ($p->count() < count($ids) || ! $igr || ! $objection || ! $workshop) {
            return;
        }
        [$ec, $dirFod, $officer, $dirPit, $clerk, $paEc] = [$p['DEMO-0001'], $p['DEMO-0010'], $p['DEMO-0011'], $p['DEMO-0013'], $p['DEMO-0031'], $p['DEMO-0032']];
        // The P.A. of the office a letter belongs to (or the principal, if the office has none)
        $paFor = function (Document $doc) {
            $principal = User::find(CorrespondenceAccess::officeFor($doc));

            return Office::pas($principal)->first() ?? $principal;
        };

        // ---- Replies we owe ----
        // The Ministry's urgent request (received 6 days ago, now with the Director of Field Operations): overdue, chased
        $t = $this->at(5, fn () => $replies->track($igr->fresh(), ['officer_id' => $dirFod->id, 'note' => 'For the EC\'s signature.'], $paEc));
        $this->at(3, fn () => $replies->note($t, 'October figures collected; waiting for two area offices.', $dirFod), 14);
        $this->at(1, fn () => $replies->chase($t->fresh(), 'The Permanent Secretary\'s office phoned. The EC wants the reply today.', $paEc), 11);

        // The objection with the Director of Personal Income Tax: due in a few working days
        $this->at(1, fn () => $replies->track($objection->fresh(), ['officer_id' => $dirPit->id], $paFor($objection->fresh())), 15);

        // The House of Assembly committee's request: replied on time
        $request = $this->at(20, fn () => $registry->logIncoming([
            'external_party' => 'Katsina State House of Assembly, Committee on Finance (sample)', 'sender_name' => 'Clerk of the Committee',
            'external_reference' => 'KTHA/FIN/2026/41', 'external_date' => now()->subDays(2)->toDateString(), 'received_at' => now(), 'received_via' => 'hand',
            'subject' => 'Request for revenue figures for the budget defence', 'body' => null, 'urgency' => Urgency::Normal->value, 'is_confidential' => false,
        ], [$this->scan('Request for revenue figures for the budget defence')], true, $clerk, $ec, null));
        $this->at(19, fn () => $flow->forward($request->fresh(), $ec, $ec, $dirFod, 'Prepare the figures and a reply for my signature.'));
        $this->at(19, fn () => $replies->track($request->fresh(), ['officer_id' => $dirFod->id], $paEc), 12);
        $reply = $this->at(14, fn () => $this->letter($officer, $dirFod, $request, 'Revenue figures for the budget defence', 'The Clerk of the Committee'));
        $this->at(14, fn () => $flow->send($reply, $officer, $officer, $dirFod, 'Draft reply with the figures.'), 10);
        $this->at(13, fn () => $flow->approve($reply->fresh(), $dirFod, $dirFod, 'Approved.', null, 'password'), 10);
        $this->at(13, fn () => $registry->requestDispatch($reply->fresh(), $dirFod, $dirFod, 'By hand, today.'), 11);
        $this->at(12, fn () => $registry->dispatch(Dispatch::where('document_id', $reply->id)->sole(), ['method' => 'hand', 'dispatched_at' => now()], [], false, $clerk), 10);

        // A forum invitation: closed, answered by phone
        $forum = $this->at(9, fn () => $registry->logIncoming([
            'external_party' => 'Katsina Chamber of Commerce (sample)', 'external_reference' => 'KCC/EVT/2026/12', 'received_at' => now(), 'received_via' => 'email',
            'subject' => 'Invitation to the stakeholders\' forum on business taxes', 'body' => null, 'urgency' => Urgency::Normal->value, 'is_confidential' => false,
        ], [$this->scan('Invitation to the stakeholders\' forum on business taxes')], true, $clerk, $ec, null));
        $t = $this->at(9, fn () => $replies->track($forum->fresh(), ['officer_id' => $paEc->id], $paEc), 13);
        $this->at(7, fn () => $replies->close($t, 'answered_otherwise', 'Confirmed by phone that the ED, Revenue Operations will attend for the EC.', $paEc), 15);

        // ---- Replies we await ----
        // The workshop invitation (dispatched 7 days ago): past the date to confirm attendance, a reminder sent
        $t = $this->at(7, fn () => $replies->track($workshop->fresh(), ['due_on' => $this->day(2), 'officer_id' => $workshop->created_by,
            'note' => 'Asked them to confirm how many members will attend.'], $paFor($workshop->fresh())), 15);
        $this->at(1, fn () => $replies->chase($t, 'Phoned the Association\'s secretary; promised to confirm by letter.', $paFor($workshop->fresh())), 10);

        // Our request to FIRS (dispatched 15 days ago): their reply logged with our reference, linked by itself
        $ask = $this->at(16, fn () => $this->letter($officer, $dirFod, null, 'Request for the list of companies registered in Katsina in 2026', 'The Zonal Coordinator',
            'Federal Inland Revenue Service, Katsina office (sample)'));
        $this->at(16, fn () => $flow->send($ask, $officer, $officer, $dirFod, null), 10);
        $this->at(16, fn () => $flow->approve($ask->fresh(), $dirFod, $dirFod, 'Approved.', null, 'password'), 12);
        $this->at(16, fn () => $registry->requestDispatch($ask->fresh(), $dirFod, $dirFod, null), 13);
        $this->at(15, fn () => $registry->dispatch(Dispatch::where('document_id', $ask->id)->sole(), ['method' => 'hand', 'dispatched_at' => now()], [], false, $clerk), 10);
        $this->at(15, fn () => $replies->track($ask->fresh(), ['officer_id' => $officer->id], $paFor($ask->fresh())), 11);
        $this->at(3, fn () => $registry->logIncoming([
            'external_party' => 'Federal Inland Revenue Service, Katsina office (sample)', 'sender_name' => 'Zonal Coordinator',
            'external_reference' => 'FIRS/KT/2026/388', 'external_date' => now()->subDay()->toDateString(), 'in_reply_to' => $ask->fresh()->reference,
            'received_at' => now(), 'received_via' => 'hand', 'subject' => 'Companies registered in Katsina in 2026', 'body' => null,
            'urgency' => Urgency::Normal->value, 'is_confidential' => false,
        ], [$this->scan('Companies registered in Katsina in 2026')], true, $clerk, $dirFod, 'Their reply to our request.'));
    }

    /** An outgoing letter by $author for $signatory, in reply to $to (or to $organisation). */
    private function letter(User $author, User $signatory, ?Document $to, string $subject, string $name, ?string $organisation = null): Document
    {
        $organisation ??= $to?->external_party;
        $doc = new Document([
            'type' => DocumentType::Outgoing, 'subject' => $subject, 'urgency' => Urgency::Normal,
            'body' => '<div>We write with reference to the above subject.</div><div>The details are attached.</div>',
            'addressed_to_id' => $signatory->id, 'external_party' => $organisation, 'related_document_id' => $to?->id,
            'meta' => array_filter(['recipient_name' => $name, 'recipient_organisation' => $organisation, 'recipient_address' => 'Katsina',
                'their_reference' => $to?->external_reference]),
        ]);
        $doc->created_by = $author->id;
        $doc->directorate_id = $author->directorate_id;
        $doc->department_id = $author->department_id;
        $doc->save();

        return $doc;
    }

    private function scan(string $subject): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'demo');
        file_put_contents($path, Pdf::loadHTML('<div style="font-family: DejaVu Sans; padding: 30mm 20mm;"><h2 style="color:#888">SAMPLE SCANNED LETTER</h2>'
            .'<p><strong>'.e($subject).'</strong></p><p style="color:#666">This is demonstration content for the e-Office.</p></div>')->setPaper('a4')->output());

        return new UploadedFile($path, 'scanned-letter.pdf', 'application/pdf', null, true);
    }

    private function day(int $daysAgo): string
    {
        return $this->now->subDays($daysAgo)->toDateString();
    }

    private function at(int $daysAgo, callable $fn, int $hour = 9): mixed
    {
        Carbon::setTestNow($this->now->subDays($daysAgo)->setTime($hour, 0));
        try {
            return $fn();
        } finally {
            Carbon::setTestNow($this->previousTestNow);
        }
    }
}
