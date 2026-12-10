<?php

namespace App\Http\Controllers\Procurement;

use App\Http\Controllers\Controller;
use App\Models\Attachment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/** What the procurement screens share: downloading a paper attached to a record (or to one of its quotations or deliveries). */
abstract class Base extends Controller
{
    /** @param  iterable<Model>  $alsoOwners  records belonging to $subject whose papers are read through it */
    protected function download(Request $request, Model $subject, Attachment $attachment, iterable $alsoOwners = []): Response
    {
        $owners = collect([$subject])->merge($alsoOwners);
        abort_unless($owners->contains(fn (Model $m) => $attachment->attachable_type === $m->getMorphClass() && (int) $attachment->attachable_id === $m->getKey()), 404);
        abort_unless(Storage::disk($attachment->disk)->exists($attachment->path), 404);
        activity('procurement')->causedBy($request->user())->performedOn($subject)->event('download')
            ->withProperties(['file' => $attachment->original_name, 'ip' => $request->ip()])->log('Downloaded a paper from '.($subject->number ?? $subject->tag ?? $subject->name));

        return Storage::disk($attachment->disk)->download($attachment->path, $attachment->original_name, [
            'Content-Type' => $attachment->mime, 'Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
