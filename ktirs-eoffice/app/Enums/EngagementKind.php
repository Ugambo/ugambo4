<?php

namespace App\Enums;

/** The kind of internal audit. */
enum EngagementKind: string
{
    case Regular = 'regular';
    case Special = 'special';
    case FollowUp = 'follow_up';
    case Investigation = 'investigation';
    case Stock = 'stock';
    case Revenue = 'revenue';

    public function label(): string
    {
        return match ($this) {
            self::Regular => 'Regular audit',
            self::Special => 'Special audit',
            self::FollowUp => 'Follow-up audit',
            self::Investigation => 'Investigation',
            self::Stock => 'Board of survey / stock count',
            self::Revenue => 'Revenue verification',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Regular => 'bg-brand-100 text-brand-800',
            self::Special => 'bg-purple-100 text-purple-800',
            self::FollowUp => 'bg-blue-100 text-blue-800',
            self::Investigation => 'bg-red-100 text-red-800',
            self::Stock => 'bg-gold-100 text-gold-900',
            self::Revenue => 'bg-blue-100 text-blue-800',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }
}
