<?php

namespace App\Enums;

/** Where a request for legal advice stands. */
enum AdviceStatus: string
{
    case Open = 'open';
    case InProgress = 'in_progress';
    case Answered = 'answered';
    case Withdrawn = 'withdrawn';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Waiting for Legal',
            self::InProgress => 'With a legal officer',
            self::Answered => 'Advice given',
            self::Withdrawn => 'Withdrawn',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Open => 'bg-gold-100 text-gold-900',
            self::InProgress => 'bg-blue-100 text-blue-800',
            self::Answered => 'bg-brand-100 text-brand-800',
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
        return [self::Open, self::InProgress];
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }
}
