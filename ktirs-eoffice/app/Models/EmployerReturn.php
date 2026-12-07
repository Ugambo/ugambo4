<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An employer's annual return of staff emoluments and PAYE for a year, due by 31 January of the next. */
class EmployerReturn extends Model
{
    protected $fillable = ['year', 'employer_name', 'tin', 'address', 'revenue_centre_id', 'received_on', 'staff_count', 'total_emoluments', 'paye_deducted', 'note', 'recorded_by'];

    protected function casts(): array
    {
        return [
            'year' => 'integer', 'received_on' => 'date', 'reminded_on' => 'date', 'staff_count' => 'integer',
            'total_emoluments' => 'decimal:2', 'paye_deducted' => 'decimal:2', 'reminders' => 'integer',
        ];
    }

    public function office(): BelongsTo
    {
        return $this->belongsTo(RevenueCentre::class, 'revenue_centre_id');
    }

    public static function dueDate(int $year): CarbonImmutable
    {
        return CarbonImmutable::create($year + 1, 1, 31)->endOfDay();
    }

    /** received, late, outstanding (past the due date) or not_due. */
    public function state(): string
    {
        $due = self::dueDate($this->year);
        if ($this->received_on) {
            return $this->received_on->gt($due) ? 'late' : 'received';
        }

        return now()->gt($due) ? 'outstanding' : 'not_due';
    }

    public static function stateLabel(string $state): string
    {
        return ['received' => 'Received on time', 'late' => 'Received late', 'outstanding' => 'Outstanding', 'not_due' => 'Not yet due'][$state] ?? $state;
    }

    public static function stateClasses(string $state): string
    {
        return ['received' => 'bg-brand-100 text-brand-800', 'late' => 'bg-orange-100 text-orange-800', 'outstanding' => 'bg-red-100 text-red-800', 'not_due' => 'bg-gray-100 text-gray-700'][$state] ?? '';
    }
}
