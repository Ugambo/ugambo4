<?php

namespace App\Console\Commands;

use App\Models\Objection;
use App\Models\Refund;
use App\Models\Setting;
use App\Models\TccApplication;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Services\TaxAdmin\ReconciliationService;
use App\Support\Roles;
use App\Support\TaxAdminAccess;
use Illuminate\Console\Command;

/**
 * Working days: tells whoever holds a TCC file due within two days (or overdue), the managers of
 * overdue TCC applications (and who holds them) and of objections open
 * longer than the objection period, Revenue Accounting of bank credits and receipts not matched
 * after the grace days, and Finance of approved refunds not yet paid. One notice per person.
 */
class TaxAdminReminders extends Command
{
    protected $signature = 'taxadmin:reminders';

    protected $description = 'Remind tax officers and managers of TCCs and objections due, Revenue Accounting of unmatched collections, Finance of refunds to pay';

    public function handle(ReconciliationService $reconciliation): int
    {
        $lines = [];
        $managers = TaxAdminAccess::managers();
        $soon = today()->addDays(2);

        // TCC files: whoever holds one due within two days or overdue; the managers of those overdue
        foreach (TccApplication::open()->with('taxpayer', 'holder')->get() as $app) {
            $due = $app->dueOn();
            if ($due->gt($soon)) {
                continue;
            }
            $label = $app->taxpayer->name.' ('.($due->lt(today()) ? 'overdue since '.$due->format('j M') : 'due '.$due->format('j M')).')';
            if ($app->holder_id) {
                $lines[$app->holder_id]['tcc'][] = $label;
            }
            if ($due->lt(today())) {
                foreach ($managers as $m) {
                    $lines[$m->id]['tcc_overdue'][] = $label.($app->holder_id === $m->id ? '' : ', with '.($app->holder?->name ?? 'nobody'));
                }
            }
        }

        $objections = Objection::open()->where('received_on', '<', today()->subDays((int) Setting::get('objection_days', 30))->toDateString())->count();
        if ($objections) {
            foreach ($managers as $m) {
                $lines[$m->id]['objections'] = $objections;
            }
        }

        $stale = $reconciliation->stale((int) Setting::get('reconcile_days', 5));
        if ($stale['credits'] || $stale['receipts']) {
            foreach (User::active()->permission(Roles::MANAGE_REVENUE)->get() as $u) {
                $lines[$u->id]['bank'] = $stale;
            }
        }

        $toPay = Refund::where('status', 'approved')->where('decided_at', '<', now()->subDays(7))->count();
        if ($toPay) {
            foreach (User::active()->permission(Roles::MANAGE_FINANCE)->get() as $u) {
                $lines[$u->id]['refunds'] = $toPay;
            }
        }

        $sent = 0;
        foreach (User::active()->whereIn('id', array_keys($lines))->get() as $user) {
            $l = $lines[$user->id];
            $parts = array_filter([
                isset($l['tcc']) ? 'TCC files with you: '.implode(', ', array_unique($l['tcc'])) : null,
                isset($l['tcc_overdue']) ? 'TCC applications overdue: '.implode('; ', array_unique($l['tcc_overdue'])) : null,
                isset($l['objections']) ? $l['objections'].' objection(s) open longer than the objection period' : null,
                isset($l['bank']) ? 'Not matched after '.((int) Setting::get('reconcile_days', 5)).' days: '.$l['bank']['credits'].' bank credit(s) (₦'.number_format($l['bank']['credits_total'], 2).') and '
                    .$l['bank']['receipts'].' receipt(s) (₦'.number_format($l['bank']['receipts_total'], 2).')' : null,
                isset($l['refunds']) ? $l['refunds'].' approved tax refund(s) not yet paid after a week' : null,
            ]);
            [$route, $params] = match (true) {
                isset($l['tcc']) => ['tax-admin.tcc.index', ['mine' => 1]],
                isset($l['tcc_overdue']) => ['tax-admin.tcc.index', []],
                isset($l['objections']) => ['tax-admin.objections.index', []],
                isset($l['bank']) => ['revenue.bank.index', ['status' => 'unmatched', 'from' => today()->subYear()->toDateString()]],
                default => ['tax-admin.refunds.index', ['status' => 'approved']],
            };
            $user->notify(new OfficeNotice('Tax administration: action due', implode('. ', $parts).'.', $route, $params, 'Tax Administration'));
            $sent++;
        }
        $this->info("Sent {$sent} tax administration reminder(s).");

        return self::SUCCESS;
    }
}
