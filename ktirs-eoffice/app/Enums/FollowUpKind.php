<?php

namespace App\Enums;

/** How an MDA was followed up. */
enum FollowUpKind: string
{
    case Reminder = 'reminder';
    case LetterOut = 'letter_out';
    case LetterIn = 'letter_in';
    case Visit = 'visit';
    case Call = 'call';
    case Meeting = 'meeting';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Reminder => 'Reminder letter',
            self::LetterOut => 'Letter sent',
            self::LetterIn => 'Letter received',
            self::Visit => 'Visit',
            self::Call => 'Phone call',
            self::Meeting => 'Meeting',
            self::Other => 'Other',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $c) => [$c->value => $c->label()])->all();
    }
}
