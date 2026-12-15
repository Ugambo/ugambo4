<?php

namespace App\Enums;

/** Every change of hands or state of a file, as kept on its movement card. */
enum FileMovementAction: string
{
    case Opened = 'opened';
    case Requested = 'requested';
    case Issued = 'issued';
    case Returned = 'returned';
    case Declined = 'declined';
    case CustodianChanged = 'custodian_changed';
    case Closed = 'closed';
    case Reopened = 'reopened';
    case Archived = 'archived';
    case Reviewed = 'reviewed';
    case Destroyed = 'destroyed';

    public function label(): string
    {
        return match ($this) {
            self::Opened => 'File opened',
            self::Requested => 'Requested',
            self::Issued => 'Issued',
            self::Returned => 'Returned to the custodian',
            self::Declined => 'Request declined',
            self::CustodianChanged => 'Custodian changed',
            self::Closed => 'File closed',
            self::Reopened => 'File reopened',
            self::Archived => 'Sent to the archive',
            self::Reviewed => 'Retention reviewed',
            self::Destroyed => 'Destroyed (approved disposal)',
        };
    }

    public function dotClasses(): string
    {
        return match ($this) {
            self::Issued => 'bg-sky-500',
            self::Returned, self::Opened => 'bg-brand-600',
            self::Requested => 'bg-gold-500',
            self::Declined => 'bg-red-500',
            self::CustodianChanged => 'bg-violet-500',
            self::Closed, self::Reopened, self::Reviewed => 'bg-slate-500',
            self::Archived => 'bg-brand-800',
            self::Destroyed => 'bg-red-700',
        };
    }
}
