<?php

namespace App\Models;

use App\Enums\FileCategory;
use App\Enums\RetentionAction;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/** How long a closed file of one category is kept, and what happens then. */
class RetentionRule extends Model
{
    use LogsActivity;

    protected $fillable = ['category', 'retain_years', 'action', 'notes'];

    protected function casts(): array
    {
        return ['category' => FileCategory::class, 'action' => RetentionAction::class, 'retain_years' => 'integer'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('records')
            ->logOnly(['category', 'retain_years', 'action', 'notes'])->logOnlyDirty()->dontSubmitEmptyLogs();
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /** The rule for a category: the saved one, or the default from config/eoffice.php. */
    public static function for(FileCategory $category): self
    {
        $saved = self::where('category', $category->value)->first();
        if ($saved) {
            return $saved;
        }
        $default = config('eoffice.retention_defaults.'.$category->value, [7, 'review', null]);

        return new self(['category' => $category, 'retain_years' => $default[0], 'action' => $default[1], 'notes' => $default[2] ?? null]);
    }

    /** One rule per category, saved or default, in category order. @return \Illuminate\Support\Collection<int,self> */
    public static function effective()
    {
        $saved = self::with('editor')->get()->keyBy(fn (self $r) => $r->category->value);

        return collect(FileCategory::cases())->map(fn (FileCategory $c) => $saved[$c->value] ?? self::for($c));
    }
}
