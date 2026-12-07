<?php

namespace App\Enums;

/** What a service desk case is about. */
enum ServiceCategory: string
{
    case Enquiry = 'enquiry';
    case Complaint = 'complaint';
    case Registration = 'registration';
    case Assessment = 'assessment';
    case Payment = 'payment';
    case Tcc = 'tcc';
    case Refund = 'refund';
    case RoadTaxes = 'road_taxes';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Enquiry => 'General enquiry',
            self::Complaint => 'Complaint',
            self::Registration => 'TIN or registration',
            self::Assessment => 'Assessment or tax due',
            self::Payment => 'Payment or receipt',
            self::Tcc => 'Tax clearance certificate',
            self::Refund => 'Refund',
            self::RoadTaxes => 'Road taxes and vehicle papers',
            self::Other => 'Other request',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }
}
