<?php

namespace App\Models;

use App\Casts\RoadListCast;
use App\Enums\RoadPaperKind;
use App\Enums\VehicleStatus;
use App\Models\Concerns\StoresPlainDates;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** A vehicle on the road taxes register, by plate number. */
class Vehicle extends Model
{
    use StoresPlainDates;

    protected array $plainDates = ['registered_on'];

    protected $fillable = [
        'plate_number', 'vehicle_type', 'make', 'model', 'colour', 'year', 'chassis_number', 'engine_number',
        'owner_name', 'owner_phone', 'owner_address', 'owner_tin', 'revenue_centre_id', 'registered_on', 'status', 'note',
    ];

    protected function casts(): array
    {
        return ['vehicle_type' => RoadListCast::class.':vehicle_type', 'status' => VehicleStatus::class, 'registered_on' => 'date', 'year' => 'integer'];
    }

    public function office(): BelongsTo
    {
        return $this->belongsTo(RevenueCentre::class, 'revenue_centre_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function papers(): HasMany
    {
        return $this->hasMany(RoadPaper::class)->orderByDesc('issued_on')->orderByDesc('id');
    }

    public function plate(): HasOne
    {
        return $this->hasOne(Plate::class);
    }

    public function offences(): HasMany
    {
        return $this->hasMany(OffenceTicket::class)->orderByDesc('offence_on');
    }

    public function description(): string
    {
        return trim(implode(' ', array_filter([$this->colour, $this->make, $this->model, $this->year ? '('.$this->year.')' : null]))) ?: $this->vehicle_type->label();
    }

    /** The newest standing paper of a kind. */
    public function latestPaper(RoadListItem|RoadPaperKind|string $kind): ?RoadPaper
    {
        return $this->papers->first(fn (RoadPaper $p) => $p->kind?->is($kind) && ! $p->cancelled_at);
    }

    /** valid, expiring (within the notice days set), expired or none. */
    public function paperState(RoadListItem|RoadPaperKind|string $kind): string
    {
        $paper = $this->latestPaper($kind);
        if (! $paper || ! $paper->expires_on) {
            return 'none';
        }

        return $paper->expires_on->lt(today()) ? 'expired' : ($paper->expires_on->lte(today()->addDays((int) Setting::get('roadtax_expiry_notice_days', 30))) ? 'expiring' : 'valid');
    }

    public static function stateLabel(string $state): string
    {
        return ['valid' => 'Valid', 'expiring' => 'Expiring soon', 'expired' => 'Expired', 'none' => 'None on record'][$state] ?? $state;
    }

    public static function stateClasses(string $state): string
    {
        return ['valid' => 'bg-brand-100 text-brand-800', 'expiring' => 'bg-gold-100 text-gold-900', 'expired' => 'bg-red-100 text-red-800', 'none' => 'bg-gray-100 text-gray-700'][$state] ?? '';
    }

    public static function normalisePlate(string $plate): string
    {
        return strtoupper(preg_replace('/[^A-Z0-9]/i', '', $plate));
    }
}
