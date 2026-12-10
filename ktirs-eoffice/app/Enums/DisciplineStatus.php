<?php

namespace App\Enums;

/** Where a disciplinary case stands. */
enum DisciplineStatus: string
{
    case Query = 'query';
    case Replied = 'replied';
    case Panel = 'panel';
    case Decision = 'decision';
    case Decided = 'decided';
    case Appeal = 'appeal';
    case Closed = 'closed';
    case Withdrawn = 'withdrawn';

    public function label(): string
    {
        return match ($this) {
            self::Query => 'Query issued; waiting for the reply',
            self::Replied => 'Reply in; to be considered',
            self::Panel => 'With the disciplinary panel',
            self::Decision => 'Waiting for the decision',
            self::Decided => 'Decided; open to appeal',
            self::Appeal => 'Appeal with the EC',
            self::Closed => 'Closed',
            self::Withdrawn => 'Withdrawn',
        };
    }

    /** The officer's view: what they need to know, without the deliberations. */
    public function officerLabel(): string
    {
        return match ($this) {
            self::Query => 'Your reply is awaited',
            self::Replied, self::Panel, self::Decision => 'Being considered',
            default => $this->label(),
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Query => 'bg-gold-100 text-gold-900',
            self::Replied, self::Decision, self::Appeal => 'bg-blue-100 text-blue-800',
            self::Panel => 'bg-purple-100 text-purple-800',
            self::Decided => 'bg-red-100 text-red-800',
            self::Closed => 'bg-brand-100 text-brand-800',
            self::Withdrawn => 'bg-gray-100 text-gray-700',
        };
    }

    public function isOpen(): bool
    {
        return in_array($this, self::open(), true);
    }

    /** @return self[] */
    public static function open(): array
    {
        return [self::Query, self::Replied, self::Panel, self::Decision, self::Decided, self::Appeal];
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }
}
