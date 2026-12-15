<?php

namespace App\Services\Records;

use App\Enums\DisposalStatus;
use App\Enums\FileCategory;
use App\Enums\FileMovementAction;
use App\Enums\RecordDisposalMethod;
use App\Enums\RetentionAction;
use App\Enums\StaffStatus;
use App\Models\Disposal;
use App\Models\OfficeFile;
use App\Models\RetentionRule;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Services\Files\FileService;
use App\Support\HrAccess;
use App\Support\ReferenceNumber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Retention of closed files: the date each comes due under the rule for its
 * category, sending files to the archive, reviewing them, and disposal
 * (destruction approved by the Executive Chairman, with a certificate).
 * Destroying a file destroys the paper; its register entry and the
 * electronic folios stay in the e-Office.
 */
class RetentionService
{
    public function __construct(private FileService $files) {}

    // ---------------------------------------------------------------- rules and dates

    public function setDueDate(OfficeFile $file): void
    {
        if (! $file->isClosed() || ! $file->closed_on) {
            return;
        }
        $rule = RetentionRule::for($file->category);
        $file->forceFill(['retention_due_on' => $file->closed_on->copy()->addYears($rule->retain_years)])->save();
    }

    /** Saves a category's rule and moves the due dates of its closed files still waiting (reviewed ones keep the date set at review). */
    public function saveRule(FileCategory $category, int $years, RetentionAction $action, ?string $notes, User $by): RetentionRule
    {
        return DB::transaction(function () use ($category, $years, $action, $notes, $by) {
            $rule = RetentionRule::firstOrNew(['category' => $category->value]);
            $rule->fill(['retain_years' => $years, 'action' => $action, 'notes' => $notes]);
            $rule->updated_by = $by->id;
            $rule->save();

            OfficeFile::where('category', $category->value)->where('status', OfficeFile::CLOSED)
                ->whereNull('archive_status')->whereNull('reviewed_on')->whereNotNull('closed_on')
                ->chunkById(200, function ($files) use ($years) {
                    foreach ($files as $file) {
                        $file->forceFill(['retention_due_on' => $file->closed_on->copy()->addYears($years)])->saveQuietly();
                    }
                });

            return $rule;
        });
    }

    /** Closed files whose period has run (or runs within the notice days), not yet archived, destroyed or proposed for disposal. */
    public function dueQuery(bool $includeSoon = true): Builder
    {
        $until = $includeSoon ? today()->addDays((int) Setting::get('retention_notice_days', 90)) : today();

        return OfficeFile::query()->where('status', OfficeFile::CLOSED)->whereNull('archive_status')->whereNull('disposal_id')
            ->whereNotNull('retention_due_on')->whereDate('retention_due_on', '<=', $until->toDateString());
    }

    /** Open files with no new folio for the set number of years: worth closing. */
    public function dormantQuery(): Builder
    {
        $before = today()->subYears((int) Setting::get('dormant_file_years', 3));

        return OfficeFile::query()->where('status', OfficeFile::OPEN)->where('updated_at', '<', $before)
            ->whereDoesntHave('items', fn ($q) => $q->where('created_at', '>=', $before));
    }

    // ---------------------------------------------------------------- archive and review

    public function archive(OfficeFile $file, string $box, ?string $location, ?string $note, User $by): void
    {
        $this->mustBeWaiting($file, 'box');
        DB::transaction(function () use ($file, $box, $location, $note, $by) {
            $file->forceFill([
                'archive_status' => OfficeFile::ARCHIVED, 'archived_on' => today(), 'archived_by' => $by->id,
                'archive_box' => $box, 'archive_location' => $location,
                'location' => 'Archive'.($location ? ': '.$location : '').', box '.$box,
            ])->save();
            $this->files->move($file, FileMovementAction::Archived, $by, null, null, null,
                trim('Box '.$box.($location ? ', '.$location : '').'. '.($note ?? '')));
        });
    }

    /** Keeps a file for more years after review. */
    public function keepLonger(OfficeFile $file, int $years, string $note, User $by): void
    {
        $this->mustBeWaiting($file, 'years');
        DB::transaction(function () use ($file, $years, $note, $by) {
            $until = today()->addYears($years);
            $file->forceFill(['retention_due_on' => $until, 'reviewed_on' => today()])->save();
            $this->files->move($file, FileMovementAction::Reviewed, $by, null, null, null,
                'Kept until '.$until->format('j M Y').': '.$note);
        });
    }

    private function mustBeWaiting(OfficeFile $file, string $field): void
    {
        $error = match (true) {
            ! $file->isClosed() => 'Only a closed file is archived or reviewed.',
            $file->isArchived() => 'This file is already in the archive.',
            $file->isDestroyed() => 'This file was destroyed.',
            $file->disposal_id !== null => 'This file is on a disposal list. Wait for the decision.',
            $file->isOut() => "The file is with {$file->holder?->name}. Record its return first.",
            default => null,
        };
        if ($error) {
            throw ValidationException::withMessages([$field => $error]);
        }
    }

    // ---------------------------------------------------------------- disposal

    /** Why a file cannot go on a disposal list, or null when it can. */
    public function cannotDestroy(OfficeFile $file): ?string
    {
        $rule = RetentionRule::for($file->category);

        return match (true) {
            ! $file->isClosed() => 'not closed',
            $file->archive_status !== null => $file->isArchived() ? 'in the archive' : 'already destroyed',
            $file->disposal_id !== null => 'already on a disposal list',
            ! $file->retention_due_on || $file->retention_due_on->isFuture() => 'its retention period has not run'.($file->retention_due_on ? ' (until '.$file->retention_due_on->format('j M Y').')' : ''),
            $rule->action === RetentionAction::Archive => 'files of this kind are kept for good',
            $file->isOut() => 'it is lent out',
            $file->category === FileCategory::Personal && $file->staffRecord && in_array($file->staffRecord->status, [StaffStatus::Active, StaffStatus::Suspended], true) => 'the officer is still in service',
            default => null,
        };
    }

    /** @param Collection<int,OfficeFile> $files */
    public function propose(Collection $files, string $reason, RecordDisposalMethod $method, User $by): Disposal
    {
        if ($files->isEmpty()) {
            throw ValidationException::withMessages(['file_ids' => 'Choose the files to destroy.']);
        }
        $problems = $files->mapWithKeys(fn (OfficeFile $f) => [$f->file_number => $this->cannotDestroy($f)])->filter();
        if ($problems->isNotEmpty()) {
            throw ValidationException::withMessages(['file_ids' => $problems->map(fn ($why, $number) => "{$number}: {$why}")->join('; ').'.']);
        }

        $disposal = DB::transaction(function () use ($files, $reason, $method, $by) {
            $disposal = new Disposal(['reason' => $reason, 'method' => $method]);
            $disposal->reference = ReferenceNumber::disposal();
            $disposal->proposed_by = $by->id;
            $disposal->proposed_at = now();
            $disposal->save();
            OfficeFile::whereIn('id', $files->pluck('id'))->update(['disposal_id' => $disposal->id]);

            return $disposal;
        });

        if ($ec = HrAccess::chairman()) {
            $ec->notify(new OfficeNotice('Files proposed for destruction',
                "{$by->name} proposes to destroy {$files->count()} closed file(s) whose retention period has run. Your approval is needed.",
                'records.disposals.show', ['disposal' => $disposal->id], $disposal->reference));
        }

        return $disposal;
    }

    public function decide(Disposal $disposal, bool $approve, ?string $note, User $by): void
    {
        if ($disposal->status !== DisposalStatus::Proposed) {
            throw ValidationException::withMessages(['decision' => 'This disposal has already been decided.']);
        }
        if (! $approve && blank($note)) {
            throw ValidationException::withMessages(['note' => 'Say why it is not approved.']);
        }
        DB::transaction(function () use ($disposal, $approve, $note, $by) {
            $disposal->forceFill([
                'status' => $approve ? DisposalStatus::Approved : DisposalStatus::Rejected,
                'decided_by' => $by->id, 'decided_at' => now(), 'decision_note' => $note,
            ])->save();
            if (! $approve) {
                // The files go back to waiting; they can be kept longer or archived
                OfficeFile::where('disposal_id', $disposal->id)->update(['disposal_id' => null]);
            }
        });
        if ($disposal->proposer && $disposal->proposed_by !== $by->id) {
            $disposal->proposer->notify(new OfficeNotice($approve ? 'Disposal approved' : 'Disposal not approved',
                $approve ? "{$by->name} approved the destruction of the files on {$disposal->reference}. Record it once done." : "{$by->name}: {$note}",
                'records.disposals.show', ['disposal' => $disposal->id], $disposal->reference));
        }
    }

    public function recordDestroyed(Disposal $disposal, Carbon $on, string $witness, User $by): void
    {
        if ($disposal->status !== DisposalStatus::Approved) {
            throw ValidationException::withMessages(['destroyed_on' => 'Only an approved disposal can be recorded as done.']);
        }
        DB::transaction(function () use ($disposal, $on, $witness, $by) {
            $disposal->forceFill(['status' => DisposalStatus::Destroyed, 'destroyed_on' => $on, 'destroyed_by' => $by->id, 'witness_name' => $witness])->save();
            foreach ($disposal->files as $file) {
                $file->forceFill(['archive_status' => OfficeFile::DESTROYED, 'location' => 'Destroyed '.$on->format('j M Y')])->save();
                $this->files->move($file, FileMovementAction::Destroyed, $by, null, null, null,
                    "{$disposal->reference}: {$disposal->method->label()} on {$on->format('j M Y')}, witnessed by {$witness}.");
            }
        });
    }
}
