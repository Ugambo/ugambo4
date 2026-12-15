<?php

namespace App\Services\Planning;

use App\Models\AnnualPlan;
use App\Models\NtrFollowUp;
use App\Models\Setting;
use App\Services\DocumentPdfService;
use App\Support\Letterhead;
use App\Support\NtrAccess;
use Barryvdh\DomPDF\Facade\Pdf;
use Symfony\Component\HttpFoundation\Response;

/** Non-Tax Revenue's reminder letter to an MDA, and the annual plan, on the letterhead of the unit. */
class UnitPdf
{
    public function __construct(private DocumentPdfService $pdfs) {}

    public function reminder(NtrFollowUp $letter): Response
    {
        $letter->loadMissing('mda', 'user');

        return $this->render('pdf.ntr-reminder', ['letter' => $letter, 'signer' => NtrAccess::head() ?? $letter->user,
            'replyDays' => (int) Setting::get('ntr_reminder_reply_days', 14)], config('eoffice.ntr_department', 'NTRD'), 'reminder-'.$letter->number, 'portrait');
    }

    public function plan(AnnualPlan $plan): Response
    {
        $plan->loadMissing('activities.directorate', 'decider', 'preparer');

        return $this->render('pdf.annual-plan', ['plan' => $plan], config('eoffice.planning_department', 'PRSD'), 'annual-plan-'.$plan->year, 'landscape');
    }

    private function render(string $view, array $data, string $unit, string $name, string $orientation): Response
    {
        return Pdf::loadView($view, $data + [
            'org' => ['name' => Setting::get('org_name'), 'short' => Setting::get('org_short_name'), 'address' => Setting::get('org_address'), 'phone' => Setting::get('org_phone'), 'email' => Setting::get('org_email')],
            'logo' => $this->pdfs->logoDataUri(),
            'band' => Letterhead::bandFor($unit),
        ])->setPaper('a4', $orientation)->setOption(['isRemoteEnabled' => false])->download(str_replace('/', '-', $name).'.pdf');
    }
}
