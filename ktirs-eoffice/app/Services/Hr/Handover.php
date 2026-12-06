<?php

namespace App\Services\Hr;

use App\Models\Delegation;
use App\Models\Document;
use App\Models\User;
use App\Services\DocumentWorkflow;

/**
 * When an officer is posted out or leaves the service, the open items they hold
 * move to the person HR (or their Director) named, each with a recorded minute.
 * Their own past work stays visible to them; drafts stay theirs.
 */
class Handover
{
    public function __construct(private DocumentWorkflow $workflow) {}

    public function openItems(User $user): int
    {
        return Document::open()->where('current_holder_id', $user->id)->count();
    }

    /** @return int number of items moved */
    public function handOver(User $from, User $to, User $by, string $minute): int
    {
        if ($from->is($to) || ! $to->is_active) {
            return 0;
        }
        $count = 0;
        Document::open()->where('current_holder_id', $from->id)->orderBy('id')->each(function (Document $doc) use ($from, $to, $by, $minute, &$count) {
            $this->workflow->handOver($doc, $from, $by, $to, $minute);
            $count++;
        });

        return $count;
    }

    /** Ends delegations to and from the officer: they no longer hold that seat. */
    public function endDelegations(User $user): int
    {
        return Delegation::where('is_active', true)
            ->where(fn ($q) => $q->where('principal_id', $user->id)->orWhere('delegate_id', $user->id))
            ->update(['is_active' => false]);
    }
}
