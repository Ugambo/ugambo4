<?php

namespace App\Support;

use App\Enums\DocumentType;
use App\Enums\FileCategory;
use App\Enums\RoadPaperKind;
use App\Enums\StockVoucherKind;
use App\Models\Assessment;
use App\Models\AuditCase;
use App\Models\AuditEngagement;
use App\Models\AuditQuery;
use App\Models\AuditRisk;
use App\Models\Circular;
use App\Models\Confirmation;
use App\Models\DataRequest;
use App\Models\Directive;
use App\Models\DisciplinaryCase;
use App\Models\Dispatch;
use App\Models\Disposal;
use App\Models\Document;
use App\Models\DocumentSequence;
use App\Models\EnforcementCase;
use App\Models\ExecutiveDirectorate;
use App\Models\FixedAsset;
use App\Models\FleetJob;
use App\Models\FleetVehicle;
use App\Models\GatePass;
use App\Models\IctAsset;
use App\Models\IctTicket;
use App\Models\IdCard;
use App\Models\IntelCase;
use App\Models\IntelTip;
use App\Models\InternalAuditFinding;
use App\Models\LegalAdviceRequest;
use App\Models\LegalAgreement;
use App\Models\LegalMatter;
use App\Models\Meeting;
use App\Models\NtrFollowUp;
use App\Models\Objection;
use App\Models\OffenceTicket;
use App\Models\OfficeFile;
use App\Models\Payment;
use App\Models\PrCampaign;
use App\Models\PressRelease;
use App\Models\PromotionCandidate;
use App\Models\PrRequest;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequest;
use App\Models\Refund;
use App\Models\RemittanceSchedule;
use App\Models\ResearchProject;
use App\Models\RevenueForecast;
use App\Models\RoadListItem;
use App\Models\RoadPaper;
use App\Models\SecurityIncident;
use App\Models\ServiceCase;
use App\Models\Setting;
use App\Models\StateRemittance;
use App\Models\StockVoucher;
use App\Models\Task;
use App\Models\TccApplication;
use App\Models\TinRegistration;
use App\Models\TrainingProgramme;
use App\Models\TravelRequest;
use App\Models\TripRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Builds references such as KTIRS/PITD/MEMO/2027/0001 from the format in Settings.
 * The running number is per directorate, type and year, taken under a row lock.
 * Registry entries (incoming letters, dispatches) use one central series, REG.
 */
final class ReferenceNumber
{
    public const REGISTRY = 'REG';

    public static function assign(Document $document): string
    {
        $dir = $document->type === DocumentType::Incoming
            ? self::REGISTRY
            : ($document->directorate?->abbreviation ?? 'EC');

        return self::make($dir, $document->type->code(),
            fn (string $ref) => Document::withTrashed()->where('reference', $ref)->exists());
    }

    /** Circular number, e.g. KTIRS/EC/CIR/2027/0001 (series per issuing directorate or the EC). */
    public static function circular(?string $directorateAbbr): string
    {
        return self::make($directorateAbbr ?: 'EC', 'CIR', fn (string $ref) => Circular::where('reference', $ref)->exists());
    }

    /** Store voucher number, e.g. KTIRS/STR/SIV/2027/0001 (one series per kind and year). */
    public static function storeVoucher(StockVoucherKind $kind): string
    {
        return self::make('STR', $kind->code(), fn (string $ref) => StockVoucher::where('number', $ref)->exists());
    }

    /** Payment number, e.g. KTIRS/FIN/PAY/2027/0001 (one series per year). */
    public static function payment(): string
    {
        return self::make('FIN', 'PAY', fn (string $ref) => Payment::where('number', $ref)->exists());
    }

    /** Audit case number, e.g. KTIRS/TACD/AUD/2027/0001. */
    public static function auditCase(): string
    {
        return self::make((string) config('eoffice.tax_audit_department', 'TACD'), 'AUD', fn (string $ref) => AuditCase::where('number', $ref)->exists());
    }

    /** Enforcement case number, e.g. KTIRS/TACD/ENF/2027/0001. */
    public static function enforcement(): string
    {
        return self::make((string) config('eoffice.tax_audit_department', 'TACD'), 'ENF', fn (string $ref) => EnforcementCase::where('number', $ref)->exists());
    }

    /** Road taxes paper number when the platform gives none, e.g. KTIRS/RTD/VL/2027/0001. */
    public static function roadPaper(RoadListItem|RoadPaperKind $kind): string
    {
        return self::make((string) config('eoffice.road_taxes_department', 'RTD'), RoadListItem::paper($kind)->shortCode(), fn (string $ref) => RoadPaper::where('number', $ref)->exists());
    }

    /** Offence ticket number when the booklet gives none, e.g. KTIRS/RTD/OFF/2027/0001. */
    public static function offenceTicket(): string
    {
        return self::make((string) config('eoffice.road_taxes_department', 'RTD'), 'OFF', fn (string $ref) => OffenceTicket::where('number', $ref)->exists());
    }

    /** Tax administration numbers, e.g. KTIRS/PITD/ASM/2027/0001 (assessment), TCA (TCC application), TCC (certificate), OBJ, RFD. */
    public static function taxAdmin(string $type): string
    {
        $taken = match ($type) {
            'ASM' => fn (string $ref) => Assessment::where('number', $ref)->exists(),
            'TCA' => fn (string $ref) => TccApplication::where('number', $ref)->exists(),
            'TCC' => fn (string $ref) => TccApplication::where('tcc_number', $ref)->exists(),
            'OBJ' => fn (string $ref) => Objection::where('number', $ref)->exists(),
            'RFD' => fn (string $ref) => Refund::where('number', $ref)->exists(),
        };

        return self::make((string) config('eoffice.tax_admin_department', 'PITD'), $type, $taken);
    }

    /** Taxpayer Service numbers, e.g. KTIRS/TSD/CAS/2027/0001 (service desk case) or REG (taxpayer registration). */
    public static function taxpayerService(string $type): string
    {
        $taken = match ($type) {
            'CAS' => fn (string $ref) => ServiceCase::where('number', $ref)->exists(),
            'REG' => fn (string $ref) => TinRegistration::where('number', $ref)->exists(),
        };

        return self::make((string) config('eoffice.taxpayer_service_department', 'TSD'), $type, $taken);
    }

    /** ICT asset tag (AST) or help desk request number (TKT), e.g. KTIRS/ICTD/TKT/2026/0001. */
    public static function ict(string $type): string
    {
        $taken = match ($type) {
            'AST' => fn (string $ref) => IctAsset::where('tag', $ref)->exists(),
            'TKT' => fn (string $ref) => IctTicket::where('number', $ref)->exists(),
        };

        return self::make((string) config('eoffice.ict_department', 'ICTD'), $type, $taken);
    }

    /** Fleet number, trip request or maintenance job, e.g. KTIRS/AGSD/TRP/2027/0001. */
    /** Official travel: KTIRS/FAD/TRV/2026/0001. */
    public static function travel(): string
    {
        return self::make((string) config('eoffice.finance_department', 'FAD'), 'TRV', fn (string $ref) => TravelRequest::where('number', $ref)->exists());
    }

    public static function transport(string $type): string
    {
        $taken = match ($type) {
            'FLT' => fn (string $ref) => FleetVehicle::where('fleet_no', $ref)->exists(),
            'TRP' => fn (string $ref) => TripRequest::where('number', $ref)->exists(),
            'JOB' => fn (string $ref) => FleetJob::where('number', $ref)->exists(),
        };

        return self::make((string) config('eoffice.transport_department', 'AGSD'), $type, $taken);
    }

    /** Legal matter (MAT), request for advice (ADV) or agreement (AGR), e.g. KTIRS/LSD/MAT/2027/0001. */
    public static function legal(string $type): string
    {
        $taken = match ($type) {
            'MAT' => fn (string $ref) => LegalMatter::where('number', $ref)->exists(),
            'ADV' => fn (string $ref) => LegalAdviceRequest::where('number', $ref)->exists(),
            'AGR' => fn (string $ref) => LegalAgreement::where('number', $ref)->exists(),
        };

        return self::make((string) config('eoffice.legal_department', 'LSD'), $type, $taken);
    }

    /** Internal audit (ENG), audit query (AQ), finding (FND) or risk (RSK), e.g. KTIRS/IAU/AQ/2027/0001. */
    public static function internalAudit(string $type): string
    {
        $taken = match ($type) {
            'ENG' => fn (string $ref) => AuditEngagement::where('number', $ref)->exists(),
            'AQ' => fn (string $ref) => AuditQuery::where('number', $ref)->exists(),
            'FND' => fn (string $ref) => InternalAuditFinding::where('number', $ref)->exists(),
            'RSK' => fn (string $ref) => AuditRisk::where('number', $ref)->exists(),
        };

        return self::make((string) config('eoffice.internal_audit_department', 'IAU'), $type, $taken);
    }

    /** Purchase request, in the series of the department asking, e.g. KTIRS/PITD/PRQ/2027/0001. */
    public static function purchaseRequest(string $directorateCode): string
    {
        return self::make($directorateCode, 'PRQ', fn (string $ref) => PurchaseRequest::where('number', $ref)->exists());
    }

    /** Local purchase order (LPO) or contract (CON) issued by Procurement, e.g. KTIRS/PRC/LPO/2027/0001. */
    public static function purchaseOrder(string $type): string
    {
        return self::make((string) config('eoffice.procurement_series', 'PRC'), $type, fn (string $ref) => PurchaseOrder::where('number', $ref)->exists());
    }

    /** A disciplinary case: KTIRS/HCMD/DSC/{YEAR}/{SEQ}. */
    public static function disciplinaryCase(): string
    {
        return self::make((string) config('eoffice.hr_department', 'HCMD'), 'DSC', fn (string $ref) => DisciplinaryCase::where('number', $ref)->exists());
    }

    /** A training programme: KTIRS/HCMD/TRN/{YEAR}/{SEQ}. */
    public static function trainingProgramme(): string
    {
        return self::make((string) config('eoffice.hr_department', 'HCMD'), 'TRN', fn (string $ref) => TrainingProgramme::where('number', $ref)->exists());
    }

    /** A promotion letter: KTIRS/HCMD/PRM/{YEAR}/{SEQ}. */
    public static function promotionLetter(): string
    {
        return self::make((string) config('eoffice.hr_department', 'HCMD'), 'PRM', fn (string $ref) => PromotionCandidate::where('letter_number', $ref)->exists());
    }

    /** Confirmation of appointment: KTIRS/HCMD/CNF/{YEAR}/{SEQ}, used as the letter's reference too. */
    public static function confirmation(): string
    {
        return self::make((string) config('eoffice.hr_department', 'HCMD'), 'CNF', fn (string $ref) => Confirmation::where('number', $ref)->exists());
    }

    /** Staff ID card number, e.g. KTIRS/ID/00001: numbered on, not by year, and short enough for the card. */
    public static function idCard(): string
    {
        $n = self::next('IDCARD');
        do {
            $number = 'KTIRS/ID/'.str_pad((string) $n, 5, '0', STR_PAD_LEFT);
            $n++;
        } while (IdCard::where('number', $number)->exists());

        return $number;
    }

    /** Fixed-asset tag, e.g. KTIRS/FA/GEN/0001: numbered on in each category, not by year. */
    public static function assetTag(string $categoryCode): string
    {
        $n = self::next("FA|{$categoryCode}");
        do {
            $tag = 'KTIRS/FA/'.$categoryCode.'/'.str_pad((string) $n, 4, '0', STR_PAD_LEFT);
            $n++;
        } while (FixedAsset::where('tag', $tag)->exists());

        return $tag;
    }

    /** Meeting number, in the committee's series, e.g. KTIRS/EXCOM/MTG/2027/0001. */
    public static function meeting(string $committeeCode): string
    {
        return self::make($committeeCode, 'MTG', fn (string $ref) => Meeting::where('number', $ref)->exists());
    }

    /** Dispatch register number, e.g. KTIRS/REG/DIS/2027/0001. */
    public static function dispatch(): string
    {
        return self::make(self::REGISTRY, 'DSP', fn (string $ref) => Dispatch::where('dispatch_number', $ref)->exists());
    }

    /**
     * New file number from the file number format, e.g. KTIRS/PITD/POL/0001.
     * The running number is per directorate and category and never resets.
     */
    public static function file(?string $directorateAbbr, FileCategory $category): string
    {
        $dir = $directorateAbbr ?: 'EC';
        $number = self::next("FILE|{$dir}|{$category->code()}");
        $padding = (int) Setting::get('reference_seq_padding', 4);
        $format = (string) (Setting::get('file_number_format') ?: 'KTIRS/{DIR}/{CAT}/{SEQ}');
        $fileNumber = strtr($format, [
            '{DIR}' => $dir,
            '{CAT}' => $category->code(),
            '{YEAR}' => now()->format('Y'),
            '{SEQ}' => str_pad((string) $number, $padding, '0', STR_PAD_LEFT),
        ]);
        while (OfficeFile::withTrashed()->where('file_number', $fileNumber)->exists()) {
            $fileNumber .= '-'.$number;
        }

        return $fileNumber;
    }

    /** Disposal (destruction of closed files) reference, e.g. KTIRS/REG/DIS/2027/0001. */
    /** Public Relations: request (PRQ), press release (PR) or campaign (CMP), e.g. KTIRS/PRU/PR/2027/0001. */
    public static function publicRelations(string $type): string
    {
        $taken = match ($type) {
            'PRQ' => fn (string $ref) => PrRequest::where('number', $ref)->exists(),
            'PR' => fn (string $ref) => PressRelease::where('number', $ref)->exists(),
            'CMP' => fn (string $ref) => PrCampaign::where('number', $ref)->exists(),
        };

        return self::make((string) config('eoffice.pr_department', 'PRU'), $type, $taken);
    }

    /** Security: gate pass (GP) or incident report (INC), e.g. KTIRS/SEU/INC/2027/0001. */
    public static function security(string $type): string
    {
        $taken = match ($type) {
            'GP' => fn (string $ref) => GatePass::where('number', $ref)->exists(),
            'INC' => fn (string $ref) => SecurityIncident::where('number', $ref)->exists(),
        };

        return self::make((string) config('eoffice.security_department', 'SEU'), $type, $taken);
    }

    /** Non-Tax Revenue: a reminder letter to an MDA, e.g. KTIRS/NTRD/REM/2027/0001. */
    public static function ntrReminder(): string
    {
        return self::make((string) config('eoffice.ntr_department', 'NTRD'), 'REM', fn (string $ref) => NtrFollowUp::where('number', $ref)->exists());
    }

    /** Planning, Research & Statistics: a request for data, e.g. KTIRS/PRSD/DR/2027/0001. */
    public static function dataRequest(): string
    {
        return self::make((string) config('eoffice.planning_department', 'PRSD'), 'DR', fn (string $ref) => DataRequest::where('number', $ref)->exists());
    }

    /** Planning, Research & Statistics: a research project (RES) or a revenue forecast (FCT). */
    public static function planning(string $type): string
    {
        $taken = match ($type) {
            'RES' => fn (string $ref) => ResearchProject::where('number', $ref)->exists(),
            'FCT' => fn (string $ref) => RevenueForecast::where('number', $ref)->exists(),
        };

        return self::make((string) config('eoffice.planning_department', 'PRSD'), $type, $taken);
    }

    /** Revenue Accounting: a payment into the State account, e.g. KTIRS/RAD/SAP/2027/0001. */
    public static function remittance(): string
    {
        return self::make((string) config('eoffice.revenue_accounting_department', 'RAD'), 'SAP', fn (string $ref) => StateRemittance::withTrashed()->where('reference', $ref)->exists());
    }

    /** Revenue Accounting: the monthly schedule to the Accountant-General, e.g. KTIRS/RAD/SCH/2027/0001. */
    public static function remittanceSchedule(): string
    {
        return self::make((string) config('eoffice.revenue_accounting_department', 'RAD'), 'SCH', fn (string $ref) => RemittanceSchedule::where('reference', $ref)->exists());
    }

    public static function disposal(): string
    {
        return self::make(self::REGISTRY, 'DIS', fn (string $ref) => Disposal::where('reference', $ref)->exists());
    }

    /** A directive, by the issuer's office: e.g. KTIRS/EC/DIR/2027/0001, KTIRS/FOD/DIR/2027/0003. */
    public static function directive(User $issuer): string
    {
        return self::make(self::officeOf($issuer), 'DIR', fn (string $ref) => Directive::where('number', $ref)->exists());
    }

    /** A task, by the office of the officer doing it: e.g. KTIRS/FOD/TSK/2027/0012. */
    public static function task(User $assignee): string
    {
        return self::make(self::officeOf($assignee), 'TSK', fn (string $ref) => Task::where('number', $ref)->exists());
    }

    /** An intelligence case: KTIRS/IIU/INT/2027/0001. */
    public static function intelCase(): string
    {
        return self::make((string) config('eoffice.intelligence_department', 'IIU'), 'INT', fn (string $ref) => IntelCase::where('number', $ref)->exists());
    }

    /** Information given to Intelligence & Investigation: KTIRS/IIU/INF/2027/0001. */
    public static function intelTip(): string
    {
        return self::make((string) config('eoffice.intelligence_department', 'IIU'), 'INF', fn (string $ref) => IntelTip::where('number', $ref)->exists());
    }

    /** The short name of a person's office: EC, an ED's directorate, or their department. */
    public static function officeOf(User $user): string
    {
        if ($user->isEc()) {
            return 'EC';
        }
        if ($user->isEd() && ($ed = ExecutiveDirectorate::where('ed_user_id', $user->id)->first())) {
            return (string) ($ed->abbreviation ?: 'ED');
        }

        return (string) ($user->directorate?->abbreviation ?: 'EC');
    }

    private static function make(string $dir, string $type, callable $taken): string
    {
        $year = now()->format('Y');
        $number = self::next("{$dir}|{$type}|{$year}");

        $padding = (int) Setting::get('reference_seq_padding', 4);
        $reference = strtr((string) Setting::get('reference_format'), [
            '{DIR}' => $dir,
            '{TYPE}' => $type,
            '{YEAR}' => $year,
            '{SEQ}' => str_pad((string) $number, $padding, '0', STR_PAD_LEFT),
        ]);

        // Guard against a format that does not make references unique (e.g. no {DIR})
        while ($taken($reference)) {
            $reference .= '-'.$number;
        }

        return $reference;
    }

    private static function next(string $scope): int
    {
        return DB::transaction(function () use ($scope) {
            DocumentSequence::query()->insertOrIgnore([
                'scope' => $scope, 'last_number' => 0, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $sequence = DocumentSequence::where('scope', $scope)->lockForUpdate()->first();
            $sequence->increment('last_number');

            return $sequence->last_number;
        });
    }
}
