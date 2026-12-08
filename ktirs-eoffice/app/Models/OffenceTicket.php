<?php

namespace App\Models;

use App\Casts\RoadListCast;
use App\Enums\OffenceStatus;
use App\Models\Concerns\StoresPlainDates;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A road offence booked by enforcement, and its fine. */
class OffenceTicket extends Model
{
    use StoresPlainDates;

    protected $table = 'road_offences';

    protected array $plainDates = ['offence_on', 'paid_on', 'released_on'];

    protected $fillable = [
        'number', 'offence_on', 'location', 'revenue_centre_id', 'plate_number', 'vehicle_id', 'offender_name', 'offender_phone',
        'offence', 'fine', 'impounded', 'note', 'officer_id',
    ];

    protected function casts(): array
    {
        return [
            'offence' => RoadListCast::class.':offence', 'status' => OffenceStatus::class, 'fine' => 'decimal:2', 'impounded' => 'boolean',
            'offence_on' => 'date', 'paid_on' => 'date', 'released_on' => 'date',
        ];
    }

    public function office(): BelongsTo
    {
        return $this->belongsTo(RevenueCentre::class, 'revenue_centre_id');
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function officer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'officer_id');
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    public function isHeld(): bool
    {
        return $this->impounded && ! $this->released_on;
    }
}
