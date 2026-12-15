<?php

namespace App\Enums;

/** A request for data or statistics. */
enum DataRequestStatus: string
{
    case New = 'new';
    case InProgress = 'in_progress';
    case AwaitingApproval = 'awaiting_approval';
    case Approved = 'approved';
    case Sent = 'sent';
    case Declined = 'declined';

    public function label(): string
    {
        return match ($this) {
            self::New => 'New: to take up',
            self::InProgress => 'Being prepared',
            self::AwaitingApproval => 'Waiting for approval to release',
            self::Approved => 'Approved for release',
            self::Sent => 'Sent',
            self::Declined => 'Declined',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::New => 'bg-gold-100 text-gold-900',
            self::InProgress => 'bg-sky-100 text-sky-800',
            self::AwaitingApproval => 'bg-gold-100 text-gold-900',
            self::Approved => 'bg-sky-100 text-sky-800',
            self::Sent => 'bg-brand-100 text-brand-800',
            self::Declined => 'bg-gray-200 text-gray-600',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $c) => [$c->value => $c->label()])->all();
    }
}
