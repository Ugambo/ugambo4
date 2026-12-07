<?php

namespace App\Services\Legal;

use App\Models\LegalAdviceRequest;
use App\Models\Setting;
use App\Services\DocumentPdfService;
use Barryvdh\DomPDF\Facade\Pdf;
use Symfony\Component\HttpFoundation\Response;

/** The legal advice given, printed on the letterhead as an internal memorandum from Legal Services. */
class LegalPdf
{
    public function __construct(private DocumentPdfService $pdfs) {}

    public function advice(LegalAdviceRequest $advice): Response
    {
        $advice->loadMissing('requester', 'answerer', 'directorate', 'department');

        return Pdf::loadView('pdf.legal-advice', [
            'advice' => $advice,
            'org' => ['name' => Setting::get('org_name'), 'short' => Setting::get('org_short_name'), 'address' => Setting::get('org_address'), 'phone' => Setting::get('org_phone'), 'email' => Setting::get('org_email')],
            'logo' => $this->pdfs->logoDataUri(),
        ])->setPaper('a4')->setOption(['isRemoteEnabled' => false])->download('legal-advice-'.str_replace('/', '-', $advice->number).'.pdf');
    }
}
