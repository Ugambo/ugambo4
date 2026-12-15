<?php

namespace App\Services\Registry;

use App\Enums\DeliveryMethod;
use App\Enums\DispatchStatus;
use App\Enums\DocumentStatus;
use App\Enums\DocumentType;
use App\Models\Dispatch;
use App\Models\Document;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Services\Correspondence\CorrespondenceService;
use App\Services\DocumentWorkflow;
use App\Support\Attachments;
use App\Support\HtmlBody;
use App\Support\Office;
use App\Support\ReferenceNumber;
use App\Support\Roles;
use App\Support\ScanBundler;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Registry: logs incoming letters (scanned once, then moved only digitally)
 * and keeps the outgoing dispatch register.
 */
class RegistryService
{
    public function __construct(private DocumentWorkflow $workflow, private CorrespondenceService $replies) {}

    /**
     * Logs an external letter and hands it to its first recipient.
     *
     * @param  UploadedFile[]  $scans  PDF scans and/or photographed pages
     * @param  bool  $combinePhotos  put photographed pages into one PDF
     */
    public function logIncoming(array $data, array $scans, bool $combinePhotos, User $registrar, User $to, ?string $minute): Document
    {
        if (! $scans) {
            throw ValidationException::withMessages(['scans' => 'Attach the scanned letter (PDF) or photos of its pages.']);
        }

        return DB::transaction(function () use ($data, $scans, $combinePhotos, $registrar, $to, $minute) {
            $doc = new Document([
                'type' => DocumentType::Incoming,
                'subject' => $data['subject'],
                'body' => isset($data['body']) ? HtmlBody::clean($data['body']) : null,
                'urgency' => $data['urgency'] ?? 'normal',
                'is_confidential' => (bool) ($data['is_confidential'] ?? false),
                'addressed_to_id' => $to->id,
                'external_party' => $data['external_party'],
                'external_reference' => $data['external_reference'] ?? null,
                'external_date' => $data['external_date'] ?? null,
                'received_at' => $data['received_at'],
                'received_via' => $data['received_via'],
                'meta' => array_filter([
                    'sender_name' => $data['sender_name'] ?? null,
                    'sender_address' => $data['sender_address'] ?? null,
                    'sender_contact' => $data['sender_contact'] ?? null,
                    'enclosures' => $data['enclosures'] ?? null,
                    'our_reference' => $data['in_reply_to'] ?? null,
                ], fn ($v) => $v !== null && $v !== '') ?: null,
            ]);
            // Their reply to one of our letters: linked when they quote a reference the e-Office gave
            if (! empty($data['in_reply_to'])) {
                $doc->related_document_id = Document::where('reference', trim($data['in_reply_to']))->where('type', DocumentType::Outgoing->value)->value('id');
            }
            $doc->created_by = $registrar->id;
            // The office (EC's or an ED's) whose P.A. looks after the letter
            $doc->office_id = Office::principalFor($to)?->id;
            // The letter belongs to the register of the unit it is addressed to
            $doc->directorate_id = $to->directorate_id;
            $doc->department_id = $to->department_id;
            $doc->status = DocumentStatus::Draft;
            $doc->save();

            $photos = array_values(array_filter($scans, fn ($f) => ScanBundler::isImage($f)));
            $others = array_values(array_filter($scans, fn ($f) => ! ScanBundler::isImage($f)));
            if ($combinePhotos && count($photos) > 0) {
                $pdf = ScanBundler::toPdf($photos, $doc->subject);
                Attachments::storeBytes($pdf, 'Scanned letter ('.count($photos).' page'.(count($photos) === 1 ? '' : 's').').pdf', 'application/pdf', $doc, $registrar, 'scan');
            } else {
                Attachments::storeMany($photos, $doc, $registrar, 'scan');
            }
            Attachments::storeMany($others, $doc, $registrar, 'scan');

            $this->workflow->receive($doc, $registrar, $to, $minute);
            $this->replies->replyReceived($doc->fresh(), $registrar);

            return $doc->fresh();
        });
    }

    /** The holder of an approved outgoing letter sends it to Registry; it joins the dispatch register. */
    public function requestDispatch(Document $doc, User $principal, User $actor, ?string $minute): Dispatch
    {
        return DB::transaction(function () use ($doc, $principal, $actor, $minute) {
            $this->workflow->sendForDispatch($doc, $principal, $actor, $minute);

            $meta = $doc->meta ?? [];
            $dispatch = new Dispatch([
                'reference' => $doc->reference,
                'subject' => $doc->subject,
                'letter_date' => ($doc->approved_at ?? $doc->sent_at ?? now())->toDateString(),
                'addressee_name' => trim(($meta['recipient_name'] ?? '').(! empty($meta['recipient_title']) ? ', '.$meta['recipient_title'] : '')) ?: null,
                'addressee_organisation' => $doc->external_party,
                'addressee_address' => $meta['recipient_address'] ?? null,
                'addressee_email' => $meta['recipient_email'] ?? null,
                'directorate_id' => $doc->directorate_id,
                'notes' => $minute,
            ]);
            $dispatch->document_id = $doc->id;
            $dispatch->cc_emails = DispatchMailer::addresses($meta['recipient_cc'] ?? null) ?: null;
            // Dispatched by the office of whoever signed it (a Director's letters go through their ED's office)
            $office = Office::principalFor($doc->finalApprover ?? $principal);
            $dispatch->office_id = $office?->id;
            $doc->forceFill(['office_id' => $office?->id])->saveQuietly();
            $dispatch->dispatch_number = ReferenceNumber::dispatch();
            $dispatch->requested_by = $principal->id;
            $dispatch->created_by = $actor->id;
            $dispatch->save();

            // Keep the exact signed file with the dispatch record
            if ($pdf = $doc->latestPdf()->first()) {
                Attachments::storeBytes(Storage::disk('local')->get($pdf->path), $doc->reference.' (signed).pdf', 'application/pdf', $dispatch, $actor, 'signed_copy');
            }

            $registry = User::active()->permission(Roles::MANAGE_REGISTRY)->get()->merge(Office::pas($office))
                ->unique('id')->reject(fn ($u) => $u->is($actor));
            Notification::send($registry, new OfficeNotice(
                'Letter waiting for dispatch',
                $doc->reference.' to '.$dispatch->addresseeLine(),
                'dispatch.show', ['dispatch' => $dispatch->id], $dispatch->dispatch_number,
            ));

            return $dispatch;
        });
    }

    /**
     * A letter produced outside the e-Office (typed and signed on paper) is
     * entered in the register with a scan of its signed copy.
     *
     * @param  UploadedFile[]  $signedCopies
     */
    public function recordExternal(array $data, array $signedCopies, User $by): Dispatch
    {
        return DB::transaction(function () use ($data, $signedCopies, $by) {
            $dispatch = new Dispatch($data);
            $dispatch->office_id = $by->isPa() ? $by->pa_to_id : Office::principalForDirectorate($data['directorate_id'] ?? null)?->id;
            $dispatch->dispatch_number = ReferenceNumber::dispatch();
            $dispatch->requested_by = $by->id;
            $dispatch->created_by = $by->id;
            $dispatch->save();
            Attachments::storeMany($signedCopies, $dispatch, $by, 'signed_copy');

            return $dispatch;
        });
    }

    /**
     * Records that the letter has gone out. With $emailNow the signed PDF is
     * emailed to the addressee from the e-Office, which is itself the proof.
     *
     * @param  UploadedFile[]  $proofs
     */
    public function dispatch(Dispatch $dispatch, array $data, array $proofs, bool $emailNow, User $by): void
    {
        if ($dispatch->status !== DispatchStatus::Pending) {
            throw ValidationException::withMessages(['method' => 'This letter has already been dispatched.']);
        }
        $method = DeliveryMethod::from($data['method']);
        if ($emailNow) {
            if ($method !== DeliveryMethod::Email) {
                throw ValidationException::withMessages(['email_now' => 'Choose "Email" as the method to send it by email.']);
            }
            if (! app(DispatchMailer::class)->signedCopy($dispatch)) {
                throw ValidationException::withMessages(['email_now' => 'There is no signed PDF to send. Upload the signed copy first, or send it from your mailbox and upload proof.']);
            }
        }

        DB::transaction(function () use ($dispatch, $data, $proofs, $emailNow, $by, $method) {
            if ($method === DeliveryMethod::Email && ! empty($data['addressee_email'])) {
                $dispatch->addressee_email = $data['addressee_email'];
            }
            if ($method === DeliveryMethod::Email) {
                $dispatch->cc_emails = ($data['cc_emails'] ?? []) ?: null;
            }
            $dispatch->method = $method;
            $dispatch->dispatched_at = Carbon::parse($data['dispatched_at'] ?? now());
            $dispatch->dispatched_by = $by->id;
            $dispatch->courier_name = $data['courier_name'] ?? null;
            $dispatch->tracking_number = $data['tracking_number'] ?? null;
            $dispatch->emailed_by_system = $emailNow;
            $dispatch->status = DispatchStatus::Dispatched;
            if (! empty($data['notes'])) {
                $dispatch->notes = trim(($dispatch->notes ? $dispatch->notes."\n" : '').$data['notes']);
            }
            $dispatch->save();
            Attachments::storeMany($proofs, $dispatch, $by, 'proof');

            if ($emailNow) {
                app(DispatchMailer::class)->send($dispatch, $dispatch->addressee_email, $dispatch->cc_emails ?? [], (bool) ($data['with_enclosures'] ?? false), $by);
            }

            if ($dispatch->document) {
                $how = $method->label().($emailNow ? ' to '.$dispatch->addressee_email.($dispatch->cc_emails ? ' (copy to '.implode(', ', $dispatch->cc_emails).')' : '').' from the e-Office' : '')
                    .($dispatch->courier_name ? ' ('.$dispatch->courier_name.($dispatch->tracking_number ? ', '.$dispatch->tracking_number : '').')' : '');
                $this->workflow->recordDispatched($dispatch->document, $by,
                    'Dispatched '.$dispatch->dispatched_at->format('j M Y').': '.$how.'. Register no. '.$dispatch->dispatch_number.'.',
                    array_filter([$dispatch->requester]));
                $this->replies->replyDispatched($dispatch->document, Carbon::parse($dispatch->dispatched_at), $by);
            }
        });
    }

    /**
     * Confirms delivery (or that it came back undelivered). Delivery needs
     * proof on record (acknowledged copy, courier proof of delivery…), unless
     * the e-Office emailed it.
     *
     * @param  UploadedFile[]  $proofs
     */
    public function confirm(Dispatch $dispatch, string $outcome, array $data, array $proofs, User $by): void
    {
        if ($dispatch->status !== DispatchStatus::Dispatched) {
            throw ValidationException::withMessages(['outcome' => 'Only a dispatched letter can be confirmed as delivered or returned.']);
        }
        $status = DispatchStatus::from($outcome);
        if ($status === DispatchStatus::Delivered && ! $proofs && ! $dispatch->emailed_by_system
            && ! $dispatch->attachments()->where('category', 'proof')->exists()) {
            throw ValidationException::withMessages(['proofs' => 'Upload the proof of delivery (acknowledged copy, courier receipt or email confirmation).']);
        }

        DB::transaction(function () use ($dispatch, $status, $data, $proofs, $by) {
            $dispatch->status = $status;
            $dispatch->received_by_name = $status === DispatchStatus::Delivered ? ($data['received_by_name'] ?? null) : null;
            $dispatch->delivered_at = Carbon::parse($data['delivered_at'] ?? now());
            if (! empty($data['notes'])) {
                $dispatch->notes = trim(($dispatch->notes ? $dispatch->notes."\n" : '').$data['notes']);
            }
            $dispatch->save();
            Attachments::storeMany($proofs, $dispatch, $by, 'proof');

            if ($status === DispatchStatus::Returned && $dispatch->requester && $dispatch->requester->is_active) {
                $dispatch->requester->notify(new OfficeNotice(
                    'Letter returned undelivered',
                    $dispatch->reference.' to '.$dispatch->addresseeLine().($data['notes'] ?? null ? ': '.$data['notes'] : ''),
                    'dispatch.show', ['dispatch' => $dispatch->id], $dispatch->dispatch_number,
                ));
            }
        });
    }
}
