<?php

namespace App\Enums;

/** A step taken on an enforcement case. */
enum EnforcementAction: string
{
    case Visit = 'visit';
    case Advice = 'advice';
    case Reminder = 'reminder';
    case DemandNotice = 'demand_notice';
    case Sealing = 'sealing';
    case Distrain = 'distrain';
    case Payment = 'payment';
    case FollowUp = 'follow_up';

    public function label(): string
    {
        return match ($this) {
            self::Visit => 'Compliance visit',
            self::Advice => 'Advised / registered on the spot',
            self::Reminder => 'Reminder letter',
            self::DemandNotice => 'Demand notice served',
            self::Sealing => 'Premises sealed',
            self::Distrain => 'Distraint',
            self::Payment => 'Payment seen',
            self::FollowUp => 'Follow-up visit',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }
}
