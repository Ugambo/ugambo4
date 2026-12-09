<?php

namespace App\Services;

use App\Enums\DocumentType;
use App\Models\Circular;
use App\Models\Document;
use App\Models\DocumentPdf;
use App\Models\Setting;
use App\Models\Signature;
use Barryvdh\DomPDF\Facade\Pdf;
use chillerlan\QRCode\Output\QROutputInterface;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Renders documents as letter-headed PDFs. Each signature produces a stored
 * version with a verification code, a QR code linking to /verify/{code}, and
 * a SHA-256 fingerprint of the exact file.
 */
class DocumentPdfService
{
    private const CODE_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    /** Creates and stores the next signed version. */
    public function issue(Document $document, ?Signature $signature = null): DocumentPdf
    {
        $document->unsetRelation('signatures')->unsetRelation('movements');
        $version = (int) $document->pdfs()->max('version') + 1;
        $code = $this->newCode();

        $bytes = $this->render($document, $code, $version);
        $path = 'signed/'.now()->format('Y/m').'/'.Str::random(40).'.pdf';
        Storage::disk('local')->put($path, $bytes);

        return $document->pdfs()->create([
            'version' => $version,
            'signature_id' => $signature?->id,
            'verification_code' => $code,
            'path' => $path,
            'sha256' => hash('sha256', $bytes),
            'size' => strlen($bytes),
            'created_at' => now(),
        ]);
    }

    /** PDF bytes. Without a code it is an unsigned working copy (watermarked, not stored). */
    public function render(Document $document, ?string $code = null, ?int $version = null): string
    {
        $document->loadMissing([
            'creator', 'composer', 'addressedTo', 'directorate.executiveDirectorate', 'department', 'budgetLine', 'payments', 'items', 'related', 'file',
            'movements.from', 'movements.to', 'movements.actedBy', 'signatures', 'ccUsers', 'attachments',
        ]);

        $verifyUrl = $code ? route('verify.show', $code) : null;

        // Letters (to outside bodies and to officers) on the letter paper, without the internal minute trail;
        // memos and payment vouchers on their own forms; everything else on the general layout
        $view = match ($document->type) {
            DocumentType::Outgoing, DocumentType::Letter => 'pdf.letter',
            DocumentType::Memo => 'pdf.memo',
            DocumentType::Voucher => 'pdf.voucher',
            default => 'pdf.document',
        };

        $html = view($view, [
            'document' => $document,
            'code' => $code,
            'version' => $version,
            'verifyUrl' => $verifyUrl,
            'qr' => $verifyUrl ? $this->qr($verifyUrl) : null,
            'logo' => $this->logoDataUri(),
            'stamp' => $this->privateImageDataUri(Setting::get('stamp_path')),
            'signatureImages' => $document->signatures->mapWithKeys(fn (Signature $s) => [$s->id => $this->privateImageDataUri($s->image_path)]),
            'org' => [
                'name' => Setting::get('org_name'),
                'short' => Setting::get('org_short_name'),
                'address' => Setting::get('org_address'),
                'phone' => Setting::get('org_phone'),
                'email' => Setting::get('org_email'),
                'website' => Setting::get('org_website'),
            ],
        ])->render();

        return Pdf::loadHTML($html)
            ->setPaper('a4')
            ->setOption(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'isJavascriptEnabled' => false, 'isFontSubsettingEnabled' => true, 'defaultFont' => 'DejaVu Sans'])
            ->output();
    }

    public static function normaliseCode(string $code): string
    {
        $clean = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code));

        return implode('-', str_split($clean, 4));
    }

    /** A verification code not used by any signed PDF or circular. */
    public function newCode(): string
    {
        do {
            $raw = '';
            for ($i = 0; $i < 12; $i++) {
                $raw .= self::CODE_ALPHABET[random_int(0, strlen(self::CODE_ALPHABET) - 1)];
            }
            $code = self::normaliseCode($raw);
        } while (DocumentPdf::where('verification_code', $code)->exists() || Circular::where('verification_code', $code)->exists());

        return $code;
    }

    public function qr(string $url): string
    {
        return (new QRCode(new QROptions([
            'outputType' => QROutputInterface::GDIMAGE_PNG,
            'outputBase64' => true,
            'scale' => 4,
            'quietzoneSize' => 1,
        ])))->render($url);
    }

    public function logoDataUri(): ?string
    {
        return $this->privateImageDataUri(Setting::get('logo_path'))
            ?? 'data:image/png;base64,'.base64_encode((string) file_get_contents(public_path('images/ktirs-logo.png')));
    }

    public function privateImageDataUri(?string $path): ?string
    {
        if (! $path || ! Storage::disk('local')->exists($path)) {
            return null;
        }
        $bytes = Storage::disk('local')->get($path);
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes) ?: 'image/png';

        return in_array($mime, ['image/png', 'image/jpeg'], true) ? 'data:'.$mime.';base64,'.base64_encode($bytes) : null;
    }
}
