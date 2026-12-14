<?php

namespace App\Services\Hr;

use App\Models\PromotionCandidate;
use App\Models\Setting;
use App\Services\DocumentPdfService;
use App\Support\HrAccess;
use App\Support\Letterhead;
use Barryvdh\DomPDF\Facade\Pdf;
use Symfony\Component\HttpFoundation\Response;

/** The letter of promotion, on the letterhead of Human Capital Management, signed for the Executive Chairman by the head of Human Capital Management. */
class PromotionLetterPdf
{
    public function __construct(private DocumentPdfService $pdfs) {}

    public function download(PromotionCandidate $c): Response
    {
        $c->loadMissing('exercise.approver', 'staff.directorate', 'staff.department');

        return Pdf::loadView('pdf.promotion-letter', [
            'c' => $c, 'signer' => HrAccess::head(),
            'org' => ['name' => Setting::get('org_name'), 'short' => Setting::get('org_short_name'), 'address' => Setting::get('org_address'), 'phone' => Setting::get('org_phone'), 'email' => Setting::get('org_email')],
            'logo' => $this->pdfs->logoDataUri(),
            'band' => Letterhead::bandFor((string) config('eoffice.hr_department', 'HCMD')),
        ])->setPaper('a4')->setOption(['isRemoteEnabled' => false])
            ->download(str_replace('/', '-', (string) $c->letter_number).'.pdf');
    }
}
