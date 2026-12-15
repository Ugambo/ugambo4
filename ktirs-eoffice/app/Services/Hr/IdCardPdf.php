<?php

namespace App\Services\Hr;

use App\Models\IdCard;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Symfony\Component\HttpFoundation\Response;

/**
 * ID cards for printing: one card (front and back on two card-sized pages, for a card printer) or a batch
 * (on A4, nine fronts then the nine backs, to cut out). The design is IdCardDesign's portrait card.
 */
class IdCardPdf
{
    /** CR80 card upright, 54 × 85.6 mm, in points. */
    private const CARD = [0, 0, 153.07, 242.65];

    public function __construct(private IdCardDesign $design) {}

    /** @param  iterable<int, IdCard>  $cards */
    public function download(iterable $cards, string $name): Response
    {
        $cards = EloquentCollection::make($cards)->loadMissing('staff');
        $single = $cards->count() === 1;
        $items = $cards->map(fn (IdCard $card) => $this->design->item($card))->values();

        $pdf = Pdf::loadView('pdf.id-cards', ['items' => $items, 'single' => $single] + $this->design->context())
            ->setOption(['isRemoteEnabled' => false]);
        $pdf->setPaper($single ? self::CARD : 'a4');

        return $pdf->download($name);
    }
}
