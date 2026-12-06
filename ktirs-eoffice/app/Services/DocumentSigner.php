<?php

namespace App\Services;

use App\Models\Document;
use App\Models\DocumentMovement;
use App\Models\Signature;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Places a person's signature on a document: snapshots their signature image,
 * locks the content and issues a new signed PDF version. The caller must have
 * checked the signer's PIN/password (App\Support\SigningGuard).
 */
class DocumentSigner
{
    public function __construct(private DocumentPdfService $pdfs) {}

    public function sign(Document $document, User $signer, string $kind, bool $final, ?DocumentMovement $movement, string $verifiedBy): Signature
    {
        self::assertCanSign($signer);

        $copy = 'signatures/documents/'.$document->id.'/'.Str::random(40).'.png';
        Storage::disk('local')->copy($signer->signature_path, $copy);

        $signature = $document->signatures()->create([
            'user_id' => $signer->id,
            'movement_id' => $movement?->id,
            'kind' => $kind,
            'is_final' => $final,
            'with_stamp' => $final && $signer->isEc(),
            'signer_name' => $signer->name,
            'signer_designation' => $signer->designation ?: $signer->rank->label(),
            'image_path' => $copy,
            'verified_by' => $verifiedBy,
            'signed_at' => now(),
            'ip' => request()->ip(),
        ]);

        if (! $document->locked_at) {
            $document->forceFill(['locked_at' => now()])->save();
        }

        $pdf = $this->pdfs->issue($document, $signature);

        activity('documents')->causedBy($signer)->performedOn($document)->event('signed')
            ->withProperties(['reference' => $document->reference, 'pdf_version' => $pdf->version, 'code' => $pdf->verification_code, 'final' => $final])
            ->log($final ? 'Signed (final approval)' : 'Signed');

        return $signature;
    }

    public static function assertCanSign(User $signer, string $field = 'action'): void
    {
        if (! $signer->hasSignature() || ! Storage::disk('local')->exists($signer->signature_path)) {
            throw ValidationException::withMessages([$field => 'Add your signature under My profile before signing or approving.']);
        }
    }
}
