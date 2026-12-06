<?php

namespace App\Enums;

/** How a payment was made (outside the e-Office). */
enum PaymentMethod: string
{
    case Transfer = 'transfer';
    case EPayment = 'e_payment';
    case Cheque = 'cheque';
    case Cash = 'cash';

    public function label(): string
    {
        return match ($this) {
            self::Transfer => 'Bank transfer',
            self::EPayment => 'e-Payment (treasury / payment platform)',
            self::Cheque => 'Cheque',
            self::Cash => 'Cash (imprest)',
        };
    }

    /** What the reference field holds for this method. */
    public function referenceLabel(): string
    {
        return match ($this) {
            self::Cheque => 'Cheque number',
            self::Cash => 'Receipt number',
            default => 'Transaction reference',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }
}
