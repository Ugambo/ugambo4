<?php

namespace App\Services\Hr;

use App\Models\IdCard;
use App\Models\Setting;
use App\Services\DocumentPdfService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Symfony\Component\HttpFoundation\Response;

/**
 * ID cards for printing: one card (front and back on two card-sized pages, for a card printer) or a batch
 * (on A4, fronts then backs, to cut out). Each card carries the photo, the details fixed when it was printed,
 * the expiry date and a QR code for checking it.
 */
class IdCardPdf
{
    /** CR80 card, 85.6 × 54 mm, in points. */
    private const CARD = [0, 0, 242.65, 153.07];

    public function __construct(private DocumentPdfService $pdfs) {}

    /** @param  iterable<int, IdCard>  $cards */
    public function download(iterable $cards, string $name): Response
    {
        $cards = EloquentCollection::make($cards)->loadMissing('staff');
        $single = $cards->count() === 1;
        $items = $cards->map(fn (IdCard $card) => [
            'card' => $card, 'd' => (array) $card->details,
            'photo' => $this->pdfs->privateImageDataUri($card->staff?->photo_path),
            'qr' => $this->pdfs->qr(route('id-cards.verify', $card->verification_code)),
        ])->values();

        $pdf = Pdf::loadView('pdf.id-cards', [
            'items' => $items, 'single' => $single,
            'org' => ['name' => Setting::get('org_name'), 'short' => Setting::get('org_short_name'), 'address' => Setting::get('org_address'), 'phone' => Setting::get('org_phone'), 'website' => Setting::get('org_website')],
            'logo' => $this->pdfs->logoDataUri(),
        ])->setOption(['isRemoteEnabled' => false]);
        $pdf->setPaper($single ? self::CARD : 'a4');

        return $pdf->download($name);
    }
}
