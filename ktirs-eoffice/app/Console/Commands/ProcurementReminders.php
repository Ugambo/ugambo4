<?php

namespace App\Console\Commands;

use App\Enums\PurchaseRequestStatus;
use App\Models\FixedAsset;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequest;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Support\MaintenanceReminders;
use App\Support\ProcurementAccess;
use App\Support\WorkingDays;
use Illuminate\Console\Command;

/**
 * Working days: tells whoever holds a purchase request (to recommend, approve or approve an award)
 * once it has waited longer than the setting; tells Procurement of approved requests not yet
 * checked, of orders past their date, of goods delivered or work certified with no payment voucher
 * yet, and its managers of asset disposals to approve; and, on Mondays, tells each requester of
 * their orders that are late. One notice per person.
 */
class ProcurementReminders extends Command
{
    protected $signature = 'procurement:reminders';

    protected $description = 'Remind approvers of purchase requests waiting, and Procurement of late orders and vouchers to prepare';

    public function handle(): int
    {
        if (today()->isWeekend()) {
            return self::SUCCESS;
        }
        MaintenanceReminders::send(FixedAsset::class, ProcurementAccess::officers(), 'procurement.maintenance', 'fixed assets');
        $lines = [];
        $cutoff = WorkingDays::overdueCutoff((int) Setting::get('procurement_decision_days', 3));
        $officers = ProcurementAccess::officers()->pluck('id')->all();

        $waiting = PurchaseRequest::whereIn('status', [PurchaseRequestStatus::Recommendation->value, PurchaseRequestStatus::Approval->value, PurchaseRequestStatus::AwardReview->value])
            ->where('updated_at', '<', $cutoff)->get();
        foreach ($waiting as $pr) {
            $holder = $pr->status === PurchaseRequestStatus::Recommendation ? $pr->recommender_id : $pr->approver_id;
            if ($holder) {
                $lines[$holder]['decide'][] = $pr->number;
            }
        }
        foreach (PurchaseRequest::where('status', PurchaseRequestStatus::NeedsCheck->value)->where('approved_at', '<', $cutoff)->pluck('number') as $n) {
            foreach ($officers as $id) {
                $lines[$id]['check'][] = $n;
            }
        }
        $late = PurchaseOrder::late()->with('request')->get();
        foreach ($late as $o) {
            foreach ($officers as $id) {
                $lines[$id]['late'][] = $o->number;
            }
            if (today()->isMonday() && $o->request?->requested_by) {
                $lines[$o->request->requested_by]['mineLate'][] = $o->number;
            }
        }
        $toPay = PurchaseOrder::whereIn('status', ['delivered', 'completed'])->whereNull('voucher_document_id')->count();
        if ($toPay) {
            foreach ($officers as $id) {
                $lines[$id]['toPay'] = $toPay;
            }
        }
        $disposals = FixedAsset::where('status', 'disposal_requested')->count();
        if ($disposals) {
            foreach (ProcurementAccess::managers()->pluck('id') as $id) {
                $lines[$id]['disposals'] = $disposals;
            }
        }

        $sent = 0;
        foreach (User::active()->whereIn('id', array_keys($lines))->get() as $user) {
            $l = $lines[$user->id];
            $parts = array_filter([
                isset($l['decide']) ? 'Purchase request waiting for your decision: '.implode(', ', array_unique($l['decide'])) : null,
                isset($l['check']) ? 'Approved purchase request not yet checked: '.implode(', ', array_unique($l['check'])) : null,
                isset($l['late']) ? count(array_unique($l['late'])).' order(s) past the date given to the supplier' : null,
                isset($l['toPay']) ? $l['toPay'].' order(s) delivered or certified with no payment voucher yet' : null,
                isset($l['disposals']) ? $l['disposals'].' asset disposal(s) waiting for approval' : null,
                isset($l['mineLate']) ? 'Your order is late: '.implode(', ', array_unique($l['mineLate'])) : null,
            ]);
            [$route, $params] = match (true) {
                isset($l['decide']) => ['procurement.requests.index', ['status' => 'to_me']],
                isset($l['check']) => ['procurement.requests.index', ['status' => 'needs_check']],
                isset($l['late']) || isset($l['mineLate']) => ['procurement.orders.index', ['status' => 'late']],
                isset($l['toPay']) => ['procurement.orders.index', ['status' => 'to_pay']],
                default => ['procurement.assets.index', ['status' => 'disposal_requested']],
            };
            $user->notify(new OfficeNotice('Procurement: action due', implode('. ', $parts).'.', $route, $params, 'Procurement'));
            $sent++;
        }
        $this->info("Sent {$sent} procurement reminder(s).");

        return self::SUCCESS;
    }
}
