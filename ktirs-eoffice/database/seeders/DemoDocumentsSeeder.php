<?php

namespace Database\Seeders;

use App\Enums\DocumentType;
use App\Enums\Urgency;
use App\Models\Document;
use App\Models\User;
use App\Services\DocumentWorkflow;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Sample routed documents for the DEMO users, so every inbox, register and
 * dashboard has something to show. Notifications are delivered in-app
 * immediately and emails only go to the log while seeding.
 */
class DemoDocumentsSeeder extends Seeder
{
    public function run(DocumentWorkflow $flow): void
    {
        if (Document::exists()) {
            return;
        }

        config(['queue.default' => 'sync', 'mail.default' => 'log']);
        $u = fn (string $staffId) => User::where('staff_id', $staffId)->firstOrFail();

        $ec = $u('DEMO-0001');
        $edOps = $u('DEMO-0002');
        $dirA = $u('DEMO-0010');
        $staffA = $u('DEMO-0011');
        $staffA2 = $u('DEMO-0012');
        $dirB = $u('DEMO-0013');
        $staffB = $u('DEMO-0014');
        $dirC = $u('DEMO-0016');
        $staffC = $u('DEMO-0017');
        $hr = $u('DEMO-0030');

        $at = function (int $daysAgo, callable $fn) {
            Carbon::setTestNow(now()->subDays($daysAgo)->setTime(9 + $daysAgo % 6, 15));
            try {
                return $fn();
            } finally {
                Carbon::setTestNow();
            }
        };

        $make = fn (User $author, DocumentType $type, string $subject, string $body, array $extra = []) => tap(new Document, function (Document $d) use ($author, $type, $subject, $body, $extra) {
            $d->fill(array_merge([
                'type' => $type,
                'subject' => $subject,
                'body' => $body,
                'urgency' => Urgency::Normal,
                'is_confidential' => false,
            ], $extra));
            $d->created_by = $author->id;
            $d->composed_by = $author->id;
            $d->directorate_id = $author->directorate_id;
            $d->department_id = $author->department_id;
            $d->save();
        });

        // 1. Upward: staff → Director → ED → EC, finally approved by the EC.
        $doc = $make($staffA, DocumentType::Memo, 'Request for approval to conduct tax audit of selected hotels in Katsina metropolis',
            '<div>Following the review of filed returns for the last financial year, we noted under-declarations by some hotels. We request approval to conduct a desk and field audit of ten (10) hotels in the metropolis.</div><div>Estimated duration: four weeks.</div>',
            ['addressed_to_id' => $ec->id, 'through_ids' => [$dirA->id, $edOps->id]]);
        $at(9, fn () => $flow->send($doc, $staffA, $staffA, $dirA, 'For your kind consideration.'));
        $at(8, fn () => $flow->approve($doc->fresh(), $dirA, $dirA, 'Recommended for approval.', $edOps));
        $at(7, fn () => $flow->approve($doc->fresh(), $edOps, $edOps, 'Supported. Forwarded for EC\'s approval.', $ec));
        $at(6, fn () => $flow->approve($doc->fresh(), $ec, $ec, 'Approved. Ensure the audit is concluded within the period.', $dirA));
        $at(5, fn () => $flow->forward($doc->fresh(), $dirA, $dirA, $staffA, 'Please proceed and report weekly.'));

        // 2. Downward: EC → ED → Director → staff, still moving (overdue with staff).
        $doc = $make($ec, DocumentType::Memo, 'Preparation of the third-quarter revenue performance report',
            '<div>Each directorate should submit its third-quarter revenue performance, with variance explanations against target.</div>',
            ['addressed_to_id' => $edOps->id, 'urgency' => Urgency::Urgent]);
        $at(12, fn () => $flow->send($doc, $ec, $ec, $edOps, 'Please treat urgently.'));
        $at(11, fn () => $flow->forward($doc->fresh(), $edOps, $edOps, $dirB, 'For your action, please.'));
        $at(10, fn () => $flow->forward($doc->fresh(), $dirB, $dirB, $staffB, 'Prepare and submit within the week.'));

        // 3. HR route: staff → HR, then to Director for comment, waiting with the Director.
        $doc = $make($staffC, DocumentType::Letter, 'Application for annual leave',
            '<div>I wish to apply for my annual leave of 21 working days with effect from 1st of next month.</div>',
            ['addressed_to_id' => $hr->id]);
        $at(3, fn () => $flow->send($doc, $staffC, $staffC, $hr));
        $at(2, fn () => $flow->forward($doc->fresh(), $hr, $hr, $dirC, 'Kindly confirm the officer can be released.'));

        // 4. Payment voucher waiting with the Director (fresh, unread).
        $doc = $make($staffA2, DocumentType::Voucher, 'Payment for printing of tax assessment notices',
            '<div>Being payment for printing of 5,000 assessment notices as per the attached invoice.</div>',
            ['addressed_to_id' => $dirA->id, 'meta' => ['payee_name' => 'Sample Printers Ltd', 'payee_bank' => 'Sample Bank', 'payee_account' => '0000000000', 'budget_head' => 'Printing & Stationery']]);
        $doc->items()->createMany([
            ['line_no' => 1, 'description' => 'Assessment notices (5,000 copies)', 'quantity' => 5000, 'unit' => 'copies', 'unit_price' => 120, 'amount' => 600000],
            ['line_no' => 2, 'description' => 'Delivery', 'quantity' => 1, 'unit' => 'trip', 'unit_price' => 15000, 'amount' => 15000],
        ]);
        $doc->update(['total_amount' => 615000]);
        $at(1, fn () => $flow->send($doc->fresh(), $staffA2, $staffA2, $dirA, 'Submitted for your approval.'));

        // 5. Store requisition returned for clarification.
        $doc = $make($staffB, DocumentType::StoreRequisition, 'Requisition for office stationery (second quarter)',
            '<div>Stationery for the unit for the quarter.</div>',
            ['addressed_to_id' => $dirB->id, 'meta' => ['store' => 'Main Store', 'needed_by' => now()->addDays(7)->toDateString()]]);
        $doc->items()->createMany([
            ['line_no' => 1, 'description' => 'A4 paper (ream)', 'quantity' => 20, 'unit' => 'ream'],
            ['line_no' => 2, 'description' => 'Toner cartridge', 'quantity' => 3, 'unit' => 'pcs'],
        ]);
        $at(4, fn () => $flow->send($doc->fresh(), $staffB, $staffB, $dirB));
        $at(3, fn () => $flow->returnTo($doc->fresh(), $dirB, $dirB, $staffB, 'Three toner cartridges for one quarter? Please confirm the printer count.', true));

        // 6. Confidential memo between Director and EC.
        $doc = $make($dirC, DocumentType::Memo, 'Staff discipline matter',
            '<div>Details of the matter are set out for the Executive Chairman\'s attention.</div>',
            ['addressed_to_id' => $ec->id, 'is_confidential' => true, 'urgency' => Urgency::VeryUrgent]);
        $at(0, fn () => $flow->send($doc, $dirC, $dirC, $ec));
    }
}
