<?php

namespace Database\Seeders;

use App\Enums\FileCategory;
use App\Enums\FileClassification;
use App\Enums\RecordDisposalMethod;
use App\Models\Attachment;
use App\Models\Directorate;
use App\Models\LetterTemplate;
use App\Models\User;
use App\Services\Files\FileService;
use App\Services\Records\RetentionService;
use App\Services\Records\TextExtractor;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Letters and records demo: standard letter and memo templates, older closed
 * files that have reached the end of their retention period (one archived,
 * two on a disposal list waiting for the EC, one destroyed under an approved
 * disposal), and the text of the demo attachments read so they can be found
 * with Search.
 */
class DemoRecordsSeeder extends Seeder
{
    private CarbonImmutable $now;

    private mixed $previousTestNow = null;

    public function run(FileService $files, RetentionService $retention, TextExtractor $extractor): void
    {
        if (LetterTemplate::exists()) {
            return;
        }
        $this->now = CarbonImmutable::now();
        $this->previousTestNow = Carbon::getTestNow();
        $u = fn (string $staffId) => User::where('staff_id', $staffId)->first();
        $clerk = $u('DEMO-0031');
        $ec = $u('DEMO-0001');
        if (! $clerk || ! $ec) {
            return;
        }
        $dir = fn (string $abbr) => Directorate::where('abbreviation', $abbr)->value('id');

        $this->templates($clerk, $dir);

        // Older paper files, closed years ago
        $old = fn (string $title, FileCategory $cat, string $abbr, int $openedYearsAgo, int $closedYearsAgo) => $this->at($openedYearsAgo * 365, function () use ($files, $clerk, $title, $cat, $abbr, $dir, $closedYearsAgo) {
            $file = $files->open(['title' => $title, 'category' => $cat, 'classification' => FileClassification::Restricted, 'directorate_id' => $dir($abbr),
                'custodian_id' => $clerk->id, 'location' => 'Registry, cabinet R'], $clerk);

            return $this->at($closedYearsAgo * 365, function () use ($files, $file, $clerk) {
                $files->close($file, $clerk, 'Old file: no further correspondence expected.');

                return $file->fresh();
            });
        });

        $stationery = $old('Stationery and office supplies, 2017–2019', FileCategory::Administrative, 'AGSD', 9, 6);
        $vehicles = $old('Pool vehicle repairs, 2018–2019', FileCategory::Administrative, 'AGSD', 8, 6);
        $cleaning = $old('Office cleaning contract, 2016–2018', FileCategory::Administrative, 'AGSD', 10, 7);
        $policy = $old('Revenue collection policy, first edition', FileCategory::Policy, 'EC', 14, 11);
        $old('Taxpayer enlightenment campaign, 2017', FileCategory::Subject, 'TSD', 9, 8);
        $old('Harmonised tax laws workshop, 2019', FileCategory::Project, 'PITD', 7, 6);
        $old('Office refurbishment, Funtua area office', FileCategory::Project, 'AGSD', 3, 1); // not due for years

        // The policy file is kept for good: archived
        $this->at(60, fn () => $retention->archive($policy->fresh(), 'A-014', 'Archive room, shelf 3', null, $clerk));

        // A disposal destroyed last year, and one waiting for the EC
        $this->at(200, function () use ($retention, $cleaning, $clerk, $ec) {
            $d = $retention->propose(collect([$cleaning->fresh()]), 'Routine cleaning contract file closed in '.now()->subYears(6)->year.'; five years have passed and the contract is settled.', RecordDisposalMethod::Shredding, $clerk);
            $this->at(195, fn () => $retention->decide($d, true, null, $ec));
            $this->at(190, fn () => $retention->recordDestroyed($d->fresh(), now(), 'Aisha Bello (Admin officer)', $clerk));
        });
        $this->at(9, fn () => $retention->propose(collect([$stationery->fresh(), $vehicles->fresh()]),
            'Routine administrative files closed six years ago; the retention period of five years has run and nothing is pending on them.', RecordDisposalMethod::Shredding, $clerk));

        // Make the demo attachments searchable by their text (PDF text where the PDF reader is installed)
        if (TextExtractor::enabled()) {
            Attachment::whereNull('text_status')->orWhere('text_status', Attachment::TEXT_PENDING)->orderBy('id')->limit(400)->get()
                ->each(fn (Attachment $a) => TextExtractor::supports($a->mime) ? $extractor->run($a) : null);
        }
    }

    private function templates(User $clerk, callable $dir): void
    {
        $sign = '<div><br>{author}<br>{author_designation}<br>for: Executive Chairman</div>';
        $rows = [
            ['Acknowledgment of a letter', 'outgoing', null, 'RE: [[subject of their letter]]',
                '<div>We acknowledge receipt of your letter dated [[date of their letter]] on the above subject.</div><div><br>The matter is receiving attention and you will be informed of the outcome in due course. Please quote our reference in any further correspondence.</div>'.$sign,
                ['salutation' => 'Dear Sir/Madam,'], 'A short reply confirming that a letter was received.'],
            ['Request for documents from a taxpayer', 'outgoing', 'PITD', 'Request for documents: [[name of taxpayer]]',
                '<div>In the course of reviewing your tax affairs for the year(s) [[years]], we require the following documents:</div><ul><li>[[first document]]</li><li>[[second document]]</li></ul><div>Kindly submit them to our office at {office} within fourteen (14) days of the date of this letter.</div>'.$sign,
                ['salutation' => 'Dear Sir/Madam,'], 'Asks a taxpayer for records within 14 days.'],
            ['Reminder of outstanding annual returns', 'outgoing', 'PITD', 'Reminder: outstanding employer annual returns for [[year]]',
                '<div>Our records show that your annual returns of employees\' emoluments for [[year]] have not been filed.</div><div><br>You are kindly reminded to file them without further delay, as failure to file attracts penalties under the Personal Income Tax Act.</div>'.$sign,
                ['salutation' => 'Dear Sir/Madam,'], null],
            ['Invitation to a meeting', 'memo', null, 'Invitation to a meeting on [[subject]]',
                '<div>You are invited to a meeting on [[subject]] holding on [[day and date]] at [[time]] in [[venue]].</div><div><br>Please come with [[what to bring]].</div><div><br>{author}<br>{author_designation}</div>',
                null, 'An internal memo inviting officers to a meeting.'],
            ['Release of staff for training', 'memo', null, 'Request to release [[name of officer]] for training',
                '<div>I write to request the release of [[name of officer]] of {unit} to attend [[name of the course]] from [[start date]] to [[end date]].</div><div><br>The training will improve the officer\'s work in [[area of work]]. Their duties will be covered by [[name of relief officer]].</div><div><br>{author}<br>{author_designation}</div>',
                null, null],
            ['Monthly activity report', 'report', null, '{unit}: activity report for [[month and year]]',
                '<div><strong>1. Work done</strong></div><div>[[main activities of the month]]</div><div><br><strong>2. Revenue / output</strong></div><div>[[figures]]</div><div><br><strong>3. Challenges</strong></div><div>[[challenges]]</div><div><br><strong>4. Plans for next month</strong></div><div>[[plans]]</div><div><br>{author}<br>{author_designation}</div>',
                null, 'The usual headings of a department\'s monthly report.'],
        ];
        foreach ($rows as [$name, $type, $abbr, $subject, $body, $meta, $description]) {
            $t = new LetterTemplate(['name' => $name, 'document_type' => $type, 'directorate_id' => $abbr ? $dir($abbr) : null,
                'subject' => $subject, 'body' => $body, 'meta' => $meta, 'description' => $description, 'is_active' => true]);
            $t->created_by = $clerk->id;
            $t->updated_by = $clerk->id;
            $t->uses_count = random_int(0, 12);
            $t->save();
        }
    }

    private function at(int $daysAgo, callable $fn): mixed
    {
        $outer = Carbon::getTestNow();
        Carbon::setTestNow($this->now->subDays($daysAgo)->setTime(10, 0));
        try {
            return $fn();
        } finally {
            Carbon::setTestNow($outer ?? $this->previousTestNow);
        }
    }
}
