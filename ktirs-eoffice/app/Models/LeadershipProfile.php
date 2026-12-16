<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * A leadership profile on the public landing page: the Governor, the Executive Chairman, and one
 * Executive Director per directorate. Entered under Admin → Leadership; shown only when published.
 */
class LeadershipProfile extends Model
{
    use LogsActivity;

    public const GOVERNOR = 'governor';

    public const CHAIRMAN = 'chairman';

    protected $fillable = ['slot', 'executive_directorate_id', 'full_name', 'title', 'short_profile', 'message', 'photo_path', 'is_published', 'updated_by'];

    protected function casts(): array
    {
        return ['is_published' => 'boolean'];
    }

    public function executiveDirectorate(): BelongsTo
    {
        return $this->belongsTo(ExecutiveDirectorate::class);
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public static function edSlot(ExecutiveDirectorate $ed): string
    {
        return 'ed-'.$ed->id;
    }

    /** The default title for a slot, used until the administrator enters one. */
    public function defaultTitle(): string
    {
        return match (true) {
            $this->slot === self::GOVERNOR => 'Executive Governor of '.str_replace(' Government', '', (string) Setting::get('state_name')),
            $this->slot === self::CHAIRMAN => 'Executive Chairman',
            default => 'Executive Director, '.str_replace(' Directorate', '', (string) $this->executiveDirectorate?->name),
        };
    }

    public function displayTitle(): string
    {
        return $this->title ?: $this->defaultTitle();
    }

    /** Every slot, saved or not yet: the Governor, the Chairman, then one per active executive directorate. */
    public static function slots(): Collection
    {
        $saved = self::with('executiveDirectorate')->get()->keyBy('slot');
        $slots = collect([
            $saved[self::GOVERNOR] ?? new self(['slot' => self::GOVERNOR]),
            $saved[self::CHAIRMAN] ?? new self(['slot' => self::CHAIRMAN]),
        ]);
        foreach (ExecutiveDirectorate::active()->ordered()->get() as $ed) {
            $profile = $saved[self::edSlot($ed)] ?? new self(['slot' => self::edSlot($ed), 'executive_directorate_id' => $ed->id]);
            $profile->setRelation('executiveDirectorate', $ed);
            $slots->push($profile);
        }

        return $slots;
    }

    /** The slot names an administrator may edit. */
    public static function validSlot(string $slot): bool
    {
        if (in_array($slot, [self::GOVERNOR, self::CHAIRMAN], true)) {
            return true;
        }

        return preg_match('/^ed-(\d+)$/', $slot, $m) === 1 && ExecutiveDirectorate::whereKey((int) $m[1])->exists();
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('admin')
            ->logOnly(['slot', 'full_name', 'title', 'short_profile', 'message', 'is_published'])->logOnlyDirty()->dontSubmitEmptyLogs();
    }
}
