<?php

namespace App\Services\Meetings;

use App\Models\Meeting;
use App\Models\Setting;
use App\Services\DocumentPdfService;
use Barryvdh\DomPDF\Facade\Pdf;
use Symfony\Component\HttpFoundation\Response;

/** The notice of a meeting with its agenda, and its minutes, on the letterhead. */
class MeetingPdf
{
    public function __construct(private DocumentPdfService $pdfs) {}

    public function notice(Meeting $meeting): Response
    {
        $meeting->loadMissing('committee.secretary', 'committee.chair', 'items.presenter', 'attendees.user');

        return $this->make('pdf.meeting-notice', $meeting)->download('notice-'.str_replace('/', '-', $meeting->number).'.pdf');
    }

    public function minutes(Meeting $meeting): Response
    {
        return response($this->minutesBytes($meeting), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="minutes-'.str_replace('/', '-', $meeting->number).'.pdf"',
        ]);
    }

    public function minutesBytes(Meeting $meeting): string
    {
        $meeting->loadMissing('committee.secretary', 'chairman', 'approver', 'items.actions.owner', 'items.presenter', 'attendees.user', 'actions.owner');

        return $this->make('pdf.meeting-minutes', $meeting)->output();
    }

    private function make(string $view, Meeting $meeting): \Barryvdh\DomPDF\PDF
    {
        return Pdf::loadView($view, [
            'meeting' => $meeting,
            'org' => ['name' => Setting::get('org_name'), 'short' => Setting::get('org_short_name'), 'address' => Setting::get('org_address'), 'phone' => Setting::get('org_phone'), 'email' => Setting::get('org_email')],
            'logo' => $this->pdfs->logoDataUri(),
        ])->setPaper('a4')->setOption(['isRemoteEnabled' => false]);
    }
}
