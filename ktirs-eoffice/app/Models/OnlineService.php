<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/** A link to one of the Service's online portals, shown on the public landing page. */
class OnlineService extends Model
{
    use LogsActivity;

    /** Icons offered for a service (names of the icon component). */
    public const ICONS = [
        'building' => 'Building', 'document' => 'Document', 'shield' => 'Shield', 'check' => 'Tick', 'truck' => 'Vehicle',
        'user' => 'Person', 'cog' => 'Cog', 'squares' => 'Squares', 'globe' => 'Globe', 'banknotes' => 'Money',
        'id-card' => 'ID card', 'chart' => 'Chart', 'key' => 'Key', 'book' => 'Book',
    ];

    /** Keys the tax assistance answers know, with what they are for. */
    public const KEYS = [
        'revenue' => 'Revenue portal (TIN, payments, tax clearance)',
        'efiling' => 'Annual returns / e-filing',
        'verify' => 'Tax verification',
        'vcentral' => 'Vehicle services',
        'vself' => 'Vehicle self service',
        'itas' => 'ITAS',
        'itas_old' => 'ITAS (older address)',
        'cmr' => 'CMR',
    ];

    protected $fillable = ['key', 'name', 'url', 'description', 'icon', 'show_in_shortcuts', 'show_in_footer', 'is_active', 'sort_order'];

    protected function casts(): array
    {
        return ['show_in_shortcuts' => 'boolean', 'show_in_footer' => 'boolean', 'is_active' => 'boolean', 'sort_order' => 'integer'];
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeOrdered($query)
    {
        return $query->orderBy('sort_order')->orderBy('name');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('admin')
            ->logOnly(['key', 'name', 'url', 'description', 'icon', 'show_in_shortcuts', 'show_in_footer', 'is_active', 'sort_order'])
            ->logOnlyDirty()->dontSubmitEmptyLogs();
    }
}
