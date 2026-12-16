<?php

namespace App\Support;

use Illuminate\Support\Facades\Route;

/**
 * The trail above a page's title (Home / section / list), worked out from the route's name,
 * so every page has one without each view setting it.
 */
class Breadcrumbs
{
    /** Section names for the first part of a route name, where the plain words would read badly. */
    private const SECTIONS = [
        'admin' => 'Admin', 'copied' => 'Copied to me', 'hr' => 'Human Resources', 'ict' => 'ICT', 'id-cards' => 'ID cards',
        'incoming' => 'Incoming letters', 'intelligence' => 'Intelligence', 'internal-audit' => 'Internal audit', 'ntr' => 'Non-Tax Revenue', 'pr' => 'Public Relations',
        'profile' => 'My profile', 'register' => 'Department register', 'road-taxes' => 'Road taxes', 'tax-admin' => 'Tax administration',
        'tax-audit' => 'Tax audit', 'taxpayer-service' => 'Taxpayer service', 'two-factor' => 'Two-step sign-in', 'working-papers' => 'Working papers',
    ];

    private const WORDS = ['id' => 'ID', 'ict' => 'ICT', 'tcc' => 'TCC', 'tin' => 'TIN', 'lpo' => 'LPO', 'pa' => 'P.A.', 'sms' => 'SMS', 'kpi' => 'KPI', 'kpis' => 'KPIs', 'tips' => 'information'];

    /**
     * @return list<array{label: string, url: string|null}> the crumbs between Home and the page's own title
     */
    public static function for(?string $routeName): array
    {
        if (! $routeName || $routeName === 'dashboard') {
            return [];
        }
        $parts = explode('.', $routeName);
        $crumbs = [];

        $section = $parts[0];
        $sectionRoute = collect([$section.'.index', $section.'.dashboard'])->first(fn ($r) => Route::has($r) && $r !== $routeName);
        $crumbs[] = ['label' => self::SECTIONS[$section] ?? self::words($section), 'url' => $sectionRoute ? route($sectionRoute) : null];

        // A list inside the section (hr.id-cards.show → ID cards), when it has a page of its own
        if (count($parts) >= 3) {
            $list = $parts[0].'.'.$parts[1].'.index';
            if ($list !== $routeName && Route::has($list)) {
                $crumbs[] = ['label' => self::words($parts[1]), 'url' => route($list)];
            }
        }

        return $crumbs;
    }

    private static function words(string $slug): string
    {
        $words = array_map(fn ($w) => self::WORDS[$w] ?? $w, explode('-', $slug));

        return ucfirst(implode(' ', $words));
    }
}
