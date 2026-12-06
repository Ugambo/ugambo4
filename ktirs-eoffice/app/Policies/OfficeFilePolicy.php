<?php

namespace App\Policies;

use App\Models\OfficeFile;
use App\Models\User;
use App\Support\FileAccess;

/** File registry permissions; reading rules are in FileAccess. */
class OfficeFilePolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    /** See the file's card: number, title, custodian, where it is. */
    public function view(User $user, OfficeFile $file): bool
    {
        return FileAccess::canSee($user, $file);
    }

    /** Read its folios. */
    public function read(User $user, OfficeFile $file): bool
    {
        return FileAccess::canRead($user, $file);
    }

    public function create(User $user): bool
    {
        return $user->isFileManager();
    }

    /** Edit details, add papers, close/reopen, issue, receive back, decide requests. */
    public function update(User $user, OfficeFile $file): bool
    {
        return $user->isFileManager() || $file->custodian_id === $user->id;
    }

    /** Change custodian, number or classification; remove a folio. */
    public function manage(User $user, OfficeFile $file): bool
    {
        return $user->isFileManager();
    }

    /** Put e-Office documents into the file. */
    public function addDocument(User $user, OfficeFile $file): bool
    {
        if ($file->isClosed()) {
            return false;
        }
        if ($this->update($user, $file) || $file->holder_id === $user->id) {
            return true;
        }

        return FileAccess::canRead($user, $file) && ($file->directorate_id
            ? $user->directorate_id === $file->directorate_id || in_array($file->directorate_id, FileAccess::ledDirectorates($user), true)
            : $user->isExecutive());
    }

    /** Upload papers (scans of older correspondence) into the file. */
    public function addPapers(User $user, OfficeFile $file): bool
    {
        return ! $file->isClosed() && ($this->update($user, $file) || $file->holder_id === $user->id);
    }

    /** Ask the custodian for the file. */
    public function request(User $user, OfficeFile $file): bool
    {
        return $this->view($user, $file) && $file->custodian_id !== $user->id && $file->holder_id !== $user->id;
    }

    /** Hand the file back: the holder, or the custodian/Registry receiving it. */
    public function returnFile(User $user, OfficeFile $file): bool
    {
        return $file->isOut() && ($file->holder_id === $user->id || $this->update($user, $file));
    }
}
