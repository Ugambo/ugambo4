<?php

namespace App\Services\Diary;

use App\Models\Setting;
use App\Models\User;
use App\Services\DocumentPdfService;
use App\Support\Office;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\Response;

/** The day's programme of an office, on the letterhead, for the principal's desk. */
class DiaryPdf
{
    public function __construct(private DocumentPdfService $pdfs) {}

    public function programme(User $office, Carbon $day): Response
    {
        $rows = DiaryService::agenda($office->id, $day->copy(), $day->copy()->addDay(), false);

        return Pdf::loadView('pdf.diary-programme', [
            'office' => $office, 'label' => Office::label($office), 'day' => $day, 'rows' => $rows,
            'org' => ['name' => Setting::get('org_name'), 'short' => Setting::get('org_short_name'), 'address' => Setting::get('org_address'), 'phone' => Setting::get('org_phone'), 'email' => Setting::get('org_email')],
            'logo' => $this->pdfs->logoDataUri(),
        ])->setPaper('a4')->setOption(['isRemoteEnabled' => false])->download('programme-'.$day->format('Y-m-d').'.pdf');
    }
}
