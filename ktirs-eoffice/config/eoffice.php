<?php

/*
|--------------------------------------------------------------------------
| KTIRS e-Office defaults
|--------------------------------------------------------------------------
| These are the starting values. Most of them can be changed by the Super
| Admin under Admin → Settings; the saved value then takes precedence.
*/

return [

    // Organisation details used on screens and the PDF letterhead
    'org_name' => env('EOFFICE_ORG_NAME', 'Katsina State Internal Revenue Service'),
    'org_short_name' => 'KTIRS',
    'org_address' => 'No. 1 Abba Musa Rimi Way, off Kano Road, by Liyafa Roundabout, P.M.B. 2029, Katsina, Nigeria',
    'org_phone' => '080 350 48671',
    'org_email' => 'info@irs.kt.gov.ng',
    'org_slogan' => 'Home of Heritage and Hospitality',
    'letterhead_band' => 'department',
    'voucher_admin_code' => '02200080010',
    'voucher_social_code' => '',
    'voucher_law_code' => '',
    'voucher_fund_code' => '',
    'voucher_functional_code' => '',
    'voucher_program_code' => '',
    'voucher_program_code_2' => '',
    'org_website' => 'irs.kt.gov.ng',
    'state_name' => 'Katsina State Government',

    // Public landing page (Phase 31)
    'landing_enabled' => '1',
    'landing_hero_title' => '',
    'landing_hero_subtitle' => 'Digital Administration & Paperless Office',
    'landing_hero_text' => 'A secure, paperless office unifying staff records, approvals, correspondence and service delivery across the Service.',
    'landing_about' => '',
    'landing_office_hours' => 'Monday – Friday, 8:00am – 4:00pm',
    'landing_footer_text' => 'Digital Administration & Paperless Office',
    'landing_show_structure' => '1',
    'landing_tax_assistance' => '1',

    // Workflow
    'sla_working_days' => 3,
    'reference_format' => 'KTIRS/{DIR}/{TYPE}/{YEAR}/{SEQ}',
    'file_number_format' => 'KTIRS/{DIR}/{CAT}/{SEQ}',
    'reference_seq_padding' => 4,
    'require_file' => '1',
    'public_holidays' => '',

    // Uploads
    'max_upload_mb' => 10,
    'allowed_extensions' => 'pdf,jpg,jpeg,png,docx,xlsx',

    // Security
    'session_idle_minutes' => (int) env('SESSION_LIFETIME', 30),
    'login_max_attempts' => 5,
    'login_lockout_minutes' => 15,
    'password_min_length' => 8,

    /*
    | Two-step sign-in (a 6-digit code from an authenticator app). Anyone may turn it on in My profile.
    | When enforced, these ranks (and Super Admins) must set it up before they can do anything else.
    | Enforced by default in production only, so the demo can be explored without a phone.
    */
    'two_factor_enforce' => (bool) env('EOFFICE_TWO_FACTOR_ENFORCE', env('APP_ENV') === 'production'),
    /*
    | Backups (php artisan eoffice:backup, nightly at 01:30): the database and stored files, in
    | storage/app/backups. Set a password to encrypt them (AES-256), and a second folder to copy them to.
    */
    'backup_keep_days' => (int) env('EOFFICE_BACKUP_KEEP_DAYS', 14),
    'backup_password' => env('EOFFICE_BACKUP_PASSWORD'),
    'backup_copy_to' => env('EOFFICE_BACKUP_COPY_TO'),

    // Everyone, for security (the Service's decision); narrow it with e.g. EOFFICE_TWO_FACTOR_RANKS=ec,ed,director
    'two_factor_ranks' => array_filter(array_map('trim', explode(',', (string) env('EOFFICE_TWO_FACTOR_RANKS', 'ec,ed,director,hod,staff')))),

    // Verification page: 'public' (limited details, no login) or 'login'
    'verify_mode' => 'public',

    // HR (editable in Admin → Settings)
    'retirement_age' => 60,
    'max_service_years' => 35,
    'senior_grade_level' => 7,
    'revenue_return_due_day' => 10,

    // Finance: 'warn' or 'block' a final approval that would overspend the voucher's budget line
    'budget_control' => 'warn',

    // Tax Audit & Compliance
    'audit_response_days' => 21,
    'tax_audit_papers_reviewed' => '1',
    'tax_audit_department' => env('EOFFICE_TAX_AUDIT_DEPARTMENT', 'TACD'),
    'road_taxes_department' => env('EOFFICE_ROAD_TAXES_DEPARTMENT', 'RTD'),
    'roadtax_low_plate_stock' => 20,
    'roadtax_banking_days' => 2,
    'roadtax_expiry_notice_days' => 30,
    'legal_department' => env('EOFFICE_LEGAL_DEPARTMENT', 'LSD'),
    'tax_admin_department' => env('EOFFICE_TAX_ADMIN_DEPARTMENT', 'PITD'),
    'assessment_due_days' => 30,
    'objection_days' => 30,
    'tcc_days' => 14,
    'refund_ec_threshold' => 1000000,
    'reconcile_days' => 5,
    'taxpayer_service_department' => env('EOFFICE_TAXPAYER_SERVICE_DEPARTMENT', 'TSD'),
    'service_case_days' => 5,
    'complaint_days' => 3,
    'registration_days' => 3,
    'ict_department' => env('EOFFICE_ICT_DEPARTMENT', 'ICTD'),
    'ict_days_high' => 1,
    'ict_days_normal' => 3,
    'ict_days_low' => 5,
    'ict_autoclose_days' => 5,
    'ict_licence_notice_days' => 30,
    'ict_disposal_approver' => 'ec',
    'transport_department' => env('EOFFICE_TRANSPORT_DEPARTMENT', 'AGSD'),

    // Travel: the directorate whose staff set the allowance rates and day trip rules (with Super Admins)
    'travel_rates_directorate' => env('EOFFICE_TRAVEL_RATES_DIRECTORATE', 'AGSD'),
    'transport_unit' => env('EOFFICE_TRANSPORT_UNIT', 'AGSD-TRN'),
    'transport_papers_notice_days' => 30,
    'transport_service_notice_days' => 14,
    'transport_service_notice_km' => 500,
    'transport_service_interval_km' => 5000,
    'transport_service_interval_months' => 6,
    'file_loan_max_days' => 90,
    'legal_advice_days' => 10,
    'legal_advice_urgent_days' => 2,
    'legal_referral_days' => 5,
    'legal_agreement_notice_days' => 60,
    'internal_audit_department' => env('EOFFICE_INTERNAL_AUDIT_DEPARTMENT', 'IAU'),
    'pr_department' => env('EOFFICE_PR_DEPARTMENT', 'PRU'),
    'security_department' => env('EOFFICE_SECURITY_DEPARTMENT', 'SEU'),
    'intelligence_department' => env('EOFFICE_INTELLIGENCE_DEPARTMENT', 'IIU'),
    'ntr_department' => env('EOFFICE_NTR_DEPARTMENT', 'NTRD'),
    // Text messages (SMS). Staff opt in on their profile. The "log" driver (the default) sends nothing: it writes the
    // message to the log. "http" posts to a generic SMS gateway; set its address, token and field names below in .env.
    'sms' => [
        'enabled' => (bool) env('SMS_ENABLED', true),
        'driver' => env('SMS_DRIVER', 'log'),
        'sender' => env('SMS_SENDER', 'KTIRS'),
        'country_code' => env('SMS_COUNTRY_CODE', '234'),
        'http' => [
            'url' => env('SMS_HTTP_URL'),
            'token' => env('SMS_HTTP_TOKEN'),
            'to_field' => env('SMS_HTTP_TO_FIELD', 'to'),
            'from_field' => env('SMS_HTTP_FROM_FIELD', 'from'),
            'text_field' => env('SMS_HTTP_TEXT_FIELD', 'message'),
        ],
    ],
    'revenue_accounting_department' => env('EOFFICE_REVENUE_ACCOUNTING_DEPARTMENT', 'RAD'),
    'remittance_due_day' => 10,
    'remittance_addressee' => "The Accountant-General\nOffice of the Accountant-General\nKatsina State",
    'planning_department' => env('EOFFICE_PLANNING_DEPARTMENT', 'PRSD'),
    'internal_audit_query_days' => 10,
    'internal_audit_response_days' => 10,
    'internal_audit_voucher_check' => '0',
    'ia_risk_review_months' => 6,
    'ia_risk_review_months_high' => 3,
    'internal_audit_papers_reviewed' => '1',
    // Procurement: the department and unit that buy for the Service and keep the fixed-asset register
    'procurement_department' => env('EOFFICE_PROCUREMENT_DEPARTMENT', 'AGSD'),
    'procurement_unit' => env('EOFFICE_PROCUREMENT_UNIT', 'AGSD-PRC'),
    'procurement_director_limit' => 250000,
    'procurement_ed_limit' => 2000000,
    'procurement_min_quotations' => 3,
    'asset_service_notice_days' => 14,
    'procurement_delivery_days' => 14,
    'procurement_decision_days' => 3,

    // HR discipline and training: run by Human Capital Management
    'hr_department' => env('EOFFICE_HR_DEPARTMENT', 'HCMD'),
    'discipline_reply_days' => 3,
    'discipline_appeal_days' => 10,
    'discipline_decision_days' => 5,
    'training_report_days' => 10,

    // HR appraisal, promotion and ID cards
    'appraisal_acknowledge_days' => 5,
    'appraisal_chase_days' => 5,
    // The factors the reporting officer scores, each from 1 (poor) to 5 (outstanding)
    'appraisal_factors' => [
        'knowledge' => 'Knowledge of the job',
        'quality' => 'Quality of work',
        'output' => 'Output: amount of work done',
        'timeliness' => 'Meeting deadlines',
        'initiative' => 'Initiative and drive',
        'judgement' => 'Judgement and problem solving',
        'relations' => 'Relations with colleagues and taxpayers',
        'attendance' => 'Punctuality and attendance',
        'integrity' => 'Integrity and confidentiality',
        'leadership' => 'Supervision and leadership (or readiness for it)',
    ],
    'promotion_years_junior' => 2,
    'promotion_years_senior' => 3,
    'promotion_years_management' => 4,
    'promotion_min_score' => '2.5',
    'promotion_appraisal_years' => 2,
    'promotion_exam_from_grade' => 7,
    'promotion_pass_mark' => 60,
    'promotion_skip_grades' => '11',
    'hr_probation_months' => 24,
    'hr_confirmation_notice_days' => 60,
    'hr_confirmation_report_days' => 10,
    'hr_confirmation_extension_months' => 6,
    'hr_confirmation_approver' => 'ec',
    'id_card_valid_years' => 4,
    'id_card_notice_days' => 30,
    // Attendance (Phase 24)
    'attendance_starts_on' => null,
    'attendance_work_start' => '08:00',
    'attendance_work_end' => '16:00',
    'attendance_grace_minutes' => 15,
    'attendance_explain_days' => 2,
    'attendance_exempt' => 'ec',
    'attendance_networks' => null,
    'attendance_clock_method' => 'both',
    // Directives and tasks (Phase 25)
    'directive_days' => 10,
    'directive_urgent_days' => 3,
    'directive_review_days' => 2,

    // Intelligence & Investigation
    'intel_case_days' => 20,
    'intel_tip_days' => 2,
    'intel_escalation_days' => 5,
    // ID card design (Phase 23): the portrait card of the earlier KTIRS-DAS system
    'id_card_primary' => '#1266B1',
    'id_card_dark' => '#103B68',
    'id_card_heading' => 'Katsina State Government',
    'id_card_terms' => 'This card remains the property of the issuing organization. If found, please return it to the address shown.',
    'id_card_signatory_name' => null,
    'id_card_signatory_title' => 'Executive Chairman',
    'meeting_action_days' => 10,
    'meeting_minutes_days' => 5,
    'reply_owed_days' => 10,
    'reply_owed_urgent_days' => 3,
    'reply_awaited_days' => 15,

    // Official travel and imprest
    'finance_department' => env('EOFFICE_FINANCE_DEPARTMENT', 'FAD'),
    'travel_retire_days' => 10,
    'travel_ec_threshold' => 1000000,

    /*
    | Directorate registers: besides the people in a document's trail, these may
    | read (not act on) a directorate's non-confidential activities:
    |  heads        – the Director of the originating directorate, and the HOD of its department
    |  supervising_ed – the Executive Director the directorate reports to
    */
    'registers' => [
        'heads' => true,
        'supervising_ed' => true,
    ],

    /*
    | Who a user may send to (used from Phase 2). Each rule can be switched off.
    |  same_directorate  – anyone in the sender's own directorate
    |  directorate_heads – the Director (head) of any directorate
    |  hr                – anyone holding the HR role
    |  higher_ranks      – anyone of a more senior rank
    |  executives_to_anyone – the EC and EDs may send to anyone
    | Anyone may also return a document to a person already in its trail.
    */
    'routing' => [
        'executives_to_anyone' => true,   // EC and EDs may send to anyone (downward routing)
        'same_directorate' => true,
        'directorate_heads' => true,
        'hr' => true,
        'higher_ranks' => true,
    ],

    // Letters and records (Phase 19)
    // Department whose letterhead the certificate of destruction carries (Registry's)
    'records_department' => env('EOFFICE_RECORDS_DEPARTMENT', 'AGSD'),
    // Public Relations and Security (Phase 20)
    'press_release_approver' => 'ec',
    'pr_request_days' => 2,
    'campaign_report_days' => 14,
    'gate_names' => 'Main gate, Back gate',
    'key_return_time' => '18:00',
    // Non-Tax Revenue and Planning (Phase 21)
    'ntr_return_due_day' => 15,
    'ntr_check_days' => 5,
    'ntr_reminder_reply_days' => 14,
    'plan_update_days' => 10,
    'data_request_days' => 5,
    'data_release_approver' => 'head',
    'planning_kpi_report_days' => 10,
    'planning_kpi_amber_percent' => 90,
    'planning_research_approver' => 'head',
    'planning_forecast_approver' => 'ec',
    'planning_forecast_spread' => 10,

    'scan_text_enabled' => env('EOFFICE_SCAN_TEXT', true) ? '1' : '0',
    'ocr_language' => 'eng',
    'ocr_max_pages' => 20,
    'email_attachment_limit_mb' => 15,
    'retention_notice_days' => 90,
    'dormant_file_years' => 3,
    // Programs used to read attachments. Set full paths in .env if they are not on the PATH.
    'pdftotext_binary' => env('EOFFICE_PDFTOTEXT', 'pdftotext'),
    'pdftoppm_binary' => env('EOFFICE_PDFTOPPM', 'pdftoppm'),
    'tesseract_binary' => env('EOFFICE_TESSERACT', 'tesseract'),
    // Retention of closed files by category: [years after closing, action, note]. Editable on Records → Retention rules.
    'retention_defaults' => [
        'personal' => [10, 'review', 'Personal files of staff who have left; pension and service questions can come up for years.'],
        'policy' => [10, 'archive', 'Policies, board and management decisions: kept for good.'],
        'subject' => [7, 'review', null],
        'taxpayer' => [6, 'review', 'At least six years after the last year of assessment, as tax law allows assessments that far back.'],
        'administrative' => [5, 'destroy', 'Routine administration (stationery, vehicles, general correspondence).'],
        'legal' => [12, 'review', 'Check that no case or appeal is still running before anything is destroyed.'],
        'project' => [7, 'review', null],
        'other' => [5, 'review', null],
    ],
];
