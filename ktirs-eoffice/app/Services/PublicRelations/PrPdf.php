<?php

namespace App\Services\PublicRelations;

use App\Models\PressRelease;
use App\Models\Setting;
use App\Services\DocumentPdfService;
use App\Support\Letterhead;
use Barryvdh\DomPDF\Facade\Pdf;
use Symfony\Component\HttpFoundation\Response;

/** A press release on the Public Relations letterhead, ready to send to the media. */
class PrPdf
{
    public function __construct(private DocumentPdfService $pdfs) {}

    public function release(PressRelease $release): Response
    {
        $release->loadMissing('signer', 'drafter', 'approver');

        return Pdf::loadView('pdf.press-release', ['release' => $release,
            'org' => ['name' => Setting::get('org_name'), 'short' => Setting::get('org_short_name'), 'address' => Setting::get('org_address'), 'phone' => Setting::get('org_phone'), 'email' => Setting::get('org_email')],
            'logo' => $this->pdfs->logoDataUri(),
            'band' => Letterhead::bandFor(config('eoffice.pr_department', 'PRU')),
        ])->setPaper('a4')->setOption(['isRemoteEnabled' => false])->download('press-release-'.str_replace('/', '-', $release->number).'.pdf');
    }
}
