<?php

namespace App\Enums;

enum TaskStatus: string
{
    case Todo = 'todo';
    case InProgress = 'in_progress';
    case Review = 'review';
    case Done = 'done';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Todo => 'To do',
            self::InProgress => 'In progress',
            self::Review => 'For review',
            self::Done => 'Done',
            self::Cancelled => 'Cancelled',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Todo => 'bg-gray-100 text-gray-700',
            self::InProgress => 'bg-sky-100 text-sky-800',
            self::Review => 'bg-violet-100 text-violet-800',
            self::Done => 'bg-brand-100 text-brand-800',
            self::Cancelled => 'bg-gray-100 text-gray-500',
        };
    }

    public function isOpen(): bool
    {
        return in_array($this, [self::Todo, self::InProgress, self::Review], true);
    }

    /** The columns of the board, in order. @return self[] */
    public static function board(): array
    {
        return [self::Todo, self::InProgress, self::Review, self::Done];
    }
}
