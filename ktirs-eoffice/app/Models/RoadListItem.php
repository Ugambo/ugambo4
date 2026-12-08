<?php

namespace App\Models;

use App\Enums\PlateCategory;
use BackedEnum;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * One entry of a road taxes list, kept by Road Taxes managers (Road taxes → Lists): a kind of paper or
 * permit, an offence, or a kind of vehicle. Papers, tickets, vehicles and fees store its code; the
 * RoadListCast turns that code back into the entry, so `$paper->kind->label()` reads the current name.
 * Built-in entries (those the e-Office started with) can be renamed or switched off, never removed.
 */
class RoadListItem extends Model
{
    use LogsActivity;

    public const PAPER = 'paper';

    public const OFFENCE = 'offence';

    public const VEHICLE_TYPE = 'vehicle_type';

    public const LISTS = [self::PAPER => 'Papers and permits', self::OFFENCE => 'Offences', self::VEHICLE_TYPE => 'Kinds of vehicle'];

    protected $fillable = ['list', 'code', 'label', 'short_code', 'for_person', 'has_expiry', 'plate_category', 'is_active', 'sort_order'];

    /** @var array<string, Collection<string, self>> loaded once per request */
    private static array $loaded = [];

    protected function casts(): array
    {
        return ['for_person' => 'boolean', 'has_expiry' => 'boolean', 'is_builtin' => 'boolean', 'is_active' => 'boolean', 'sort_order' => 'integer'];
    }

    protected static function booted(): void
    {
        static::saved(fn () => self::$loaded = []);
        static::deleted(fn () => self::$loaded = []);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['list', 'code', 'label', 'short_code', 'for_person', 'has_expiry', 'plate_category', 'is_active'])
            ->logOnlyDirty()->useLogName('road_taxes');
    }

    // ---- Reading the lists --------------------------------------------------------------------

    /** Every entry of a list (switched-off ones too), in order, keyed by code. @return Collection<string, self> */
    public static function entries(string $list): Collection
    {
        return self::$loaded[$list] ??= self::where('list', $list)->orderBy('sort_order')->orderBy('label')->get()->keyBy('code');
    }

    /** The entry with that code; one no longer in the list still shows a readable name. */
    public static function entry(string $list, self|BackedEnum|string|null $code): ?self
    {
        if ($code === null || $code === '') {
            return null;
        }
        if ($code instanceof self) {
            return $code;
        }
        $code = $code instanceof BackedEnum ? (string) $code->value : $code;

        return self::entries($list)->get($code) ?? tap(new self(['list' => $list, 'code' => $code, 'label' => Str::headline($code), 'is_active' => false]), fn ($e) => $e->exists = false);
    }

    public static function paper(self|BackedEnum|string $code): self
    {
        return self::entry(self::PAPER, $code);
    }

    public static function offence(self|BackedEnum|string $code): self
    {
        return self::entry(self::OFFENCE, $code);
    }

    public static function vehicleType(self|BackedEnum|string|null $code): ?self
    {
        return self::entry(self::VEHICLE_TYPE, $code);
    }

    /** Choices for a form: active entries, plus $keep (the record's current value) if switched off. @return array<string, string> */
    public static function options(string $list, self|BackedEnum|string|null $keep = null): array
    {
        $keep = $keep instanceof self ? $keep->code : ($keep instanceof BackedEnum ? $keep->value : $keep);

        return self::entries($list)->filter(fn (self $e) => $e->is_active || $e->code === $keep)->map(fn (self $e) => $e->label)->all();
    }

    /** Codes accepted when filtering lists (every entry, switched off or not). @return string[] */
    public static function codes(string $list): array
    {
        return self::entries($list)->keys()->map(fn ($c) => (string) $c)->all();
    }

    // ---- What an entry is -----------------------------------------------------------------------

    /** The code, as the enums' ->value was used. */
    protected function value(): Attribute
    {
        return Attribute::get(fn () => $this->code);
    }

    public function label(): string
    {
        return (string) $this->label;
    }

    /** Whether this is the entry for a built-in code (e.g. RoadPaperKind::Registration). */
    public function is(mixed $other): bool
    {
        if ($other instanceof self) {
            return $other->list === $this->list && $other->code === $this->code;
        }

        return ($other instanceof BackedEnum ? (string) $other->value : $other) === $this->code;
    }

    /** Papers: the short code in paper numbers, e.g. KTIRS/RTD/VL/2027/0001. */
    public function shortCode(): string
    {
        return strtoupper($this->short_code ?: substr(preg_replace('/[^A-Za-z0-9]/', '', $this->code), 0, 4));
    }

    /** Papers issued to a person, not for a vehicle. */
    public function forPerson(): bool
    {
        return (bool) $this->for_person;
    }

    /** Papers that run out and are renewed. */
    public function expires(): bool
    {
        return (bool) $this->has_expiry;
    }

    /** Offences: the line in the fee schedule for the fine. */
    public function feeItem(): string
    {
        return 'offence_'.$this->code;
    }

    /** Kinds of vehicle: the plate category normally taken. */
    public function plateCategory(): PlateCategory
    {
        return PlateCategory::tryFrom((string) $this->plate_category) ?? PlateCategory::Private;
    }

    /** A code for a new entry, from its name: "Tinted glass permit" → "tinted_glass_permit". */
    public static function codeFor(string $list, string $label): string
    {
        $base = Str::limit(Str::snake(preg_replace('/[^A-Za-z0-9 ]/', ' ', $label)), 36, '') ?: 'entry';
        $base = trim(preg_replace('/_+/', '_', $base), '_');
        $code = $base;
        for ($i = 2; self::where('list', $list)->where('code', $code)->exists(); $i++) {
            $code = $base.'_'.$i;
        }

        return $code;
    }
}
