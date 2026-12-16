<?php

namespace App\Enums;

/** A risk's level from its score (likelihood × impact, each 1 to 5). */
enum RiskLevel: string
{
    case Critical = 'critical';
    case High = 'high';
    case Medium = 'medium';
    case Low = 'low';

    public static function fromScore(int $score): self
    {
        return match (true) {
            $score >= 16 => self::Critical,
            $score >= 10 => self::High,
            $score >= 5 => self::Medium,
            default => self::Low,
        };
    }

    /** Lowest and highest score of the level. @return array{int, int} */
    public function range(): array
    {
        return match ($this) {
            self::Critical => [16, 25],
            self::High => [10, 15],
            self::Medium => [5, 9],
            self::Low => [1, 4],
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Critical => 'Critical',
            self::High => 'High',
            self::Medium => 'Medium',
            self::Low => 'Low',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Critical => 'bg-red-700 text-white',
            self::High => 'bg-red-100 text-red-800',
            self::Medium => 'bg-gold-100 text-gold-900',
            self::Low => 'bg-brand-100 text-brand-800',
        };
    }

    /** Colour of a heat-map cell. */
    public function cellClasses(): string
    {
        return match ($this) {
            self::Critical => 'bg-red-600 text-white',
            self::High => 'bg-red-200 text-red-900',
            self::Medium => 'bg-gold-200 text-gold-900',
            self::Low => 'bg-brand-100 text-brand-900',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }
}
