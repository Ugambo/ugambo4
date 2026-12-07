<?php

namespace App\Enums;

/** Where a vehicle request stands. */
enum TripStatus: string
{
    case PendingApproval = 'pending_approval';
    case Approved = 'approved';
    case Allocated = 'allocated';
    case Completed = 'completed';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::PendingApproval => 'Waiting for approval',
            self::Approved => 'Approved, waiting for a vehicle',
            self::Allocated => 'Vehicle and driver allocated',
            self::Completed => 'Trip completed',
            self::Rejected => 'Not approved',
            self::Cancelled => 'Cancelled',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::PendingApproval => 'bg-gold-100 text-gold-900',
            self::Approved => 'bg-blue-100 text-blue-800',
            self::Allocated => 'bg-brand-100 text-brand-800',
            self::Completed => 'bg-gray-100 text-gray-700',
            self::Rejected, self::Cancelled => 'bg-red-100 text-red-800',
        };
    }

    public function isOpen(): bool
    {
        return in_array($this, self::open(), true);
    }

    /** @return self[] */
    public static function open(): array
    {
        return [self::PendingApproval, self::Approved, self::Allocated];
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }
}
