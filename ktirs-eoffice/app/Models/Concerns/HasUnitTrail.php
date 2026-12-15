<?php

namespace App\Models\Concerns;

use App\Models\Attachment;
use App\Models\UnitEvent;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** The trail and the attachments of a Public Relations or Security record. */
trait HasUnitTrail
{
    public function events(): MorphMany
    {
        return $this->morphMany(UnitEvent::class, 'subject')->orderBy('id');
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }
}
