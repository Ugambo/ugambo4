<?php

namespace App\Services\TaxAdmin;

use App\Models\Assessment;
use App\Models\Setting;
use App\Services\DocumentPdfService;
use App\Support\TaxAdminAccess;
use Barryvdh\DomPDF\Facade\Pdf;
use Symfony\Component\HttpFoundation\Response;

/** The notice of assessment, as a PDF on the KTIRS letterhead. (Tax clearance certificates are issued on their own platform.) */
class TaxAdminPdf
{
    public function __construct(private DocumentPdfService $pdfs) {}

    public function notice(Assessment $assessment): Response
    {
        $assessment->loadMissing('taxpayer', 'taxHead', 'office', 'supersedes', 'issuer');

        return $this->render('pdf.assessment-notice', [
            'a' => $assessment, 'objectionDays' => (int) Setting::get('objection_days', 30),
        ], 'assessment-'.str_replace('/', '-', $assessment->number).'.pdf');
    }

    private function render(string $view, array $data, string $filename): Response
    {
        $dept = TaxAdminAccess::department();

        return Pdf::loadView($view, $data + [
            'org' => ['name' => Setting::get('org_name'), 'short' => Setting::get('org_short_name'), 'address' => Setting::get('org_address'), 'phone' => Setting::get('org_phone'), 'email' => Setting::get('org_email')],
            'logo' => $this->pdfs->logoDataUri(),
            'signatory' => ['name' => $dept?->head?->name, 'title' => 'Director, '.($dept?->name ?? 'Personal Income Tax')],
        ])->setPaper('a4')->setOption(['isRemoteEnabled' => false])->download($filename);
    }
}
