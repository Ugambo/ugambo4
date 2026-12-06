<?php

namespace App\Enums;

/** Every step recorded on a document's minute trail. */
enum MovementAction: string
{
    case Sent = 'sent';
    case Forwarded = 'forwarded';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Returned = 'returned';
    case ClarificationRequested = 'clarification_requested';
    case Noted = 'noted';
    case Closed = 'closed';
    case Recalled = 'recalled';
    case Commented = 'commented';

    public function label(): string
    {
        return match ($this) {
            self::Sent => 'Sent',
            self::Forwarded => 'Minuted and forwarded',
            self::Approved => 'Approved',
            self::Rejected => 'Rejected',
            self::Returned => 'Returned',
            self::ClarificationRequested => 'Clarification requested',
            self::Noted => 'Noted / treated',
            self::Closed => 'Closed and filed',
            self::Recalled => 'Recalled by sender',
            self::Commented => 'Comment (copied)',
        };
    }

    /** Hands the document to another person. */
    public function transfersHolder(): bool
    {
        return in_array($this, [self::Sent, self::Forwarded, self::Returned, self::ClarificationRequested], true);
    }

    public function dotClasses(): string
    {
        return match ($this) {
            self::Approved => 'bg-brand-600',
            self::Rejected => 'bg-red-600',
            self::Returned, self::ClarificationRequested => 'bg-gold-500',
            self::Closed, self::Noted => 'bg-slate-500',
            self::Recalled => 'bg-gray-400',
            self::Commented => 'bg-sky-400',
            default => 'bg-brand-400',
        };
    }
}
