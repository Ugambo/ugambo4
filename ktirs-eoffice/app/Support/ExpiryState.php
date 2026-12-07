<?php

namespace App\Support;

use App\Models\Setting;
use Carbon\CarbonInterface;

/**
 * The state of something that expires (vehicle papers, a driver's licence): missing, expired,
 * expiring (within the notice period: the transport setting unless another is given) or current,
 * with a label and badge.
 */
final class ExpiryState
{
    public static function of(?CarbonInterface $date, ?int $notice = null): string
    {
        if ($date === null) {
            return 'missing';
        }
        $days = self::daysLeft($date);

        return match (true) {
            $days < 0 => 'expired',
            $days <= ($notice ?? (int) Setting::get('transport_papers_notice_days', 30)) => 'expiring',
            default => 'current',
        };
    }

    public static function daysLeft(CarbonInterface $date): int
    {
        return (int) today()->diffInDays($date->copy()->startOfDay(), false);
    }

    public static function label(?CarbonInterface $date, ?int $notice = null): string
    {
        if ($date === null) {
            return 'Not recorded';
        }
        $d = self::daysLeft($date);

        return match (self::of($date, $notice)) {
            'expired' => 'Expired '.abs($d).' day'.(abs($d) === 1 ? '' : 's').' ago',
            'expiring' => $d === 0 ? 'Expires today' : 'Expires in '.$d.' day'.($d === 1 ? '' : 's'),
            default => 'Valid to '.$date->format('j M Y'),
        };
    }

    public static function classes(?CarbonInterface $date, ?int $notice = null): string
    {
        return match (self::of($date, $notice)) {
            'missing' => 'bg-gray-100 text-gray-600',
            'expired' => 'bg-red-100 text-red-800',
            'expiring' => 'bg-gold-100 text-gold-900',
            default => 'bg-brand-100 text-brand-800',
        };
    }
}
