<?php

namespace App\Services\Hr;

use App\Models\Appraisal;
use App\Models\Setting;
use App\Services\DocumentPdfService;
use App\Support\Letterhead;
use Barryvdh\DomPDF\Facade\Pdf;
use Symfony\Component\HttpFoundation\Response;

/** The appraisal form as filled in, on the letterhead of Human Capital Management, for the personal file. */
class AppraisalPdf
{
    public function __construct(private DocumentPdfService $pdfs) {}

    public function download(Appraisal $a): Response
    {
        $a->loadMissing('cycle', 'staff.directorate', 'staff.department', 'reportingOfficer', 'countersigningOfficer', 'completer');

        return Pdf::loadView('pdf.appraisal', [
            'a' => $a, 'factors' => Appraisal::factors(),
            'org' => ['name' => Setting::get('org_name'), 'short' => Setting::get('org_short_name'), 'address' => Setting::get('org_address'), 'phone' => Setting::get('org_phone'), 'email' => Setting::get('org_email')],
            'logo' => $this->pdfs->logoDataUri(),
            'band' => Letterhead::bandFor((string) config('eoffice.hr_department', 'HCMD')),
        ])->setPaper('a4')->setOption(['isRemoteEnabled' => false])
            ->download('appraisal-'.$a->cycle->year.'-'.str_replace('/', '-', (string) ($a->staff?->file_number ?: $a->id)).'.pdf');
    }
}
