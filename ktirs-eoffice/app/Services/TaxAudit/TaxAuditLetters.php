<?php

namespace App\Services\TaxAudit;

use App\Models\AuditCase;
use App\Models\EmployerReturn;
use App\Models\EnforcementCase;
use App\Models\Setting;
use App\Services\DocumentPdfService;
use App\Support\TaxAuditAccess;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Response;

/**
 * Letters to taxpayers, printed from the e-Office and sent through the Registry's dispatch:
 * the audit notice, the findings (additional assessment), the demand notice, and
 * reminders to employers whose annual return is outstanding.
 */
class TaxAuditLetters
{
    public function auditLetter(AuditCase $case, string $kind): Response
    {
        $case->loadMissing('findings.taxHead', 'collections', 'documentsRequested', 'lead');
        $n = fn ($a) => '₦'.number_format((float) $a, 2);
        $to = ['name' => $case->taxpayer_name, 'address' => $case->address, 'tin' => $case->tin];
        $period = $case->period_from->format('j F Y').' to '.$case->period_to->format('j F Y');
        $taxes = $case->taxHeads()->pluck('name')->join(', ') ?: 'all taxes administered by the Service';

        if ($kind === 'notice') {
            $letter = [
                'reference' => $case->number.'/N', 'date' => $case->notice_issued_on, 'to' => $to,
                'subject' => 'NOTICE OF TAX AUDIT: '.strtoupper($case->audit_type->label()),
                'paragraphs' => [
                    'In exercise of the powers of the Service under the Personal Income Tax Act (as amended) and the Katsina State revenue laws, this is to notify you that your tax affairs for the period '.$period.' have been selected for a '.strtolower($case->audit_type->label()).' covering '.$taxes.'.',
                    $case->documentsRequested->isNotEmpty() ? 'Please make the following records available to the audit team by the dates shown:' : 'Please make your books of account, payroll records, tax returns and evidence of tax payments available to the audit team.',
                ],
                'table' => $case->documentsRequested->isNotEmpty() ? ['columns' => ['Records requested', 'By'], 'rows' => $case->documentsRequested->map(fn ($d) => [$d->description, $d->due_on?->format('j M Y') ?? 'On the first visit'])->all(), 'foot' => null] : null,
                'closing' => [
                    'The audit team will be led by '.($case->lead?->name ?? 'an officer of the Service').'. Kindly direct any question about this notice to the Tax Audit & Compliance Department, quoting the reference above.',
                    'We count on your cooperation.',
                ],
            ];
        } else {
            $assessed = $case->assessed();
            $letter = [
                'reference' => $case->number.'/F', 'date' => $case->findings_issued_on, 'to' => $to,
                'subject' => 'RESULT OF TAX AUDIT FOR THE PERIOD '.strtoupper($period),
                'paragraphs' => [
                    'Following the audit of your tax affairs for the period '.$period.', the findings are set out below.',
                ],
                'table' => [
                    'columns' => ['Item', 'Tax due', 'Tax paid', 'Difference', 'Penalty', 'Interest', 'Total'],
                    'rows' => $case->findings->map(fn ($f) => [($f->taxHead ? $f->taxHead->name.': ' : '').$f->description, $n($f->tax_due), $n($f->tax_paid), $n($f->difference()), $n($f->penalty), $n($f->interest), $n($f->additional())])->all(),
                    'foot' => ['Additional tax payable', '', '', $n($case->findings->sum(fn ($f) => $f->difference())), $n($case->findings->sum('penalty')), $n($case->findings->sum('interest')), $n($assessed)],
                ],
                'closing' => [
                    'You are required to pay the additional tax of '.$n($assessed).' into the Katsina State Internal Revenue Service account, or to send your written objection with supporting documents, by '.$case->response_due_on?->format('j F Y').'.',
                    'If nothing is received by that date, the assessment will become final and conclusive and recovery proceedings may be taken without further notice.',
                ],
            ];
        }

        return $this->pdf([$letter], str_replace('/', '-', $case->number).'-'.$kind.'.pdf');
    }

    public function demandNotice(EnforcementCase $case): Response
    {
        $last = $case->steps()->where('action', 'demand_notice')->latest('done_on')->first();
        $letter = [
            'reference' => $case->number.'/D', 'date' => $last?->done_on ?? today(), 'to' => ['name' => $case->business_name, 'address' => $case->address, 'tin' => $case->tin],
            'subject' => 'DEMAND NOTICE',
            'paragraphs' => [
                'Officers of the Service visited your premises on '.$case->visited_on->format('j F Y').' and found that you are '.lcfirst($case->finding->label()).'.',
                'You are hereby required to pay the sum of ₦'.number_format((float) $case->amount_demanded, 2).($case->amount_paid > 0 ? ' (of which ₦'.number_format((float) $case->amount_paid, 2).' has been paid, leaving ₦'.number_format($case->outstanding(), 2).')' : '').' within fourteen (14) days of this notice, and to regularise your tax position with the Service.',
            ],
            'table' => null,
            'closing' => [
                'Failure to comply will leave the Service no option but to enforce payment, including sealing of your premises and distraint, as the law provides, without further notice.',
            ],
        ];

        return $this->pdf([$letter], str_replace('/', '-', $case->number).'-demand.pdf');
    }

    /** @param Collection<int, EmployerReturn> $returns */
    public function employerReminders(Collection $returns, int $year): Response
    {
        $due = EmployerReturn::dueDate($year)->format('j F Y');
        $letters = $returns->map(fn (EmployerReturn $r) => [
            'reference' => 'KTIRS/'.config('eoffice.tax_audit_department', 'TACD').'/EAR/'.$year.'/'.str_pad((string) $r->id, 5, '0', STR_PAD_LEFT), 'date' => today(),
            'to' => ['name' => $r->employer_name, 'address' => $r->address, 'tin' => $r->tin],
            'subject' => 'REMINDER: EMPLOYER\'S ANNUAL RETURN FOR '.$year,
            'paragraphs' => [
                'Our records show that your annual return of emoluments paid to employees and tax deducted (PAYE) for the year '.$year.', which was due by '.$due.', has not been received.',
                'Every employer is required to file this return, with the schedule of employees, their emoluments and the tax deducted and remitted for each month of the year.',
            ],
            'table' => null,
            'closing' => [
                'Kindly file the return within fourteen (14) days of this letter to avoid the penalties provided by the Personal Income Tax Act. If you have already filed, please send a copy of the acknowledgment to the Tax Audit & Compliance Department.',
            ],
        ])->all();

        return $this->pdf($letters, 'employer-return-reminders-'.$year.'.pdf');
    }

    private function pdf(array $letters, string $filename): Response
    {
        $dept = TaxAuditAccess::department();

        return Pdf::loadView('pdf.tax-audit-letter', [
            'letters' => $letters,
            'org' => ['name' => Setting::get('org_name'), 'short' => Setting::get('org_short_name'), 'address' => Setting::get('org_address'), 'phone' => Setting::get('org_phone'), 'email' => Setting::get('org_email')],
            'logo' => app(DocumentPdfService::class)->logoDataUri(),
            'signatory' => ['name' => $dept?->head?->name, 'title' => 'Director, '.($dept?->name ?? 'Tax Audit & Compliance')],
        ])->setPaper('a4')->setOption(['isRemoteEnabled' => false])->download($filename);
    }
}
