<?php

namespace App\Models;

use App\Enums\OutreachKind;
use App\Models\Concerns\StoresPlainDates;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A taxpayer education or outreach activity: a workshop, a radio programme, a market visit… */
class OutreachEvent extends Model
{
    use StoresPlainDates;

    protected array $plainDates = ['held_on'];

    protected $fillable = ['title', 'kind', 'held_on', 'place', 'audience', 'attendance', 'revenue_centre_id', 'notes', 'created_by'];

    protected function casts(): array
    {
        return ['held_on' => 'date', 'kind' => OutreachKind::class, 'attendance' => 'integer'];
    }

    public function office(): BelongsTo
    {
        return $this->belongsTo(RevenueCentre::class, 'revenue_centre_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function officeName(): string
    {
        return $this->office?->name ?? 'Taxpayer Service (HQ)';
    }
}
