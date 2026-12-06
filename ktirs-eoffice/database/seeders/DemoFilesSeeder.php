<?php

namespace Database\Seeders;

use App\Models\Directorate;
use App\Models\Document;
use App\Models\OfficeFile;
use App\Models\StaffRecord;
use App\Models\User;
use App\Services\Files\FileService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;

/**
 * Sample file registry for the DEMO users: files of each kind and classification,
 * e-Office documents filed in them, older papers uploaded, one file out and
 * overdue, and one request waiting for the custodian (the EC's P.A.). Office
 * P.A.s keep their offices' files. All content is fictitious.
 */
class DemoFilesSeeder extends Seeder
{
    public function run(FileService $files): void
    {
        if (OfficeFile::exists()) {
            return;
        }
        config(['queue.default' => 'sync', 'mail.default' => 'log']);

        $u = fn (string $staffId) => User::where('staff_id', $staffId)->first();
        $registry = $u('DEMO-0031');
        $hr = $u('DEMO-0030');
        $staffA2 = $u('DEMO-0012');
        $staffB2 = $u('DEMO-0015');
        if (! $registry || ! $hr || ! $staffA2 || ! $staffB2) {
            return;
        }
        // Office P.A.s keep their offices' files; Registry keeps the general ones
        $paEc = $u('DEMO-0032') ?? $registry;
        $paOps = $u('DEMO-0033') ?? $registry;
        $dir = fn (string $abbr) => Directorate::where('abbreviation', $abbr)->value('id');
        $doc = fn (string $ref) => Document::where('reference', $ref)->first();

        $at = function (int $daysAgo, callable $fn) {
            Carbon::setTestNow($daysAgo === 0 ? now()->subHours(2) : now()->subDays($daysAgo)->setTime(9 + $daysAgo % 6, 20));
            try {
                return $fn();
            } finally {
                Carbon::setTestNow();
            }
        };
        $open = fn (array $data) => $files->open($data + ['custodian_id' => $registry->id], $registry);
        $file = function (?Document $d, OfficeFile $f, User $by) use ($files) {
            if ($d) {
                $files->fileDocument($d->fresh(), $f->fresh(), $by);
            }
        };
        $paper = fn (OfficeFile $f, string $title, ?string $ref, string $date, string $tags, User $by) => $files->addPaper($f->fresh(),
            ['title' => $title, 'reference' => $ref, 'item_date' => $date, 'tags' => $tags], [$this->scan($title, $ref, $date)], false, $by);

        // 1. Audit subject file, Field Operations
        $audit = $at(30, fn () => $open(['title' => 'Tax audit of hotels in Katsina metropolis', 'category' => 'subject', 'classification' => 'open',
            'directorate_id' => $dir('FOD'), 'location' => 'Office of the ED, Revenue Operations, cabinet 2', 'tags' => ['tax audit', 'hotels', 'Katsina metropolis'], 'custodian_id' => $paOps->id]));
        $at(29, fn () => $paper($audit, 'List of registered hotels and guest houses (sample)', 'FOD/HTL/2024/01', now()->subYears(2)->toDateString(), 'hotels, register', $registry));
        $at(5, fn () => $file($doc('KTIRS/FOD/MEMO/2026/0001'), $audit, $registry));

        // 2. Policy file
        $education = $at(25, fn () => $open(['title' => 'Taxpayer education and sensitisation', 'category' => 'policy', 'classification' => 'open',
            'directorate_id' => $dir('FOD'), 'tags' => ['taxpayer education', 'workshops'], 'custodian_id' => $paOps->id]));
        $at(5, fn () => $file($doc('KTIRS/FOD/OUT/2026/0002'), $education, $registry));

        // 3. Taxpayer file, restricted, out with an officer and overdue
        $sunrise = $at(40, fn () => $open(['title' => 'Sunrise Bottling Company Ltd (sample) — tax matters', 'category' => 'taxpayer', 'classification' => 'restricted',
            'directorate_id' => $dir('PITD'), 'location' => 'Office of the ED, Revenue Operations, cabinet 4', 'tags' => ['Sunrise Bottling', 'PAYE', 'objection'], 'custodian_id' => $paOps->id]));
        $at(39, fn () => $paper($sunrise, 'Registration particulars and certificate of incorporation (sample)', 'RC 000000 (sample)', now()->subYears(6)->toDateString(), 'registration', $registry));
        $at(38, fn () => $paper($sunrise, 'Additional assessment notice for 2025 (sample)', 'KTIRS/ASS/2025/118', now()->subMonths(4)->toDateString(), 'assessment, 2025', $registry));
        $at(1, fn () => $file($doc('KTIRS/REG/IN/2026/0002'), $sunrise, $registry));
        $at(1, fn () => $file($doc('KTIRS/FOD/OUT/2026/0001'), $sunrise, $registry));
        $at(10, fn () => $files->issue($sunrise->fresh(), $staffB2, now()->addDays(7), 'For the objection review meeting.', $registry));

        // 4. Office of the EC, restricted, with a request waiting
        $returns = $at(20, fn () => $open(['title' => 'Monthly IGR performance returns', 'category' => 'subject', 'classification' => 'restricted',
            'directorate_id' => null, 'tags' => ['IGR', 'returns', 'Ministry of Finance'], 'custodian_id' => $paEc->id]));
        $at(3, fn () => $file($doc('KTIRS/REG/IN/2026/0001'), $returns, $registry));
        $at(0, fn () => $files->request($returns->fresh(), $staffA2, 'To compile the third-quarter figures for the Director of Field Operations.', now()->addDays(5)));

        // 5. A staff personal file, kept by HR
        $staff = StaffRecord::where('file_number', 'DEMO-0011')->first();
        if ($staff) {
            $personal = $at(60, fn () => $files->open(['title' => 'Personal file: '.$staff->displayName(), 'category' => 'personal', 'classification' => 'confidential',
                'directorate_id' => $staff->directorate_id, 'staff_record_id' => $staff->id, 'custodian_id' => $hr->id, 'location' => 'HR, secure cabinet'], $hr));
            $at(59, fn () => $paper($personal, 'Letter of first appointment (sample)', 'KTIRS/HR/APT/2015/033', now()->subYears(10)->toDateString(), 'appointment', $hr));
        }

        // 6. An older paper file entered with the number on its jacket
        $accommodation = $at(15, fn () => $open(['file_number' => 'KTIRS/ADM/23/14', 'title' => 'Office accommodation and maintenance', 'category' => 'administrative',
            'classification' => 'open', 'directorate_id' => null, 'location' => 'Registry, cabinet 1', 'opened_on' => now()->subYears(3)->toDateString(), 'tags' => ['accommodation', 'maintenance']]));
        $at(15, fn () => $paper($accommodation, 'Tenancy agreement for the annex office (sample)', null, now()->subYears(3)->toDateString(), 'tenancy, annex', $registry));
    }

    private function scan(string $title, ?string $ref, string $date): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'demo');
        file_put_contents($path, Pdf::loadHTML('<div style="font-family: DejaVu Sans; padding: 30mm 20mm;"><h2 style="color:#888">SAMPLE PAPER</h2>'
            .'<p><strong>'.e($title).'</strong></p><p>'.e($ref ?? 'No reference').' · '.e($date).'</p>'
            .'<p style="color:#666">Demonstration content. In real use, Registry scans the paper from the file jacket.</p></div>')->setPaper('a4')->output());

        return new UploadedFile($path, 'scan.pdf', 'application/pdf', null, true);
    }
}
