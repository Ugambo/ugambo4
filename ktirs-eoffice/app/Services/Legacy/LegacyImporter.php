<?php

namespace App\Services\Legacy;

use App\Enums\AttendanceExceptionKind;
use App\Enums\AttendanceResolution;
use App\Enums\AttendanceStatus;
use App\Enums\DeliveryMethod;
use App\Enums\DocumentStatus;
use App\Enums\DocumentType;
use App\Enums\EmploymentType;
use App\Enums\HistoryKind;
use App\Enums\IdCardKind;
use App\Enums\IdCardStatus;
use App\Enums\MovementAction;
use App\Enums\Rank;
use App\Enums\StaffStatus;
use App\Enums\TaskStatus;
use App\Enums\Urgency;
use App\Models\AttendanceDay;
use App\Models\AttendanceException;
use App\Models\Department;
use App\Models\Directive;
use App\Models\DirectiveAssignment;
use App\Models\Directorate;
use App\Models\Document;
use App\Models\ExecutiveDirectorate;
use App\Models\IdCard;
use App\Models\LeaveType;
use App\Models\StaffRecord;
use App\Models\Task;
use App\Models\User;
use App\Services\Hr\AccountProvisioner;
use App\Services\Hr\IdCardDesign;
use App\Services\Hr\IdCardService;
use App\Services\Hr\LeaveService;
use App\Support\Attachments;
use App\Support\HtmlBody;
use App\Support\ReferenceNumber;
use App\Support\Roles;
use App\Support\StaffPhoto;
use Carbon\Carbon;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Activitylog\ActivityLogStatus;
use Spatie\Permission\Models\Role;
use Throwable;

/**
 * Phase 29: brings the records of the old KTIRS-DAS system across into the e-Office.
 *
 * Reads the old database on the `legacy` connection; writes nothing there. Every row brought across is noted in
 * legacy_links, so the import can be run again (after correcting the structure map, say) and only picks up what is
 * still missing. Without $commit everything runs inside a transaction that is rolled back and no file is copied: a
 * trial run that only reports what would happen.
 *
 * What is matched rather than created: the office structure (old directorates, departments and units are matched to
 * the e-Office's executive directorates, directorates and departments, never created) and staff already in the
 * e-Office (by file number). Old passwords are never copied: each login gets a new random password and must change
 * it at first sign-in. Old administrators' logins are not carried. Correspondence that was still moving in the old
 * system comes across closed, with its trail, for reference: it is finished in the e-Office as new work.
 */
class LegacyImporter
{
    public const SECTIONS = ['structure', 'staff', 'logins', 'history', 'id_cards', 'leave', 'attendance', 'directives', 'tasks', 'memos', 'mail'];

    public const SECTION_LABELS = [
        'structure' => 'Office structure (matched, not created)',
        'staff' => 'Staff records',
        'logins' => 'Login accounts',
        'history' => 'Staff history',
        'id_cards' => 'ID cards',
        'leave' => 'Leave taken',
        'attendance' => 'Attendance days and exceptions',
        'directives' => 'Directives',
        'tasks' => 'Tasks',
        'memos' => 'Memos',
        'mail' => 'Incoming letters',
    ];

    /** Old tables the import reads; any other old table with rows is listed as staying in the old system. */
    private const READ_TABLES = [
        'directorates', 'departments', 'units', 'positions', 'roles', 'staff', 'users', 'staff_history', 'id_cards',
        'leave_types', 'leave_applications', 'attendance', 'attendance_exceptions', 'directives',
        'directive_assignments', 'tasks', 'task_comments', 'memos', 'memo_recipients', 'memo_history',
        'memo_attachments', 'incoming_mail', 'incoming_mail_movements', 'incoming_mail_attachments',
    ];

    /**
     * Old KTIRS-DAS unit and department names (normalised) and the e-Office directorate they became. Used only when
     * that directorate exists; a map file given to the command comes first.
     */
    private const ALIASES = [
        'human resources' => 'HCMD', 'human resource' => 'HCMD', 'hr' => 'HCMD',
        'administration and supply' => 'AGSD', 'administration and general services' => 'AGSD',
        'finance' => 'FAD', 'finance and accounts' => 'FAD',
        'ict' => 'ICTD', 'information and communication technology' => 'ICTD', 'application and system maintenance' => 'ICTD',
        'revenue accounting' => 'RAD', 'planning research and statistics' => 'PRSD',
        'intelligence and investigation' => 'IIU', 'public relations' => 'PRU', 'protocol' => 'PTU', 'security' => 'SEU',
        'internal audit' => 'IAU', 'chief internal auditor' => 'IAU',
        'road taxes' => 'RTD', 'non tax revenue' => 'NTRD', 'personal income tax' => 'PITD', 'tax administration pit' => 'PITD',
        'area revenue offices' => 'FOD', 'field operations' => 'FOD',
        'tax audit' => 'TACD', 'taxpayer services' => 'TSD', 'taxpayer service' => 'TSD', 'legal' => 'LSD', 'legal services' => 'LSD',
    ];

    /** Old role code => e-Office rank of the person. */
    private const RANKS = ['chairman' => 'ec', 'executive_director' => 'ed', 'director' => 'director', 'assistant_director' => 'hod'];

    /** Old role code => e-Office role granted to the login. */
    private const ROLES = ['hr_manager' => Roles::HR, 'ict_officer' => Roles::ICT_OFFICER, 'auditor' => Roles::AUDITOR];

    private ConnectionInterface $old;

    private User $by;

    private ?string $files = null;

    private bool $commit = false;

    private bool $issuePasswords = false;

    /** @var array<string, array{0: ?int, 1: ?int}> "level:CODE" => [directorate_id, department_id] from the map file */
    private array $map = [];

    /** @var array<string, array<string, int>> */
    private array $counts = [];

    /** @var array<string, string[]> */
    private array $notes = [];

    /** @var array<int, array{0: string, 1: string, 2: string}> file number, name, temporary password */
    private array $passwords = [];

    private array $cache = [];

    public function __construct(private AccountProvisioner $accounts, private IdCardDesign $cards) {}

    /**
     * @param  string[]  $sections
     * @return array{counts: array, notes: array, left: array<string, int>, passwords_file: ?string, committed: bool}
     */
    public function run(User $by, array $sections, ?string $files = null, ?string $mapFile = null, bool $commit = false, bool $issuePasswords = false): array
    {
        $this->old = DB::connection('legacy');
        $this->by = $by;
        $this->files = $files ? rtrim((string) realpath($files), DIRECTORY_SEPARATOR) ?: null : null;
        $this->commit = $commit;
        $this->issuePasswords = $issuePasswords && $commit;
        $this->counts = $this->notes = $this->passwords = $this->cache = [];
        $this->map = $mapFile ? $this->readMap($mapFile) : [];

        $status = app(ActivityLogStatus::class);
        $logging = ! $status->disabled();
        $status->disable();
        DB::beginTransaction();
        try {
            foreach (self::SECTIONS as $section) {
                if (in_array($section, $sections, true)) {
                    $this->{Str::camel('import_'.$section)}();
                }
            }
            if ($commit) {
                DB::commit();
            } else {
                DB::rollBack();
            }
        } catch (Throwable $e) {
            DB::rollBack();
            throw $e;
        } finally {
            if ($logging) {
                $status->enable();
            }
        }

        $passwordsFile = null;
        if ($commit) {
            activity('admin')->causedBy($by)->event('legacy_import')
                ->withProperties(['sections' => $sections, 'counts' => $this->counts])->log('Brought records across from the old system');
            if ($this->passwords) {
                $passwordsFile = 'legacy-import/first-sign-in-'.now()->format('Ymd-His').'.csv';
                $lines = ['file_number,name,temporary_password'];
                foreach ($this->passwords as [$file, $name, $password]) {
                    $lines[] = implode(',', array_map(fn ($v) => '"'.str_replace('"', '""', $v).'"', [$file, $name, $password]));
                }
                Storage::disk('local')->put($passwordsFile, implode("\n", $lines)."\n");
            }
        }

        return ['counts' => $this->counts, 'notes' => $this->notes, 'left' => $this->leftBehind(), 'passwords_file' => $passwordsFile, 'committed' => $commit];
    }

    // ================================================================ structure

    private function importStructure(): void
    {
        foreach ($this->rows('directorates') as $d) {
            $ed = ExecutiveDirectorate::query()->get()->first(fn ($e) => strcasecmp((string) $e->abbreviation, (string) $d->code) === 0 || self::norm($e->name) === self::norm($d->name));
            $this->tally('structure', $ed ? 'matched' : 'unmatched');
            $this->note('structure', 'Old directorate '.$d->code.' ('.$d->name.') → '.($ed ? 'executive directorate '.$ed->abbreviation : 'no match (only its departments and units are used for postings)'));
        }
        foreach (['departments' => 'department', 'units' => 'unit'] as $table => $level) {
            foreach ($this->rows($table) as $row) {
                [$dirId, $deptId] = $this->resolve($level, $row->id) ?? [null, null];
                $this->tally('structure', $dirId ? 'matched' : 'unmatched');
                $target = $dirId ? Directorate::find($dirId)?->abbreviation.($deptId ? ' / '.Department::find($deptId)?->name : '') : 'no match';
                $this->note('structure', 'Old '.$level.' '.$row->code.' ('.$row->name.') → '.$target);
            }
        }
    }

    /** [directorate_id, department_id] of an old department or unit, or null if it matches nothing. */
    private function resolve(string $level, ?int $id): ?array
    {
        if (! $id) {
            return null;
        }
        $key = $level.':'.$id;
        if (array_key_exists($key, $this->cache['resolve'] ?? [])) {
            return $this->cache['resolve'][$key];
        }
        $row = $this->old->table($level === 'unit' ? 'units' : 'departments')->where('id', $id)->first();
        $found = null;
        if ($row) {
            $code = strtoupper(trim((string) $row->code));
            $name = self::norm($row->name);
            $found = $this->map[$level.':'.$code] ?? $this->map['*:'.$code] ?? null;
            if (! $found && isset(self::ALIASES[$name]) && ($d = $this->directorates()->firstWhere('abbreviation', self::ALIASES[$name]))) {
                $found = [$d->id, null];
            }
            if (! $found) {
                $depts = $this->departments()->filter(fn ($d) => self::norm($d->name) === $name);
                if ($depts->count() === 1) {
                    $found = [$depts->first()->directorate_id, $depts->first()->id];
                }
            }
            if (! $found && ($d = $this->directorates()->first(fn ($d) => strcasecmp((string) $d->abbreviation, $code) === 0 || self::norm($d->name) === $name))) {
                $found = [$d->id, null];
            }
        }

        return $this->cache['resolve'][$key] = $found;
    }

    /** The posting of an old staff record: from its unit, else its department. */
    private function posting(object $s): array
    {
        return $this->resolve('unit', $s->unit_id ?? null) ?? $this->resolve('department', $s->department_id ?? null) ?? [null, null];
    }

    private function directorates()
    {
        return $this->cache['directorates'] ??= Directorate::query()->get(['id', 'name', 'abbreviation']);
    }

    private function departments()
    {
        return $this->cache['departments'] ??= Department::query()->get(['id', 'directorate_id', 'name']);
    }

    /** Map file: CSV with columns level (unit, department or blank for either), code, directorate, department. */
    private function readMap(string $path): array
    {
        $handle = fopen($path, 'r');
        if (! $handle) {
            throw new \RuntimeException('The map file could not be read.');
        }
        $header = array_map(fn ($h) => strtolower(trim((string) preg_replace('/^\xEF\xBB\xBF/', '', (string) $h))), fgetcsv($handle) ?: []);
        if (! in_array('code', $header, true) || ! in_array('directorate', $header, true)) {
            throw new \RuntimeException('The map file needs the columns level, code, directorate and department.');
        }
        $map = [];
        while (($cells = fgetcsv($handle)) !== false) {
            $row = array_combine($header, array_pad(array_map(fn ($c) => trim((string) $c), $cells), count($header), ''));
            if (($row['code'] ?? '') === '') {
                continue;
            }
            $dir = Directorate::where('abbreviation', $row['directorate'])->first();
            if (! $dir) {
                throw new \RuntimeException('Map file: no directorate with the abbreviation "'.$row['directorate'].'".');
            }
            $dept = ($row['department'] ?? '') !== '' ? Department::where('directorate_id', $dir->id)->where('name', $row['department'])->first() : null;
            if (($row['department'] ?? '') !== '' && ! $dept) {
                throw new \RuntimeException('Map file: '.$dir->abbreviation.' has no department "'.$row['department'].'".');
            }
            $level = in_array($row['level'] ?? '', ['unit', 'department'], true) ? $row['level'] : '*';
            $map[$level.':'.strtoupper($row['code'])] = [$dir->id, $dept?->id];
        }
        fclose($handle);

        return $map;
    }

    // ================================================================ staff

    private function importStaff(): void
    {
        foreach ($this->rows('staff') as $s) {
            if ($this->linked('staff', $s->id)) {
                $this->tally('staff', 'already');

                continue;
            }
            $fileNo = trim((string) (($s->file_number ?? '') !== '' ? $s->file_number : ($s->staff_number ?? '')));
            $label = 'Staff '.($fileNo !== '' ? $fileNo : '#'.$s->id);
            if (! empty($s->deleted_at)) {
                $this->skip('staff', $label.': deleted in the old system');

                continue;
            }
            if ($fileNo === '') {
                $this->skip('staff', $label.': no file or staff number');

                continue;
            }
            $existing = StaffRecord::withTrashed()->where('file_number', $fileNo)->first()
                ?? (($s->staff_number ?? '') !== '' ? StaffRecord::withTrashed()->where('file_number', trim($s->staff_number))->first() : null);
            if ($existing) {
                $this->link('staff', $s->id, $existing);
                $this->tally('staff', 'matched');

                continue;
            }
            $gender = strtolower((string) $s->gender);
            if (trim((string) $s->last_name) === '' || trim((string) $s->first_name) === '' || ! in_array($gender, ['male', 'female'], true)) {
                $this->skip('staff', $label.': surname, first name or gender (male or female) missing; add the person in HR by hand');

                continue;
            }
            [$dirId, $deptId] = $this->posting($s);
            if (! $dirId) {
                $this->note('staff', $label.': posting did not match the e-Office structure; HR should set the directorate');
            }
            $role = $this->oldRoleOfStaff($s->id);

            $record = new StaffRecord;
            $record->forceFill([
                'file_number' => Str::limit($fileNo, 40, ''),
                'surname' => self::clip($s->last_name, 100),
                'first_name' => self::clip($s->first_name, 100),
                'other_names' => self::clip($s->middle_name ?? null, 100),
                'gender' => $gender,
                'date_of_birth' => self::date($s->date_of_birth ?? null),
                'marital_status' => in_array(strtolower((string) ($s->marital_status ?? '')), ['single', 'married', 'divorced', 'widowed'], true) ? strtolower($s->marital_status) : null,
                'nationality' => self::clip($s->nationality ?? null, 60) ?? 'Nigerian',
                'state_of_origin' => self::clip($s->state_of_origin ?? null, 60),
                'lga' => self::clip($s->lga ?? null, 100),
                'phone' => self::clip($s->phone ?? null, 30),
                'alt_phone' => self::clip($s->alt_phone ?? null, 30),
                'email' => filter_var($s->email ?? null, FILTER_VALIDATE_EMAIL) ? strtolower($s->email) : null,
                'residential_address' => self::clip($s->address ?? null, 300),
                'employment_type' => match ($s->employment_type ?? null) {
                    'contract' => EmploymentType::Contract, 'secondment' => EmploymentType::Secondment,
                    'temporary', 'intern' => EmploymentType::Casual, default => EmploymentType::Permanent,
                },
                'grade_level' => self::number($s->grade_level ?? null, 1, 17),
                'step' => self::number($s->step ?? null, 1, 15),
                'designation' => self::clip(($s->designation ?? '') !== '' ? $s->designation : $this->positionTitle($s->position_id ?? null), 120),
                'rank' => Rank::from(self::RANKS[$role] ?? 'staff'),
                'directorate_id' => $dirId,
                'department_id' => $deptId,
                'date_of_first_appointment' => self::date($s->date_of_appointment ?? null),
                'date_of_present_appointment' => self::date($s->date_of_present_appointment ?? null),
                'date_of_confirmation' => self::date($s->date_of_confirmation ?? null),
                'status' => match ($s->status ?? 'active') {
                    'suspended' => StaffStatus::Suspended, 'retired' => StaffStatus::Retired, 'resigned' => StaffStatus::Resigned,
                    'terminated' => StaffStatus::Dismissed, 'deceased' => StaffStatus::Deceased, default => StaffStatus::Active,
                },
                'pfa_name' => self::clip($s->pension_administrator ?? null, 120),
                'rsa_pin' => self::clip($s->pension_pin ?? null, 40),
                'bank_name' => self::clip($s->bank_name ?? null, 100),
                'bank_account_number' => self::clip($s->bank_account_number ?? null, 20),
                'created_by' => $this->by->id,
            ]);
            $record->save();
            $this->link('staff', $s->id, $record);
            $this->tally('staff', 'new');

            foreach ([['next_of_kin_name', 'next_of_kin_relationship', 'next_of_kin_phone', 'next_of_kin_address'], ['emergency_contact_name', null, 'emergency_contact_phone', null]] as [$n, $r, $p, $a]) {
                if (trim((string) ($s->{$n} ?? '')) !== '') {
                    $record->nextOfKin()->create([
                        'name' => self::clip($s->{$n}, 150),
                        'relationship' => $r ? (self::clip($s->{$r} ?? null, 50) ?? 'Next of kin') : 'Emergency contact',
                        'phone' => self::clip($s->{$p} ?? null, 30),
                        'address' => $a ? self::clip($s->{$a} ?? null, 300) : null,
                    ]);
                }
            }

            if (($s->photo ?? '') !== '') {
                $this->copyPhoto($record, $s->photo, $label);
            }
        }
    }

    private function copyPhoto(StaffRecord $record, string $photo, string $label): void
    {
        $file = $this->oldFile($photo);
        if (! $file) {
            $this->tally('staff', 'photos not found');
            $this->files && $this->note('staff', $label.': photo not found in the old files');

            return;
        }
        if (! $this->commit) {
            $this->tally('staff', 'photos to copy');

            return;
        }
        $path = StaffPhoto::store((string) file_get_contents($file));
        if ($path) {
            $record->forceFill(['photo_path' => $path])->saveQuietly();
            $this->tally('staff', 'photos copied');
        } else {
            $this->note('staff', $label.': the photo is not an image that can be read');
        }
    }

    // ================================================================ logins

    private function importLogins(): void
    {
        foreach ($this->rows('users') as $u) {
            if ($this->linked('users', $u->id)) {
                $this->tally('logins', 'already');

                continue;
            }
            $role = $this->roleCode($u->role_id ?? null);
            $label = 'Login '.$u->username;
            if (! empty($u->deleted_at)) {
                $this->skip('logins', $label.': deleted in the old system');

                continue;
            }
            if (! empty($u->is_super_admin) || $role === 'super_admin') {
                $this->skip('logins', $label.': the old administrator login is not carried; the e-Office has its own administrators');

                continue;
            }
            $staff = $u->staff_id ? StaffRecord::find($this->linked('staff', $u->staff_id)) : null;
            if (! $staff) {
                $this->skip('logins', $label.': no staff record brought across for it');

                continue;
            }
            $user = $staff->user ?? User::where('staff_id', $staff->file_number)->first();
            if ($user) {
                if (! $staff->user_id) {
                    $staff->forceFill(['user_id' => $user->id])->saveQuietly();
                }
                $this->tally('logins', 'matched');
            } else {
                $email = filter_var($u->email ?? null, FILTER_VALIDATE_EMAIL) ? $u->email : null;
                [$user, $password] = $this->accounts->create($staff, $this->by, $email);
                $user->forceFill([
                    'is_active' => ($u->status ?? 'active') === 'active' && $staff->status->allowsLogin(),
                    'must_change_password' => true,
                ])->save();
                $this->tally('logins', 'new');
                if ($this->issuePasswords && $user->is_active) {
                    $this->passwords[] = [$staff->file_number, $staff->displayName(), $password];
                }
            }
            $this->link('users', $u->id, $user);
            if (isset(self::ROLES[$role]) && Role::where('name', self::ROLES[$role])->exists() && ! $user->hasRole(self::ROLES[$role])) {
                $user->assignRole(self::ROLES[$role]);
                $this->note('logins', $label.' → '.$staff->file_number.': given the '.Roles::label(self::ROLES[$role]).' role it had');
            } elseif (in_array($role, ['officer', 'staff', 'chairman', 'executive_director', 'director', 'assistant_director', null], true) === false) {
                $this->note('logins', $label.' → '.$staff->file_number.': old role "'.$role.'" has no e-Office role; ICT grants any role needed');
            }
        }
    }

    // ================================================================ history

    private function importHistory(): void
    {
        foreach ($this->rows('staff_history') as $h) {
            if ($this->linked('staff_history', $h->id)) {
                $this->tally('history', 'already');

                continue;
            }
            $staff = StaffRecord::find($this->linked('staff', $h->staff_id));
            if (! $staff) {
                $this->tally('history', 'skipped');

                continue;
            }
            $type = strtolower((string) $h->event_type);
            $kind = match (true) {
                str_contains($type, 'promot') => HistoryKind::Promotion,
                str_contains($type, 'train') => HistoryKind::Training,
                (bool) preg_match('/disciplin|query|warn|suspen|sanction/', $type) => HistoryKind::Discipline,
                (bool) preg_match('/commend|award|merit/', $type) => HistoryKind::Commendation,
                (bool) preg_match('/status|retire|resign|terminat|dismiss|death|deceased|transfer|confirm/', $type) => HistoryKind::Status,
                default => HistoryKind::Note,
            };
            $entry = $staff->history()->create([
                'kind' => $kind,
                'event_date' => self::date($h->effective_date ?? null) ?? self::date($h->created_at ?? null) ?? today()->toDateString(),
                'title' => self::clip(($h->title ?? '') !== '' ? $h->title : Str::headline($type ?: 'note'), 200),
                'details' => $h->description ?? null,
                'reference' => self::clip($h->reference ?? null, 80),
                'data' => ['legacy' => true, 'event_type' => $h->event_type],
                'recorded_by' => $this->user($h->created_by ?? null)?->id ?? $this->by->id,
            ]);
            $this->link('staff_history', $h->id, $entry);
            $this->tally('history', 'new');
        }
    }

    // ================================================================ ID cards

    private function importIdCards(): void
    {
        $previous = [];
        foreach ($this->old->table('id_cards')->orderBy('staff_id')->orderBy('version')->orderBy('id')->get() as $c) {
            if ($id = $this->linked('id_cards', $c->id)) {
                $previous[$c->staff_id] = $id;
                $this->tally('id_cards', 'already');

                continue;
            }
            $staff = StaffRecord::find($this->linked('staff', $c->staff_id));
            if (! $staff) {
                $this->skip('id_cards', 'Card '.$c->card_number.': its holder was not brought across');

                continue;
            }
            $status = match ($c->status) {
                'active', 'expired' => IdCardStatus::Issued, 'revoked' => IdCardStatus::Withdrawn,
                'replaced' => IdCardStatus::Replaced, default => IdCardStatus::Requested,
            };
            $number = (string) $c->card_number;
            if ($number === '' || IdCard::where('number', $number)->exists()) {
                $number = $status === IdCardStatus::Requested ? null : ReferenceNumber::idCard();
            }
            $issued = self::date($c->issue_date ?? null);
            $printed = $status !== IdCardStatus::Requested;
            $card = new IdCard;
            $card->forceFill([
                'number' => $number,
                'verification_code' => IdCardService::verificationCode(),
                'staff_record_id' => $staff->id,
                'user_id' => $staff->user_id,
                'kind' => isset($previous[$c->staff_id]) ? IdCardKind::Renewal : IdCardKind::New,
                'replaces_id' => $previous[$c->staff_id] ?? null,
                'status' => $status,
                'requested_by' => $this->by->id,
                'request_note' => 'Brought across from the old system (card '.$c->card_number.').',
                'details' => array_merge($printed ? $this->cards->details($staff) : [], array_filter([
                    'legacy_token' => preg_match('/^[a-f0-9]{32}$/', (string) $c->qr_token) ? $c->qr_token : null,
                    'legacy_number' => $c->card_number,
                ])),
                'printed_at' => $printed ? ($issued ?? $c->created_at ?? now()) : null,
                'issued_on' => $printed ? $issued : null,
                'expires_on' => $printed ? self::date($c->expiry_date ?? null) : null,
                'ended_at' => in_array($status, [IdCardStatus::Withdrawn, IdCardStatus::Replaced], true) ? ($c->updated_at ?? now()) : null,
                'end_note' => $status === IdCardStatus::Withdrawn ? self::clip($c->revoked_reason ?? 'Revoked in the old system', 300) : null,
            ]);
            $card->save();
            $this->link('id_cards', $c->id, $card);
            $previous[$c->staff_id] = $card->id;
            $this->tally('id_cards', 'new');
        }
    }

    // ================================================================ leave

    private function importLeave(): void
    {
        $oldTypes = $this->rows('leave_types')->keyBy('id');
        $types = [];
        $typeFor = function (int $oldId) use ($oldTypes, &$types): ?LeaveType {
            if (array_key_exists($oldId, $types) || ! ($t = $oldTypes->get($oldId))) {
                return $types[$oldId] ?? null;
            }
            $type = LeaveType::where('code', strtoupper($t->code))->first()
                ?? LeaveType::query()->get()->first(fn ($l) => self::norm($l->name) === self::norm($t->name));
            if (! $type) {
                $type = LeaveType::create([
                    'code' => Str::limit(strtoupper($t->code), 20, ''), 'name' => self::clip($t->name, 100),
                    'days_junior' => (int) ($t->default_days ?? 0), 'days_senior' => (int) ($t->default_days ?? 0), 'working_days' => true,
                    'gender' => in_array($t->gender_restriction ?? null, ['male', 'female'], true) ? $t->gender_restriction : null,
                    'requires_document' => (bool) ($t->requires_document ?? false), 'is_active' => false, 'sort' => 90,
                ]);
                $this->note('leave', 'Leave type '.$t->name.' was not in the e-Office: added for the leave brought across, switched off (HR can switch it on in Admin)');
            }

            return $types[$oldId] = $type;
        };

        $pending = 0;
        foreach ($this->rows('leave_applications') as $a) {
            if ($this->linked('leave_applications', $a->id)) {
                $this->tally('leave', 'already');

                continue;
            }
            if (! in_array($a->status, ['APPROVED', 'COMPLETED'], true)) {
                in_array($a->status, ['SUBMITTED', 'UNDER_REVIEW', 'RECOMMENDED', 'RETURNED'], true) ? $pending++ : null;
                $this->tally('leave', 'not granted, not carried');

                continue;
            }
            $staff = StaffRecord::find($this->linked('staff', $a->staff_id));
            $start = self::date($a->start_date ?? null);
            $end = self::date($a->end_date ?? null);
            $type = $a->leave_type_id ? $typeFor((int) $a->leave_type_id) : null;
            if (! $staff || ! $start || ! $end || ! $type) {
                $this->skip('leave', 'Leave '.$a->reference.': staff, dates or leave type missing');

                continue;
            }
            $record = $staff->leaveRecords()->create([
                'leave_type_id' => $type->id,
                'year' => (int) substr($start, 0, 4),
                'start_date' => $start, 'end_date' => $end,
                'resumption_date' => LeaveService::resumption(Carbon::parse($end))->toDateString(),
                'days' => max(1, (int) ($a->days_requested ?? 1)),
                'status' => 'granted',
                'note' => self::clip('Old system '.$a->reference.($a->reason ? ': '.$a->reason : ''), 500),
                'granted_by' => $this->user($a->approved_by ?? null)?->id ?? $this->by->id,
            ]);
            $this->link('leave_applications', $a->id, $record);
            $this->tally('leave', 'new');
        }
        if ($pending) {
            $this->note('leave', $pending.' application(s) were still waiting for a decision in the old system: the staff apply again in the e-Office');
        }
    }

    // ================================================================ attendance

    private function importAttendance(): void
    {
        if ($this->hasTable('attendance')) {
            foreach ($this->old->table('attendance')->orderBy('id')->lazyById(500) as $a) {
                if ($this->linked('attendance', $a->id)) {
                    $this->tally('attendance', 'already');

                    continue;
                }
                $staff = $this->staffBrief($a->staff_id);
                $date = self::date($a->work_date ?? null);
                if (! $staff || ! $date) {
                    $this->tally('attendance', 'skipped');

                    continue;
                }
                if ($day = AttendanceDay::where('staff_record_id', $staff->id)->whereDate('work_date', $date)->first()) {
                    $this->link('attendance', $a->id, $day);
                    $this->tally('attendance', 'matched');

                    continue;
                }
                $day = new AttendanceDay;
                $day->forceFill([
                    'staff_record_id' => $staff->id, 'user_id' => $staff->user_id, 'work_date' => $date,
                    'clock_in_at' => self::time($date, $a->check_in ?? null), 'clock_out_at' => self::time($date, $a->check_out ?? null),
                    'status' => match ($a->status ?? 'present') {
                        'late' => AttendanceStatus::Late, 'absent' => AttendanceStatus::Absent, 'leave' => AttendanceStatus::OnLeave,
                        'holiday' => AttendanceStatus::Excused, 'remote' => AttendanceStatus::OutsideDuty, default => AttendanceStatus::Present,
                    },
                    'late_minutes' => (int) ($a->late_minutes ?? 0), 'early_minutes' => (int) ($a->early_minutes ?? 0),
                    'worked_minutes' => (int) ($a->worked_minutes ?? 0),
                    'clock_in_ip' => self::clip($a->ip_address ?? null, 45),
                    'remarks' => self::clip(trim(($a->status === 'half_day' ? 'Half day. ' : '').($a->remarks ?? '')) ?: null, 500),
                ]);
                $day->save();
                $this->link('attendance', $a->id, $day);
                $this->tally('attendance', 'new days');
            }
        }

        $wereOpen = 0;
        foreach ($this->rows('attendance_exceptions') as $x) {
            if ($this->linked('attendance_exceptions', $x->id)) {
                $this->tally('attendance', 'already');

                continue;
            }
            $staff = $this->staffBrief($x->staff_id);
            $type = strtolower((string) $x->exception_type);
            $kind = match (true) {
                str_contains($type, 'late') => AttendanceExceptionKind::Late,
                str_contains($type, 'early') => AttendanceExceptionKind::Early,
                str_contains($type, 'absent') => AttendanceExceptionKind::Absent,
                str_contains($type, 'out') || str_contains($type, 'missing') => AttendanceExceptionKind::NoClockOut,
                default => null,
            };
            if (! $staff || ! $kind) {
                $this->tally('attendance', 'exceptions skipped');

                continue;
            }
            $closed = in_array(strtolower((string) $x->status), ['resolved', 'closed', 'approved', 'excused'], true);
            $wereOpen += $closed ? 0 : 1;
            $resolution = AttendanceResolution::tryFrom(strtolower((string) ($x->resolution_type ?? ''))) ?? AttendanceResolution::NoAction;
            $exception = new AttendanceException;
            $exception->forceFill([
                'staff_record_id' => $staff->id,
                'attendance_day_id' => $x->attendance_id ? $this->linked('attendance', $x->attendance_id) : null,
                'work_date' => self::date($x->exception_date), 'kind' => $kind,
                'minutes' => (int) ($kind === AttendanceExceptionKind::Early ? ($x->minutes_early ?? 0) : ($x->minutes_late ?? 0)),
                'status' => 'resolved', 'explanation' => $x->description ?? null,
                'resolution' => $closed ? $resolution : AttendanceResolution::NoAction,
                'resolution_note' => self::clip($closed ? ($x->resolution_notes ?: 'Settled in the old system.') : 'Still open in the old system when brought across; closed at the change-over.', 1000),
                'resolved_by' => $this->user($x->resolved_by ?? null)?->id ?? $this->by->id,
                'resolved_at' => $x->resolved_at ?? now(),
            ]);
            $exception->save();
            $this->link('attendance_exceptions', $x->id, $exception);
            $this->tally('attendance', 'new exceptions');
        }
        if ($wereOpen) {
            $this->note('attendance', $wereOpen.' exception(s) were still open in the old system: brought across as closed without action, so nobody is asked to explain them again');
        }
    }

    // ================================================================ directives and tasks

    private function importDirectives(): void
    {
        foreach ($this->rows('directives') as $d) {
            if ($this->linked('directives', $d->id)) {
                $this->tally('directives', 'already');

                continue;
            }
            $issuer = $this->user($d->issued_by ?? null) ?? $this->by;
            $number = (string) $d->reference;
            if ($number === '' || strlen($number) > 60 || Directive::where('number', $number)->exists()) {
                $number = ReferenceNumber::directive($issuer);
            }
            $status = match ($d->status) {
                'completed' => 'completed', 'closed' => 'closed', default => 'open',
            };
            $directive = new Directive;
            $directive->forceFill([
                'number' => $number, 'subject' => self::clip($d->subject, 200), 'instruction' => $d->instruction ?? '',
                'issued_by' => $issuer->id, 'recorded_by' => $this->by->id, 'urgency' => self::urgency($d->priority ?? null),
                'due_on' => self::date($d->deadline ?? null), 'status' => $status,
                'closed_at' => $status === 'open' ? null : ($d->updated_at ?? now()),
                'closed_by' => $status === 'open' ? null : $issuer->id,
                'created_at' => $d->created_at ?? now(), 'updated_at' => $d->updated_at ?? now(),
            ]);
            $directive->timestamps = false;
            $directive->save();
            $directive->updates()->create(['user_id' => $this->by->id, 'kind' => 'issued', 'body' => 'Brought across from the old system ('.$d->reference.', '.str_replace('_', ' ', $d->status).').']);
            $this->link('directives', $d->id, $directive);
            $this->tally('directives', 'new');

            foreach ($this->old->table('directive_assignments')->where('directive_id', $d->id)->orderBy('id')->get() as $a) {
                $assignee = $this->user($a->assigned_to ?? null);
                if (! $assignee) {
                    $this->note('directives', $directive->number.': an officer it was assigned to was not brought across');

                    continue;
                }
                $state = match ($a->status) {
                    'in_progress' => 'in_progress', 'submitted', 'reviewed' => 'submitted', 'completed' => 'completed', 'closed' => 'closed', default => 'assigned',
                };
                $assignment = DirectiveAssignment::create([
                    'directive_id' => $directive->id, 'user_id' => $assignee->id, 'status' => $state,
                    'progress' => min(100, max(0, (int) ($a->progress ?? 0))), 'response' => $a->response ?? null,
                    'acknowledged_at' => $state === 'assigned' ? null : ($a->created_at ?? now()),
                    'submitted_at' => in_array($state, ['submitted', 'completed', 'closed'], true) ? ($a->responded_at ?? $a->updated_at ?? now()) : null,
                    'completed_at' => in_array($state, ['completed', 'closed'], true) ? ($a->updated_at ?? now()) : null,
                ]);
                $this->link('directive_assignments', $a->id, $assignment);
                if (($a->response ?? '') !== '') {
                    $directive->updates()->create(['directive_assignment_id' => $assignment->id, 'user_id' => $assignee->id, 'kind' => 'submitted', 'body' => $a->response]);
                }
            }
        }
    }

    private function importTasks(): void
    {
        foreach ($this->rows('tasks') as $t) {
            if ($this->linked('tasks', $t->id)) {
                $this->tally('tasks', 'already');

                continue;
            }
            $assignee = $this->user($t->assigned_to ?? null);
            if (! $assignee) {
                $this->skip('tasks', 'Task '.$t->reference.': the officer it was given to was not brought across');

                continue;
            }
            $assigner = $this->user($t->assigned_by ?? null) ?? $assignee;
            $number = (string) $t->reference;
            if ($number === '' || strlen($number) > 60 || Task::where('number', $number)->exists()) {
                $number = ReferenceNumber::task($assignee);
            }
            $status = match ($t->status) {
                'in_progress' => TaskStatus::InProgress, 'submitted' => TaskStatus::Review, 'completed' => TaskStatus::Done,
                'cancelled' => TaskStatus::Cancelled, 'overdue' => ((int) $t->progress > 0 ? TaskStatus::InProgress : TaskStatus::Todo),
                default => TaskStatus::Todo,
            };
            $task = new Task;
            $task->forceFill([
                'number' => $number, 'title' => self::clip($t->title, 200), 'description' => $t->description ?? null,
                'assigned_to' => $assignee->id, 'assigned_by' => $assigner->id,
                'directorate_id' => $assignee->directorate_id, 'department_id' => $assignee->department_id,
                'urgency' => self::urgency($t->priority ?? null), 'starts_on' => self::date($t->start_date ?? null),
                'due_on' => self::date($t->deadline ?? null), 'status' => $status,
                'progress' => $status === TaskStatus::Done ? 100 : min(100, max(0, (int) ($t->progress ?? 0))),
                'submitted_at' => in_array($status, [TaskStatus::Review, TaskStatus::Done], true) ? ($t->completed_at ?? $t->updated_at ?? now()) : null,
                'completed_at' => $status === TaskStatus::Done ? ($t->completed_at ?? $t->updated_at ?? now()) : null,
                'created_at' => $t->created_at ?? now(), 'updated_at' => $t->updated_at ?? now(),
            ]);
            $task->timestamps = false;
            $task->save();
            $task->comments()->create(['user_id' => $this->by->id, 'kind' => 'created', 'body' => 'Brought across from the old system ('.$t->reference.', '.str_replace('_', ' ', $t->status).').']);
            foreach ($this->old->table('task_comments')->where('task_id', $t->id)->orderBy('id')->get() as $c) {
                if (trim((string) $c->comment) !== '') {
                    $comment = $task->comments()->create(['user_id' => $this->user($c->user_id ?? null)?->id ?? $this->by->id, 'kind' => 'progress', 'body' => $c->comment]);
                    $comment->forceFill(['created_at' => $c->created_at ?? now()])->saveQuietly();
                }
            }
            $this->link('tasks', $t->id, $task);
            $this->tally('tasks', 'new');
        }
    }

    // ================================================================ memos and incoming letters

    private function importMemos(): void
    {
        foreach ($this->rows('memos') as $m) {
            if ($this->linked('memos', $m->id)) {
                $this->tally('memos', 'already');

                continue;
            }
            if ($m->status === 'DRAFT') {
                $this->tally('memos', 'drafts, not carried');

                continue;
            }
            $author = $this->user($m->from_user_id ?? null) ?? $this->by;
            $recipients = $this->old->table('memo_recipients')->where('memo_id', $m->id)->orderBy('step_order')->orderBy('id')->get();
            $to = $recipients->where('recipient_type', 'to')->map(fn ($r) => $this->user($r->user_id))->filter()->first();
            $through = $recipients->where('recipient_type', 'through')->map(fn ($r) => $this->user($r->user_id)?->id)->filter()->values()->all();
            $sent = $m->memo_date ?? $m->created_at ?? now();

            $doc = new Document;
            $doc->forceFill([
                'type' => DocumentType::Memo, 'reference' => $this->documentReference($m->reference),
                'subject' => self::clip($m->subject, 255) ?? '(no subject)', 'body' => self::body($m->body ?? ''),
                'urgency' => self::urgency($m->priority ?? null),
                'is_confidential' => in_array($m->confidentiality ?? null, ['restricted', 'confidential', 'secret'], true),
                'status' => DocumentStatus::Closed,
                'directorate_id' => $author->directorate_id, 'department_id' => $author->department_id,
                'created_by' => $author->id, 'composed_by' => $author->id, 'addressed_to_id' => $to?->id, 'through_ids' => $through ?: null,
                'meta' => ['legacy' => ['system' => 'KTIRS-DAS', 'reference' => $m->reference, 'status' => $m->status, 'type' => $m->memo_type ?? null]],
                'sent_at' => $sent, 'closed_at' => $m->updated_at ?? $sent,
                'created_at' => $m->created_at ?? $sent, 'updated_at' => $m->updated_at ?? $sent,
            ]);
            $doc->timestamps = false;
            $doc->save();

            foreach ($recipients->whereIn('recipient_type', ['cc', 'bcc']) as $r) {
                if (($u = $this->user($r->user_id)) && ! $doc->recipients()->where('user_id', $u->id)->exists()) {
                    $doc->recipients()->create(['user_id' => $u->id, 'added_by' => $author->id, 'read_at' => $r->read_at ?? null]);
                }
            }
            $this->movement($doc, MovementAction::Sent, $author, $to, 'Sent in the old system.', $sent);
            foreach ($this->old->table('memo_history')->where('memo_id', $m->id)->orderBy('created_at')->orderBy('id')->get() as $h) {
                $who = $this->user($h->user_id ?? null);
                $text = 'Old system: '.Str::headline((string) $h->action).($h->to_status ? ' ('.Str::headline(strtolower((string) $h->to_status)).')' : '')
                    .($who ? '' : ' by '.$this->oldUserName($h->user_id)).(trim((string) $h->comment) !== '' ? ' — '.trim($h->comment) : '');
                $this->movement($doc, MovementAction::Commented, $who ?? $this->by, null, $text, $h->created_at ?? $sent);
            }
            $this->movement($doc, MovementAction::Closed, $this->by, null, 'Brought across from the old system (status there: '.Str::headline(strtolower((string) $m->status)).'). Kept for reference; any further work is raised afresh in the e-Office.', now());
            $this->copyAttachments($doc, 'memos', $this->old->table('memo_attachments')->where('memo_id', $m->id)->get());
            if (! in_array($m->status, ['APPROVED', 'REJECTED', 'COMPLETED', 'CLOSED', 'ARCHIVED'], true)) {
                $this->tally('memos', 'were still moving');
            }
            $this->link('memos', $m->id, $doc);
            $this->tally('memos', 'new');
        }
        if (($this->counts['memos']['were still moving'] ?? 0) > 0) {
            $this->note('memos', $this->counts['memos']['were still moving'].' memo(s) were still moving in the old system: they come across closed, for reference');
        }
    }

    private function importMail(): void
    {
        foreach ($this->rows('incoming_mail') as $m) {
            if ($this->linked('incoming_mail', $m->id)) {
                $this->tally('mail', 'already');

                continue;
            }
            $registrar = $this->user($m->registered_by ?? null) ?? $this->by;
            $received = $m->date_received ?? $m->date_registered ?? $m->created_at ?? now();
            $body = collect([
                $m->summary ? '<p>'.nl2br(e($m->summary)).'</p>' : null,
                $m->chairman_instruction ? '<p><strong>Executive Chairman\'s instruction:</strong> '.nl2br(e($m->chairman_instruction)).'</p>' : null,
                $m->notes ? '<p><strong>Notes:</strong> '.nl2br(e($m->notes)).'</p>' : null,
                $m->sender_address ? '<p><strong>Sender\'s address:</strong> '.e($m->sender_address).'</p>' : null,
            ])->filter()->implode('');

            $doc = new Document;
            $doc->forceFill([
                'type' => DocumentType::Incoming, 'reference' => $this->documentReference($m->reference),
                'subject' => self::clip($m->subject, 255) ?? '(no subject)', 'body' => HtmlBody::clean($body),
                'urgency' => self::urgency($m->priority ?? null),
                'is_confidential' => in_array($m->confidentiality ?? null, ['restricted', 'confidential', 'secret'], true),
                'status' => DocumentStatus::Closed,
                'directorate_id' => $registrar->directorate_id, 'department_id' => $registrar->department_id,
                'created_by' => $registrar->id, 'composed_by' => $registrar->id,
                'addressed_to_id' => $this->user($m->assigned_user_id ?? null)?->id,
                'external_party' => self::clip(trim(implode(', ', array_filter([$m->sender_name, $m->sender_organisation]))) ?: 'Not recorded', 255),
                'external_date' => self::date($m->date_on_letter ?? null), 'received_at' => $received,
                'received_via' => match (strtolower((string) $m->channel)) {
                    'hand', 'by hand', 'walk-in', 'walk in' => DeliveryMethod::Hand, 'post', 'mail', 'postal' => DeliveryMethod::Post,
                    'courier', 'dispatch' => DeliveryMethod::Courier, 'email', 'e-mail' => DeliveryMethod::Email, default => null,
                },
                'meta' => ['legacy' => ['system' => 'KTIRS-DAS', 'reference' => $m->reference, 'status' => $m->status, 'category' => $m->category ?? null]],
                'sent_at' => $received, 'closed_at' => $m->closed_at ?? $m->updated_at ?? $received,
                'created_at' => $m->created_at ?? $received, 'updated_at' => $m->updated_at ?? $received,
            ]);
            $doc->timestamps = false;
            $doc->save();

            $this->movement($doc, MovementAction::Received, $registrar, null, 'Registered in the old system.', $m->date_registered ?? $received);
            foreach ($this->old->table('incoming_mail_movements')->where('mail_id', $m->id)->orderBy('created_at')->orderBy('id')->get() as $mv) {
                $who = $this->user($mv->actor_user_id ?? null);
                $toUser = $this->user($mv->to_user_id ?? null);
                $text = 'Old system: '.Str::headline((string) $mv->action).($who ? '' : ' by '.$this->oldUserName($mv->actor_user_id))
                    .($mv->to_user_id && ! $toUser ? ' to '.$this->oldUserName($mv->to_user_id) : '')
                    .(trim((string) $mv->instruction) !== '' ? ' — '.trim($mv->instruction) : '').(trim((string) $mv->notes) !== '' ? ' ('.trim($mv->notes).')' : '');
                $this->movement($doc, MovementAction::Commented, $who ?? $this->by, $toUser, $text, $mv->created_at ?? $received);
            }
            $this->movement($doc, MovementAction::Closed, $this->by, null, 'Brought across from the old system (status there: '.Str::headline((string) $m->status).'). Kept for reference.', now());
            $files = $this->old->table('incoming_mail_attachments')->where('mail_id', $m->id)->get();
            if (($m->attachment_path ?? '') !== '') {
                $files->push((object) ['file_path' => $m->attachment_path, 'original_name' => basename($m->attachment_path), 'mime_type' => null]);
            }
            $this->copyAttachments($doc, 'mail', $files);
            $this->link('incoming_mail', $m->id, $doc);
            $this->tally('mail', 'new');
        }
    }

    private function movement(Document $doc, MovementAction $action, User $by, ?User $to, string $minute, mixed $at): void
    {
        $move = $doc->movements()->make([
            'action' => $action, 'from_user_id' => $by->id, 'acted_by_id' => $by->id, 'to_user_id' => $to?->id,
            'minute' => Str::limit($minute, 4000, '…'),
        ]);
        $move->forceFill(['created_at' => $at ?? now(), 'read_at' => $at ?? now()])->save();
    }

    private function copyAttachments(Document $doc, string $section, $rows): void
    {
        foreach ($rows as $f) {
            $file = $this->oldFile($f->file_path ?? null);
            if (! $file) {
                $this->tally($section, 'attachments not found');

                continue;
            }
            if (filesize($file) > 50 * 1024 * 1024) {
                $this->note($section, $doc->reference.': attachment '.($f->original_name ?? basename($file)).' is over 50 MB, left in the old system');

                continue;
            }
            if (! $this->commit) {
                $this->tally($section, 'attachments to copy');

                continue;
            }
            $name = ($f->original_name ?? '') !== '' ? $f->original_name : basename($file);
            $mime = ($f->mime_type ?? '') !== '' ? $f->mime_type : (mime_content_type($file) ?: 'application/octet-stream');
            Attachments::storeBytes((string) file_get_contents($file), $name, $mime, $doc, $this->by);
            $this->tally($section, 'attachments copied');
        }
    }

    private function documentReference(?string $reference): string
    {
        $reference = trim((string) $reference);
        if ($reference !== '' && strlen($reference) <= 80 && ! Document::withTrashed()->where('reference', $reference)->exists()) {
            return $reference;
        }
        $base = 'OLD/'.Str::limit($reference !== '' ? $reference : 'DAS', 60, '');
        $candidate = $base;
        for ($i = 2; Document::withTrashed()->where('reference', $candidate)->exists(); $i++) {
            $candidate = $base.'/'.$i;
        }

        return $candidate;
    }

    // ================================================================ what stays behind

    /** @return array<string, int> old tables with rows that the import does not read, and their row counts */
    private function leftBehind(): array
    {
        $old = DB::connection('legacy');
        $left = [];
        foreach ($old->getSchemaBuilder()->getTables() as $table) {
            $name = is_array($table) ? $table['name'] : (string) $table;
            if (in_array($name, self::READ_TABLES, true)) {
                continue;
            }
            try {
                $count = $old->table($name)->count();
            } catch (Throwable) {
                continue;
            }
            if ($count > 0) {
                $left[$name] = $count;
            }
        }
        ksort($left);

        return $left;
    }

    // ================================================================ helpers

    private function rows(string $table)
    {
        return $this->hasTable($table) ? $this->old->table($table)->orderBy('id')->get() : collect();
    }

    private function hasTable(string $table): bool
    {
        return $this->cache['tables'][$table] ??= $this->old->getSchemaBuilder()->hasTable($table);
    }

    private function linked(string $table, mixed $id): ?int
    {
        if ($id === null || $id === '') {
            return null;
        }
        $key = $table.':'.$id;
        if (! array_key_exists($key, $this->cache['links'] ?? [])) {
            $this->cache['links'][$key] = DB::table('legacy_links')->where('source_table', $table)->where('source_id', $id)->value('target_id');
        }

        return $this->cache['links'][$key];
    }

    private function link(string $table, int $id, Model $target): void
    {
        DB::table('legacy_links')->insert([
            'source_table' => $table, 'source_id' => $id, 'target_type' => $target->getMorphClass(), 'target_id' => $target->getKey(), 'created_at' => now(),
        ]);
        $this->cache['links'][$table.':'.$id] = $target->getKey();
    }

    /** The e-Office login an old user became: through the login itself, else through the staff record. */
    private function user(mixed $oldUserId): ?User
    {
        if (! $oldUserId) {
            return null;
        }
        if (array_key_exists($oldUserId, $this->cache['users'] ?? [])) {
            return $this->cache['users'][$oldUserId];
        }
        $user = ($id = $this->linked('users', $oldUserId)) ? User::find($id) : null;
        if (! $user && ($old = $this->old->table('users')->where('id', $oldUserId)->first()) && $old->staff_id) {
            $user = StaffRecord::find($this->linked('staff', $old->staff_id))?->user;
        }

        return $this->cache['users'][$oldUserId] = $user;
    }

    private function staffBrief(mixed $oldStaffId): ?StaffRecord
    {
        if (! $oldStaffId) {
            return null;
        }

        return $this->cache['staff'][$oldStaffId] ??= StaffRecord::query()->select(['id', 'user_id'])->find($this->linked('staff', $oldStaffId));
    }

    private function oldUserName(mixed $oldUserId): string
    {
        $name = $oldUserId ? $this->old->table('users')->where('id', $oldUserId)->value('full_name') : null;

        return $name ? trim($name) : 'an officer';
    }

    private function roleCode(mixed $roleId): ?string
    {
        if (! $roleId || ! $this->hasTable('roles')) {
            return null;
        }

        return $this->cache['roles'][$roleId] ??= $this->old->table('roles')->where('id', $roleId)->value('code');
    }

    private function oldRoleOfStaff(int $staffId): ?string
    {
        $user = $this->old->table('users')->where('staff_id', $staffId)->whereNull('deleted_at')->orderBy('id')->first();

        return $user ? $this->roleCode($user->role_id) : null;
    }

    private function positionTitle(mixed $positionId): ?string
    {
        return $positionId && $this->hasTable('positions') ? $this->old->table('positions')->where('id', $positionId)->value('title') : null;
    }

    /** A file under the old uploads folder, never outside it. */
    private function oldFile(?string $relative): ?string
    {
        if (! $this->files || trim((string) $relative) === '') {
            return null;
        }
        $relative = ltrim(str_replace('\\', '/', $relative), '/');
        foreach ([$relative, 'uploads/'.$relative, basename($relative)] as $try) {
            $path = realpath($this->files.DIRECTORY_SEPARATOR.$try);
            if ($path && is_file($path) && str_starts_with($path, $this->files.DIRECTORY_SEPARATOR)) {
                return $path;
            }
        }

        return null;
    }

    private function tally(string $section, string $what): void
    {
        $this->counts[$section][$what] = ($this->counts[$section][$what] ?? 0) + 1;
    }

    private function skip(string $section, string $why): void
    {
        $this->tally($section, 'skipped');
        $this->note($section, $why);
    }

    private function note(string $section, string $text): void
    {
        $this->notes[$section][] = $text;
    }

    private static function norm(?string $value): string
    {
        $value = strtolower(html_entity_decode((string) $value));
        $value = str_replace('&', ' and ', $value);
        $value = (string) preg_replace('/[^a-z0-9]+/', ' ', $value);
        $value = (string) preg_replace('/^(the )?office of (the )?/', '', trim($value));
        $value = (string) preg_replace('/\b(unit|directorate|department)\b/', ' ', $value);

        return trim((string) preg_replace('/\s+/', ' ', $value));
    }

    private static function clip(mixed $value, int $max): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : Str::limit($value, $max, '');
    }

    private static function number(mixed $value, int $min, int $max): ?int
    {
        $digits = preg_replace('/\D/', '', (string) $value);
        if ($digits === '') {
            return null;
        }
        $n = (int) $digits;

        return $n >= $min && $n <= $max ? $n : null;
    }

    private static function date(mixed $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '' || str_starts_with($value, '0000')) {
            return null;
        }
        try {
            return Carbon::parse($value)->toDateString();
        } catch (Throwable) {
            return null;
        }
    }

    /** A clock time on a day: the old system kept either a time or a full date and time. */
    private static function time(string $date, mixed $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '' || str_starts_with($value, '0000')) {
            return null;
        }
        try {
            return (strlen($value) <= 8 ? Carbon::parse($date.' '.$value) : Carbon::parse($value))->toDateTimeString();
        } catch (Throwable) {
            return null;
        }
    }

    private static function urgency(?string $priority): Urgency
    {
        return match ($priority) {
            'urgent' => Urgency::VeryUrgent, 'high' => Urgency::Urgent, default => Urgency::Normal,
        };
    }

    /** The old body as safe e-Office HTML: plain text becomes paragraphs. */
    private static function body(string $body): string
    {
        if ($body === strip_tags($body)) {
            $body = collect(preg_split('/\R{2,}/', trim($body)))->map(fn ($p) => '<p>'.nl2br(e(trim($p))).'</p>')->implode('');
        }

        return HtmlBody::clean($body);
    }
}
