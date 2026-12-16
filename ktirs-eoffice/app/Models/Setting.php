<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Key/value settings editable by the Super Admin. Values fall back to
 * config/eoffice.php when not saved. All rows are cached in one cache entry.
 */
class Setting extends Model
{
    use LogsActivity;

    protected $fillable = ['key', 'value'];

    public const CACHE_KEY = 'eoffice.settings';

    /**
     * Editable settings: key => [label, type, rules, group, help].
     * Types: text, textarea, int, select, bool, image.
     */
    // The travel settings (travel_retire_days, travel_ec_threshold) are set on Travel → Rates and settings, with the rates.

    public static function definitions(): array
    {
        return [
            'org_name' => ['Organisation name', 'text', ['required', 'string', 'max:150'], 'Organisation'],
            'org_short_name' => ['Short name', 'text', ['required', 'string', 'max:20'], 'Organisation'],
            'state_name' => ['State Government', 'text', ['required', 'string', 'max:120'], 'Organisation',
                'Shown above the Service\'s name on the landing page, the sign-in page and the footer, e.g. Katsina State Government.'],
            'org_address' => ['Address (letterhead)', 'textarea', ['nullable', 'string', 'max:300'], 'Organisation'],
            'org_phone' => ['Phone (letterhead)', 'text', ['nullable', 'string', 'max:60'], 'Organisation'],
            'org_email' => ['Email (letterhead)', 'text', ['nullable', 'email', 'max:120'], 'Organisation'],
            'org_website' => ['Website', 'text', ['nullable', 'string', 'max:120'], 'Organisation'],
            'org_slogan' => ['Slogan (foot of the letterhead)', 'text', ['nullable', 'string', 'max:120'], 'Organisation'],
            'letterhead_band' => ['Name in the letterhead band', 'select', ['required', 'in:department,directorate'], 'Organisation',
                'The coloured band under the address names the office the letter comes from: its department (e.g. Administration & General Services Department), or the directorate over it (e.g. Corporate Service Directorate).',
                ['department' => 'The department', 'directorate' => 'The directorate']],

            'landing_enabled' => ['Public landing page', 'select', ['required', 'in:0,1'], 'Landing page',
                'The page visitors see at the e-Office address, with the Service, its leadership and its online services, and a Staff login button. No: the address opens the sign-in page.',
                ['1' => 'Show the landing page', '0' => 'Go straight to the sign-in page']],
            'landing_hero_title' => ['Heading', 'text', ['nullable', 'string', 'max:150'], 'Landing page', 'Blank: the organisation name.'],
            'landing_hero_subtitle' => ['Line under the heading', 'text', ['nullable', 'string', 'max:150'], 'Landing page'],
            'landing_hero_text' => ['Introduction', 'textarea', ['nullable', 'string', 'max:500'], 'Landing page'],
            'landing_about' => ['About the Service', 'textarea', ['nullable', 'string', 'max:2000'], 'Landing page'],
            'landing_office_hours' => ['Office hours', 'text', ['nullable', 'string', 'max:100'], 'Landing page'],
            'landing_footer_text' => ['Footer text', 'textarea', ['nullable', 'string', 'max:300'], 'Landing page'],
            'landing_show_structure' => ['Show the directorates, departments and units', 'select', ['required', 'in:0,1'], 'Landing page', null, ['1' => 'Yes', '0' => 'No']],
            'landing_tax_assistance' => ['Show Tax Assistance (answers common questions and points to the right portal)', 'select', ['required', 'in:0,1'], 'Landing page',
                'Runs in the visitor\'s browser from a fixed list of answers: nothing is sent anywhere or saved.', ['1' => 'Yes', '0' => 'No']],

            'sla_working_days' => ['SLA (working days before an item is overdue)', 'int', ['required', 'integer', 'min:1', 'max:60'], 'Workflow'],
            'reference_format' => ['Reference number format', 'text', ['required', 'string', 'max:80', 'regex:/\{SEQ\}/'], 'Workflow',
                'Placeholders: {DIR} department code, {TYPE} MEMO/IN/OUT/HR, {YEAR}, {SEQ} running number. {SEQ} is required.'],
            'file_number_format' => ['File number format', 'text', ['required', 'string', 'max:80', 'regex:/\{SEQ\}/'], 'Workflow',
                'For new files. Placeholders: {DIR} department code (EC for the Chairman\'s office), {CAT} PF/POL/SF/TF/ADM/LEG/PRJ/GEN, {SEQ} running number. Existing paper files keep their own numbers.'],
            'require_file' => ['Every document goes into a file', 'select', ['required', 'in:0,1'], 'Workflow',
                'Required: a memo, letter, report, voucher or requisition cannot be sent without choosing its file, and nothing is closed until it is filed. Switch to optional only while files are being set up.',
                ['1' => 'Required', '0' => 'Optional']],
            'reference_seq_padding' => ['Running number digits', 'int', ['required', 'integer', 'min:2', 'max:8'], 'Workflow'],
            'file_loan_max_days' => ['Longest a file may be lent out (days)', 'int', ['required', 'integer', 'min:7', 'max:365'], 'Workflow'],
            'public_holidays' => ['Public holidays (not counted as working days)', 'textarea', ['nullable', 'string', 'max:2000', 'regex:/^[\d\-\s,]*$/'], 'Workflow',
                'Dates as YYYY-MM-DD, separated by commas or new lines, e.g. 2027-01-01, 2027-05-27.'],

            'max_upload_mb' => ['Maximum size per attachment (MB)', 'int', ['required', 'integer', 'min:1', 'max:100'], 'Uploads'],
            'allowed_extensions' => ['Allowed file types (comma-separated)', 'text', ['required', 'string', 'max:200', 'regex:/^\s*[a-z0-9]+(\s*,\s*[a-z0-9]+)*\s*$/i'], 'Uploads'],

            'retirement_age' => ['Retirement age (years)', 'int', ['required', 'integer', 'min:50', 'max:75'], 'HR'],
            'max_service_years' => ['Maximum years of service', 'int', ['required', 'integer', 'min:20', 'max:45'], 'HR',
                'Retirement falls on whichever comes first: the retirement age or this many years after first appointment.'],
            'senior_grade_level' => ['Senior staff from grade level', 'int', ['required', 'integer', 'min:2', 'max:17'], 'HR',
                'Used for leave entitlement (e.g. annual leave for junior and senior staff).'],

            'revenue_return_due_day' => ['Monthly collection returns due by day', 'int', ['required', 'integer', 'min:1', 'max:28'], 'Revenue',
                'Each office\'s return for a month is due by this day of the following month. Offices that have not sent it are reminded the next day.'],
            'remittance_due_day' => ['Collections paid into the State account by day', 'int', ['required', 'integer', 'min:1', 'max:28'], 'Revenue',
                'A month\'s collections are due in the State account by this day of the following month, with the certified schedule. Revenue Accounting is reminded after it.'],
            'remittance_addressee' => ['Remittance schedule goes to', 'textarea', ['required', 'string', 'max:300'], 'Revenue',
                'The addressee printed on the monthly schedule of payments into the State account, one line each.'],

            'voucher_admin_code' => ['Payment voucher: administrative sector code', 'text', ['nullable', 'string', 'max:14', 'regex:/^[0-9]*$/'], 'Finance',
                'Printed in the boxes of the KTT 44 payment voucher. The economic sector code comes from the voucher\'s budget line.'],
            'voucher_social_code' => ['Payment voucher: social sector code', 'text', ['nullable', 'string', 'max:10', 'regex:/^[0-9]*$/'], 'Finance'],
            'voucher_law_code' => ['Payment voucher: law & justice sector code', 'text', ['nullable', 'string', 'max:10', 'regex:/^[0-9]*$/'], 'Finance'],
            'voucher_fund_code' => ['Payment voucher: fund code', 'text', ['nullable', 'string', 'max:6', 'regex:/^[0-9]*$/'], 'Finance'],
            'voucher_functional_code' => ['Payment voucher: functional code', 'text', ['nullable', 'string', 'max:6', 'regex:/^[0-9]*$/'], 'Finance'],
            'voucher_program_code' => ['Payment voucher: program code', 'text', ['nullable', 'string', 'max:14', 'regex:/^[0-9]*$/'], 'Finance'],
            'voucher_program_code_2' => ['Payment voucher: second program code', 'text', ['nullable', 'string', 'max:10', 'regex:/^[0-9]*$/'], 'Finance'],
            'budget_control' => ['When a payment voucher exceeds its budget line', 'select', ['required', 'in:warn,block'], 'Finance',
                'warn: approvers and Finance see that the line does not have enough left. block: the final approval is refused until the budget is adjusted (supplementary budget or virement).',
                ['warn' => 'Warn the approver', 'block' => 'Refuse the final approval']],

            'audit_response_days' => ['Days a taxpayer has to answer audit findings', 'int', ['required', 'integer', 'min:7', 'max:90'], 'Tax audit',
                'The response date on the findings letter. The case lead is reminded when it passes without an answer.'],
            'tax_audit_papers_reviewed' => ['Working papers reviewed before audit findings are issued', 'select', ['required', 'in:0,1'], 'Tax audit',
                'When on, the findings cannot be sent to the taxpayer while any working paper on the case is not yet reviewed.', ['0' => 'Off', '1' => 'On']],

            'roadtax_low_plate_stock' => ['Warn when an office has fewer plates than', 'int', ['required', 'integer', 'min:0', 'max:10000'], 'Road taxes',
                'Road taxes managers are reminded to send number plates to an office whose stock falls below this.'],
            'roadtax_expiry_notice_days' => ['Days before a vehicle licence or paper expires to show it as expiring', 'int', ['required', 'integer', 'min:7', 'max:180'], 'Road taxes',
                'Used on the vehicle register, the dashboard and the expiring licences report.'],
            'roadtax_banking_days' => ['Days allowed to bank a day\'s road tax collections', 'int', ['required', 'integer', 'min:0', 'max:14'], 'Road taxes',
                'After this many days, an office whose banking does not match its collections, with no explanation, is reminded.'],

            'assessment_due_days' => ['Days to pay an assessment', 'int', ['required', 'integer', 'min:1', 'max:90'], 'Tax administration',
                'The date to pay on a notice of assessment, counted from the day it is issued.'],
            'objection_days' => ['Days a taxpayer has to object to an assessment', 'int', ['required', 'integer', 'min:7', 'max:90'], 'Tax administration',
                'An objection received later is marked late; the manager decides whether to hear it.'],
            'tcc_days' => ['Days to decide a TCC application', 'int', ['required', 'integer', 'min:1', 'max:60'], 'Tax administration',
                'Applications not decided in this time are shown as overdue and the manager is reminded.'],
            'refund_ec_threshold' => ['Refunds above this amount (₦) need the EC\'s approval', 'int', ['required', 'integer', 'min:0', 'max:1000000000'], 'Tax administration',
                'Up to this amount the tax administration manager approves a refund; above it, the Executive Chairman.'],
            'reconcile_days' => ['Days before an unmatched bank credit or receipt is flagged', 'int', ['required', 'integer', 'min:1', 'max:60'], 'Tax administration',
                'Revenue Accounting is reminded of bank credits and receipts not matched after this many days.'],

            'service_case_days' => ['Working days to resolve a service desk case', 'int', ['required', 'integer', 'min:1', 'max:30'], 'Taxpayer service',
                'Enquiries and requests not resolved in this time are overdue; the person it is assigned to and the manager are reminded. An urgent case is due the next working day.'],
            'complaint_days' => ['Working days to resolve a complaint', 'int', ['required', 'integer', 'min:1', 'max:30'], 'Taxpayer service',
                'The manager is told of every complaint when it is received.'],
            'registration_days' => ['Working days to register a taxpayer on TMS', 'int', ['required', 'integer', 'min:1', 'max:30'], 'Taxpayer service',
                'Registrations not recorded as done on TMS after this time are shown as overdue.'],

            'ict_days_high' => ['Working days to fix a high-priority ICT request', 'int', ['required', 'integer', 'min:1', 'max:30'], 'ICT help desk',
                'A critical request (nobody can work, a whole office is down) is due the same working day.'],
            'ict_days_normal' => ['Working days to fix a normal ICT request', 'int', ['required', 'integer', 'min:1', 'max:30'], 'ICT help desk'],
            'ict_days_low' => ['Working days to fix a low-priority ICT request', 'int', ['required', 'integer', 'min:1', 'max:60'], 'ICT help desk'],
            'ict_autoclose_days' => ['Working days before a resolved request closes by itself', 'int', ['required', 'integer', 'min:1', 'max:30'], 'ICT help desk',
                'If the person who asked neither confirms nor says it is still not fixed, the request is closed (unrated) after this time.'],
            'ict_licence_notice_days' => ['Days before a licence expires to start reminding', 'int', ['required', 'integer', 'min:7', 'max:180'], 'ICT help desk',
                'The ICT managers and the officer responsible are reminded at this many days, then 14, 7 and 1 day before, and on the day.'],
            'ict_disposal_approver' => ['Who approves disposing of ICT equipment', 'select', ['required', 'in:ec,ed,director'], 'ICT help desk',
                'An ICT manager proposes the disposal; this person approves it before it is carried out.',
                ['ec' => 'The Executive Chairman', 'ed' => 'The ED over ICT', 'director' => 'The Director of ICT']],

            'transport_papers_notice_days' => ['Days before vehicle papers or a driver\'s licence expire to start reminding', 'int', ['required', 'integer', 'min:7', 'max:180'], 'Transport',
                'Insurance, vehicle licence and roadworthiness. The transport officers are reminded at this many days, then 14, 7 and 1 day before, and on the day. A vehicle whose papers have expired cannot be given a trip.'],
            'transport_service_notice_days' => ['Days before a service falls due to start reminding', 'int', ['required', 'integer', 'min:1', 'max:60'], 'Transport'],
            'transport_service_notice_km' => ['Kilometres before a service falls due to start reminding', 'int', ['required', 'integer', 'min:50', 'max:5000'], 'Transport'],
            'transport_service_interval_km' => ['Usual kilometres between services', 'int', ['required', 'integer', 'min:1000', 'max:30000'], 'Transport',
                'Suggested as the next service when a service is closed; the transport officer can change it.'],
            'transport_service_interval_months' => ['Usual months between services', 'int', ['required', 'integer', 'min:1', 'max:24'], 'Transport',
                'Suggested as the next service date when a service is closed.'],

            'legal_advice_days' => ['Working days to give legal advice', 'int', ['required', 'integer', 'min:1', 'max:60'], 'Legal',
                'A request for an opinion or a review not answered in this time is overdue; the legal officer and the Director of Legal Services are reminded.'],
            'legal_advice_urgent_days' => ['Working days to give urgent legal advice', 'int', ['required', 'integer', 'min:1', 'max:10'], 'Legal'],
            'legal_referral_days' => ['Working days to open a matter on a case referred by Tax Audit', 'int', ['required', 'integer', 'min:1', 'max:30'], 'Legal',
                'The Director of Legal Services is reminded of referrals still without a matter after this time.'],
            'legal_agreement_notice_days' => ['Days before an agreement ends to start reminding', 'int', ['required', 'integer', 'min:7', 'max:365'], 'Legal',
                'Legal and the head of the department responsible are reminded at this many days, then 30, 14, 7 and 1 day before, and on the day.'],

            'internal_audit_query_days' => ['Working days to reply to an audit query', 'int', ['required', 'integer', 'min:1', 'max:60'], 'Internal audit',
                'Given as the reply-by date when Internal Audit issues a query; the officer queried and the head of the unit are reminded once it passes.'],
            'internal_audit_response_days' => ['Working days to respond to an audit finding', 'int', ['required', 'integer', 'min:1', 'max:60'], 'Internal audit',
                'The head of the unit has this long to give management\'s response and the action agreed, with who will do it and by when.'],
            'internal_audit_voucher_check' => ['Internal Audit checks payment vouchers before payment', 'select', ['required', 'in:0,1'], 'Internal audit',
                'When on, a finally approved voucher goes to Internal Audit first; Finance can pay it only once Audit has passed it.', ['0' => 'Off', '1' => 'On']],
            'ia_risk_review_months' => ['Months between reviews of a low or medium risk', 'int', ['required', 'integer', 'min:1', 'max:24'], 'Internal audit',
                'After a risk in the register is assessed or reviewed, its next review falls due this many months later. Internal Audit is reminded when it is due.'],
            'ia_risk_review_months_high' => ['Months between reviews of a high or critical risk', 'int', ['required', 'integer', 'min:1', 'max:24'], 'Internal audit',
                'Serious risks are looked at more often.'],
            'internal_audit_papers_reviewed' => ['Working papers reviewed before an audit report is issued', 'select', ['required', 'in:0,1'], 'Internal audit',
                'When on, the lead cannot issue the report while any working paper on the audit is not yet reviewed.', ['0' => 'Off', '1' => 'On']],

            'procurement_director_limit' => ['Highest purchase a Director approves (₦)', 'int', ['required', 'integer', 'min:0', 'max:1000000000'], 'Procurement',
                'A purchase request up to this sum is approved by the Director of the department asking; above it, by the Executive Director.'],
            'procurement_ed_limit' => ['Highest purchase an Executive Director approves (₦)', 'int', ['required', 'integer', 'min:0', 'max:10000000000'], 'Procurement',
                'Above this sum the Executive Chairman approves. A department under the EC\'s office goes straight from the Director to the EC.'],
            'asset_service_notice_days' => ['Days before a service is due that the asset shows as due', 'int', ['required', 'integer', 'min:1', 'max:90'], 'Procurement',
                'For fixed assets and ICT equipment: the Monday reminder and the maintenance lists show assets due within this many days.'],
            'procurement_min_quotations' => ['Quotations needed before an award', 'int', ['required', 'integer', 'min:1', 'max:10'], 'Procurement',
                'Procurement may award with fewer only by giving the reason (for example a sole supplier or an emergency), which is kept on the request.'],
            'procurement_delivery_days' => ['Days usually given to deliver', 'int', ['required', 'integer', 'min:1', 'max:365'], 'Procurement',
                'Suggested as the date on the order when the quotation does not say how long delivery takes; Procurement can change it.'],
            'procurement_decision_days' => ['Working days before a waiting request is chased', 'int', ['required', 'integer', 'min:1', 'max:30'], 'Procurement',
                'A request waiting this long for a recommendation, an approval or Procurement\'s check is raised again with whoever holds it.'],

            'discipline_reply_days' => ['Working days to reply to a query', 'int', ['required', 'integer', 'min:1', 'max:30'], 'HR discipline and training',
                'Suggested as the reply date when a query is issued; whoever issues it can give more time.'],
            'discipline_appeal_days' => ['Working days to appeal a decision', 'int', ['required', 'integer', 'min:1', 'max:60'], 'HR discipline and training',
                'An officer may appeal to the EC within this many working days of the decision; after that the case is closed.'],
            'discipline_decision_days' => ['Working days before a case waiting for action is chased', 'int', ['required', 'integer', 'min:1', 'max:30'], 'HR discipline and training',
                'A reply not considered, a panel report or a decision outstanding this long is raised again with whoever holds it.'],
            'training_report_days' => ['Working days to report back after training', 'int', ['required', 'integer', 'min:1', 'max:60'], 'HR discipline and training',
                'Each participant sends a short report, with the certificate, within this many working days of the last day.'],

            'appraisal_acknowledge_days' => ['Working days for an officer to sign their appraisal as seen', 'int', ['required', 'integer', 'min:1', 'max:30'], 'HR appraisal, promotion and ID cards',
                'After this the appraisal is completed as seen, and the officer can no longer record that they disagree.'],
            'appraisal_chase_days' => ['Working days before a waiting appraisal is chased', 'int', ['required', 'integer', 'min:1', 'max:30'], 'HR appraisal, promotion and ID cards',
                'An appraisal waiting this long with the reporting or countersigning officer (or a disagreement with HR) is raised again.'],
            'promotion_years_junior' => ['Years on grade before promotion: GL 1 to 6', 'int', ['required', 'integer', 'min:1', 'max:10'], 'HR appraisal, promotion and ID cards',
                'Counted from the date of present appointment or last promotion to the date the promotion takes effect.'],
            'promotion_years_senior' => ['Years on grade before promotion: GL 7 to 13', 'int', ['required', 'integer', 'min:1', 'max:10'], 'HR appraisal, promotion and ID cards'],
            'promotion_years_management' => ['Years on grade before promotion: GL 14 and above', 'int', ['required', 'integer', 'min:1', 'max:10'], 'HR appraisal, promotion and ID cards'],
            'promotion_appraisal_years' => ['Appraisals counted for promotion', 'int', ['required', 'integer', 'min:1', 'max:5'], 'HR appraisal, promotion and ID cards',
                'The average score of the officer\'s completed appraisals in this many most recent years.'],
            'promotion_min_score' => ['Lowest average appraisal score for promotion (1 to 5)', 'text', ['required', 'numeric', 'min:1', 'max:5'], 'HR appraisal, promotion and ID cards',
                '2.5 is "Good", 3.5 "Very good". Officers below it are listed as not eligible; HR may still recommend them, giving the reason.'],
            'promotion_exam_from_grade' => ['Promotion examination needed from grade level', 'int', ['required', 'integer', 'min:1', 'max:17'], 'HR appraisal, promotion and ID cards',
                'Promotion to this grade level or higher needs an examination or interview score at or above the pass mark.'],
            'promotion_pass_mark' => ['Promotion examination pass mark (out of 100)', 'int', ['required', 'integer', 'min:1', 'max:100'], 'HR appraisal, promotion and ID cards'],
            'promotion_skip_grades' => ['Grade levels skipped on promotion', 'text', ['nullable', 'string', 'max:40', 'regex:/^[0-9 ,]*$/'], 'HR appraisal, promotion and ID cards',
                'Grade levels not in use, separated by commas (e.g. 11): an officer on GL 10 is promoted to GL 12. HR can change the new grade for any officer.'],
            'hr_probation_months' => ['Months of probation before confirmation of appointment', 'int', ['required', 'integer', 'min:3', 'max:60'], 'HR appraisal, promotion and ID cards',
                'An officer falls due for confirmation this many months after their date of first appointment.'],
            'hr_confirmation_notice_days' => ['Days before the due date that confirmation appears on HR\'s list', 'int', ['required', 'integer', 'min:0', 'max:180'], 'HR appraisal, promotion and ID cards'],
            'hr_confirmation_report_days' => ['Working days for the head to send the confirmation report', 'int', ['required', 'integer', 'min:1', 'max:60'], 'HR appraisal, promotion and ID cards',
                'The head of the officer\'s department or unit is reminded once this passes.'],
            'hr_confirmation_extension_months' => ['Months probation is usually extended by', 'int', ['required', 'integer', 'min:1', 'max:24'], 'HR appraisal, promotion and ID cards',
                'Suggested when probation is extended; it can be changed each time.'],
            'hr_confirmation_approver' => ['Who approves confirmation of appointment', 'select', ['required', 'in:ec,director'], 'HR appraisal, promotion and ID cards',
                'HR recommends; this officer decides.', ['ec' => 'The Executive Chairman', 'director' => 'The Director of Human Capital Management']],
            'id_card_valid_years' => ['Years an ID card is valid', 'int', ['required', 'integer', 'min:1', 'max:10'], 'HR appraisal, promotion and ID cards'],
            'id_card_notice_days' => ['Days before expiry to remind about an ID card', 'int', ['required', 'integer', 'min:1', 'max:180'], 'HR appraisal, promotion and ID cards',
                'The officer is told to ask for a renewal this many days before their card expires.'],
            'id_card_primary' => ['Card colour (main)', 'text', ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'], 'ID card design', 'A colour code such as #1266B1.'],
            'id_card_dark' => ['Card colour (dark)', 'text', ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'], 'ID card design', 'Used for the bands and the name. A colour code such as #103B68.'],
            'id_card_heading' => ['Line under the name of the Service', 'text', ['nullable', 'string', 'max:80'], 'ID card design'],
            'id_card_terms' => ['Important information (back of the card)', 'textarea', ['required', 'string', 'max:300'], 'ID card design'],
            'id_card_signatory_name' => ['Name of the person who signs the cards', 'text', ['nullable', 'string', 'max:80'], 'ID card design',
                'Leave blank to print the name of the Executive Chairman on the user list. Upload the signature below.'],
            'id_card_signatory_title' => ['Title of the person who signs the cards', 'text', ['required', 'string', 'max:60'], 'ID card design'],

            'attendance_starts_on' => ['Mark absences from (date)', 'text', ['nullable', 'date_format:Y-m-d'], 'Attendance',
                'From this date (YYYY-MM-DD), anyone who must clock in and has not by the close of work is marked absent. Leave blank until staff have started clocking in: clocking in works either way.'],
            'attendance_work_start' => ['Work starts at', 'text', ['required', 'regex:/^([01]\\d|2[0-3]):[0-5]\\d$/'], 'Attendance', '24-hour time, e.g. 08:00.'],
            'attendance_work_end' => ['Work ends at', 'text', ['required', 'regex:/^([01]\\d|2[0-3]):[0-5]\\d$/'], 'Attendance', '24-hour time, e.g. 16:00. Days are closed at 17:35.'],
            'attendance_grace_minutes' => ['Minutes of grace', 'int', ['required', 'integer', 'min:0', 'max:120'], 'Attendance',
                'Clocking in up to this many minutes after the start is on time; clocking out up to this many minutes before the end is not leaving early.'],
            'attendance_explain_days' => ['Working days to explain an exception', 'int', ['required', 'integer', 'min:1', 'max:10'], 'Attendance',
                'An officer who was late, left early, was absent or did not clock out is asked to explain within this many working days; after that HR decides without it.'],
            'attendance_exempt' => ['Who does not clock in', 'select', ['required', 'in:none,ec,ec_ed,ec_ed_director'], 'Attendance',
                'They may still clock in, but are never marked absent or late.',
                ['none' => 'Everyone clocks in', 'ec' => 'The Executive Chairman', 'ec_ed' => 'The Executive Chairman and the EDs', 'ec_ed_director' => 'The Executive Chairman, the EDs and the Directors']],
            'attendance_networks' => ['Clock in only from these networks', 'textarea', ['nullable', 'string', 'max:1000', 'regex:/^[0-9A-Fa-f:.\\/\\s,]*$/'], 'Attendance',
                'Addresses or ranges of the office networks (e.g. 102.89.4.20, 10.10.0.0/16), separated by commas. Leave blank to allow clocking in from anywhere.'],

            'attendance_clock_method' => ['How staff clock in', 'select', ['required', 'in:device,both'], 'Attendance',
                'With fingerprint clocks, staff clock in with their thumb at the gate. Where an office has a fingerprint clock in use, the Clock in button on the dashboard is switched off for its staff; offices without one keep the button (subject to the networks above).',
                ['both' => 'Fingerprint clocks and the dashboard (while the clocks are being set up)', 'device' => 'Fingerprint clocks only, where the office has one']],

            'directive_days' => ['Working days usually given for a directive', 'int', ['required', 'integer', 'min:1', 'max:90'], 'Directives and tasks',
                'Suggested as the due date of a directive or task of normal urgency; whoever gives it can change it.'],
            'directive_urgent_days' => ['Working days for an urgent directive', 'int', ['required', 'integer', 'min:1', 'max:30'], 'Directives and tasks',
                'Suggested as the due date of an urgent or very urgent directive or task.'],
            'directive_review_days' => ['Working days to review work reported done', 'int', ['required', 'integer', 'min:1', 'max:30'], 'Directives and tasks',
                'Work reported done and not accepted or returned within this many working days is shown as waiting, and whoever gave it is reminded.'],

            'intel_case_days' => ['Working days usually given to investigate a case', 'int', ['required', 'integer', 'min:1', 'max:250'], 'Intelligence',
                'Suggested as the target date for a case to be sent for review; the head of the unit can change it. The lead officer is reminded once it passes.'],
            'intel_tip_days' => ['Working days to deal with information received', 'int', ['required', 'integer', 'min:1', 'max:30'], 'Intelligence',
                'Information from staff not turned into a case or filed within this many working days is shown as waiting, and the head of the unit is reminded.'],
            'intel_escalation_days' => ['Working days to acknowledge an escalation', 'int', ['required', 'integer', 'min:1', 'max:30'], 'Intelligence',
                'Whoever a case is escalated to inside the Service is reminded if they have not acknowledged it within this many working days.'],

            'meeting_action_days' => ['Working days usually given for an action point', 'int', ['required', 'integer', 'min:1', 'max:90'], 'Meetings',
                'Suggested as the due date when an action point is recorded; the secretary can change it.'],
            'meeting_minutes_days' => ['Working days to get minutes approved', 'int', ['required', 'integer', 'min:1', 'max:30'], 'Meetings',
                'Minutes not approved this many working days after the meeting are shown as late; the secretary (or the chair) is reminded.'],

            'reply_owed_days' => ['Working days to reply to a letter', 'int', ['required', 'integer', 'min:1', 'max:90'], 'Correspondence',
                'Suggested as the due date when an office starts following up a reply it owes, counted from the day the letter was received.'],
            'reply_owed_urgent_days' => ['Working days to reply to an urgent letter', 'int', ['required', 'integer', 'min:1', 'max:30'], 'Correspondence',
                'The same, for letters logged as urgent.'],
            'reply_awaited_days' => ['Working days to wait for a reply to our letter', 'int', ['required', 'integer', 'min:1', 'max:90'], 'Correspondence',
                'Suggested as the date by which a reply is expected, counted from the day our letter was dispatched.'],

            'press_release_approver' => ['Who approves press releases', 'select', ['required', 'in:ec,head'], 'Public Relations and Security',
                'The head of Public Relations can approve releases drafted by PR officers; releases drafted by the head always go to the Executive Chairman.',
                ['ec' => 'The Executive Chairman', 'head' => 'The head of Public Relations']],
            'pr_request_days' => ['Working days for Public Relations to take up a request', 'int', ['required', 'integer', 'min:1', 'max:30'], 'Public Relations and Security'],
            'campaign_report_days' => ['Days after a campaign ends to write its report', 'int', ['required', 'integer', 'min:1', 'max:90'], 'Public Relations and Security'],
            'gate_names' => ['Gates', 'text', ['required', 'string', 'max:300'], 'Public Relations and Security',
                'Separated by commas, e.g. Main gate, Back gate. Security picks one when signing people in.'],
            'key_return_time' => ['Time keys are due back each day', 'text', ['required', 'date_format:H:i'], 'Public Relations and Security',
                'Keys not returned by then are listed for Security in the evening reminder. 24-hour time, e.g. 18:00.'],

            'ntr_return_due_day' => ['Day of the month an MDA\'s return is due', 'int', ['required', 'integer', 'min:1', 'max:28'], 'Non-Tax Revenue and Planning',
                'The return for a month (or a quarter) is due by this day of the month after it. Returns not in by then are listed as outstanding.'],
            'ntr_check_days' => ['Working days to check a return received', 'int', ['required', 'integer', 'min:1', 'max:30'], 'Non-Tax Revenue and Planning'],
            'ntr_reminder_reply_days' => ['Days given in a reminder letter to send the returns', 'int', ['required', 'integer', 'min:1', 'max:90'], 'Non-Tax Revenue and Planning',
                'Written into the letter, and set as the date to follow the MDA up.'],
            'plan_update_days' => ['Days after a quarter ends for units to report progress on the plan', 'int', ['required', 'integer', 'min:1', 'max:60'], 'Non-Tax Revenue and Planning'],
            'data_request_days' => ['Working days to answer a request for data with no date given', 'int', ['required', 'integer', 'min:1', 'max:30'], 'Non-Tax Revenue and Planning'],
            'data_release_approver' => ['Who approves releasing data outside the Service', 'select', ['required', 'in:head,ec'], 'Non-Tax Revenue and Planning',
                'Data asked for by a body outside the Service is sent only once approved. Requests the head prepares always go to the Executive Chairman.',
                ['head' => 'The Director, Planning, Research & Statistics', 'ec' => 'The Executive Chairman']],
            'planning_kpi_report_days' => ['Days after a period ends to record a KPI reading', 'int', ['required', 'integer', 'min:1', 'max:60'], 'Non-Tax Revenue and Planning',
                'The officer who reports on an indicator is reminded when the period ends and on the last day; after that it shows as late.'],
            'planning_kpi_amber_percent' => ['Achievement (%) below which an indicator shows amber', 'int', ['required', 'integer', 'min:1', 'max:100'], 'Non-Tax Revenue and Planning',
                'At 100% or more of the target an indicator is green; from this figure up to 100% amber; below it red.'],
            'planning_research_approver' => ['Who approves research proposals and accepts the reports', 'select', ['required', 'in:head,ec'], 'Non-Tax Revenue and Planning',
                'Proposals the Director makes go to the Executive Chairman.',
                ['head' => 'The Director, Planning, Research & Statistics', 'ec' => 'The Executive Chairman']],
            'planning_forecast_approver' => ['Who approves revenue forecasts', 'select', ['required', 'in:head,ec'], 'Non-Tax Revenue and Planning', null,
                ['ec' => 'The Executive Chairman', 'head' => 'The Director, Planning, Research & Statistics']],
            'planning_forecast_spread' => ['Low and high cases, % either side of the expected forecast', 'int', ['required', 'integer', 'min:0', 'max:50'], 'Non-Tax Revenue and Planning',
                'Used only to fill in a new forecast from last year\'s collections; every figure can then be changed.'],

            'scan_text_enabled' => ['Read the text of new attachments so they can be searched', 'select', ['required', 'in:0,1'], 'Letters and records',
                'PDFs, Word files and text files are read at once. Scans and photos are read by OCR when the server has Tesseract installed (see DEPLOY.md).',
                ['1' => 'Yes', '0' => 'No']],
            'ocr_language' => ['OCR language(s)', 'text', ['required', 'string', 'max:40', 'regex:/^[a-z_]{3,}(\\+[a-z_]{3,})*$/'], 'Letters and records',
                'Tesseract language codes joined with +, e.g. eng or eng+hau. Each must be installed on the server.'],
            'ocr_max_pages' => ['Most pages read by OCR in one scan', 'int', ['required', 'integer', 'min:1', 'max:200'], 'Letters and records',
                'Pages after this are not read, to keep the server responsive. Text PDFs are always read in full.'],
            'email_attachment_limit_mb' => ['Largest email with a dispatched letter (MB)', 'int', ['required', 'integer', 'min:1', 'max:50'], 'Letters and records',
                'The signed letter and its enclosures together. Enclosures that would go over it are left out and named in the email.'],
            'retention_notice_days' => ['Days ahead to list files coming due under the retention rules', 'int', ['required', 'integer', 'min:0', 'max:365'], 'Letters and records'],
            'dormant_file_years' => ['Years without a new folio before an open file is suggested for closing', 'int', ['required', 'integer', 'min:1', 'max:20'], 'Letters and records'],

            'session_idle_minutes' => ['Sign out after idle (minutes)', 'int', ['required', 'integer', 'min:5', 'max:480'], 'Security'],
            'login_max_attempts' => ['Wrong passwords allowed before sign-in is paused', 'int', ['required', 'integer', 'min:3', 'max:20'], 'Security'],
            'login_lockout_minutes' => ['Minutes sign-in stays paused', 'int', ['required', 'integer', 'min:1', 'max:1440'], 'Security'],
            'password_min_length' => ['Shortest password (characters)', 'int', ['required', 'integer', 'min:8', 'max:32'], 'Security',
                'Passwords also need upper and lower case letters and a number. Applies to new passwords.'],
            'verify_mode' => ['Document verification page', 'select', ['required', 'in:public,login'], 'Security',
                'public: anyone with the code sees reference, date, signatories and status. login: staff must sign in.',
                ['public' => 'Public (limited details)', 'login' => 'Login required']],
        ];
    }

    public static function allCached(): array
    {
        return Cache::rememberForever(self::CACHE_KEY, function () {
            if (! Schema::hasTable('settings')) {
                return [];
            }

            return static::query()->pluck('value', 'key')->all();
        });
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $all = static::allCached();
        if (array_key_exists($key, $all) && $all[$key] !== null && $all[$key] !== '') {
            return $all[$key];
        }

        return config('eoffice.'.$key, $default);
    }

    /** Whether every document must be in a file (see require_file). */
    public static function requireFile(): bool
    {
        return (bool) (int) static::get('require_file', '1');
    }

    public static function put(string $key, mixed $value): void
    {
        static::updateOrCreate(['key' => $key], ['value' => $value]);
        Cache::forget(self::CACHE_KEY);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['key', 'value'])->logOnlyDirty()->useLogName('admin');
    }
}
