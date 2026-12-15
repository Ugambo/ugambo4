<?php

namespace App\Enums;

/** What happens to a closed file once its retention period has run. */
enum RetentionAction: string
{
    case Archive = 'archive';
    case Review = 'review';
    case Destroy = 'destroy';

    public function label(): string
    {
        return match ($this) {
            self::Archive => 'Send to the archive (kept for good)',
            self::Review => 'Review (keep longer, archive or destroy)',
            self::Destroy => 'Destroy, with approval',
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::Archive => 'Archive',
            self::Review => 'Review',
            self::Destroy => 'Destroy',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Archive => 'bg-brand-100 text-brand-800',
            self::Review => 'bg-gold-100 text-gold-800',
            self::Destroy => 'bg-red-100 text-red-800',
        };
    }

    /** @return array<string,string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $c) => [$c->value => $c->label()])->all();
    }
}
