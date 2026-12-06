<?php

namespace App\Http\Controllers;

use App\Models\Attachment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/** Streams a private attachment after checking the user may see its document. Every download is logged. */
class AttachmentController extends Controller
{
    public function show(Request $request, Attachment $attachment): Response
    {
        $document = $attachment->document();
        abort_unless($document && $request->user()->can('download', $document), 403);
        abort_unless(Storage::disk($attachment->disk)->exists($attachment->path), 404);

        $inline = $request->boolean('inline') && ($attachment->isImage() || $attachment->mime === 'application/pdf');

        activity('documents')->causedBy($request->user())->performedOn($document)->event('download')
            ->withProperties(['file' => $attachment->original_name, 'inline' => $inline, 'ip' => $request->ip()])
            ->log($inline ? 'Viewed attachment' : 'Downloaded attachment');

        $headers = [
            'Content-Type' => $attachment->mime,
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox",
        ];

        return $inline
            ? Storage::disk($attachment->disk)->response($attachment->path, $attachment->original_name, $headers)
            : Storage::disk($attachment->disk)->download($attachment->path, $attachment->original_name, $headers);
    }
}
