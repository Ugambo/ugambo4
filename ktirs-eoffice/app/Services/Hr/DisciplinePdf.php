<?php

namespace App\Services\Hr;

use App\Models\DisciplinaryCase;
use App\Models\Setting;
use App\Services\DocumentPdfService;
use App\Support\Letterhead;
use Barryvdh\DomPDF\Facade\Pdf;
use Symfony\Component\HttpFoundation\Response;

/** Letters on a disciplinary case, on the letterhead of Human Capital Management: the query, the decision, the decision on appeal. */
class DisciplinePdf
{
    public const KINDS = ['query', 'decision', 'appeal'];

    public function __construct(private DocumentPdfService $pdfs) {}

    public function title(DisciplinaryCase $case, string $kind): string
    {
        return match ($kind) {
            'decision' => 'Disciplinary decision: '.$case->subject,
            'appeal' => 'Decision on appeal: '.$case->subject,
            default => 'Query: '.$case->subject,
        };
    }

    public function bytes(DisciplinaryCase $case, string $kind): string
    {
        return $this->make($case, $kind)->output();
    }

    public function download(DisciplinaryCase $case, string $kind): Response
    {
        return $this->make($case, $kind)->download(str_replace('/', '-', $case->number).'-'.$kind.'.pdf');
    }

    private function make(DisciplinaryCase $case, string $kind): \Barryvdh\DomPDF\PDF
    {
        $case->loadMissing('staff.directorate', 'staff.department', 'issuer', 'decider', 'appealDecider');

        return Pdf::loadView('pdf.discipline-letter', [
            'case' => $case, 'kind' => in_array($kind, self::KINDS, true) ? $kind : 'query',
            'org' => ['name' => Setting::get('org_name'), 'short' => Setting::get('org_short_name'), 'address' => Setting::get('org_address'), 'phone' => Setting::get('org_phone'), 'email' => Setting::get('org_email')],
            'logo' => $this->pdfs->logoDataUri(),
            'band' => Letterhead::bandFor((string) config('eoffice.hr_department', 'HCMD')),
        ])->setPaper('a4')->setOption(['isRemoteEnabled' => false]);
    }
}
