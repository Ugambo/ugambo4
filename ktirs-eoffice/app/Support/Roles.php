<?php

namespace App\Support;

/**
 * Functional roles (held in addition to a rank) and the permissions they grant.
 * Stored with spatie/laravel-permission; this class is the single source of names.
 */
final class Roles
{
    public const SUPER_ADMIN = 'super_admin';

    public const HR = 'hr';

    public const REGISTRY = 'registry';

    public const SECRETARY = 'secretary';

    public const AUDITOR = 'auditor';

    public const STOREKEEPER = 'storekeeper';

    public const REVENUE_ACCOUNTING = 'revenue_accounting';

    public const ACCOUNTS = 'accounts';

    public const TAX_AUDITOR = 'tax_auditor';

    public const TAX_AUDIT_MANAGER = 'tax_audit_manager';

    public const ROAD_TAX_OFFICER = 'road_tax_officer';

    public const ROAD_TAX_MANAGER = 'road_tax_manager';

    public const TAX_OFFICER = 'tax_officer';

    public const TAX_ADMIN_MANAGER = 'tax_admin_manager';

    public const TAXPAYER_SERVICE_OFFICER = 'taxpayer_service_officer';

    public const TAXPAYER_SERVICE_MANAGER = 'taxpayer_service_manager';

    public const ICT_OFFICER = 'ict_officer';

    public const ICT_MANAGER = 'ict_manager';

    public const TRANSPORT_OFFICER = 'transport_officer';

    public const TRANSPORT_MANAGER = 'transport_manager';

    public const LEGAL_OFFICER = 'legal_officer';

    public const LEGAL_MANAGER = 'legal_manager';

    public const INTERNAL_AUDIT_MANAGER = 'internal_audit_manager';

    public const PROCUREMENT_OFFICER = 'procurement_officer';

    public const PROCUREMENT_MANAGER = 'procurement_manager';

    public const DISCIPLINE_OFFICER = 'discipline_officer';

    public const PR_OFFICER = 'pr_officer';

    public const SECURITY_OFFICER = 'security_officer';

    public const NTR_OFFICER = 'ntr_officer';

    public const PLANNING_OFFICER = 'planning_officer';

    /** Intelligence & Investigation (IIU): opens and works restricted cases. */
    public const INTEL_OFFICER = 'intel_officer';

    // Permissions
    public const MANAGE_USERS = 'manage users';

    public const MANAGE_ORG = 'manage organisation';

    public const MANAGE_SETTINGS = 'manage settings';

    public const MANAGE_DELEGATIONS = 'manage delegations';

    public const VIEW_AUDIT_LOG = 'view audit log';

    public const AUDIT_DOCUMENTS = 'audit documents';

    public const AUDIT_CONFIDENTIAL = 'audit confidential documents';

    public const MANAGE_REGISTRY = 'manage registry';

    public const HANDLE_HR = 'handle hr requests';

    /** Open files, keep the file register, issue and receive files. */
    public const MANAGE_FILES = 'manage files';

    /** Keep the standard letter and memo templates of every office. */
    public const MANAGE_TEMPLATES = 'manage letter templates';

    /** Register and maintain staff records, postings, status, leave. */
    public const MANAGE_STAFF = 'manage staff records';

    /** Keep the stores: items, receipts, issues against approved requisitions, returns, transfers, counts. */
    public const MANAGE_STORES = 'manage stores';

    /** Read stock, vouchers and stores reports (without changing anything). */
    public const VIEW_STORES = 'view stores';

    /** Accept or query monthly collection returns; set targets, tax heads and revenue offices. */
    public const MANAGE_REVENUE = 'manage revenue';

    /** Read every office's returns and the revenue reports. */
    public const VIEW_REVENUE = 'view revenue';

    /** Keep the budget, record payments of approved vouchers, reverse them, close vouchers. */
    public const MANAGE_FINANCE = 'manage finance';

    /** Read the whole budget, every payment and the finance reports. */
    public const VIEW_FINANCE = 'view finance';

    /** Work audit cases, compliance visits and employers' returns (Tax Audit & Compliance). */
    public const DO_TAX_AUDIT = 'do tax audit';

    /** Approve audit plans, assign teams, close and reopen cases, refer to Legal. */
    public const MANAGE_TAX_AUDIT = 'manage tax audit';

    /** Read every audit case, enforcement case and the tax audit reports. */
    public const VIEW_TAX_AUDIT = 'view tax audit';

    /** Register vehicles, issue papers and plates, record offences and bank lodgements at one's office (Road Taxes). */
    public const DO_ROAD_TAX = 'do road taxes';

    /** Keep the fee schedule, the plate stock and agents; approve commission; explain banking variances; any office. */
    public const MANAGE_ROAD_TAX = 'manage road taxes';

    /** Read every office's road taxes and the road taxes reports. */
    public const VIEW_ROAD_TAX = 'view road taxes';

    /** Keep taxpayers, raise assessments, receive TCC applications, objections and refund claims at one's office. */
    public const DO_TAX_ADMIN = 'do tax administration';

    /** Issue assessments; decide TCCs, objections and refunds; any office. */
    public const MANAGE_TAX_ADMIN = 'manage tax administration';

    /** Read every office's taxpayers, assessments, TCCs, objections and refunds. */
    public const VIEW_TAX_ADMIN = 'view tax administration';

    /** Read the taxpayer register and each taxpayer's assessments and receipts (tax auditors). */
    public const VIEW_TAXPAYERS = 'view taxpayers';

    /** Take enquiries and complaints, keep records of taxpayer registration on TMS, and record outreach, at one's office. */
    public const DO_TAXPAYER_SERVICE = 'do taxpayer service';

    /** Reassign and reopen any case, any office; delete outreach records. */
    public const MANAGE_TAXPAYER_SERVICE = 'manage taxpayer service';

    /** Read every office's service cases, registrations and outreach, and the reports. */
    public const VIEW_TAXPAYER_SERVICE = 'view taxpayer service';

    /** Work the ICT help desk; register, assign, move and repair equipment; keep licences. */
    public const DO_ICT = 'do ict';

    /** Assign requests to technicians, dispose of equipment, delete licences. */
    public const MANAGE_ICT = 'manage ict';

    /** Read the asset register, every help desk request, licences and the ICT reports. */
    public const VIEW_ICT = 'view ict';

    /** Allocate vehicles and drivers to approved trips, close trips, keep the fleet, fuel and maintenance records. */
    public const DO_TRANSPORT = 'do transport';

    /** Ground and dispose of vehicles, register drivers, delete records entered in error. */
    public const MANAGE_TRANSPORT = 'manage transport';

    /** Read the whole fleet, every trip, fuel and maintenance record and the transport reports. */
    public const VIEW_TRANSPORT = 'view transport';

    /** Open and conduct matters, give advice, keep the agreements register. */
    public const DO_LEGAL = 'do legal';

    /** Assign matters and requests for advice, close and reopen matters, terminate agreements. */
    public const MANAGE_LEGAL = 'manage legal';

    /** Read every matter, request for advice and agreement, and the legal reports. */
    public const VIEW_LEGAL = 'view legal';

    /** Conduct internal audits: issue audit queries, record findings, verify actions, check vouchers before payment. */
    public const DO_INTERNAL_AUDIT = 'do internal audit';

    /** Prepare the audit programme, assign audits, close audits and queries, refer queries to the EC, accept risks. */
    public const MANAGE_INTERNAL_AUDIT = 'manage internal audit';

    /** Read every audit, query and finding, and the internal audit reports. */
    public const VIEW_INTERNAL_AUDIT = 'view internal audit';

    /** Check needs, record quotations, issue orders, keep the suppliers register and the fixed-asset register. */
    public const DO_PROCUREMENT = 'do procurement';

    /** Award, suspend or blacklist suppliers, cancel orders, approve the disposal of fixed assets. */
    public const MANAGE_PROCUREMENT = 'manage procurement';

    /** Read every purchase request, order, supplier and fixed asset, and the procurement reports. */
    public const VIEW_PROCUREMENT = 'view procurement';

    /** Issue queries to any officer, set up disciplinary panels, record replies and appeals received on paper, read every case. */
    public const MANAGE_DISCIPLINE = 'manage discipline';

    /** Keep the training plan and programmes, approve nominations, record attendance, accept reports back. */
    public const MANAGE_TRAINING = 'manage training';

    /** Open and close the year's appraisal, change reporting officers, settle disagreements; run promotion exercises. */
    public const MANAGE_APPRAISAL = 'manage appraisal and promotion';

    /** Approve, print and hand over staff ID cards; record cards returned, lost or withdrawn. */
    public const MANAGE_ID_CARDS = 'manage id cards';

    /** Resolve attendance exceptions, correct days, record attendance for any officer. */
    public const MANAGE_ATTENDANCE = 'manage attendance';

    /** Read everyone's attendance (registers and reports). */
    public const VIEW_ATTENDANCE = 'view attendance';

    /** Read the full nominal roll (without editing). */
    public const VIEW_STAFF = 'view staff records';

    /** Public Relations: handle requests, draft press releases, keep the calendar and media coverage. */
    public const DO_PR = 'do public relations';

    /** Read all of Public Relations' records. */
    public const VIEW_PR = 'view public relations';

    /** Security: keep the gate log, check gate passes, handle incidents and the keys register. */
    public const DO_SECURITY = 'do security';

    /** Read all of Security's records. */
    public const VIEW_SECURITY = 'view security';

    /** Non-Tax Revenue: keep the register of MDAs, record and check their returns, follow them up. */
    public const DO_NTR = 'do non-tax revenue';

    /** Read Non-Tax Revenue's register, returns and follow-ups. */
    public const VIEW_NTR = 'view non-tax revenue';

    /** Planning, Research & Statistics: prepare the annual plan, follow progress, handle requests for data. */
    public const DO_PLANNING = 'do planning';

    /** Read the whole annual plan and the data requests log. */
    public const VIEW_PLANNING = 'view planning';

    /** Intelligence: open cases and work on restricted ones. There is deliberately no "view all" permission: cases are opened to people by name. */
    public const DO_INTEL = 'do intelligence';

    public static function labels(): array
    {
        return [
            self::SUPER_ADMIN => 'Super Admin (ICT)',
            self::HR => 'HR',
            self::REGISTRY => 'Registry/Records Officer',
            self::SECRETARY => 'Secretary/PA',
            self::AUDITOR => 'Internal auditor (audits, queries, findings; document audit rights)',
            self::STOREKEEPER => 'Storekeeper',
            self::REVENUE_ACCOUNTING => 'Revenue Accounting officer',
            self::ACCOUNTS => 'Accounts officer (Finance & Accounts)',
            self::TAX_AUDITOR => 'Tax auditor (Tax Audit & Compliance)',
            self::TAX_AUDIT_MANAGER => 'Tax audit manager (approves plans, assigns and closes cases)',
            self::ROAD_TAX_OFFICER => 'Road taxes officer (vehicles, papers, plates, offences at their office)',
            self::ROAD_TAX_MANAGER => 'Road taxes manager (fees, plate stock, agents, commission, all offices)',
            self::TAX_OFFICER => 'Tax officer (taxpayers, assessments, TCCs, objections, refunds at their office)',
            self::TAX_ADMIN_MANAGER => 'Tax administration manager (issues assessments, decides TCCs, objections, refunds)',
            self::TAXPAYER_SERVICE_OFFICER => 'Taxpayer service officer (enquiries, complaints, registration records, outreach at their office)',
            self::TAXPAYER_SERVICE_MANAGER => 'Taxpayer service manager (all offices; reassigns and reopens cases)',
            self::ICT_OFFICER => 'ICT officer (help desk requests, equipment register, licences)',
            self::ICT_MANAGER => 'ICT manager (assigns requests, disposes of equipment)',
            self::TRANSPORT_OFFICER => 'Transport officer (allocates vehicles and drivers, fuel, maintenance)',
            self::TRANSPORT_MANAGER => 'Transport manager (drivers, grounds and disposes of vehicles)',
            self::LEGAL_OFFICER => 'Legal officer (court matters, legal advice, agreements)',
            self::LEGAL_MANAGER => 'Legal manager (assigns matters and advice, closes matters)',
            self::INTERNAL_AUDIT_MANAGER => 'Internal audit manager (audit programme, assigns and closes audits, refers queries to the EC)',
            self::PROCUREMENT_OFFICER => 'Procurement officer (needs checks, quotations, orders, suppliers, fixed-asset register)',
            self::PROCUREMENT_MANAGER => 'Procurement manager (awards, suspends suppliers, cancels orders, approves asset disposal)',
            self::DISCIPLINE_OFFICER => 'Discipline officer (queries, disciplinary panels, case records; restricted)',
            self::PR_OFFICER => 'Public Relations officer (requests, press releases, campaigns, calendar, media coverage)',
            self::SECURITY_OFFICER => 'Security officer (gate log, gate passes, incidents, keys register)',
            self::NTR_OFFICER => 'Non-Tax Revenue officer (register of MDAs, their returns, reminders and follow-up)',
            self::PLANNING_OFFICER => 'Planning officer (annual plan, progress reports, requests for data)',
            self::INTEL_OFFICER => 'Intelligence officer (opens and works on intelligence cases; sees restricted cases and those they are named on)',
        ];
    }

    public static function label(string $role): string
    {
        return self::labels()[$role] ?? $role;
    }

    /** @return array<string, string[]> role => permissions */
    public static function matrix(): array
    {
        return [
            self::SUPER_ADMIN => [
                self::MANAGE_USERS,
                self::MANAGE_ORG,
                self::MANAGE_SETTINGS,
                self::MANAGE_DELEGATIONS,
                self::VIEW_AUDIT_LOG,
                self::MANAGE_TEMPLATES,
            ],
            self::HR => [self::HANDLE_HR, self::MANAGE_STAFF, self::VIEW_STAFF, self::MANAGE_TRAINING, self::MANAGE_APPRAISAL, self::MANAGE_ID_CARDS, self::MANAGE_ATTENDANCE, self::VIEW_ATTENDANCE],
            self::REGISTRY => [self::MANAGE_REGISTRY, self::MANAGE_FILES, self::MANAGE_TEMPLATES],
            self::SECRETARY => [],
            // Explicit audit rights over non-confidential documents. Confidential
            // access is a separate permission granted directly to a named user.
            self::AUDITOR => [self::DO_INTERNAL_AUDIT, self::VIEW_INTERNAL_AUDIT, self::AUDIT_DOCUMENTS, self::VIEW_AUDIT_LOG, self::VIEW_STAFF, self::VIEW_ATTENDANCE, self::VIEW_STORES, self::VIEW_REVENUE, self::VIEW_FINANCE, self::VIEW_ROAD_TAX, self::VIEW_ICT, self::VIEW_TRANSPORT, self::VIEW_PROCUREMENT, self::VIEW_SECURITY, self::VIEW_NTR, self::VIEW_PLANNING],
            self::STOREKEEPER => [self::MANAGE_STORES, self::VIEW_STORES],
            self::REVENUE_ACCOUNTING => [self::MANAGE_REVENUE, self::VIEW_REVENUE, self::VIEW_ROAD_TAX, self::VIEW_TAX_ADMIN, self::VIEW_NTR],
            self::ACCOUNTS => [self::MANAGE_FINANCE, self::VIEW_FINANCE],
            self::TAX_AUDITOR => [self::DO_TAX_AUDIT, self::VIEW_TAX_AUDIT, self::VIEW_TAXPAYERS],
            self::TAX_AUDIT_MANAGER => [self::MANAGE_TAX_AUDIT, self::DO_TAX_AUDIT, self::VIEW_TAX_AUDIT, self::VIEW_TAXPAYERS],
            self::ROAD_TAX_OFFICER => [self::DO_ROAD_TAX],
            self::ROAD_TAX_MANAGER => [self::MANAGE_ROAD_TAX, self::DO_ROAD_TAX, self::VIEW_ROAD_TAX],
            self::TAX_OFFICER => [self::DO_TAX_ADMIN],
            self::TAX_ADMIN_MANAGER => [self::MANAGE_TAX_ADMIN, self::DO_TAX_ADMIN, self::VIEW_TAX_ADMIN],
            self::TAXPAYER_SERVICE_OFFICER => [self::DO_TAXPAYER_SERVICE],
            self::TAXPAYER_SERVICE_MANAGER => [self::MANAGE_TAXPAYER_SERVICE, self::DO_TAXPAYER_SERVICE, self::VIEW_TAXPAYER_SERVICE],
            self::ICT_OFFICER => [self::DO_ICT, self::VIEW_ICT],
            self::ICT_MANAGER => [self::MANAGE_ICT, self::DO_ICT, self::VIEW_ICT],
            self::TRANSPORT_OFFICER => [self::DO_TRANSPORT, self::VIEW_TRANSPORT],
            self::TRANSPORT_MANAGER => [self::MANAGE_TRANSPORT, self::DO_TRANSPORT, self::VIEW_TRANSPORT],
            // Legal matters and advice are privileged: auditors are not given VIEW_LEGAL.
            self::LEGAL_OFFICER => [self::DO_LEGAL, self::VIEW_LEGAL],
            self::LEGAL_MANAGER => [self::MANAGE_LEGAL, self::DO_LEGAL, self::VIEW_LEGAL],
            self::INTERNAL_AUDIT_MANAGER => [self::MANAGE_INTERNAL_AUDIT, self::DO_INTERNAL_AUDIT, self::VIEW_INTERNAL_AUDIT, self::AUDIT_DOCUMENTS, self::VIEW_AUDIT_LOG,
                self::VIEW_STAFF, self::VIEW_ATTENDANCE, self::VIEW_STORES, self::VIEW_REVENUE, self::VIEW_FINANCE, self::VIEW_ROAD_TAX, self::VIEW_ICT, self::VIEW_TRANSPORT, self::VIEW_PROCUREMENT, self::VIEW_SECURITY, self::VIEW_NTR, self::VIEW_PLANNING],
            self::PROCUREMENT_OFFICER => [self::DO_PROCUREMENT, self::VIEW_PROCUREMENT],
            self::PROCUREMENT_MANAGER => [self::MANAGE_PROCUREMENT, self::DO_PROCUREMENT, self::VIEW_PROCUREMENT],
            self::DISCIPLINE_OFFICER => [self::MANAGE_DISCIPLINE, self::VIEW_STAFF],
            self::PR_OFFICER => [self::DO_PR, self::VIEW_PR],
            self::SECURITY_OFFICER => [self::DO_SECURITY, self::VIEW_SECURITY],
            self::NTR_OFFICER => [self::DO_NTR, self::VIEW_NTR],
            self::PLANNING_OFFICER => [self::DO_PLANNING, self::VIEW_PLANNING],
            // Intelligence cases are opened to people by name: no other role, auditors included, reads them.
            self::INTEL_OFFICER => [self::DO_INTEL],
        ];
    }

    /** @return string[] */
    public static function allPermissions(): array
    {
        $all = [];
        foreach (self::matrix() as $perms) {
            $all = array_merge($all, $perms);
        }
        $all[] = self::AUDIT_CONFIDENTIAL;

        return array_values(array_unique($all));
    }
}
