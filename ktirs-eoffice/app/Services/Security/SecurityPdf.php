<?php

namespace App\Services\Security;

use App\Models\GatePass;
use App\Models\SecurityIncident;
use App\Models\Setting;
use App\Services\DocumentPdfService;
use App\Support\Letterhead;
use Barryvdh\DomPDF\Facade\Pdf;
use Symfony\Component\HttpFoundation\Response;

/** Security's printouts on its letterhead: a gate pass to show at the gate and an incident report. */
class SecurityPdf
{
    public function __construct(private DocumentPdfService $pdfs) {}

    public function pass(GatePass $pass): Response
    {
        $pass->loadMissing('requester', 'directorate', 'approver', 'outBy', 'returnedBy');

        return $this->render('pdf.gate-pass', ['pass' => $pass], 'gate-pass-'.$pass->number);
    }

    public function incident(SecurityIncident $incident): Response
    {
        $incident->loadMissing('reporter', 'assignee', 'closer', 'events.user');

        return $this->render('pdf.incident-report', ['incident' => $incident], 'incident-'.$incident->number);
    }

    private function render(string $view, array $data, string $name): Response
    {
        return Pdf::loadView($view, $data + [
            'org' => ['name' => Setting::get('org_name'), 'short' => Setting::get('org_short_name'), 'address' => Setting::get('org_address'), 'phone' => Setting::get('org_phone'), 'email' => Setting::get('org_email')],
            'logo' => $this->pdfs->logoDataUri(),
            'band' => Letterhead::bandFor(config('eoffice.security_department', 'SEU')),
        ])->setPaper('a4')->setOption(['isRemoteEnabled' => false])->download(str_replace('/', '-', $name).'.pdf');
    }
}
