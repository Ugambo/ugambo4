<?php

namespace App\Services\TaxpayerServices;

use App\Enums\CaseStatus;
use App\Enums\ServiceCategory;
use App\Models\ServiceCase;
use App\Models\Setting;
use App\Models\Taxpayer;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Support\ReferenceNumber;
use App\Support\TaxpayerServiceAccess;
use App\Support\WorkingDays;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * The service desk: a case is opened at an office (or the desk at headquarters), answered at the
 * counter or assigned to an officer, or referred to anyone in the Service who can answer it; notes
 * and what the taxpayer was told are kept on it; whoever has it resolves it; the desk closes it with
 * the taxpayer's rating. Complaints are made known to the managers when received.
 */
class CaseService
{
    public function open(array $data, User $by): ServiceCase
    {
        $office = ($data['revenue_centre_id'] ?? null) ? (int) $data['revenue_centre_id'] : null;
        if (! TaxpayerServiceAccess::canWorkAt($by, $office)) {
            throw new AuthorizationException('You do not work on the taxpayer service desk at this office.');
        }
        $received = CarbonImmutable::parse($data['received_at'] ?? now());
        if ($received->isAfter(now()->addMinutes(5))) {
            throw ValidationException::withMessages(['received_at' => 'The time cannot be in the future.']);
        }
        $category = ServiceCategory::from($data['category']);
        $tin = isset($data['tin']) && trim((string) $data['tin']) !== '' ? mb_strtoupper(trim($data['tin'])) : null;
        $taxpayer = $tin ? Taxpayer::where('tin', $tin)->first() : null;
        $assignee = ($data['assigned_to'] ?? null) ? User::active()->find($data['assigned_to']) : $by;
        if (! $assignee) {
            throw ValidationException::withMessages(['assigned_to' => 'Choose an active member of staff.']);
        }
        $answered = ! empty($data['resolved_now']);
        if ($answered && trim((string) ($data['resolution'] ?? '')) === '') {
            throw ValidationException::withMessages(['resolution' => 'Say what the taxpayer was told.']);
        }

        $case = DB::transaction(function () use ($data, $by, $office, $received, $category, $tin, $taxpayer, $assignee, $answered) {
            $case = ServiceCase::create([
                'number' => ReferenceNumber::taxpayerService('CAS'), 'received_at' => $received, 'channel' => $data['channel'], 'category' => $category,
                'urgent' => ! empty($data['urgent']), 'taxpayer_id' => $taxpayer?->id, 'tin' => $tin,
                'contact_name' => $data['contact_name'] ?: ($taxpayer?->name ?? ''), 'contact_phone' => $data['contact_phone'] ?? $taxpayer?->phone,
                'contact_email' => $data['contact_email'] ?? null, 'revenue_centre_id' => $office, 'subject' => $data['subject'], 'details' => $data['details'],
                'status' => $answered ? CaseStatus::Resolved : CaseStatus::Open, 'assigned_to' => $assignee->id,
                'due_on' => self::dueFrom($received, $category, ! empty($data['urgent'])),
                'resolution' => $answered ? $data['resolution'] : null, 'resolved_at' => $answered ? now() : null, 'resolved_by' => $answered ? $by->id : null,
                'created_by' => $by->id,
            ]);
            if ($answered) {
                $this->note($case, $by, 'status', 'Answered at the desk: '.$data['resolution']);
            } elseif (! $assignee->is($by)) {
                $this->note($case, $by, 'assigned', 'Assigned to '.$assignee->name.'.');
            }

            return $case;
        });
        activity('taxpayer_service')->causedBy($by)->performedOn($case)->event('case_opened')
            ->log('Opened '.mb_strtolower($category->label()).' '.$case->number.' from '.$case->contact_name.($answered ? ' (answered at the desk)' : ''));

        if (! $assignee->is($by) && ! $answered) {
            $assignee->notify($this->notice($case, 'Taxpayer case assigned to you: '.$case->subject, 'From '.$case->contact_name.'. Due by '.$case->due_on->format('j M Y').'.'));
        }
        if ($category === ServiceCategory::Complaint) {
            Notification::send(TaxpayerServiceAccess::managers()->reject(fn ($u) => $u->is($by) || $u->is($assignee)), $this->notice(
                $case, 'Complaint received: '.$case->subject, $case->contact_name.' at '.$case->officeName().'. Due by '.$case->due_on->format('j M Y').'.',
            ));
        }

        return $case;
    }

    /** The deadline: urgent cases the next working day, complaints and others by the settings. */
    public static function dueFrom(CarbonImmutable $received, ServiceCategory $category, bool $urgent): CarbonImmutable
    {
        $days = $urgent ? 1 : ($category === ServiceCategory::Complaint ? (int) Setting::get('complaint_days', 3) : (int) Setting::get('service_case_days', 5));

        return CarbonImmutable::parse(WorkingDays::add($received, max(1, $days)));
    }

    /** Assign or refer the case to someone else, with a note of what they are asked to do. */
    public function assign(ServiceCase $case, User $to, string $note, User $by): void
    {
        $this->mustHandle($case, $by);
        $this->mustBeOpen($case, 'assigned_to');
        if (! $to->is_active) {
            throw ValidationException::withMessages(['assigned_to' => 'Choose an active member of staff.']);
        }
        if ($to->id === $case->assigned_to) {
            throw ValidationException::withMessages(['assigned_to' => 'The case is already with '.$to->name.'.']);
        }
        $case->forceFill(['assigned_to' => $to->id, 'status' => CaseStatus::InProgress])->save();
        $this->note($case, $by, 'assigned', 'Assigned to '.$to->name.': '.$note);
        activity('taxpayer_service')->causedBy($by)->performedOn($case)->event('case_assigned')->log('Assigned '.$case->number.' to '.$to->name);
        if (! $to->is($by)) {
            $to->notify($this->notice($case, 'Taxpayer case for you: '.$case->subject, $by->name.': '.$note.' Due by '.$case->due_on->format('j M Y').'.'));
        }
    }

    /** A note on the case, or (kind "reply") what the taxpayer was told. */
    public function addNote(ServiceCase $case, string $kind, string $body, User $by): void
    {
        $this->mustHandle($case, $by);
        $this->mustBeOpen($case, 'body');
        $this->note($case, $by, $kind === 'reply' ? 'reply' : 'note', $body);
        if ($case->status === CaseStatus::Open || ($kind === 'reply' && $case->status === CaseStatus::AwaitingTaxpayer)) {
            $case->forceFill(['status' => CaseStatus::InProgress])->save();
        }
    }

    /** Waiting for the taxpayer (documents, a visit, a call back): stays open and on the clock. */
    public function awaitTaxpayer(ServiceCase $case, string $note, User $by): void
    {
        $this->mustHandle($case, $by);
        $this->mustBeOpen($case, 'body');
        $case->forceFill(['status' => CaseStatus::AwaitingTaxpayer])->save();
        $this->note($case, $by, 'status', 'Waiting for the taxpayer: '.$note);
    }

    public function resolve(ServiceCase $case, string $resolution, User $by): void
    {
        $this->mustHandle($case, $by);
        $this->mustBeOpen($case, 'resolution');
        $case->forceFill(['status' => CaseStatus::Resolved, 'resolution' => $resolution, 'resolved_at' => now(), 'resolved_by' => $by->id])->save();
        $this->note($case, $by, 'status', 'Resolved: '.$resolution);
        activity('taxpayer_service')->causedBy($by)->performedOn($case)->event('case_resolved')->log('Resolved '.$case->number.($case->resolvedOnTime() ? '' : ' (after the due date)'));
        if (! $case->creator->is($by)) {
            $case->creator->notify($this->notice($case, 'Taxpayer case resolved: '.$case->number, 'Confirm with '.$case->contact_name.' and close it. '.$resolution));
        }
    }

    /** The desk closes a resolved case, with the taxpayer's rating (1–5) if they gave one. */
    public function close(ServiceCase $case, ?int $satisfaction, ?string $feedback, User $by): void
    {
        if (! TaxpayerServiceAccess::canWorkAt($by, $case->revenue_centre_id)) {
            throw new AuthorizationException('The service desk at the office closes the case.');
        }
        if ($case->status !== CaseStatus::Resolved) {
            throw ValidationException::withMessages(['satisfaction' => 'Only a resolved case is closed.']);
        }
        $case->forceFill(['status' => CaseStatus::Closed, 'closed_at' => now(), 'closed_by' => $by->id, 'satisfaction' => $satisfaction, 'feedback' => $feedback])->save();
        $this->note($case, $by, 'status', 'Closed'.($satisfaction ? ' · taxpayer\'s rating '.$satisfaction.'/5' : '').($feedback ? ': '.$feedback : '.'));
    }

    /** The taxpayer came back: the case opens again with a new deadline. */
    public function reopen(ServiceCase $case, string $reason, User $by): void
    {
        if (! TaxpayerServiceAccess::canWorkAt($by, $case->revenue_centre_id)) {
            throw new AuthorizationException('The service desk at the office, or a manager, reopens a case.');
        }
        if ($case->status->isOpen()) {
            throw ValidationException::withMessages(['reason' => 'The case is still open.']);
        }
        $case->forceFill([
            'status' => CaseStatus::InProgress, 'due_on' => self::dueFrom(CarbonImmutable::now(), $case->category, $case->urgent),
            'resolution' => null, 'resolved_at' => null, 'resolved_by' => null, 'closed_at' => null, 'closed_by' => null, 'satisfaction' => null, 'feedback' => null,
        ])->save();
        $this->note($case, $by, 'status', 'Reopened: '.$reason);
        activity('taxpayer_service')->causedBy($by)->performedOn($case)->event('case_reopened')->log('Reopened '.$case->number.': '.$reason);
        if ($case->assignee && ! $case->assignee->is($by)) {
            $case->assignee->notify($this->notice($case, 'Taxpayer case reopened: '.$case->number, $reason.' Due by '.$case->due_on->format('j M Y').'.'));
        }
    }

    private function note(ServiceCase $case, User $by, string $kind, string $body): void
    {
        $case->notes()->create(['user_id' => $by->id, 'kind' => $kind, 'body' => $body]);
    }

    private function notice(ServiceCase $case, string $headline, string $detail): OfficeNotice
    {
        return new OfficeNotice($headline, $detail, 'taxpayer-service.cases.show', [$case->id], 'Taxpayer Service');
    }

    private function mustHandle(ServiceCase $case, User $by): void
    {
        if (! TaxpayerServiceAccess::canHandle($by, $case)) {
            throw new AuthorizationException('This case is not with you.');
        }
    }

    private function mustBeOpen(ServiceCase $case, string $field): void
    {
        if (! $case->status->isOpen()) {
            throw ValidationException::withMessages([$field => 'This case is '.mb_strtolower($case->status->label()).'; reopen it first.']);
        }
    }
}
