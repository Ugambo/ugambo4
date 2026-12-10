<?php

namespace App\Services\Procurement;

use App\Models\PurchaseOrder;
use App\Models\Setting;
use App\Services\DocumentPdfService;
use App\Support\Letterhead;
use Barryvdh\DomPDF\Facade\Pdf;
use Symfony\Component\HttpFoundation\Response;

/** Procurement's printouts on the letterhead: the local purchase order or contract award sent to the supplier. */
class ProcurementPdf
{
    public function __construct(private DocumentPdfService $pdfs) {}

    public function order(PurchaseOrder $order): Response
    {
        $order->loadMissing('supplier', 'lines', 'request.directorate', 'request.budgetLine', 'issuer', 'quotation');

        return Pdf::loadView('pdf.purchase-order', ['order' => $order,
            'org' => ['name' => Setting::get('org_name'), 'short' => Setting::get('org_short_name'), 'address' => Setting::get('org_address'), 'phone' => Setting::get('org_phone'), 'email' => Setting::get('org_email')],
            'logo' => $this->pdfs->logoDataUri(),
            'band' => Letterhead::bandFor(config('eoffice.procurement_department', 'AGSD')),
        ])->setPaper('a4')->setOption(['isRemoteEnabled' => false])->download(str_replace('/', '-', $order->number).'.pdf');
    }
}
