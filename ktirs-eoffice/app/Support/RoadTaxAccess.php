<?php

namespace App\Support;

use App\Support\Concerns\OfficeScopedAccess;

/**
 * Who sees and works on Road Taxes (see OfficeScopedAccess): managers keep the fee schedule,
 * the plate stock and the agents, approve commission and explain banking differences; road
 * taxes officers work at their own offices; the ED over Road Taxes, Revenue Accounting and
 * auditors read every office; the heads over an office read it and explain its banking.
 */
final class RoadTaxAccess
{
    use OfficeScopedAccess;

    protected static function departmentCode(): string
    {
        return (string) config('eoffice.road_taxes_department', 'RTD');
    }

    protected static function managePermission(): string
    {
        return Roles::MANAGE_ROAD_TAX;
    }

    protected static function doPermission(): string
    {
        return Roles::DO_ROAD_TAX;
    }

    protected static function viewPermission(): string
    {
        return Roles::VIEW_ROAD_TAX;
    }
}
