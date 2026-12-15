<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Attachment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/** Downloading a paper attached to a Public Relations or Security record, logged on the unit's channel. */
trait DownloadsUnitPapers
{
    protected function download(Request $request, Model $subject, Attachment $attachment, string $channel): Response
    {
        abort_unless($attachment->attachable_type === $subject->getMorphClass() && (int) $attachment->attachable_id === $subject->id, 404);
        abort_unless(Storage::disk($attachment->disk)->exists($attachment->path), 404);
        activity($channel)->causedBy($request->user())->performedOn($subject)->event('download')
            ->withProperties(['file' => $attachment->original_name, 'ip' => $request->ip()])
            ->log('Downloaded a paper from '.($subject->number ?? $subject->headline ?? '#'.$subject->getKey()));

        return Storage::disk($attachment->disk)->download($attachment->path, $attachment->original_name, [
            'Content-Type' => $attachment->mime, 'Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
