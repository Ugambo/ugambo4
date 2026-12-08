<?php

namespace App\Services\TaxpayerServices;

use App\Models\ServiceCase;
use App\Models\Setting;
use App\Models\TinRegistration;
use App\Services\DocumentPdfService;
use App\Support\TaxpayerServiceAccess;
use Barryvdh\DomPDF\Facade\Pdf;
use Symfony\Component\HttpFoundation\Response;

/** The acknowledgment slip for a case or a registration, and the TIN notification letter, on the KTIRS letterhead. */
class TaxpayerServicePdf
{
    public function __construct(private DocumentPdfService $pdfs) {}

    public function caseSlip(ServiceCase $case): Response
    {
        $case->loadMissing('office', 'creator');

        return $this->render('pdf.service-slip', [
            'number' => $case->number, 'what' => mb_strtolower($case->category->label()), 'receivedBy' => $case->creator->name, 'office' => $case->officeName(),
            'rows' => [
                'Received' => $case->received_at->format('j F Y, H:i').' ('.$case->channel->label().')', 'From' => $case->contact_name, 'TIN' => $case->tin,
                'Phone' => $case->contact_phone, 'About' => $case->subject,
            ],
            'promise' => 'We aim to resolve it by '.$case->due_on->format('l j F Y').'. We will contact you on the phone number or email you gave.',
        ], 'acknowledgment-'.str_replace('/', '-', $case->number).'.pdf');
    }

    public function registrationSlip(TinRegistration $reg): Response
    {
        $reg->loadMissing('office', 'creator', 'taxOffice');

        return $this->render('pdf.service-slip', [
            'number' => $reg->number, 'what' => 'papers for registration as a taxpayer (TIN)', 'receivedBy' => $reg->creator->name, 'office' => $reg->officeName(),
            'rows' => [
                'Received' => $reg->received_on->format('j F Y'), 'Applicant' => $reg->name, 'Type' => $reg->type->label(), 'Registration number' => $reg->rc_number,
                'Phone' => $reg->phone, 'Tax office' => $reg->taxOffice->name,
            ],
            'promise' => 'We aim to register you and give you your TIN by '.$reg->dueOn()->format('l j F Y').', once your papers are complete. You will be told by phone or email.',
        ], 'acknowledgment-'.str_replace('/', '-', $reg->number).'.pdf');
    }

    public function tinNotice(TinRegistration $reg): Response
    {
        $reg->loadMissing('taxOffice');

        return $this->render('pdf.tin-notice', ['reg' => $reg], 'tin-'.preg_replace('/[^A-Za-z0-9\-]/', '-', (string) $reg->tin).'.pdf');
    }

    private function render(string $view, array $data, string $filename): Response
    {
        $dept = TaxpayerServiceAccess::department();

        return Pdf::loadView($view, $data + [
            'org' => ['name' => Setting::get('org_name'), 'short' => Setting::get('org_short_name'), 'address' => Setting::get('org_address'), 'phone' => Setting::get('org_phone'), 'email' => Setting::get('org_email')],
            'logo' => $this->pdfs->logoDataUri(),
            'signatory' => ['name' => $dept?->head?->name, 'title' => 'Director, '.($dept?->name ?? 'Taxpayer Service')],
        ])->setPaper('a4')->setOption(['isRemoteEnabled' => false])->download($filename);
    }
}
