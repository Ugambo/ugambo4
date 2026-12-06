<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * A unit below a Department (shown to users as a "Unit"): an HQ unit or
 * section, an Area Revenue Office, or a desk inside an Area Revenue Office
 * (parent_id). Its directorate_id is the Department it belongs to.
 */
class Department extends Model
{
    use HasFactory, LogsActivity, SoftDeletes;

    public const TYPES = ['unit' => 'Unit', 'area_office' => 'Area Revenue Office', 'desk' => 'Desk'];

    protected $fillable = ['directorate_id', 'parent_id', 'name', 'abbreviation', 'type', 'location', 'head_user_id', 'is_active'];

    protected $attributes = ['type' => 'unit'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function directorate(): BelongsTo
    {
        return $this->belongsTo(Directorate::class);
    }

    /** The Area Revenue Office a desk belongs to. */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('name');
    }

    public function isAreaOffice(): bool
    {
        return $this->type === 'area_office';
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? 'Unit';
    }

    /** What its head is called: Area Revenue Controller, Head of Unit, Desk head. */
    public function headTitle(): string
    {
        return match ($this->type) {
            'area_office' => 'Area Revenue Controller',
            'desk' => 'Desk head',
            default => 'Head of Unit',
        };
    }

    /** Units $user heads, with the desks inside any Area Revenue Office they head. @return int[] */
    public static function idsHeadedBy(User $user): array
    {
        $ids = static::where('head_user_id', $user->id)->pluck('id')->all();

        return $ids ? array_values(array_unique(array_merge($ids, static::whereIn('parent_id', $ids)->pluck('id')->all()))) : [];
    }

    public function head(): BelongsTo
    {
        return $this->belongsTo(User::class, 'head_user_id');
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty()->useLogName('admin');
    }
}
