<?php

namespace App\Services\TaxAdmin;

use App\Models\Assessment;
use App\Models\Setting;
use App\Models\TccApplication;
use App\Services\DocumentPdfService;
use App\Support\TaxAdminAccess;
use Barryvdh\DomPDF\Facade\Pdf;
use Symfony\Component\HttpFoundation\Response;

/** The notice of assessment and the tax clearance certificate, as PDFs on the KTIRS letterhead. */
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

    public function certificate(TccApplication $app): Response
    {
        $app->loadMissing('taxpayer', 'years', 'decider');
        $url = route('verify.show', $app->verify_code);

        return $this->render('pdf.tcc', ['app' => $app, 'qr' => $this->pdfs->qr($url), 'url' => $url], 'tcc-'.str_replace('/', '-', $app->tcc_number).'.pdf');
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
