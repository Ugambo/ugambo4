<?php

namespace App\Policies;

use App\Enums\DocumentStatus;
use App\Enums\DocumentType;
use App\Enums\FileClassification;
use App\Enums\MovementAction;
use App\Models\Document;
use App\Models\User;
use App\Support\FileAccess;
use App\Support\Roles;

/**
 * Who may see and act on a document.
 *
 * View: the author, anyone in the movement trail, anyone copied, the EC, and
 * delegates of a person in the trail. Non-confidential documents can also be
 * read by holders of the "audit documents" permission and, for directorate
 * registers, by the head of the originating directorate/department and its
 * supervising ED; non-confidential incoming and outgoing letters also by Registry
 * and by the P.A.s of the office the letter belongs to.
 * Confidential documents: only the trail, the EC, and users
 * explicitly given "audit confidential documents" (admins are NOT included).
 * Anyone who may read a file may also read the documents filed in it.
 */
class DocumentPolicy
{
    public function view(User $user, Document $document): bool
    {
        if ($document->isDraft()) {
            return $this->editDraft($user, $document);
        }

        $trail = $document->trailUserIds();

        if ($trail->contains($user->id) || $user->isEc()) {
            return true;
        }
        // Whoever may read a file may read what is filed in it (confidential
        // documents are only ever filed in confidential files)
        if ($document->file_id && $document->file && FileAccess::canRead($user, $document->file)
            && (! $document->is_confidential || $document->file->classification === FileClassification::Confidential)) {
            return true;
        }
        if ($document->is_confidential) {
            return $user->can(Roles::AUDIT_CONFIDENTIAL);
        }
        // Registry keeps the records of letters to and from outside bodies
        if ($document->type->isExternal() && $user->isRegistry()) {
            return true;
        }
        // ...and each office's P.A.s keep that office's letters
        if ($document->type->isExternal() && $user->isPa() && $document->office_id === $user->pa_to_id) {
            return true;
        }
        if ($document->ccUsers()->whereKey($user->id)->exists()) {
            return true;
        }
        if ($user->currentPrincipals()->pluck('id')->intersect($trail)->isNotEmpty()) {
            return true;
        }
        if ($user->can(Roles::AUDIT_DOCUMENTS)) {
            return true;
        }

        return $this->canReadRegister($user, $document);
    }

    /** Directorate/department register access (read only). */
    public function canReadRegister(User $user, Document $document): bool
    {
        if ($document->is_confidential || $document->isDraft()) {
            return false;
        }
        $document->loadMissing('directorate', 'department');
        $rules = config('eoffice.registers');

        if (($rules['heads'] ?? false) && $document->directorate && $document->directorate->head_user_id === $user->id) {
            return true;
        }
        if (($rules['heads'] ?? false) && $document->department && ($document->department->head_user_id === $user->id
            || $document->department->parent?->head_user_id === $user->id)) {
            return true;
        }

        return ($rules['supervising_ed'] ?? false) && $document->directorate && $document->directorate->supervising_ed_id === $user->id;
    }

    /**
     * The person on whose authority $user would act on this document right now:
     * themselves if they hold it, or a principal who holds it and has delegated
     * to them. Delegates never act on confidential documents. Null = cannot act.
     */
    public function actingPrincipal(User $user, Document $document): ?User
    {
        if (! $document->isOpen() || ! $document->current_holder_id) {
            return null;
        }
        if ($document->current_holder_id === $user->id) {
            return $user;
        }
        if ($document->is_confidential) {
            return null;
        }
        $holder = $document->holder;

        return $holder && $user->canActFor($holder) ? $holder : null;
    }

    public function act(User $user, Document $document): bool
    {
        return $this->actingPrincipal($user, $document) !== null;
    }

    public function approve(User $user, Document $document): bool
    {
        $principal = $this->actingPrincipal($user, $document);

        // Approval places a signature, so it is never done under a delegation
        return $principal !== null
            && $principal->is($user)
            && ! $document->isFinallyApproved()
            && $principal->canApprove();
    }

    /** The sender may recall while the first recipient has not yet opened it. */
    public function recall(User $user, Document $document): bool
    {
        // A logged letter is not recalled; its recipient minutes it on to the right officer
        if ($document->status !== DocumentStatus::InProgress || $document->isLocked() || $document->type === DocumentType::Incoming) {
            return false;
        }
        $isAuthor = $document->created_by === $user->id || $document->composed_by === $user->id
            || ($document->creator && $user->canActFor($document->creator) && ! $document->is_confidential);
        if (! $isAuthor) {
            return false;
        }

        $transfers = $document->movements->filter(fn ($m) => $m->action->transfersHolder());

        return $transfers->count() === 1
            && $transfers->first()->action === MovementAction::Sent
            && $transfers->first()->read_at === null;
    }

    /** People copied or earlier in the trail may add a comment without holding it. */
    public function comment(User $user, Document $document): bool
    {
        return ! $document->isDraft()
            && $document->status !== DocumentStatus::Closed
            && ! $this->act($user, $document)
            && ($document->trailUserIds()->contains($user->id) || $document->ccUsers()->whereKey($user->id)->exists());
    }

    public function editDraft(User $user, Document $document): bool
    {
        if (! $document->isDraft()) {
            return false;
        }
        if ($document->created_by === $user->id || $document->composed_by === $user->id) {
            return true;
        }

        return $document->creator && $user->canActFor($document->creator) && ! $document->is_confidential;
    }

    /**
     * Revise the subject, the content and the papers of a document returned to its author, before passing it on
     * again. Not once anyone has signed it or it is locked: a signed text must stay as it was signed.
     */
    public function revise(User $user, Document $document): bool
    {
        if (! $document->isOpen() || $document->current_holder_id !== $document->created_by || $document->isLocked()
            || $document->signatures()->exists()) {
            return false;
        }
        if ($document->created_by === $user->id || $document->composed_by === $user->id) {
            return true;
        }

        return $document->creator && $user->canActFor($document->creator) && ! $document->is_confidential;
    }

    public function download(User $user, Document $document): bool
    {
        return $this->view($user, $document);
    }
}
