<?php

namespace App\Http\Controllers\InternalAudit;

use App\Http\Controllers\Controller;
use App\Models\Attachment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/** What the Internal Audit screens share: downloading a paper attached to an audit, query or finding. */
abstract class Base extends Controller
{
    protected function download(Request $request, Model $subject, Attachment $attachment): Response
    {
        abort_unless($attachment->attachable_type === $subject->getMorphClass() && (int) $attachment->attachable_id === $subject->id, 404);
        abort_unless(Storage::disk($attachment->disk)->exists($attachment->path), 404);
        activity('internal_audit')->causedBy($request->user())->performedOn($subject)->event('download')
            ->withProperties(['file' => $attachment->original_name, 'ip' => $request->ip()])->log('Downloaded a paper from '.$subject->number);

        return Storage::disk($attachment->disk)->download($attachment->path, $attachment->original_name, [
            'Content-Type' => $attachment->mime, 'Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
