<?php

namespace App\Services;

use App\Enums\DocumentStatus;
use App\Enums\DocumentType;
use App\Enums\MovementAction;
use App\Enums\PaymentStatus;
use App\Enums\StoreRequisitionStatus;
use App\Models\Document;
use App\Models\DocumentMovement;
use App\Models\User;
use App\Notifications\DocumentActivity;
use App\Services\Finance\BudgetService;
use App\Services\Finance\PaymentService;
use App\Services\Stores\StoreService;
use App\Support\ReferenceNumber;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Moves documents between people and writes the minute trail.
 *
 * Every method takes the $principal (on whose authority the action is taken)
 * and the $actor (who actually clicked). They differ when a delegate such as a
 * Secretary/PA acts "on behalf of" their principal. Authorisation is checked by
 * the caller (DocumentPolicy); this class enforces the workflow rules.
 */
class DocumentWorkflow
{
    public function __construct(private Routing $routing, private DocumentSigner $signer) {}

    /** Draft → in progress: assigns the reference and hands it to the first recipient. */
    public function send(Document $doc, User $principal, User $actor, User $to, ?string $minute = null): DocumentMovement
    {
        $this->assertStatus($doc, [DocumentStatus::Draft]);
        $this->assertRecipient($principal, $to, $doc);

        return DB::transaction(function () use ($doc, $principal, $actor, $to, $minute) {
            $doc->loadMissing('directorate');
            if (! $doc->reference) {
                $doc->reference = ReferenceNumber::assign($doc);
            }
            $doc->status = DocumentStatus::InProgress;
            $doc->sent_at ??= now();

            $movement = $this->move($doc, MovementAction::Sent, $principal, $actor, $to, $minute);
            $this->notifyCc($doc, $principal);

            return $movement;
        });
    }

    public function forward(Document $doc, User $principal, User $actor, User $to, ?string $minute): DocumentMovement
    {
        $this->assertHolder($doc, $principal);
        $this->assertRecipient($principal, $to, $doc);

        return DB::transaction(fn () => $this->move($doc, MovementAction::Forwarded, $principal, $actor, $to, $minute));
    }

    /**
     * Records an approval and signs it. Only Director and above, in person (a
     * delegate cannot sign for their principal); the EC's approval is final.
     * The approver may forward it on in the same step (e.g. Director approves
     * and sends it up to the ED), or keep it to close/forward later. The caller
     * must already have checked the signer's PIN/password ($verifiedBy).
     */
    public function approve(Document $doc, User $principal, User $actor, ?string $minute, ?User $forwardTo = null, string $verifiedBy = 'pin'): DocumentMovement
    {
        $this->assertHolder($doc, $principal);
        $this->assertNotFinal($doc);
        if (! $principal->canApprove()) {
            throw ValidationException::withMessages(['action' => 'Only a Director or higher can approve.']);
        }
        if (! $actor->is($principal)) {
            throw ValidationException::withMessages(['action' => 'Approval carries a signature, so '.$principal->name.' must approve in person.']);
        }
        DocumentSigner::assertCanSign($principal);
        if ($forwardTo) {
            $this->assertRecipient($principal, $forwardTo, $doc);
        }

        return DB::transaction(function () use ($doc, $principal, $actor, $minute, $forwardTo, $verifiedBy) {
            $final = $principal->isEc() || ! $forwardTo;
            $movement = $this->record($doc, MovementAction::Approved, $principal, $actor, null, $minute);

            if ($final) {
                $doc->status = DocumentStatus::Approved;
                $doc->approved_at = now();
                $doc->final_approved_by = $principal->id;
                if ($doc->type === DocumentType::StoreRequisition) {
                    $doc->store_status = StoreRequisitionStatus::Awaiting;
                }
                if ($doc->type === DocumentType::Voucher) {
                    app(BudgetService::class)->assertWithinBudget($doc);
                    $doc->pay_status = PaymentStatus::Awaiting;
                }
            }
            $doc->save();

            if ($forwardTo) {
                $this->move($doc, MovementAction::Forwarded, $principal, $actor, $forwardTo, null);
            }

            $this->signer->sign($doc, $principal, 'approval', $final && $principal->isEc(), $movement, $verifiedBy);

            $this->notify($doc, $doc->creator, MovementAction::Approved, $principal, $actor, $minute, exclude: [$principal->id, $actor->id]);

            if ($final && $doc->type === DocumentType::StoreRequisition) {
                app(StoreService::class)->requisitionApproved($doc);
            }
            if ($final && $doc->type === DocumentType::Voucher) {
                app(PaymentService::class)->voucherApproved($doc);
            }

            return $movement;
        });
    }

    /** The author signs at the moment of sending. Locks the content (no recall afterwards). */
    public function signAsAuthor(Document $doc, User $author, DocumentMovement $sent, string $verifiedBy): void
    {
        $this->signer->sign($doc, $author, 'author', false, $sent, $verifiedBy);
    }

    /** Final rejection, with reason. The document returns to its author for information and is closed. */
    public function reject(Document $doc, User $principal, User $actor, string $reason): DocumentMovement
    {
        $this->assertHolder($doc, $principal);
        $this->assertNotFinal($doc);
        if (! $principal->canApprove()) {
            throw ValidationException::withMessages(['action' => 'Only a Director or higher can reject. Use "Return" to send it back instead.']);
        }

        return DB::transaction(function () use ($doc, $principal, $actor, $reason) {
            $movement = $this->record($doc, MovementAction::Rejected, $principal, $actor, $doc->creator, $reason);
            $doc->status = DocumentStatus::Rejected;
            $doc->current_holder_id = null;
            $doc->held_since = null;
            $doc->closed_at = now();
            $doc->save();

            $this->notify($doc, $doc->creator, MovementAction::Rejected, $principal, $actor, $reason, exclude: [$principal->id, $actor->id]);

            return $movement;
        });
    }

    /** Send back to anyone earlier in the trail, with a reason (or a request for clarification). */
    public function returnTo(Document $doc, User $principal, User $actor, User $to, string $reason, bool $clarification = false): DocumentMovement
    {
        $this->assertHolder($doc, $principal);
        if (! $doc->earlierHolders()->contains('id', $to->id)) {
            throw ValidationException::withMessages(['to_user_id' => 'You can only return a document to someone who handled it earlier.']);
        }

        $action = $clarification ? MovementAction::ClarificationRequested : MovementAction::Returned;

        return DB::transaction(fn () => $this->move($doc, $action, $principal, $actor, $to, $reason));
    }

    /** Noted/treated: the holder has dealt with it and no further movement is needed. */
    public function note(Document $doc, User $principal, User $actor, ?string $minute): DocumentMovement
    {
        return $this->finish($doc, MovementAction::Noted, $principal, $actor, $minute);
    }

    /** Close and file. */
    public function close(Document $doc, User $principal, User $actor, ?string $minute): DocumentMovement
    {
        return $this->finish($doc, MovementAction::Closed, $principal, $actor, $minute);
    }

    /** The author, holding a returned document, revises it; the trail records it, with what changed. */
    public function revise(Document $doc, User $principal, User $actor, string $note): DocumentMovement
    {
        $this->assertHolder($doc, $principal);
        if ($doc->created_by !== $principal->id) {
            throw ValidationException::withMessages(['action' => 'Only the author can revise this document.']);
        }

        return $this->record($doc, MovementAction::Revised, $principal, $actor, null, $note);
    }

    /** Recall to draft while the first recipient has not opened it. */
    public function recall(Document $doc, User $principal, User $actor): DocumentMovement
    {
        $this->assertStatus($doc, [DocumentStatus::InProgress]);

        return DB::transaction(function () use ($doc, $principal, $actor) {
            $movement = $this->record($doc, MovementAction::Recalled, $principal, $actor, null, null);
            $doc->status = DocumentStatus::Draft;
            $doc->current_holder_id = null;
            $doc->held_since = null;
            $doc->save();

            return $movement;
        });
    }

    /**
     * Moves an open item to another officer when its holder is posted out or
     * leaves the service. Recorded on the holder's authority, by the HR officer
     * (or Director) who arranged the handover.
     */
    public function handOver(Document $doc, User $from, User $by, User $to, string $minute): DocumentMovement
    {
        $this->assertHolder($doc, $from);

        return DB::transaction(fn () => $this->move($doc, MovementAction::HandedOver, $from, $by, $to, $minute));
    }

    /**
     * HR grants a leave application: records the grant on the trail, signs it
     * (a new signed PDF with the leave details) and files it. The leave record
     * itself is written by the caller first, so it appears on the signed copy.
     */
    public function grantLeave(Document $doc, User $hr, ?string $minute, string $verifiedBy): DocumentMovement
    {
        $this->assertHolder($doc, $hr);

        return DB::transaction(function () use ($doc, $hr, $minute, $verifiedBy) {
            $movement = $this->record($doc, MovementAction::LeaveGranted, $hr, $hr, $doc->creator, $minute);
            $doc->status = DocumentStatus::Approved;
            $doc->approved_at ??= now();
            $doc->current_holder_id = null;
            $doc->held_since = null;
            $doc->closed_at = now();
            $doc->save();

            $this->signer->sign($doc, $hr, 'hr', false, $movement, $verifiedBy);
            $this->notify($doc, $doc->creator, MovementAction::LeaveGranted, $hr, $hr, $minute, exclude: [$hr->id]);

            return $movement;
        });
    }

    /**
     * Registry logs an incoming letter and hands it to its first recipient
     * (usually the EC or a Director). Routing rules do not apply: Registry may
     * pass a letter to whoever it is addressed to. The caller checks that the
     * registrar has the registry permission.
     */
    public function receive(Document $doc, User $registrar, User $to, ?string $minute = null): DocumentMovement
    {
        $this->assertStatus($doc, [DocumentStatus::Draft]);
        if (! $to->is_active || $to->is($registrar)) {
            throw ValidationException::withMessages(['to_user_id' => 'Choose an active officer other than yourself.']);
        }

        return DB::transaction(function () use ($doc, $registrar, $to, $minute) {
            $doc->reference ??= ReferenceNumber::assign($doc);
            $doc->status = DocumentStatus::InProgress;
            $doc->sent_at ??= now();

            return $this->move($doc, MovementAction::Received, $registrar, $registrar, $to, $minute);
        });
    }

    /**
     * The holder of an approved outgoing letter sends it to Registry for
     * dispatch. Internal routing ends here; the dispatch register takes over.
     */
    public function sendForDispatch(Document $doc, User $principal, User $actor, ?string $minute): DocumentMovement
    {
        $this->assertHolder($doc, $principal);
        if ($doc->type !== DocumentType::Outgoing) {
            throw ValidationException::withMessages(['action' => 'Only outgoing letters are sent for dispatch.']);
        }
        if ($doc->status !== DocumentStatus::Approved || ! $doc->signatures()->where('kind', 'approval')->exists()) {
            throw ValidationException::withMessages(['action' => 'The letter must be approved and signed before it is dispatched.']);
        }

        return DB::transaction(function () use ($doc, $principal, $actor, $minute) {
            $movement = $this->record($doc, MovementAction::SentForDispatch, $principal, $actor, null, $minute);
            $doc->current_holder_id = null;
            $doc->held_since = null;
            $doc->closed_at = now();
            $doc->save();

            if ($doc->created_by !== $principal->id) {
                $this->notify($doc, $doc->creator, MovementAction::SentForDispatch, $principal, $actor, $minute, exclude: [$principal->id, $actor->id]);
            }

            return $movement;
        });
    }

    /** Notes on the letter's trail that Registry has sent it out (the document is already closed). */
    public function recordDispatched(Document $doc, User $registrar, string $minute, array $notify = []): DocumentMovement
    {
        return DB::transaction(function () use ($doc, $registrar, $minute, $notify) {
            $movement = $this->record($doc, MovementAction::Dispatched, $registrar, $registrar, null, $minute);
            foreach (collect([$doc->creator])->merge($notify)->filter()->unique('id') as $user) {
                $this->notify($doc, $user, MovementAction::Dispatched, $registrar, $registrar, $minute, exclude: [$registrar->id]);
            }

            return $movement;
        });
    }

    /** Notes on the minute trail that the store issued items against a requisition, or closed it. */
    public function recordStore(Document $doc, User $storekeeper, MovementAction $action, string $minute): DocumentMovement
    {
        return $this->record($doc, $action, $storekeeper, $storekeeper, null, $minute);
    }

    /** Notes on the minute trail that Finance paid a voucher, reversed a payment, or closed it for payment. */
    public function recordFinance(Document $doc, User $officer, MovementAction $action, string $minute): DocumentMovement
    {
        return $this->record($doc, $action, $officer, $officer, null, $minute);
    }

    /** Notes on the minute trail that the document was put into (or moved between) files. */
    public function recordFiled(Document $doc, User $by, string $minute): DocumentMovement
    {
        return $this->record($doc, MovementAction::Filed, $by, $by, null, $minute);
    }

    /** A comment from someone copied or earlier in the trail. Does not move the document. */
    public function comment(Document $doc, User $user, string $minute): DocumentMovement
    {
        return DB::transaction(function () use ($doc, $user, $minute) {
            $movement = $this->record($doc, MovementAction::Commented, $user, $user, null, $minute);
            if ($doc->holder) {
                $this->notify($doc, $doc->holder, MovementAction::Commented, $user, $user, $minute, exclude: [$user->id]);
            }

            return $movement;
        });
    }

    /** Copy more people in (any holder may do this). */
    public function addCopies(Document $doc, User $by, array $userIds): void
    {
        $existing = $doc->ccUsers()->pluck('users.id')->all();
        $new = array_values(array_diff(array_unique(array_map('intval', $userIds)), $existing, [$doc->created_by]));
        if (! $new) {
            return;
        }
        foreach ($new as $id) {
            $doc->ccUsers()->attach($id, ['added_by' => $by->id]);
        }
        if (! $doc->isDraft()) {
            $this->notifyCc($doc, $by, $new);
        }
    }

    /** Read receipt: first time the current recipient (or their delegate) opens it. */
    public function markRead(Document $doc, User $viewer): void
    {
        $holderId = $doc->current_holder_id;
        if ($holderId && ($holderId === $viewer->id || (! $doc->is_confidential && $doc->holder && $viewer->canActFor($doc->holder)))) {
            $latest = $doc->movements()
                ->whereIn('action', $this->transferActions())
                ->where('to_user_id', $holderId)
                ->reorder('id', 'desc')->first();
            if ($latest && ! $latest->read_at) {
                $latest->forceFill(['read_at' => now()])->save();
            }
        }

        $doc->recipients()->where('user_id', $viewer->id)->whereNull('read_at')->update(['read_at' => now()]);
    }

    // ---------------------------------------------------------------- internals

    private function finish(Document $doc, MovementAction $action, User $principal, User $actor, ?string $minute): DocumentMovement
    {
        $this->assertHolder($doc, $principal);

        return DB::transaction(function () use ($doc, $action, $principal, $actor, $minute) {
            $movement = $this->record($doc, $action, $principal, $actor, null, $minute);
            if ($doc->status !== DocumentStatus::Approved) {
                $doc->status = DocumentStatus::Closed;
            }
            // An approved document that is filed keeps "Approved" as its outcome
            $doc->current_holder_id = null;
            $doc->held_since = null;
            $doc->closed_at = now();
            $doc->save();

            if ($doc->created_by !== $principal->id) {
                $this->notify($doc, $doc->creator, $action, $principal, $actor, $minute, exclude: [$principal->id, $actor->id]);
            }

            return $movement;
        });
    }

    /** Records a transfer and makes $to the holder. */
    private function move(Document $doc, MovementAction $action, User $principal, User $actor, User $to, ?string $minute): DocumentMovement
    {
        $movement = $this->record($doc, $action, $principal, $actor, $to, $minute);
        $doc->current_holder_id = $to->id;
        $doc->held_since = now();
        $doc->save();

        $this->notify($doc, $to, $action, $principal, $actor, $minute);

        return $movement;
    }

    private function record(Document $doc, MovementAction $action, User $principal, User $actor, ?User $to, ?string $minute): DocumentMovement
    {
        $movement = $doc->movements()->create([
            'action' => $action,
            'from_user_id' => $principal->id,
            'acted_by_id' => $actor->is($principal) ? null : $actor->id,
            'to_user_id' => $to?->id,
            'minute' => $minute !== null && trim($minute) !== '' ? trim($minute) : null,
            'ip' => request()?->ip(),
            'user_agent' => substr((string) request()?->userAgent(), 0, 255) ?: null,
        ]);

        $log = activity('documents')->causedBy($actor)->performedOn($doc)->event($action->value)
            ->withProperties(array_filter([
                'reference' => $doc->reference,
                'to' => $to?->name,
                'on_behalf_of' => $actor->is($principal) ? null : $principal->name,
                'ip' => request()?->ip(),
            ]));
        $log->log($action->label());

        return $movement;
    }

    /** Notify a person, plus their current delegates (for non-confidential documents). */
    private function notify(Document $doc, ?User $user, MovementAction $action, User $principal, User $actor, ?string $minute, array $exclude = []): void
    {
        if (! $user || ! $user->is_active || in_array($user->id, $exclude, true)) {
            return;
        }
        $recipients = collect([$user]);
        if (! $doc->is_confidential) {
            $delegateIds = $user->delegationsGiven()->current()->pluck('delegate_id');
            $recipients = $recipients->merge(User::active()->whereIn('id', $delegateIds)->whereNotIn('id', $exclude)->get());
        }

        Notification::send($recipients->unique('id'), new DocumentActivity($doc, $action, $principal, $actor, $minute, $user));
    }

    private function notifyCc(Document $doc, User $by, ?array $onlyIds = null): void
    {
        $users = $doc->ccUsers()->active()->when($onlyIds, fn ($q) => $q->whereIn('users.id', $onlyIds))->get()
            ->reject(fn ($u) => $u->id === $by->id);
        if ($users->isNotEmpty()) {
            Notification::send($users, new DocumentActivity($doc, null, $by, $by, null, null, copied: true));
        }
    }

    private function assertHolder(Document $doc, User $principal): void
    {
        if (! $doc->isOpen() || $doc->current_holder_id !== $principal->id) {
            throw ValidationException::withMessages(['action' => 'This document is not with you, so you cannot act on it.']);
        }
    }

    private function assertNotFinal(Document $doc): void
    {
        if ($doc->isFinallyApproved()) {
            throw ValidationException::withMessages(['action' => 'The Executive Chairman has already given final approval.']);
        }
    }

    private function assertStatus(Document $doc, array $allowed): void
    {
        if (! in_array($doc->status, $allowed, true)) {
            throw ValidationException::withMessages(['action' => 'That action is not possible while the document is '.strtolower($doc->status->label()).'.']);
        }
    }

    private function assertRecipient(User $sender, User $to, Document $doc): void
    {
        if (! $this->routing->canSendTo($sender, $to, $doc)) {
            throw ValidationException::withMessages(['to_user_id' => "You are not permitted to send to {$to->name}."]);
        }
    }

    private function transferActions(): array
    {
        return array_values(array_map(fn ($a) => $a->value, array_filter(MovementAction::cases(), fn ($a) => $a->transfersHolder())));
    }
}
