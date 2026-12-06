<?php

namespace App\Services;

use App\Enums\Rank;
use App\Models\Directorate;
use App\Models\Document;
use App\Models\User;
use App\Support\Roles;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Who a user may send a document to, and who the system suggests next.
 * Rules come from config('eoffice.routing'); returning a document to someone
 * already in its trail is always allowed.
 */
class Routing
{
    /** Query of active users $sender may send to (excluding themselves). */
    public function permittedQuery(User $sender): Builder
    {
        $rules = config('eoffice.routing');
        $query = User::query()->active()->whereKeyNot($sender->id);

        if (($rules['executives_to_anyone'] ?? false) && $sender->isExecutive()) {
            return $query;
        }

        $headIds = ($rules['directorate_heads'] ?? false)
            ? Directorate::active()->whereNotNull('head_user_id')->pluck('head_user_id')->all()
            : [];

        return $query->where(function (Builder $q) use ($sender, $rules, $headIds) {
            $q->whereRaw('1 = 0');

            if (($rules['same_directorate'] ?? false) && $sender->directorate_id) {
                $q->orWhere('directorate_id', $sender->directorate_id);
            }
            if ($headIds) {
                $q->orWhereIn('id', $headIds);
            }
            if ($rules['hr'] ?? false) {
                $q->orWhereHas('roles', fn ($r) => $r->where('name', Roles::HR));
            }
            if ($rules['higher_ranks'] ?? false) {
                $higher = array_map(fn (Rank $r) => $r->value, array_filter(Rank::cases(), fn (Rank $r) => $r->isAbove($sender->rank)));
                if ($higher) {
                    $q->orWhereIn('rank', $higher);
                }
            }
        });
    }

    /**
     * Recipients $sender may choose for this document: the permitted list plus
     * anyone already in the document's trail (for returns).
     *
     * @return Collection<int, User>
     */
    public function recipientsFor(User $sender, ?Document $document = null): Collection
    {
        $users = $this->permittedQuery($sender)->with('directorate')->get();

        if ($document && $document->exists) {
            $trail = User::active()->whereIn('id', $document->trailUserIds())->whereKeyNot($sender->id)->with('directorate')->get();
            $users = $users->merge($trail);
        }

        return $users->unique('id')
            ->sortBy([fn ($a, $b) => $a->rank->level() <=> $b->rank->level(), fn ($a, $b) => strcmp($a->name, $b->name)])
            ->values();
    }

    public function canSendTo(User $sender, User $recipient, ?Document $document = null): bool
    {
        if (! $recipient->is_active || $recipient->is($sender)) {
            return false;
        }
        if ($document && $document->exists && $document->trailUserIds()->contains($recipient->id)) {
            return true;
        }

        return $this->permittedQuery($sender)->whereKey($recipient->id)->exists();
    }

    /**
     * Suggested next recipient: the next person in the planned "through" chain,
     * otherwise the next one up: desk head → Area Revenue Controller or Head of Unit →
     * Director → ED → EC (Directors of the EC's own units report to the EC).
     */
    public function suggestedNext(User $holder, ?Document $document = null): ?User
    {
        if ($document && $document->exists) {
            $route = $document->plannedRoute()->pluck('id')->all();
            if ($route) {
                $position = array_search($holder->id, $route, true);
                if ($position !== false && $position === count($route) - 1) {
                    return null; // the addressee has it: no automatic suggestion
                }
                // Next planned person who has not yet received it
                $received = $document->movements->filter(fn ($m) => $m->action->transfersHolder())->pluck('to_user_id')->all();
                $start = $position === false ? 0 : $position + 1;
                foreach (array_slice($route, $start) as $id) {
                    if ($id !== $holder->id && ! in_array($id, $received, true) && ($next = User::active()->find($id))) {
                        return $next;
                    }
                }
            }
        }

        $holder->loadMissing('directorate', 'department');

        $candidate = match ($holder->rank) {
            Rank::Staff, Rank::HeadOfDepartment => $this->unitHead($holder) ?? $this->above($holder, true),
            Rank::Director => $this->above($holder, false),
            Rank::ExecutiveDirector => User::active()->ofRank(Rank::ExecutiveChairman)->first(),
            Rank::ExecutiveChairman => null,
        };

        return $candidate && $candidate->is_active && ! $candidate->is($holder) ? $candidate : null;
    }

    /**
     * Above a unit: its Director (if asked and in post), then the ED of its
     * Directorate; units of the EC's office, and people outside any, go to the EC.
     */
    private function above(User $holder, bool $includeDirector): ?User
    {
        $dept = $holder->directorate;
        $director = $dept?->head;
        if ($includeDirector && $director && $director->is_active && ! $director->is($holder)) {
            return $director;
        }
        if ($dept?->supervisingEd?->is_active) {
            return $dept->supervisingEd;
        }
        if (! $dept || $dept->reportsToEc()) {
            return User::active()->ofRank(Rank::ExecutiveChairman)->first();
        }

        return User::active()->ofRank(Rank::ExecutiveDirector)->orderBy('id')->first();
    }

    /** The nearest head above $user in their unit: desk head, then the Area Revenue Controller. */
    private function unitHead(User $user): ?User
    {
        for ($unit = $user->department, $hops = 0; $unit && $hops < 5; $unit = $unit->parent, $hops++) {
            $head = $unit->head;
            if ($head && $head->is_active && ! $head->is($user)) {
                return $head;
            }
        }

        return null;
    }
}
