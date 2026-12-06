<?php

namespace Database\Seeders;

use App\Enums\DocumentType;
use App\Enums\Urgency;
use App\Models\Document;
use App\Models\User;
use App\Services\DocumentWorkflow;
use App\Services\Registry\RegistryService;
use App\Support\Attachments;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;

/**
 * Sample Registry work for the DEMO users: incoming letters at different
 * stages, outgoing letters waiting for and after dispatch, and a letter
 * produced outside the e-Office. All senders and addressees are fictitious.
 */
class DemoRegistrySeeder extends Seeder
{
    public function run(RegistryService $registry, DocumentWorkflow $flow): void
    {
        if (Document::where('type', DocumentType::Incoming->value)->exists()) {
            return;
        }
        config(['queue.default' => 'sync', 'mail.default' => 'log']);

        $u = fn (string $staffId) => User::where('staff_id', $staffId)->first();
        $clerk = $u('DEMO-0031');
        $ec = $u('DEMO-0001');
        $ed = $u('DEMO-0002');
        $dirA = $u('DEMO-0010');
        $staffA = $u('DEMO-0011');
        $dirB = $u('DEMO-0013');
        if (! $clerk || ! $ec || ! $dirA || ! $dirB || ! $staffA) {
            return;
        }

        $at = function (int $daysAgo, callable $fn) {
            Carbon::setTestNow($daysAgo === 0 ? now()->subHour() : now()->subDays($daysAgo)->setTime(9 + $daysAgo % 5, 5));
            try {
                return $fn();
            } finally {
                Carbon::setTestNow();
            }
        };

        // 1. A letter to the EC, minuted down to the Director of Field Operations
        $first = $at(6, fn () => $registry->logIncoming([
            'external_party' => 'Sample State Ministry of Finance',
            'sender_name' => 'Permanent Secretary',
            'external_reference' => 'MOF/REV/2026/77',
            'external_date' => now()->subDays(9)->toDateString(),
            'received_at' => now(),
            'received_via' => 'hand',
            'subject' => 'Request for monthly IGR performance returns',
            'body' => '<div>Asks the Service to submit monthly internally generated revenue figures by the 10th of each month.</div>',
            'urgency' => Urgency::Urgent->value,
            'is_confidential' => false,
        ], [$this->sampleScan('Request for monthly IGR performance returns')], true, $clerk, $ec, 'Delivered by hand. Original kept in Registry.'));
        $at(5, fn () => $flow->forward($first->fresh(), $ec, $ec, $ed, 'ED, please treat with the Director of Field Operations.'));
        $at(4, fn () => $flow->forward($first->fresh(), $ed, $ed, $dirA, 'Prepare the returns and a reply for EC\'s signature.'));

        // 2. A letter to the Director of Personal Income Tax, still on their desk
        $at(1, fn () => $registry->logIncoming([
            'external_party' => 'Sunrise Bottling Company Ltd (sample)',
            'external_reference' => 'SBC/TAX/014',
            'external_date' => now()->subDays(4)->toDateString(),
            'received_at' => now(),
            'received_via' => 'post',
            'subject' => 'Objection to additional assessment for 2025',
            'body' => null,
            'urgency' => Urgency::Normal->value,
            'is_confidential' => false,
        ], [$this->sampleScan('Objection to additional assessment for 2025')], true, $clerk, $dirB, null));

        // 3. A confidential letter, sealed to the EC
        $at(0, fn () => $registry->logIncoming([
            'external_party' => 'Office of the Auditor-General (sample)',
            'sender_name' => 'Auditor-General',
            'external_reference' => 'OAG/CONF/2026/09',
            'external_date' => now()->subDays(2)->toDateString(),
            'received_at' => now(),
            'received_via' => 'hand',
            'subject' => 'Special audit of revenue collection accounts',
            'body' => null,
            'urgency' => Urgency::Urgent->value,
            'is_confidential' => true,
        ], [$this->sampleScan('Special audit of revenue collection accounts')], true, $clerk, $ec, 'Received sealed. Envelope not opened by Registry.'));

        // 4. Outgoing letter approved by the EC and waiting at Registry
        $letter = function (User $author, User $signatory, string $subject, array $to) {
            $doc = new Document([
                'type' => DocumentType::Outgoing, 'subject' => $subject, 'urgency' => Urgency::Normal,
                'body' => '<div>We write with reference to the above subject.</div><div>Kindly treat as a matter of priority.</div>',
                'addressed_to_id' => $signatory->id, 'meta' => $to, 'external_party' => $to['recipient_organisation'],
            ]);
            $doc->created_by = $author->id;
            $doc->directorate_id = $author->directorate_id;
            $doc->department_id = $author->department_id;
            $doc->save();

            return $doc;
        };

        $waiting = $letter($staffA, $dirA, 'Reminder: outstanding PAYE remittances', [
            'recipient_name' => 'The Managing Director', 'recipient_organisation' => 'Sunrise Bottling Company Ltd (sample)',
            'recipient_address' => "Plot 4, Industrial Layout\nKatsina", 'recipient_email' => 'accounts@sunrise.example',
        ]);
        $at(3, fn () => $flow->send($waiting, $staffA, $staffA, $dirA, 'Draft reminder for your signature.'));
        $at(2, fn () => $flow->approve($waiting->fresh(), $dirA, $dirA, 'Approved.', null, 'password'));
        $at(2, fn () => $registry->requestDispatch($waiting->fresh(), $dirA, $dirA, 'Please deliver by hand.'));

        // 5. Outgoing letter dispatched and delivered
        $done = $letter($staffA, $dirA, 'Invitation to taxpayer sensitisation workshop', [
            'recipient_name' => 'The Chairman', 'recipient_organisation' => 'Katsina Traders Association (sample)',
            'recipient_address' => "Central Market\nKatsina",
        ]);
        $at(9, fn () => $flow->send($done, $staffA, $staffA, $dirA, null));
        $at(8, fn () => $flow->approve($done->fresh(), $dirA, $dirA, 'Approved.', null, 'password'));
        $dispatch = $at(8, fn () => $registry->requestDispatch($done->fresh(), $dirA, $dirA, null));
        $at(7, fn () => $registry->dispatch($dispatch, ['method' => 'hand', 'dispatched_at' => now()], [], false, $clerk));
        $at(6, fn () => $registry->confirm($dispatch->fresh(), 'delivered',
            ['delivered_at' => now(), 'received_by_name' => 'Secretary to the Chairman'],
            [$this->upload('Acknowledged copy (sample)', 'Invitation to taxpayer sensitisation workshop', 'acknowledged-copy.pdf')], $clerk));

        // 6. A letter typed and signed on paper, entered for dispatch
        $paper = $at(0, fn () => $registry->recordExternal([
            'reference' => 'KTIRS/ADM/2026/031', 'letter_date' => now()->toDateString(),
            'subject' => 'Notice of change of office address', 'addressee_organisation' => 'All banks in Katsina (sample)',
            'addressee_address' => 'Katsina',
        ], [], $clerk));
        Attachments::storeBytes($this->pdf('Signed copy (sample)', 'Notice of change of office address'), 'signed-copy.pdf', 'application/pdf', $paper, $clerk, 'signed_copy');
    }

    private function sampleScan(string $subject): UploadedFile
    {
        return $this->upload('SAMPLE SCANNED LETTER', $subject, 'scanned-letter.pdf');
    }

    private function upload(string $title, string $subject, string $name): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'demo');
        file_put_contents($path, $this->pdf($title, $subject));

        return new UploadedFile($path, $name, 'application/pdf', null, true);
    }

    private function pdf(string $title, string $subject): string
    {
        return Pdf::loadHTML('<div style="font-family: DejaVu Sans; padding: 30mm 20mm;"><h2 style="color:#888">'.e($title).'</h2>'
            .'<p><strong>'.e($subject).'</strong></p><p style="color:#666">This is demonstration content for the e-Office. In real use, Registry scans the paper letter here.</p></div>')
            ->setPaper('a4')->output();
    }
}
