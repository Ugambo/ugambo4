<?php

namespace App\Models;

use App\Enums\EmploymentType;
use App\Enums\Rank;
use App\Enums\StaffStatus;
use App\Policies\StaffRecordPolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * The HR personnel record of one staff member. HR keeps it; the person's login
 * account (made by ICT) takes its name, rank, posting and active state from it.
 */
class StaffRecord extends Model
{
    use HasFactory, LogsActivity, SoftDeletes;

    /** Fields an HR officer edits directly (posting changes go through Posting). */
    public const EDITABLE = [
        'file_number', 'title', 'surname', 'first_name', 'other_names', 'gender', 'date_of_birth', 'marital_status', 'blood_group',
        'state_of_origin', 'lga', 'nationality', 'nin', 'phone', 'alt_phone', 'email', 'residential_address',
        'employment_type', 'cadre', 'grade_level', 'step', 'designation', 'rank',
        'date_of_first_appointment', 'date_of_present_appointment', 'date_of_confirmation',
        'pfa_name', 'rsa_pin', 'bank_name', 'bank_account_number',
    ];

    /** Personal details shown only to HR and to the person themselves. */
    public const SENSITIVE = [
        'date_of_birth', 'marital_status', 'nin', 'residential_address', 'alt_phone',
        'pfa_name', 'rsa_pin', 'bank_name', 'bank_account_number',
    ];

    protected $fillable = self::EDITABLE;

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
            'date_of_first_appointment' => 'date',
            'date_of_present_appointment' => 'date',
            'date_of_confirmation' => 'date',
            'date_posted_to_current' => 'date',
            'status_date' => 'date',
            'status' => StaffStatus::class,
            'employment_type' => EmploymentType::class,
            'rank' => Rank::class,
            'grade_level' => 'integer',
            'step' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saved(fn (StaffRecord $record) => $record->syncToUser());
    }

    public function getActivitylogOptions(): LogOptions
    {
        // Sensitive values are never written to the audit log, only the fact that they changed
        return LogOptions::defaults()->useLogName('hr')
            ->logOnly(array_values(array_diff(array_merge(self::EDITABLE, ['status', 'directorate_id', 'department_id', 'user_id']), self::SENSITIVE)))
            ->logOnlyDirty()->dontSubmitEmptyLogs();
    }

    // ---------------------------------------------------------------- relations

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function directorate(): BelongsTo
    {
        return $this->belongsTo(Directorate::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function nextOfKin(): HasMany
    {
        return $this->hasMany(StaffNextOfKin::class);
    }

    public function qualifications(): HasMany
    {
        return $this->hasMany(StaffQualification::class)->orderByDesc('year_obtained');
    }

    public function history(): HasMany
    {
        return $this->hasMany(StaffHistory::class)->orderByDesc('event_date')->orderByDesc('id');
    }

    public function postings(): HasMany
    {
        return $this->hasMany(Posting::class)->orderByDesc('effective_date')->orderByDesc('id');
    }

    public function leaveRecords(): HasMany
    {
        return $this->hasMany(LeaveRecord::class)->orderByDesc('start_date');
    }

    public function appraisals(): HasMany
    {
        return $this->hasMany(Appraisal::class);
    }

    public function attendanceDays(): HasMany
    {
        return $this->hasMany(AttendanceDay::class)->orderByDesc('work_date');
    }

    public function idCards(): HasMany
    {
        return $this->hasMany(IdCard::class)->orderByDesc('id');
    }

    public function confirmations(): HasMany
    {
        return $this->hasMany(Confirmation::class)->latest('id');
    }

    public function promotionCandidacies(): HasMany
    {
        return $this->hasMany(PromotionCandidate::class);
    }

    /** The personnel file: scanned letters, certificates and the like. */
    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable')->latest();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    // ---------------------------------------------------------------- scopes

    public function scopeInService(Builder $query): Builder
    {
        return $query->where('status', StaffStatus::Active->value);
    }

    /** Records $user may read (StaffRecordPolicy::view as a query). */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if (StaffRecordPolicy::seesWholeRoll($user)) {
            return $query;
        }
        $units = self::headedUnits($user);

        return $query->where(fn ($q) => $q->where('user_id', $user->id)
            ->orWhereIn('directorate_id', $units['directorates'] ?: [0])
            ->orWhereIn('department_id', $units['departments'] ?: [0]));
    }

    /**
     * Applies the nominal-roll filter form.
     *
     * @param  array<string,mixed>  $f
     */
    public function scopeFilter(Builder $query, array $f): Builder
    {
        $status = $f['status'] ?? 'active';

        return $query->search($f['q'] ?? null)
            ->when($status === 'left', fn ($q) => $q->whereNotIn('status', [StaffStatus::Active->value, StaffStatus::Suspended->value]))
            ->when($status && ! in_array($status, ['all', 'left'], true), fn ($q) => $q->where('status', $status))
            ->when($f['directorate'] ?? null, fn ($q, $d) => $d === 'none' ? $q->whereNull('directorate_id') : $q->where('directorate_id', $d))
            ->when($f['department'] ?? null, fn ($q, $d) => $q->where('department_id', $d))
            ->when($f['rank'] ?? null, fn ($q, $r) => $q->where('rank', $r))
            ->when($f['gender'] ?? null, fn ($q, $g) => $q->where('gender', $g))
            ->when($f['employment_type'] ?? null, fn ($q, $t) => $q->where('employment_type', $t))
            ->when($f['grade_from'] ?? null, fn ($q, $g) => $q->where('grade_level', '>=', $g))
            ->when($f['grade_to'] ?? null, fn ($q, $g) => $q->where('grade_level', '<=', $g))
            ->when(($f['account'] ?? null) === 'yes', fn ($q) => $q->whereNotNull('user_id'))
            ->when(($f['account'] ?? null) === 'no', fn ($q) => $q->whereNull('user_id'));
    }

    public function scopeRollOrder(Builder $query): Builder
    {
        return $query->orderByDesc('grade_level')->orderBy('surname')->orderBy('first_name');
    }

    /**
     * Units whose roll $user may read because they head them.
     *
     * @return array{directorates: int[], departments: int[]}
     */
    public static function headedUnits(User $user): array
    {
        return [
            'directorates' => Directorate::where('head_user_id', $user->id)->pluck('id')->map(fn ($id) => (int) $id)->all(),
            'departments' => Department::where('head_user_id', $user->id)->pluck('id')->map(fn ($id) => (int) $id)->all(),
        ];
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        if (! $term) {
            return $query;
        }

        return $query->where(fn ($q) => $q->where('surname', 'like', "%{$term}%")
            ->orWhere('first_name', 'like', "%{$term}%")
            ->orWhere('other_names', 'like', "%{$term}%")
            ->orWhere('file_number', 'like', "%{$term}%")
            ->orWhere('designation', 'like', "%{$term}%"));
    }

    // ---------------------------------------------------------------- helpers

    /** "Aminu Lawal": how the person appears across the e-Office. */
    public function displayName(): string
    {
        return trim($this->first_name.' '.$this->surname);
    }

    /** "LAWAL, Aminu Bello": the formal nominal-roll form. */
    public function formalName(): string
    {
        return mb_strtoupper($this->surname).', '.trim($this->first_name.' '.$this->other_names);
    }

    public function age(): ?int
    {
        return $this->date_of_birth?->age;
    }

    /**
     * Statutory retirement: the earlier of reaching the retirement age and
     * completing the maximum years of service (both set in Settings).
     */
    public function retirementDate(): ?Carbon
    {
        $dates = array_filter([
            $this->date_of_birth?->copy()->addYears((int) Setting::get('retirement_age', 60)),
            $this->date_of_first_appointment?->copy()->addYears((int) Setting::get('max_service_years', 35)),
        ]);

        return $dates ? Carbon::instance(min($dates)) : null;
    }

    public function yearsOfService(): ?int
    {
        return $this->date_of_first_appointment ? (int) $this->date_of_first_appointment->diffInYears(now()) : null;
    }

    public function isSenior(): bool
    {
        return (int) $this->grade_level >= (int) Setting::get('senior_grade_level', 7);
    }

    public function currentLeave(): ?LeaveRecord
    {
        return $this->leaveRecords()->where('status', 'granted')
            ->whereDate('start_date', '<=', today())->whereDate('end_date', '>=', today())->first();
    }

    public function leaveTaken(LeaveType $type, int $year): int
    {
        return (int) $this->leaveRecords()->where('leave_type_id', $type->id)->where('year', $year)
            ->where('status', 'granted')->sum('days');
    }

    /** Days left this year, or null when the type has no fixed entitlement. */
    public function leaveBalance(LeaveType $type, ?int $year = null): ?int
    {
        $entitlement = $type->entitlementFor($this);

        return $entitlement === null ? null : max(0, $entitlement - $this->leaveTaken($type, $year ?? (int) now()->year));
    }

    public function hasLeft(): bool
    {
        return $this->status->hasLeft();
    }

    public function initials(): string
    {
        return mb_strtoupper(mb_substr($this->first_name, 0, 1).mb_substr($this->surname, 0, 1));
    }

    /** Days until statutory retirement (negative when overdue), or null when the dates are not recorded. */
    public function daysToRetirement(): ?int
    {
        $date = $this->retirementDate();

        return $date ? (int) today()->diffInDays($date, false) : null;
    }

    public function unitLabel(): string
    {
        return Posting::unitLabel($this->directorate, $this->department);
    }

    public function gradeLabel(): string
    {
        return $this->grade_level ? 'GL '.str_pad((string) $this->grade_level, 2, '0', STR_PAD_LEFT).($this->step ? ' / Step '.$this->step : '') : '—';
    }

    /** Pushes the official details to the linked login account. */
    public function syncToUser(): void
    {
        $user = $this->user;
        if (! $user) {
            return;
        }

        $user->forceFill([
            'staff_id' => $this->file_number,
            'name' => $this->displayName(),
            'rank' => $this->rank,
            'designation' => $this->designation ?: $this->rank->label(),
            'directorate_id' => $this->directorate_id,
            'department_id' => $this->department_id,
            'phone' => $this->phone ?: $user->phone,
        ]);
        // Leaving the service or suspension closes the account; returning to service reopens it
        if ($this->wasChanged('status') || $this->wasRecentlyCreated) {
            $user->is_active = $this->status->allowsLogin();
        } elseif (! $this->status->allowsLogin()) {
            $user->is_active = false;
        }

        if ($user->isDirty()) {
            $user->save();
        }
    }
}
