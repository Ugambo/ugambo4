<?php

namespace App\Enums;

/** One officer's part in a directive. */
enum AssignmentStatus: string
{
    case Assigned = 'assigned';
    case Acknowledged = 'acknowledged';
    case InProgress = 'in_progress';
    case Submitted = 'submitted';
    case Completed = 'completed';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Assigned => 'Not yet seen',
            self::Acknowledged => 'Acknowledged',
            self::InProgress => 'In progress',
            self::Submitted => 'Reported done: to review',
            self::Completed => 'Completed',
            self::Closed => 'Closed',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Assigned => 'bg-gold-100 text-gold-900',
            self::Acknowledged, self::InProgress => 'bg-sky-100 text-sky-800',
            self::Submitted => 'bg-violet-100 text-violet-800',
            self::Completed => 'bg-brand-100 text-brand-800',
            self::Closed => 'bg-gray-200 text-gray-700',
        };
    }

    /** Still with the officer (not reported done, not finished). */
    public function isWorking(): bool
    {
        return in_array($this, [self::Assigned, self::Acknowledged, self::InProgress], true);
    }

    public function isFinished(): bool
    {
        return in_array($this, [self::Completed, self::Closed], true);
    }
}
