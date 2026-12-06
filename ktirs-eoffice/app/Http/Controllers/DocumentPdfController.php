<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Services\DocumentPdfService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class DocumentPdfController extends Controller
{
    /**
     * The latest signed PDF (or ?version=N). A document nobody has signed yet
     * gives an unsigned working copy, marked as such and not stored.
     */
    public function show(Request $request, Document $document, DocumentPdfService $service): Response
    {
        $this->authorize('download', $document);
        abort_if($document->isDraft(), 404);

        $pdf = $request->filled('version')
            ? $document->pdfs()->where('version', (int) $request->query('version'))->firstOrFail()
            : $document->latestPdf;

        $headers = ['Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff'];
        $disposition = $request->boolean('download') ? 'attachment' : 'inline';

        activity('documents')->causedBy($request->user())->performedOn($document)->event('pdf')
            ->withProperties(['version' => $pdf?->version, 'ip' => $request->ip()])
            ->log($pdf ? 'Opened signed PDF' : 'Opened unsigned working copy');

        if (! $pdf) {
            $name = str_replace('/', '-', $document->reference).'-unsigned.pdf';

            return response($service->render($document), 200, $headers + [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => $disposition.'; filename="'.$name.'"',
            ]);
        }

        abort_unless(Storage::disk('local')->exists($pdf->path), 404);

        return response(Storage::disk('local')->get($pdf->path), 200, $headers + [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => $disposition.'; filename="'.$pdf->filename().'"',
        ]);
    }
}
