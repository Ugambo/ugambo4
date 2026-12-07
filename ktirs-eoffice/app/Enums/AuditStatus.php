<?php

namespace App\Enums;

/** Where a tax audit case stands. */
enum AuditStatus: string
{
    case Planned = 'planned';
    case Notified = 'notified';
    case InProgress = 'in_progress';
    case FindingsIssued = 'findings_issued';
    case Objected = 'objected';
    case Agreed = 'agreed';
    case Instalments = 'instalments';
    case Legal = 'legal';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Planned => 'Planned',
            self::Notified => 'Notice issued',
            self::InProgress => 'Audit in progress',
            self::FindingsIssued => 'Findings issued: awaiting response',
            self::Objected => 'Objected by taxpayer',
            self::Agreed => 'Agreed: awaiting payment',
            self::Instalments => 'Paying by instalments',
            self::Legal => 'With Legal Services',
            self::Closed => 'Closed',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Planned => 'bg-gray-100 text-gray-700',
            self::Notified => 'bg-blue-100 text-blue-800',
            self::InProgress => 'bg-blue-100 text-blue-800',
            self::FindingsIssued => 'bg-gold-100 text-gold-900',
            self::Objected => 'bg-orange-100 text-orange-800',
            self::Agreed => 'bg-gold-100 text-gold-900',
            self::Instalments => 'bg-gold-100 text-gold-900',
            self::Legal => 'bg-red-100 text-red-800',
            self::Closed => 'bg-brand-100 text-brand-800',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }

    public function isOpen(): bool
    {
        return $this !== self::Closed;
    }

    /** The taxpayer owes the additional tax: findings agreed or not yet answered. */
    public function isCollecting(): bool
    {
        return in_array($this, [self::Agreed, self::Instalments, self::Legal], true);
    }
}
