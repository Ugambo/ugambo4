<?php

namespace App\Services\Revenue;

use App\Models\RemittanceSchedule;
use App\Models\Setting;
use App\Services\DocumentPdfService;
use App\Support\Letterhead;
use App\Support\RemittanceAccess;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Response;

/** The monthly schedule of payments into the State account, on Revenue Accounting's letterhead, to the Accountant-General. */
class RemittancePdf
{
    public function __construct(private DocumentPdfService $pdfs) {}

    public function schedule(RemittanceSchedule $schedule, array $figures, Collection $remittances): Response
    {
        $schedule->loadMissing('certifier');

        return Pdf::loadView('pdf.remittance-schedule', [
            'schedule' => $schedule, 'figures' => $figures, 'remittances' => $remittances,
            'addressee' => (string) Setting::get('remittance_addressee', config('eoffice.remittance_addressee')),
            'signer' => $schedule->certifier ?? RemittanceAccess::certifier(),
            'org' => ['name' => Setting::get('org_name'), 'short' => Setting::get('org_short_name'), 'address' => Setting::get('org_address'), 'phone' => Setting::get('org_phone'), 'email' => Setting::get('org_email')],
            'logo' => $this->pdfs->logoDataUri(),
            'band' => Letterhead::bandFor((string) config('eoffice.revenue_accounting_department', 'RAD')),
        ])->setPaper('a4', 'portrait')->setOption(['isRemoteEnabled' => false])->download(str_replace('/', '-', $schedule->reference).'.pdf');
    }
}
