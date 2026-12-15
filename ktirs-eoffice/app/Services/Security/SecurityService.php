<?php

namespace App\Services\Security;

use App\Enums\GatePassStatus;
use App\Enums\IncidentStatus;
use App\Models\GateEntry;
use App\Models\GatePass;
use App\Models\KeyIssue;
use App\Models\SecurityIncident;
use App\Models\SecurityKey;
use App\Models\Setting;
use App\Models\User;
use App\Services\Concerns\KeepsUnitTrail;
use App\Support\Attachments;
use App\Support\HrAccess;
use App\Support\ReferenceNumber;
use App\Support\SecurityAccess;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Security's work: the gate log, gate passes, incident reports and the keys register. */
class SecurityService
{
    use KeepsUnitTrail;

    protected function logName(): string
    {
        return 'security';
    }

    // ---------------------------------------------------------------- gate log

    public function signIn(array $data, User $by): GateEntry
    {
        if (! in_array($data['gate'] ?? null, SecurityAccess::gates(), true)) {
            throw ValidationException::withMessages(['gate' => 'Choose one of the gates in Settings.']);
        }
        if (! empty($data['plate_number'])) {
            $data['plate_number'] = strtoupper(preg_replace('/\s+/', ' ', trim($data['plate_number'])));
        }
        $entry = new GateEntry($data + ['in_at' => now()]);
        $entry->logged_by = $by->id;
        $entry->save();

        return $entry;
    }

    public function signOut(GateEntry $entry, ?string $note, User $by): void
    {
        if ($entry->out_at) {
            throw ValidationException::withMessages(['note' => 'Already signed out.']);
        }
        $entry->forceFill(['out_at' => now(), 'logged_out_by' => $by->id, 'note' => Str::limit(trim(($entry->note ? $entry->note.' ' : '').($note ?? '')), 495) ?: null])->save();
    }

    // ---------------------------------------------------------------- gate passes

    public function requestPass(array $data, User $by): GatePass
    {
        $approver = SecurityAccess::passApproverFor($by);
        if (! $approver) {
            throw ValidationException::withMessages(['items' => 'Nobody is recorded to approve your gate pass. Ask the administrator.']);
        }
        $pass = DB::transaction(function () use ($data, $by, $approver) {
            $pass = new GatePass($data);
            if (! $pass->returnable) {
                $pass->expected_return_on = null;
            }
            $pass->number = ReferenceNumber::security('GP');
            $pass->requested_by = $by->id;
            $pass->directorate_id = $by->directorate_id;
            $pass->approver_id = $approver->id;
            $pass->status = GatePassStatus::Requested;
            $pass->save();
            $this->event($pass, $by, 'Asked for; sent to '.$approver->name.' for approval.');

            return $pass;
        });
        $this->tell([$approver], $by, 'Gate pass to approve', "{$by->name}: {$pass->reason->label()}. ".Str::limit($pass->items, 120),
            'security.passes.show', ['pass' => $pass->id], $pass->number);

        return $pass;
    }

    public function decidePass(GatePass $pass, bool $approve, ?string $note, User $by): void
    {
        if (! SecurityAccess::canDecidePass($by, $pass)) {
            throw ValidationException::withMessages(['decision' => 'This gate pass is not waiting for your approval.']);
        }
        if (! $approve && blank($note)) {
            throw ValidationException::withMessages(['note' => 'Say why it is not approved.']);
        }
        $pass->forceFill(['status' => $approve ? GatePassStatus::Approved : GatePassStatus::Declined, 'decided_at' => now(), 'decision_note' => $note])->save();
        $this->event($pass, $by, ($approve ? 'Approved' : 'Not approved').($note ? ': '.$note : '.'));
        $this->log($pass, $by, $approve ? 'approved' : 'declined', ($approve ? 'Approved' : 'Declined').' gate pass '.$pass->number);
        $this->tell([$pass->requester], $by, $approve ? 'Gate pass approved' : 'Gate pass not approved',
            $approve ? "Show {$pass->number} to Security at the gate." : (string) $note, 'security.passes.show', ['pass' => $pass->id], $pass->number);
    }

    public function cancelPass(GatePass $pass, User $by): void
    {
        if (! in_array($pass->status, [GatePassStatus::Requested, GatePassStatus::Approved], true)) {
            throw ValidationException::withMessages(['pass' => 'Only a pass that has not been used can be cancelled.']);
        }
        $pass->forceFill(['status' => GatePassStatus::Cancelled])->save();
        $this->event($pass, $by, 'Cancelled.');
    }

    /** Security lets the property out at the gate. */
    public function passOut(GatePass $pass, ?string $note, User $by): void
    {
        if ($pass->status !== GatePassStatus::Approved) {
            throw ValidationException::withMessages(['pass' => 'Only an approved pass lets property out.']);
        }
        $pass->forceFill(['status' => $pass->returnable ? GatePassStatus::Out : GatePassStatus::Closed, 'out_at' => now(), 'out_by' => $by->id])->save();
        $this->event($pass, $by, 'Checked out at the gate'.($note ? ': '.$note : '.'));
        $this->tell([$pass->requester], $by, 'Property out on your gate pass', 'Checked out at the gate'.($pass->returnable && $pass->expected_return_on ? '; due back '.$pass->expected_return_on->format('j M Y').'.' : '.'),
            'security.passes.show', ['pass' => $pass->id], $pass->number);
    }

    public function passReturned(GatePass $pass, ?string $note, User $by): void
    {
        if ($pass->status !== GatePassStatus::Out) {
            throw ValidationException::withMessages(['return_note' => 'Nothing is out on this pass.']);
        }
        $pass->forceFill(['status' => GatePassStatus::Returned, 'returned_at' => now(), 'returned_by' => $by->id, 'return_note' => $note])->save();
        $this->event($pass, $by, 'Brought back in'.($note ? ': '.$note : '.'));
    }

    // ---------------------------------------------------------------- incidents

    /** @param UploadedFile[] $files */
    public function report(array $data, array $files, User $by): SecurityIncident
    {
        $incident = DB::transaction(function () use ($data, $files, $by) {
            $i = new SecurityIncident($data);
            $i->number = ReferenceNumber::security('INC');
            $i->reported_by = $by->id;
            $i->status = IncidentStatus::Reported;
            $i->save();
            Attachments::storeMany($files, $i, $by, 'evidence');
            $this->event($i, $by, 'Reported ('.mb_strtolower($i->severity->label()).').');

            return $i;
        });
        $this->log($incident, $by, 'reported', 'Reported incident '.$incident->number);
        $to = SecurityAccess::officers();
        if ($incident->isSerious() && ($ec = HrAccess::chairman())) {
            $to->push($ec);
        }
        $this->tell($to, $by, ($incident->isSerious() ? strtoupper($incident->severity->label()).': ' : '').'Security incident reported',
            "{$incident->kind->label()} at {$incident->location}, {$incident->occurred_at->format('j M Y, H:i')}.", 'security.incidents.show', ['incident' => $incident->id], $incident->number,
            sms: $incident->isSerious());

        return $incident;
    }

    public function assign(SecurityIncident $incident, User $officer, User $by): void
    {
        if ($incident->status === IncidentStatus::Closed) {
            throw ValidationException::withMessages(['assigned_to' => 'This incident is closed. Reopen it first.']);
        }
        if (! SecurityAccess::isOfficer($officer)) {
            throw ValidationException::withMessages(['assigned_to' => 'Choose an officer of Security.']);
        }
        $incident->forceFill(['assigned_to' => $officer->id, 'status' => IncidentStatus::Investigating])->save();
        $this->event($incident, $by, 'Investigation by '.$officer->name.'.');
        $this->tell([$officer], $by, 'Incident for you to investigate', "{$incident->kind->label()} at {$incident->location}.",
            'security.incidents.show', ['incident' => $incident->id], $incident->number);
    }

    public function police(SecurityIncident $incident, array $data, User $by): void
    {
        $incident->forceFill([
            'police_informed' => (bool) ($data['police_informed'] ?? false),
            'police_station' => $data['police_station'] ?? null, 'police_reference' => $data['police_reference'] ?? null,
        ])->save();
        $this->event($incident, $by, $incident->police_informed
            ? 'Police informed'.($incident->police_station ? ' ('.$incident->police_station.')' : '').($incident->police_reference ? ', reference '.$incident->police_reference : '').'.'
            : 'Police not involved.');
    }

    public function close(SecurityIncident $incident, string $findings, string $action, User $by): void
    {
        if ($incident->status === IncidentStatus::Closed) {
            throw ValidationException::withMessages(['findings' => 'Already closed.']);
        }
        $incident->forceFill(['status' => IncidentStatus::Closed, 'findings' => $findings, 'action_taken' => $action,
            'closed_at' => now(), 'closed_by' => $by->id])->save();
        $this->event($incident, $by, 'Closed.');
        $this->log($incident, $by, 'closed', 'Closed incident '.$incident->number);
        $this->tell([$incident->reporter], $by, 'The incident you reported is closed', $action, 'security.incidents.show', ['incident' => $incident->id], $incident->number);
    }

    public function reopen(SecurityIncident $incident, string $note, User $by): void
    {
        if ($incident->status !== IncidentStatus::Closed) {
            throw ValidationException::withMessages(['note' => 'This incident is not closed.']);
        }
        $incident->forceFill(['status' => $incident->assigned_to ? IncidentStatus::Investigating : IncidentStatus::Reported, 'closed_at' => null, 'closed_by' => null])->save();
        $this->event($incident, $by, 'Reopened: '.$note);
    }

    // ---------------------------------------------------------------- keys

    public function saveKey(?SecurityKey $key, array $data): SecurityKey
    {
        $key ??= new SecurityKey;
        $key->fill($data)->save();

        return $key;
    }

    /** The time a key handed out now is due back: today at the set time, or tomorrow if that has passed. */
    public static function defaultDueBack(): Carbon
    {
        [$h, $m] = array_map('intval', explode(':', (string) Setting::get('key_return_time', '18:00')) + [1 => 0]);
        $due = today()->setTime($h, $m);

        return $due->isPast() ? $due->addDay() : $due;
    }

    public function issueKey(SecurityKey $key, User $holder, ?Carbon $dueBack, ?string $note, User $by): KeyIssue
    {
        return DB::transaction(function () use ($key, $holder, $dueBack, $note, $by) {
            $key = SecurityKey::whereKey($key->id)->lockForUpdate()->firstOrFail();
            $problem = match (true) {
                ! $key->is_active => 'This key is no longer in use.',
                $key->lost_at !== null => 'This key is recorded as lost.',
                $key->currentIssue()->exists() => 'This key is out with '.$key->currentIssue?->holder?->name.'. Record its return first.',
                default => null,
            };
            if ($problem) {
                throw ValidationException::withMessages(['issued_to' => $problem]);
            }

            return $key->issues()->create(['issued_to' => $holder->id, 'issued_by' => $by->id, 'issued_at' => now(),
                'due_back_at' => $dueBack ?? self::defaultDueBack(), 'note' => $note]);
        });
    }

    public function returnKey(KeyIssue $issue, User $by): void
    {
        if ($issue->returned_at || $issue->lost) {
            throw ValidationException::withMessages(['issue' => 'This key is not out.']);
        }
        $issue->forceFill(['returned_at' => now(), 'received_by' => $by->id])->save();
    }

    public function keyLost(KeyIssue $issue, string $note, User $by): void
    {
        if ($issue->returned_at || $issue->lost) {
            throw ValidationException::withMessages(['note' => 'This key is not out.']);
        }
        DB::transaction(function () use ($issue, $note, $by) {
            $issue->forceFill(['lost' => true, 'note' => Str::limit(trim(($issue->note ? $issue->note.' ' : '').'Lost: '.$note), 295), 'received_by' => $by->id])->save();
            $issue->key->forceFill(['lost_at' => now(), 'notes' => Str::limit(trim(($issue->key->notes ? $issue->key->notes.' ' : '').'Lost '.now()->format('j M Y').' by '.$issue->holder?->name.'.'), 495)])->save();
        });
        $this->tell(array_filter([SecurityAccess::head()]), $by, 'Key reported lost', "{$issue->key->tag} ({$issue->key->label}), last held by {$issue->holder?->name}: {$note}",
            'security.keys.index', [], null);
    }

    /** Puts a lost key back in use (found, or the lock changed and a new key cut). */
    public function keyFound(SecurityKey $key): void
    {
        $key->forceFill(['lost_at' => null])->save();
    }
}
