<?php

namespace App\Http\Controllers\Files;

use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\Document;
use App\Models\FileItem;
use App\Models\FileRequest;
use App\Models\OfficeFile;
use App\Models\Setting;
use App\Models\User;
use App\Services\Files\FileService;
use App\Support\Attachments;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/** Folios, requests and movements of a file; filing a document. */
class FileActionController extends Controller
{
    public function __construct(private FileService $files) {}

    public function storePaper(Request $request, OfficeFile $file): RedirectResponse
    {
        $this->authorize('addPapers', $file);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:250'],
            'reference' => ['nullable', 'string', 'max:120'],
            'item_date' => ['nullable', 'date', 'before_or_equal:today'],
            'tags' => ['nullable', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'pages' => ['required', 'array', 'min:1', 'max:30'],
            'pages.*' => ['file', 'max:'.Attachments::maxKilobytes(), 'mimes:pdf,jpg,jpeg,png'],
        ], [
            'pages.required' => 'Attach the scanned paper (PDF) or photos of its pages.',
            'pages.*.mimes' => 'Pages must be PDF, JPG or PNG files.',
        ], ['item_date' => 'date of the paper']);

        $item = $this->files->addPaper($file, $data, array_values(array_filter($request->file('pages', []))), $request->boolean('combine_photos'), $request->user());

        return redirect()->to(route('files.show', $file).'#folio-'.$item->folio)->with('status', "Added as folio {$item->folio}.");
    }

    public function destroyItem(Request $request, OfficeFile $file, FileItem $item): RedirectResponse
    {
        $this->authorize('manage', $file);
        abort_unless($item->file_id === $file->id, 404);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']], ['reason.required' => 'Say why the folio is being taken out.']);

        $this->files->removeItem($item, $data['reason'], $request->user());

        return redirect()->route('files.show', $file)->with('status', "Folio {$item->folio} taken out of the file. It stays listed as removed.");
    }

    public function attachment(Request $request, OfficeFile $file, FileItem $item, Attachment $attachment): Response
    {
        $this->authorize('read', $file);
        abort_unless($item->file_id === $file->id && $item->deleted_at === null, 404);
        abort_unless($attachment->attachable_type === $item->getMorphClass() && $attachment->attachable_id === $item->id, 404);
        abort_unless(Storage::disk($attachment->disk)->exists($attachment->path), 404);

        $inline = $request->boolean('inline') && ($attachment->isImage() || $attachment->mime === 'application/pdf');
        activity('files')->causedBy($request->user())->performedOn($file)->event('download')
            ->withProperties(['folio' => $item->folio, 'file' => $attachment->original_name])->log($inline ? 'Viewed a paper' : 'Downloaded a paper');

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

    public function request(Request $request, OfficeFile $file): RedirectResponse
    {
        $this->authorize('request', $file);
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
            'needed_until' => ['required', 'date', 'after_or_equal:today', 'before_or_equal:'.today()->addDays((int) Setting::get('file_loan_max_days', 90))->toDateString()],
        ], [
            'reason.required' => 'Say what you need the file for.',
            'needed_until.before_or_equal' => 'A file can be borrowed for up to 90 days.',
        ], ['needed_until' => 'date you will return it']);

        $this->files->request($file, $request->user(), $data['reason'], Carbon::parse($data['needed_until']));

        return redirect()->route('files.show', $file)->with('status', "Request sent to {$file->custodian->name}, the custodian.");
    }

    public function decide(Request $request, OfficeFile $file, FileRequest $fileRequest): RedirectResponse
    {
        $this->authorize('update', $file);
        abort_unless($fileRequest->file_id === $file->id, 404);
        $data = $request->validate([
            'decision' => ['required', 'in:approve,decline'],
            'note' => [Rule::requiredIf($request->input('decision') === 'decline'), 'nullable', 'string', 'max:1000'],
        ], ['note.required' => 'Say why the request is declined.']);

        if ($data['decision'] === 'approve') {
            $this->files->approve($fileRequest, $request->user(), $data['note'] ?? null);

            return redirect()->route('files.show', $file)->with('status', "Issued to {$fileRequest->requester->name}.");
        }
        $this->files->decline($fileRequest, $request->user(), $data['note']);

        return redirect()->route('files.show', $file)->with('status', 'Request declined.');
    }

    public function cancel(Request $request, OfficeFile $file, FileRequest $fileRequest): RedirectResponse
    {
        abort_unless($fileRequest->file_id === $file->id && $fileRequest->requested_by === $request->user()->id, 403);
        $this->files->cancel($fileRequest, $request->user());

        return redirect()->route('files.show', $file)->with('status', 'Request cancelled.');
    }

    public function issue(Request $request, OfficeFile $file): RedirectResponse
    {
        $this->authorize('update', $file);
        $data = $request->validate([
            'to_user_id' => ['required', 'integer', 'exists:users,id'],
            'due_back_on' => ['required', 'date', 'after_or_equal:today', 'before_or_equal:'.today()->addDays((int) Setting::get('file_loan_max_days', 90))->toDateString()],
            'note' => ['nullable', 'string', 'max:1000'],
        ], ['to_user_id.required' => 'Choose who receives the file.'], ['due_back_on' => 'return date']);

        $to = User::findOrFail($data['to_user_id']);
        $this->files->issue($file, $to, Carbon::parse($data['due_back_on']), $data['note'] ?? null, $request->user());

        return redirect()->route('files.show', $file)->with('status', "Issued to {$to->name}.");
    }

    public function returnFile(Request $request, OfficeFile $file): RedirectResponse
    {
        $this->authorize('returnFile', $file);
        $data = $request->validate(['note' => ['nullable', 'string', 'max:1000']]);
        $this->files->returnFile($file, $request->user(), $data['note'] ?? null);

        return redirect()->route('files.show', $file)->with('status', 'Recorded: the file is back with its custodian.');
    }

    public function custodian(Request $request, OfficeFile $file): RedirectResponse
    {
        $this->authorize('manage', $file);
        $data = $request->validate([
            'custodian_id' => ['required', 'integer', Rule::exists('users', 'id')->where('is_active', true)],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);
        $this->files->changeCustodian($file, User::findOrFail($data['custodian_id']), $request->user(), $data['note'] ?? null);

        return redirect()->route('files.show', $file)->with('status', 'Custodian changed.');
    }

    public function close(Request $request, OfficeFile $file): RedirectResponse
    {
        $this->authorize('update', $file);
        $data = $request->validate(['note' => ['nullable', 'string', 'max:1000']]);
        $file->isClosed()
            ? $this->files->reopen($file, $request->user(), $data['note'] ?? null)
            : $this->files->close($file, $request->user(), $data['note'] ?? null);

        return redirect()->route('files.show', $file)->with('status', $file->fresh()->isClosed()
            ? 'File closed: nothing more can be added. It can still be borrowed and read.'
            : 'File reopened.');
    }

    /** Put a document into a file (from the document page). */
    public function fileDocument(Request $request, Document $document): RedirectResponse
    {
        $this->authorize('view', $document);
        $user = $request->user();
        $data = $request->validate([
            'file_id' => ['required', 'integer', 'exists:files,id'],
            'note' => ['nullable', 'string', 'max:500'],
        ], ['file_id.required' => 'Choose the file.']);

        abort_unless(self::mayFile($user, $document), 403, 'Only the author, the person holding it, someone who handled it, or Registry may file this document.');
        $file = OfficeFile::findOrFail($data['file_id']);
        $this->authorize('addDocument', $file);

        $item = $this->files->fileDocument($document, $file, $user, $data['note'] ?? null);

        return redirect()->route('documents.show', $document)->with('status', "Filed in {$file->file_number}, folio {$item->folio}.");
    }

    /** People who may put a document into a file: Registry, and anyone in its trail. */
    public static function mayFile(User $user, Document $document): bool
    {
        if ($document->isDraft()) {
            return false;
        }

        return $user->isFileManager() || $document->trailUserIds()->contains($user->id);
    }
}
