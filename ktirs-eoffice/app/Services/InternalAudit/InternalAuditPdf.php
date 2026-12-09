<?php

namespace App\Services\InternalAudit;

use App\Models\AuditEngagement;
use App\Models\AuditProgramme;
use App\Models\AuditQuery;
use App\Models\Setting;
use App\Services\DocumentPdfService;
use App\Support\Letterhead;
use Barryvdh\DomPDF\Facade\Pdf;
use Symfony\Component\HttpFoundation\Response;

/** Internal Audit's printouts on the letterhead: the yearly programme, an audit report and an audit query. */
class InternalAuditPdf
{
    public function __construct(private DocumentPdfService $pdfs) {}

    public function programme(AuditProgramme $programme): Response
    {
        $programme->loadMissing('engagements.directorate', 'engagements.lead', 'approver', 'creator');

        return $this->render('pdf.audit-programme', ['programme' => $programme], 'audit-programme-'.$programme->year);
    }

    public function report(AuditEngagement $engagement): Response
    {
        $engagement->loadMissing('directorate.head', 'lead', 'programme', 'findings.owner', 'queries');

        return $this->render('pdf.audit-report', ['engagement' => $engagement], 'audit-report-'.$engagement->number);
    }

    public function query(AuditQuery $query): Response
    {
        $query->loadMissing('directorate', 'addressee', 'raiser', 'engagement', 'voucher');

        return $this->render('pdf.audit-query', ['query' => $query], 'audit-query-'.$query->number);
    }

    private function render(string $view, array $data, string $name): Response
    {
        return Pdf::loadView($view, $data + [
            'org' => ['name' => Setting::get('org_name'), 'short' => Setting::get('org_short_name'), 'address' => Setting::get('org_address'), 'phone' => Setting::get('org_phone'), 'email' => Setting::get('org_email')],
            'logo' => $this->pdfs->logoDataUri(),
            'band' => Letterhead::bandFor(config('eoffice.internal_audit_department', 'IAU')),
        ])->setPaper('a4')->setOption(['isRemoteEnabled' => false])->download(str_replace('/', '-', $name).'.pdf');
    }
}
