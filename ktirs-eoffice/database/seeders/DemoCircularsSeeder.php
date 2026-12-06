<?php

namespace Database\Seeders;

use App\Models\Circular;
use App\Models\Directorate;
use App\Models\OfficeFile;
use App\Models\User;
use App\Services\Circulars\CircularService;
use App\Services\Files\FileService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Sample circulars for the DEMO users: an all-staff circular from the EC that
 * asks for acknowledgment (some have read and acknowledged it), one from
 * the Director of Field Operations to the department, and a draft by HR. All content is fictitious.
 */
class DemoCircularsSeeder extends Seeder
{
    public function run(CircularService $circulars, FileService $files): void
    {
        if (Circular::exists()) {
            return;
        }
        config(['queue.default' => 'sync', 'mail.default' => 'log']);

        $u = fn (string $staffId) => User::where('staff_id', $staffId)->first();
        $ec = $u('DEMO-0001');
        $dirA = $u('DEMO-0010');
        $hr = $u('DEMO-0030');
        $paEc = $u('DEMO-0032');
        if (! $ec || ! $dirA || ! $hr || ! $paEc) {
            return;
        }

        $at = function (int $daysAgo, callable $fn) {
            Carbon::setTestNow(now()->subDays($daysAgo)->setTime(10, 15));
            try {
                return $fn();
            } finally {
                Carbon::setTestNow();
            }
        };

        // 1. From the EC to all staff, filed in the EC's circulars file, acknowledgment required
        $file = $at(8, fn () => $files->open(['title' => 'Circulars and staff notices', 'category' => 'administrative', 'classification' => 'open',
            'directorate_id' => null, 'tags' => ['circulars', 'notices'], 'custodian_id' => $paEc->id], $paEc));
        $dress = $this->draft($ec, $paEc, [
            'title' => 'Official dress code and staff identity cards',
            'body' => '<div>All staff are reminded that the official dress code applies from Monday to Thursday, and that staff identity cards must be worn and visible at all times within the Service\'s premises.</div>'
                .'<div><br></div><div>Heads of department are to ensure compliance in their units. Staff who have lost their identity cards should apply to Human Resources for replacement.</div>'
                .'<div><br></div><div>Please acknowledge receipt of this circular.</div>',
            'audience' => 'all', 'requires_ack' => true,
        ], $file->id);
        $dress = $at(6, fn () => $circulars->publish($dress, $ec, 'pin'));
        foreach (['DEMO-0002', 'DEMO-0010', 'DEMO-0011', 'DEMO-0012', 'DEMO-0013', 'DEMO-0030', 'DEMO-0031', 'DEMO-0033'] as $i => $id) {
            $at(5 - $i % 5, fn () => $circulars->acknowledge($dress, $u($id)));
        }
        foreach (['DEMO-0003', 'DEMO-0014', 'DEMO-0016'] as $id) {
            $at(2, fn () => $circulars->markRead($dress, $u($id)));
        }

        // 2. From the Director of Field Operations to the department, in its taxpayer education file
        $education = OfficeFile::where('title', 'Taxpayer education and sensitisation')->first();
        $workshop = $this->draft($dirA, $dirA, [
            'title' => 'Taxpayer sensitisation week: duty roster',
            'body' => '<div>Field Operations will hold its taxpayer sensitisation week in the markets of Katsina metropolis. Officers are to report to their team leads at 8 a.m. on their assigned days.</div>'
                .'<div><br></div><div>The duty roster will be circulated by the heads of department.</div>',
            'audience' => 'directorates', 'directorate_ids' => [Directorate::where('abbreviation', 'FOD')->value('id')], 'requires_ack' => false,
        ], $education?->id);
        $workshop = $at(2, fn () => $circulars->publish($workshop, $dirA, 'pin'));
        $at(1, fn () => $circulars->markRead($workshop, $u('DEMO-0011')));

        // 3. A draft by HR, not yet published
        $this->draft($hr, $hr, [
            'title' => 'Annual leave roster for the coming year',
            'body' => '<div>Heads of department are to submit their units\' annual leave rosters to Human Resources by the end of the month.</div>',
            'audience' => 'all', 'requires_ack' => false,
        ], null);
    }

    private function draft(User $issuer, User $by, array $data, ?int $fileId): Circular
    {
        $circular = new Circular($data);
        $circular->forceFill(['issued_by' => $issuer->id, 'created_by' => $by->id, 'file_id' => $fileId])->save();

        return $circular;
    }
}
