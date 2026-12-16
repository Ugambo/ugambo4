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
    case HandedOver = 'handed_over';
    case LeaveGranted = 'leave_granted';
    case Received = 'received';
    case SentForDispatch = 'sent_for_dispatch';
    case Dispatched = 'dispatched';
    case Filed = 'filed';
    case StoreIssued = 'store_issued';
    case StoreClosed = 'store_closed';
    case Paid = 'paid';
    case PaymentReversed = 'payment_reversed';
    case PaymentClosed = 'payment_closed';
    case Revised = 'revised';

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
            self::HandedOver => 'Handed over (posting / exit)',
            self::LeaveGranted => 'Leave granted and recorded by HR',
            self::Received => 'Received and logged by Registry',
            self::SentForDispatch => 'Sent to Registry for dispatch',
            self::Dispatched => 'Dispatched by Registry',
            self::Filed => 'Put into a file',
            self::StoreIssued => 'Items issued by the store',
            self::StoreClosed => 'Closed by the store',
            self::Paid => 'Payment recorded by Finance',
            self::PaymentReversed => 'Payment reversed by Finance',
            self::PaymentClosed => 'Closed for payment by Finance',
            self::Revised => 'Revised by the author',
        };
    }

    /** Hands the document to another person. */
    public function transfersHolder(): bool
    {
        return in_array($this, [self::Sent, self::Forwarded, self::Returned, self::ClarificationRequested, self::HandedOver, self::Received], true);
    }

    public function dotClasses(): string
    {
        return match ($this) {
            self::Approved, self::LeaveGranted, self::Dispatched, self::StoreIssued, self::Paid => 'bg-brand-600',
            self::StoreClosed, self::PaymentClosed, self::PaymentReversed => 'bg-orange-500',
            self::Received, self::SentForDispatch => 'bg-indigo-500',
            self::HandedOver => 'bg-violet-500',
            self::Rejected => 'bg-red-600',
            self::Returned, self::ClarificationRequested => 'bg-gold-500',
            self::Closed, self::Noted, self::Filed => 'bg-slate-500',
            self::Recalled => 'bg-gray-400',
            self::Commented => 'bg-sky-400',
            self::Revised => 'bg-teal-500',
            default => 'bg-brand-400',
        };
    }
}
