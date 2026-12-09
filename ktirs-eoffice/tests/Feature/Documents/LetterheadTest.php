<?php

namespace Tests\Feature\Documents;

use App\Enums\DocumentType;
use App\Models\Document;
use App\Models\ExecutiveDirectorate;
use App\Models\Setting;
use App\Services\DocumentPdfService;
use App\Support\Letterhead;

/** Letters, memos and payment vouchers are printed on the Service's own papers, each naming its office. */
class LetterheadTest extends DocumentTestCase
{
    /** The HTML of the view the PDF service picks for a document. */
    private function printed(Document $document, string $view): string
    {
        $captured = null;
        view()->composer($view, function ($v) use (&$captured) {
            $captured ??= $v;
        });
        app(DocumentPdfService::class)->render($document->fresh());
        $this->assertNotNull($captured, "The document was not printed with {$view}.");

        return $captured->render();
    }

    public function test_the_band_names_the_department_or_its_directorate(): void
    {
        $this->assertSame('DIRECTORATE A DEPARTMENT', Letterhead::band($this->a));
        $this->assertSame('OFFICE OF THE EXECUTIVE CHAIRMAN', Letterhead::band(null, $this->ec));
        $this->assertNull(Letterhead::band(null, $this->staffA));

        $ed = ExecutiveDirectorate::factory()->create(['name' => 'Corporate Service Directorate', 'ed_user_id' => $this->ed->id]);
        $this->a->forceFill(['executive_directorate_id' => $ed->id])->save();
        Setting::put('letterhead_band', 'directorate');
        $this->assertSame('CORPORATE SERVICE DIRECTORATE', Letterhead::band($this->a->fresh()));
        $this->assertSame('OFFICE OF THE EXECUTIVE DIRECTOR, CORPORATE SERVICE DIRECTORATE', Letterhead::band(null, $this->ed));
    }

    public function test_a_memo_is_printed_as_an_internal_memo(): void
    {
        $memo = $this->sent($this->staffA, $this->dirA, ['subject' => 'Request for toner']);
        $html = $this->printed($memo, 'pdf.memo');

        $this->assertStringContainsString('INTERNAL MEMO', $html);
        $this->assertStringContainsString('Directorate A Department', $html);
        $this->assertStringContainsString('Request for toner', $html);
        $this->assertStringContainsString('STAFF A', mb_strtoupper($html));
        $this->assertStringContainsString('Please see.', $html); // the minute it was sent with
    }

    public function test_a_letter_is_printed_on_the_letter_paper_with_its_band(): void
    {
        Setting::put('org_slogan', 'Home of Heritage and Hospitality');
        $letter = $this->sent($this->staffA, $this->dirA, ['type' => DocumentType::Letter, 'subject' => 'Application for annual leave']);
        $html = $this->printed($letter, 'pdf.letter');

        $this->assertStringContainsString('DIRECTORATE A DEPARTMENT', $html);
        $this->assertStringContainsString('OUR REF:', $html);
        $this->assertStringContainsString($letter->reference, $html);
        $this->assertStringContainsString('Home of Heritage and Hospitality', $html);
        $this->assertStringContainsString('Director A,', $html);
    }

    public function test_a_payment_voucher_is_printed_on_the_ktt_44_form(): void
    {
        Setting::put('voucher_admin_code', '02200080010');
        $voucher = $this->draft($this->staffA, ['type' => DocumentType::Voucher, 'subject' => 'Printing of forms', 'addressed_to_id' => $this->dirA->id,
            'meta' => ['payee_name' => 'Sample Printers', 'payee_bank' => 'Sample Bank', 'payee_account' => '0123456789']]);
        $voucher->forceFill(['total_amount' => 106425])->save();
        $voucher->items()->create(['line_no' => 1, 'description' => 'Forms', 'quantity' => 1, 'unit_price' => 106425, 'amount' => 106425]);
        $this->flow()->send($voucher, $this->staffA, $this->staffA, $this->dirA, 'For approval.');
        $this->flow()->approve($voucher->fresh(), $this->dirA, $this->dirA, 'Approved.');

        $html = $this->printed($voucher, 'pdf.voucher');
        $this->assertStringContainsString('KTT 44', $html);
        $this->assertStringContainsString('ONE HUNDRED AND SIX THOUSAND FOUR HUNDRED AND TWENTY FIVE NAIRA ONLY', $html);
        $this->assertStringContainsString('Sample Printers', $html);
        $this->assertStringContainsString('0123456789', $html);
        $this->assertStringContainsString('<td style="width: 4.3mm;">8</td>', $html); // the administrative code in its boxes
        $this->assertStringContainsString('STAFF A', $html); // prepared by
        $this->assertStringContainsString('DIRECTOR A', $html); // the accounting officer who approved it
        $this->assertStringContainsString('E-OFFICE RECORD OF PAYMENT VOUCHER', $html);
    }
}
