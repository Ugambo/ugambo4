<?php

namespace App\Http\Controllers\Hr;

use App\Enums\EmploymentType;
use App\Enums\HistoryKind;
use App\Enums\Rank;
use App\Enums\StaffStatus;
use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\Department;
use App\Models\Directorate;
use App\Models\LeaveType;
use App\Models\StaffRecord;
use App\Models\User;
use App\Policies\StaffRecordPolicy;
use App\Services\Hr\Handover;
use App\Support\CsvReader;
use App\Support\UserOptions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The nominal roll and each staff member's personnel record, kept by HR.
 * A login account (made by ICT) takes its official details from the record.
 */
class StaffController extends Controller
{
    public const STATES = [
        'Abia', 'Adamawa', 'Akwa Ibom', 'Anambra', 'Bauchi', 'Bayelsa', 'Benue', 'Borno', 'Cross River', 'Delta', 'Ebonyi',
        'Edo', 'Ekiti', 'Enugu', 'FCT', 'Gombe', 'Imo', 'Jigawa', 'Kaduna', 'Kano', 'Katsina', 'Kebbi', 'Kogi', 'Kwara',
        'Lagos', 'Nasarawa', 'Niger', 'Ogun', 'Ondo', 'Osun', 'Oyo', 'Plateau', 'Rivers', 'Sokoto', 'Taraba', 'Yobe', 'Zamfara',
    ];

    public const MARITAL = ['single' => 'Single', 'married' => 'Married', 'divorced' => 'Divorced', 'widowed' => 'Widowed'];

    public const BLOOD_GROUPS = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'];

    public function index(Request $request): View|StreamedResponse
    {
        $this->authorize('viewAny', StaffRecord::class);
        $filters = $this->filters($request);

        $query = StaffRecord::query()->visibleTo($request->user())->filter($filters)
            ->with('directorate', 'department', 'user')->rollOrder();

        if ($request->query('export') === 'csv') {
            return $this->export($request, $query);
        }

        $user = $request->user();

        return view('hr.staff.index', [
            'records' => $query->paginate(30)->withQueryString(),
            'filters' => $filters,
            'directorates' => Directorate::ordered()->with('departments')->get(),
            'canManage' => $user->can('create', StaffRecord::class),
            'scopeNote' => StaffRecordPolicy::seesWholeRoll($user) ? null : 'You see the staff of the unit you head.',
        ]);
    }

    public function create(Request $request): View
    {
        $this->authorize('create', StaffRecord::class);

        return view('hr.staff.form', $this->formData(new StaffRecord([
            'rank' => Rank::Staff, 'employment_type' => EmploymentType::Permanent, 'nationality' => 'Nigerian', 'state_of_origin' => 'Katsina',
        ])));
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', StaffRecord::class);
        $data = $this->validated($request);
        $unit = $request->validate([
            'directorate_id' => ['nullable', 'integer', 'exists:directorates,id'],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
        ]);
        $this->assertDepartmentInDirectorate($unit['directorate_id'] ?? null, $unit['department_id'] ?? null);

        $record = DB::transaction(function () use ($request, $data, $unit) {
            $record = new StaffRecord($data);
            $record->directorate_id = $unit['directorate_id'] ?? null;
            $record->department_id = $unit['department_id'] ?? null;
            $record->date_posted_to_current = $data['date_of_present_appointment'] ?? $data['date_of_first_appointment'] ?? today();
            $record->status = StaffStatus::Active;
            $record->created_by = $request->user()->id;
            $record->updated_by = $request->user()->id;
            $record->save();
            $this->savePhoto($request, $record);

            return $record;
        });

        return redirect()->route('hr.staff.show', $record)
            ->with('status', 'Staff record created for '.$record->displayName().'. ICT can now create their login account.');
    }

    public function show(Request $request, StaffRecord $staff): View
    {
        $this->authorize('view', $staff);
        $user = $request->user();
        $canManage = $user->can('update', $staff);
        $sensitive = $user->can('viewSensitive', $staff);

        $staff->load([
            'directorate', 'department', 'user.roles', 'nextOfKin', 'qualifications', 'history.recorder',
            'postings.toDirectorate', 'postings.toDepartment', 'postings.fromDirectorate', 'postings.fromDepartment',
            'postings.handoverTo', 'postings.recorder',
            'leaveRecords.type', 'leaveRecords.document', 'leaveRecords.relief', 'creator', 'updater',
        ]);
        if ($sensitive) {
            $staff->load('attachments.uploader');
            if (! $staff->user_id || $staff->user_id !== $user->id) {
                activity('hr')->causedBy($user)->performedOn($staff)->event('viewed')->log('Opened personnel record');
            }
        }

        $year = (int) now()->year;
        $leaveTypes = LeaveType::active()->get()->filter(fn ($t) => $t->allows($staff));

        return view('hr.staff.show', [
            'staff' => $staff,
            'canManage' => $canManage,
            'sensitive' => $sensitive,
            'year' => $year,
            'balances' => $leaveTypes->map(fn ($t) => [
                'type' => $t,
                'entitlement' => $t->entitlementFor($staff),
                'taken' => $staff->leaveTaken($t, $year),
                'balance' => $staff->leaveBalance($t, $year),
            ]),
            'leaveTypes' => $leaveTypes,
            'openItems' => $staff->user ? app(Handover::class)->openItems($staff->user) : 0,
            'userOptions' => $canManage ? UserOptions::active($staff->user_id) : [],
            'directorates' => $canManage ? Directorate::ordered()->with('departments')->get() : collect(),
            'pendingPosting' => $staff->postings->firstWhere('status', 'scheduled'),
            'categories' => Attachment::STAFF_CATEGORIES,
            'historyKinds' => HistoryKind::options(),
        ]);
    }

    public function edit(StaffRecord $staff): View
    {
        $this->authorize('update', $staff);

        return view('hr.staff.form', $this->formData($staff->load('directorate', 'department')));
    }

    public function update(Request $request, StaffRecord $staff): RedirectResponse
    {
        $this->authorize('update', $staff);
        $data = $this->validated($request, $staff);

        DB::transaction(function () use ($request, $staff, $data) {
            $staff->fill($data);
            $staff->updated_by = $request->user()->id;
            $staff->save();
            $this->savePhoto($request, $staff);
        });

        return redirect()->route('hr.staff.show', $staff)->with('status', 'Record updated.');
    }

    /** Leaving the service, suspension or return: the login follows, and open items are handed over. */
    public function updateStatus(Request $request, StaffRecord $staff, Handover $handover): RedirectResponse
    {
        $this->authorize('update', $staff);
        $data = $request->validate([
            'status' => ['required', new Enum(StaffStatus::class)],
            'status_date' => ['required', 'date', 'before_or_equal:'.today()->addYear()->toDateString()],
            'status_note' => ['nullable', 'string', 'max:500'],
            'handover_to_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('is_active', true)],
        ], [], ['status_date' => 'effective date', 'handover_to_id' => 'handover officer']);

        $new = StaffStatus::from($data['status']);
        if ($new === $staff->status) {
            throw ValidationException::withMessages(['status' => 'The record already has that status.']);
        }
        $user = $staff->user;
        $to = ! empty($data['handover_to_id']) ? User::find($data['handover_to_id']) : null;
        if ($user && ! $new->allowsLogin() && $handover->openItems($user) > 0 && ! $to) {
            throw ValidationException::withMessages(['handover_to_id' => $user->name.' holds '.$handover->openItems($user).' open item(s). Choose who takes them over.']);
        }
        if ($to && $user && $to->is($user)) {
            throw ValidationException::withMessages(['handover_to_id' => 'Choose someone else to take over the open items.']);
        }

        $moved = DB::transaction(function () use ($request, $staff, $data, $new, $user, $to, $handover) {
            $old = $staff->status;
            $staff->forceFill([
                'status' => $new,
                'status_date' => $data['status_date'],
                'status_note' => $data['status_note'] ?? null,
                'updated_by' => $request->user()->id,
            ])->save();

            $staff->history()->create([
                'kind' => HistoryKind::Status,
                'event_date' => $data['status_date'],
                'title' => $old->label().' → '.$new->label(),
                'details' => $data['status_note'] ?? null,
                'recorded_by' => $request->user()->id,
            ]);

            $moved = 0;
            if ($user && ! $new->allowsLogin()) {
                if ($to) {
                    $moved = $handover->handOver($user, $to, $request->user(),
                        'Handed over: '.$user->name.' — '.$new->label().' with effect from '.Carbon::parse($data['status_date'])->format('j M Y').'.');
                }
                $handover->endDelegations($user);
                if ($new->hasLeft()) {
                    Directorate::where('head_user_id', $user->id)->update(['head_user_id' => null]);
                    Department::where('head_user_id', $user->id)->update(['head_user_id' => null]);
                }
            }

            activity('hr')->causedBy($request->user())->performedOn($staff)->event('status_changed')
                ->withProperties(['from' => $old->value, 'to' => $new->value, 'items_handed_over' => $moved])->log('Status changed');

            return $moved;
        });

        $message = 'Status set to '.$new->label().'.';
        if ($user) {
            $message .= $new->allowsLogin() ? ' Their login is active again.' : ' Their login is closed; their records are kept.';
        }
        if ($moved) {
            $message .= " {$moved} open item(s) handed over to {$to->name}.";
        }

        return redirect()->route('hr.staff.show', $staff)->with('status', $message);
    }

    public function photo(StaffRecord $staff): Response
    {
        $this->authorize('view', $staff);
        abort_unless($staff->photo_path && Storage::disk('local')->exists($staff->photo_path), 404);

        return Storage::disk('local')->response($staff->photo_path, 'photo.jpg', [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, max-age=600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    // ------------------------------------------------------------------------

    private function filters(Request $request): array
    {
        return $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'directorate' => ['nullable', 'string', 'max:10'],
            'department' => ['nullable', 'integer'],
            'rank' => ['nullable', new Enum(Rank::class)],
            'gender' => ['nullable', 'in:male,female'],
            'employment_type' => ['nullable', new Enum(EmploymentType::class)],
            'grade_from' => ['nullable', 'integer', 'min:1', 'max:17'],
            'grade_to' => ['nullable', 'integer', 'min:1', 'max:17'],
            'status' => ['nullable', Rule::in(array_merge(['all', 'left'], array_keys(StaffStatus::options())))],
            'account' => ['nullable', 'in:yes,no'],
        ]) + ['status' => 'active'];
    }

    private function export(Request $request, $query): StreamedResponse
    {
        $user = $request->user();
        $full = $user->can('create', StaffRecord::class); // HR: with personal dates

        activity('hr')->causedBy($user)->event('export')->withProperties(['filters' => $request->except('export')])->log('Exported the nominal roll');

        return response()->streamDownload(function () use ($query, $full) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            $head = ['File number', 'Surname', 'First name', 'Other names', 'Gender', 'Rank', 'Designation', 'Cadre', 'Grade level', 'Step',
                'Department', 'Unit', 'Employment', 'First appointment', 'Present appointment', 'Status', 'Phone', 'Email', 'Login account'];
            if ($full) {
                array_push($head, 'Date of birth', 'Age', 'State of origin', 'LGA', 'Retirement date');
            }
            fputcsv($out, $head);
            $query->chunk(500, function ($records) use ($out, $full) {
                foreach ($records as $r) {
                    $row = [$r->file_number, $r->surname, $r->first_name, $r->other_names, ucfirst($r->gender), $r->rank->label(), $r->designation, $r->cadre,
                        $r->grade_level, $r->step, $r->directorate?->name, $r->department?->name, $r->employment_type?->label(),
                        $r->date_of_first_appointment?->toDateString(), $r->date_of_present_appointment?->toDateString(), $r->status->label(),
                        $r->phone, $r->email, $r->user_id ? 'Yes' : 'No'];
                    if ($full) {
                        array_push($row, $r->date_of_birth?->toDateString(), $r->age(), $r->state_of_origin, $r->lga, $r->retirementDate()?->toDateString());
                    }
                    fputcsv($out, array_map([CsvReader::class, 'safe'], $row));
                }
            });
            fclose($out);
        }, 'nominal-roll-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function formData(StaffRecord $staff): array
    {
        return [
            'staff' => $staff,
            'directorates' => Directorate::ordered()->with('departments')->get(),
            'ranks' => Rank::options(),
            'employmentTypes' => EmploymentType::options(),
            'states' => array_combine(self::STATES, self::STATES),
            'marital' => self::MARITAL,
            'bloodGroups' => array_combine(self::BLOOD_GROUPS, self::BLOOD_GROUPS),
        ];
    }

    private function validated(Request $request, ?StaffRecord $staff = null): array
    {
        $data = $request->validate([
            'file_number' => ['required', 'string', 'max:40', 'regex:/^[A-Za-z0-9\/\-_.]+$/', Rule::unique('staff_records', 'file_number')->ignore($staff),
                Rule::unique('users', 'staff_id')->ignore($staff?->user_id)],
            'title' => ['nullable', 'string', 'max:20'],
            'surname' => ['required', 'string', 'max:80'],
            'first_name' => ['required', 'string', 'max:80'],
            'other_names' => ['nullable', 'string', 'max:80'],
            'gender' => ['required', 'in:male,female'],
            'date_of_birth' => ['nullable', 'date', 'before:'.today()->subYears(15)->toDateString(), 'after:1940-01-01'],
            'marital_status' => ['nullable', Rule::in(array_keys(self::MARITAL))],
            'blood_group' => ['nullable', Rule::in(self::BLOOD_GROUPS)],
            'state_of_origin' => ['nullable', 'string', 'max:50'],
            'lga' => ['nullable', 'string', 'max:80'],
            'nationality' => ['nullable', 'string', 'max:50'],
            'nin' => ['nullable', 'digits:11'],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+\-\s()]+$/'],
            'alt_phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+\-\s()]+$/'],
            'email' => ['nullable', 'email:rfc', 'max:150'],
            'residential_address' => ['nullable', 'string', 'max:500'],
            'employment_type' => ['required', new Enum(EmploymentType::class)],
            'cadre' => ['nullable', 'string', 'max:80'],
            'grade_level' => ['nullable', 'integer', 'min:1', 'max:17'],
            'step' => ['nullable', 'integer', 'min:1', 'max:15'],
            'designation' => ['nullable', 'string', 'max:150'],
            'rank' => ['required', new Enum(Rank::class)],
            'date_of_first_appointment' => array_merge(['nullable', 'date', 'before_or_equal:today'], $request->filled('date_of_birth') ? ['after:date_of_birth'] : []),
            'date_of_present_appointment' => array_merge(['nullable', 'date', 'before_or_equal:today'], $request->filled('date_of_first_appointment') ? ['after_or_equal:date_of_first_appointment'] : []),
            'date_of_confirmation' => array_merge(['nullable', 'date', 'before_or_equal:today'], $request->filled('date_of_first_appointment') ? ['after_or_equal:date_of_first_appointment'] : []),
            'pfa_name' => ['nullable', 'string', 'max:100'],
            'rsa_pin' => ['nullable', 'string', 'max:30', 'regex:/^[A-Za-z0-9]+$/'],
            'bank_name' => ['nullable', 'string', 'max:100'],
            'bank_account_number' => ['nullable', 'digits:10'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png', 'max:3072', 'dimensions:min_width=100,min_height=100,max_width=6000,max_height=6000'],
        ], [
            'date_of_birth.before' => 'Staff must be at least 15 years old.',
            'file_number.unique' => 'That file number is already in use.',
            'nin.digits' => 'The NIN has 11 digits.',
            'bank_account_number.digits' => 'A NUBAN account number has 10 digits.',
        ], [
            'nin' => 'NIN', 'lga' => 'LGA', 'rsa_pin' => 'RSA PIN', 'pfa_name' => 'PFA',
            'date_of_first_appointment' => 'date of first appointment',
            'date_of_present_appointment' => 'date of present appointment',
        ]);

        unset($data['photo']);
        $data['email'] = isset($data['email']) ? strtolower($data['email']) : null;
        $data['surname'] = trim($data['surname']);
        $data['first_name'] = trim($data['first_name']);
        $data['rsa_pin'] = isset($data['rsa_pin']) ? strtoupper($data['rsa_pin']) : null;

        return $data;
    }

    private function assertDepartmentInDirectorate(?int $directorateId, ?int $departmentId): void
    {
        if ($departmentId && (int) Department::find($departmentId)?->directorate_id !== (int) $directorateId) {
            throw ValidationException::withMessages(['department_id' => 'The unit must belong to the selected department.']);
        }
    }

    /** Re-encodes the uploaded photo (strips metadata and anything hidden in the file), max 600 px. */
    private function savePhoto(Request $request, StaffRecord $staff): void
    {
        if ($request->boolean('remove_photo') && $staff->photo_path) {
            Storage::disk('local')->delete($staff->photo_path);
            $staff->forceFill(['photo_path' => null])->saveQuietly();
        }
        $file = $request->file('photo');
        if (! $file) {
            return;
        }
        $image = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));
        if (! $image) {
            throw ValidationException::withMessages(['photo' => 'That image could not be read. Upload a JPG or PNG photo.']);
        }
        $w = imagesx($image);
        $h = imagesy($image);
        $scale = min(1, 600 / max($w, $h));
        $out = imagecreatetruecolor((int) round($w * $scale), (int) round($h * $scale));
        imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
        imagecopyresampled($out, $image, 0, 0, 0, 0, imagesx($out), imagesy($out), $w, $h);
        ob_start();
        imagejpeg($out, null, 85);
        $bytes = ob_get_clean();
        imagedestroy($image);
        imagedestroy($out);

        $path = 'staff-photos/'.Str::random(40).'.jpg';
        Storage::disk('local')->put($path, $bytes);
        if ($staff->photo_path) {
            Storage::disk('local')->delete($staff->photo_path);
        }
        $staff->forceFill(['photo_path' => $path])->saveQuietly();
    }
}
