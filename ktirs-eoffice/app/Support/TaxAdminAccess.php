<?php

namespace App\Support;

use App\Support\Concerns\OfficeScopedAccess;

/**
 * Who sees and works on tax administration (taxpayers, assessments, TCCs, objections, refunds;
 * see OfficeScopedAccess): managers (the Director of Personal Income Tax, the EC, the tax
 * administration manager role) issue assessments and decide TCCs, objections and refunds;
 * tax officers work at their own offices (headquarters or an area office's assessment desk);
 * the ED over the department and Revenue Accounting read every office; the heads over an
 * office read it. Internal auditors are not given access: taxpayers' affairs are confidential.
 */
final class TaxAdminAccess
{
    use OfficeScopedAccess;

    protected static function departmentCode(): string
    {
        return (string) config('eoffice.tax_admin_department', 'PITD');
    }

    protected static function managePermission(): string
    {
        return Roles::MANAGE_TAX_ADMIN;
    }

    protected static function doPermission(): string
    {
        return Roles::DO_TAX_ADMIN;
    }

    protected static function viewPermission(): string
    {
        return Roles::VIEW_TAX_ADMIN;
    }
}
