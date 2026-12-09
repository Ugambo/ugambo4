<?php

namespace App\Services\Travel;

use App\Models\Setting;
use App\Models\TravelRequest;
use App\Services\DocumentPdfService;
use Barryvdh\DomPDF\Facade\Pdf;
use Symfony\Component\HttpFoundation\Response;

/** The approval to travel (with the allowance worked out) and the retirement statement. */
class TravelPdf
{
    public function __construct(private DocumentPdfService $pdfs) {}

    public function approval(TravelRequest $t): Response
    {
        return $this->render('pdf.travel-approval', $t, 'travel-approval-');
    }

    public function statement(TravelRequest $t): Response
    {
        return $this->render('pdf.travel-retirement', $t, 'travel-retirement-');
    }

    private function render(string $view, TravelRequest $t, string $prefix): Response
    {
        $t->loadMissing('reason', 'traveller.staffRecord', 'recommender', 'approvedBy', 'advancer', 'retirer', 'directorate', 'department', 'document', 'events.user', 'attachments');

        return Pdf::loadView($view, [
            't' => $t, 'balanceText' => app(TravelService::class)->balanceText((float) $t->balance),
            'org' => ['name' => Setting::get('org_name'), 'short' => Setting::get('org_short_name'), 'address' => Setting::get('org_address'), 'phone' => Setting::get('org_phone'), 'email' => Setting::get('org_email')],
            'logo' => $this->pdfs->logoDataUri(),
        ])->setPaper('a4')->setOption(['isRemoteEnabled' => false])->download($prefix.str_replace('/', '-', $t->number).'.pdf');
    }
}
