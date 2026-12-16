<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\DocumentVersion;
use App\Services\DocumentVersions;
use App\Support\Attachments;
use App\Support\HtmlBody;
use App\Support\TextDiff;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The versions of a document: the list, one version beside an earlier one, putting a draft back, and revising. */
class DocumentVersionController extends Controller
{
    public function __construct(private DocumentVersions $versions) {}

    public function index(Request $request, Document $document): View
    {
        $this->authorize('view', $document);
        $list = $document->versions()->visibleTo($request->user(), $document)->with('saver')->get();

        return view('documents.versions.index', [
            'document' => $document, 'versions' => $list->reverse()->values(),
            'canRestore' => $request->user()->can('editDraft', $document),
        ]);
    }

    public function show(Request $request, Document $document, DocumentVersion $version): View
    {
        $this->authorize('view', $document);
        abort_unless($version->document_id === $document->id, 404);
        $user = $request->user();
        $visible = $document->versions()->visibleTo($user, $document)->with('saver')->get();
        abort_unless($visible->contains('id', $version->id), 404);

        // Compared with the version chosen, or else the one before it
        $with = $request->integer('with');
        $other = $with ? $visible->firstWhere('number', $with) : $visible->where('number', '<', $version->number)->last();
        if ($other?->is($version)) {
            $other = null;
        }
        [$old, $new] = $other && $other->number > $version->number ? [$version, $other] : [$other, $version];

        return view('documents.versions.show', [
            'document' => $document, 'version' => $version, 'other' => $other, 'old' => $old, 'new' => $new, 'versions' => $visible,
            'subjectDiff' => $old ? TextDiff::compare($old->subject, $new->subject) : null,
            'bodyDiff' => $old ? TextDiff::compare(HtmlBody::plain($old->body), HtmlBody::plain($new->body)) : null,
            'papersAdded' => $old ? array_values(array_diff($new->attachment_names ?? [], $old->attachment_names ?? [])) : [],
            'papersGone' => $old ? array_values(array_diff($old->attachment_names ?? [], $new->attachment_names ?? [])) : [],
            'itemsChanged' => $old && json_encode($old->items) !== json_encode($new->items),
            'canRestore' => $user->can('editDraft', $document),
        ]);
    }

    public function restore(Request $request, Document $document, DocumentVersion $version): RedirectResponse
    {
        $this->authorize('editDraft', $document);
        abort_unless($version->document_id === $document->id, 404);
        $this->versions->restore($document, $version, $request->user());

        return redirect()->route('documents.edit', $document)->with('status', 'The draft is back to version '.$version->number.'. The later text is kept in the history.');
    }

    public function edit(Request $request, Document $document): View
    {
        $this->authorize('revise', $document);

        return view('documents.versions.revise', ['document' => $document->load('attachments', 'items')]);
    }

    public function update(Request $request, Document $document): RedirectResponse
    {
        $this->authorize('revise', $document);
        $data = $request->validate(array_merge([
            'subject' => ['required', 'string', 'max:255'],
            'body' => ['nullable', 'string', 'max:200000'],
            'note' => ['required', 'string', 'max:2000'],
        ], Attachments::rules()), array_merge(Attachments::messages(), ['note.required' => 'Say what you changed and why.']));

        $user = $request->user();
        $principal = $document->creator;
        $version = $this->versions->revise($document, $principal, $user, $data, $request->file('attachments'));

        return redirect()->route('documents.show', $document)->with('status', 'Revised (version '.$version->number.'). Pass it on again when ready.');
    }
}
