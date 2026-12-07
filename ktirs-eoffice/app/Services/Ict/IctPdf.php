<?php

namespace App\Services\Ict;

use App\Models\IctAsset;
use App\Models\Setting;
use App\Services\DocumentPdfService;
use Barryvdh\DomPDF\Facade\Pdf;
use Symfony\Component\HttpFoundation\Response;

/** The equipment handover form: what was issued to whom, to sign and keep on their file. */
class IctPdf
{
    public function __construct(private DocumentPdfService $pdfs) {}

    public function handover(IctAsset $asset): Response
    {
        $asset->loadMissing('holder', 'department', 'directorate');
        $issued = $asset->movements()->where('action', 'assigned')->where('to_user_id', $asset->assigned_to)->latest('id')->first();

        return Pdf::loadView('pdf.ict-handover', [
            'asset' => $asset, 'issued' => $issued,
            'org' => ['name' => Setting::get('org_name'), 'short' => Setting::get('org_short_name'), 'address' => Setting::get('org_address'), 'phone' => Setting::get('org_phone'), 'email' => Setting::get('org_email')],
            'logo' => $this->pdfs->logoDataUri(),
        ])->setPaper('a4')->setOption(['isRemoteEnabled' => false])->download('handover-'.str_replace('/', '-', $asset->tag).'.pdf');
    }
}
