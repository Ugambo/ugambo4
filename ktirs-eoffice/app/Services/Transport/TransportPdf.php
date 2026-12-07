<?php

namespace App\Services\Transport;

use App\Models\Setting;
use App\Models\TripRequest;
use App\Services\DocumentPdfService;
use Barryvdh\DomPDF\Facade\Pdf;
use Symfony\Component\HttpFoundation\Response;

/** The trip authority (movement order) the driver carries: vehicle, driver, passengers, approval. */
class TransportPdf
{
    public function __construct(private DocumentPdfService $pdfs) {}

    public function tripAuthority(TripRequest $trip): Response
    {
        $trip->loadMissing('requester', 'vehicle', 'driver', 'decider', 'allocator', 'department', 'directorate');

        return Pdf::loadView('pdf.trip-authority', [
            'trip' => $trip,
            'org' => ['name' => Setting::get('org_name'), 'short' => Setting::get('org_short_name'), 'address' => Setting::get('org_address'), 'phone' => Setting::get('org_phone'), 'email' => Setting::get('org_email')],
            'logo' => $this->pdfs->logoDataUri(),
        ])->setPaper('a4')->setOption(['isRemoteEnabled' => false])->download('trip-'.str_replace('/', '-', $trip->number).'.pdf');
    }
}
