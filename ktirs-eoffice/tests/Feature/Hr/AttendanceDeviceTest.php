<?php

namespace Tests\Feature\Hr;

use App\Enums\AttendanceStatus;
use App\Enums\Rank;
use App\Models\AttendanceDay;
use App\Models\AttendanceDevice;
use App\Models\AttendanceException;
use App\Models\AttendancePunch;
use App\Models\Department;
use App\Models\Directorate;
use App\Models\Setting;
use App\Models\StaffRecord;
use App\Models\User;
use App\Notifications\OfficeNotice;
use App\Services\Hr\AttendanceService;
use App\Support\Roles;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Documents\DocumentTestCase;

/**
 * Fingerprint clocks: a ZKTeco device sends its clock-ins to /iclock once approved, or HR uploads its USB file;
 * each clock-in becomes the officer's day. With "fingerprint clocks only", the dashboard button is closed where a
 * clock is in use.
 */
class AttendanceDeviceTest extends DocumentTestCase
{
    /** @var array<int, StaffRecord> user id => record */
    private array $records = [];

    private Department $funtua;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-07 07:55'); // a Monday
        config(['eoffice.hr_department' => 'HCMD']);
        $hcmd = Directorate::factory()->create(['name' => 'Human Capital Management', 'abbreviation' => 'HCMD', 'supervising_ed_id' => $this->ed->id]);
        $hcmd->update(['head_user_id' => $this->userOfRank(Rank::Director, ['name' => 'Director HCM', 'directorate_id' => $hcmd->id])->id]);
        $this->funtua = Department::factory()->create(['name' => 'Funtua Area Office', 'type' => 'area_office', 'directorate_id' => $this->b->id]);
        $this->staffB->update(['department_id' => $this->funtua->id]);
        foreach ([$this->staffA, $this->staffA2, $this->staffB] as $u) {
            $this->records[$u->id] = StaffRecord::factory()->create([
                'user_id' => $u->id, 'file_number' => 'KT'.$u->id, 'surname' => 'Officer'.$u->id, 'first_name' => explode(' ', $u->name)[0],
                'rank' => $u->rank, 'directorate_id' => $u->directorate_id, 'department_id' => $u->department_id, 'status' => 'active',
            ]);
        }
        Setting::put('attendance_starts_on', '2026-12-01');
        Notification::fake();
    }

    private function device(array $attrs = []): AttendanceDevice
    {
        $d = new AttendanceDevice(array_merge(['name' => 'HQ main gate', 'serial_number' => 'CQZ7231260001'], $attrs));
        $d->forceFill(['status' => $attrs['status'] ?? 'active'])->save();

        return $d;
    }

    private function dayOf(User $u, string $date = '2026-12-07'): ?AttendanceDay
    {
        return AttendanceDay::where('staff_record_id', $this->records[$u->id]->id)->whereDate('work_date', $date)->first();
    }

    private function push(string $serial, string $body, string $ip = '10.0.0.5')
    {
        return $this->call('POST', '/iclock/cdata?SN='.$serial.'&table=ATTLOG&Stamp=9999', [], [], [], ['REMOTE_ADDR' => $ip, 'CONTENT_TYPE' => 'text/plain'], $body);
    }

    public function test_a_new_device_waits_for_approval_then_its_clock_ins_become_days(): void
    {
        // First call from an unknown clock: listed as waiting, refused until approved
        $this->get('/iclock/cdata?SN=CQZ7231260009&options=all&pushver=2.4.1')->assertStatus(403)->assertSee('Device not approved');
        $device = AttendanceDevice::where('serial_number', 'CQZ7231260009')->sole();
        $this->assertSame(['pending', 'push 2.4.1'], [$device->status, $device->firmware]);
        $this->push('CQZ7231260009', "KT{$this->staffA->id}\t2026-12-07 07:50:11\t0\t1\n")->assertStatus(403);
        $this->assertSame(0, AttendancePunch::count());
        $this->get('/iclock/cdata?SN=bad!serial')->assertStatus(400);

        $this->actingAs($this->hr)->post(route('attendance.devices.update', $device), ['name' => 'HQ main gate', 'action' => 'approve'])->assertSessionHasNoErrors();
        $this->assertSame('active', $device->fresh()->status);
        auth()->logout();

        $this->get('/iclock/cdata?SN=CQZ7231260009&options=all')->assertOk()->assertSee('GET OPTION FROM: CQZ7231260009')->assertSee('TransFlag=TransData AttLog')->assertSee('TimeZone=1');
        $this->get('/iclock/getrequest?SN=CQZ7231260009')->assertOk()->assertSee('OK');

        $this->travelTo('2026-12-07 08:45');
        $a = $this->staffA->id;
        $a2 = $this->staffA2->id;
        $body = "KT{$a}\t2026-12-07 07:50:11\t0\t1\t0\t0\n"
            ."KT{$a}\t2026-12-07 07:52:40\t0\t1\t0\t0\n"   // a second touch straight after: not a clock-out
            ."KT{$a2}\t2026-12-07 08:40:02\t0\t1\t0\t0\n"   // late
            ."99\t2026-12-07 08:01:00\t0\t1\t0\t0\n"        // a device ID no officer has
            ."KT{$a}\t2027-05-01 08:00:00\t0\t1\t0\t0\n";   // device clock wrong
        $this->push('CQZ7231260009', $body)->assertOk()->assertSee('OK: 5');
        $this->assertSame(4, AttendancePunch::count());

        $day = $this->dayOf($this->staffA);
        $this->assertSame([AttendanceStatus::Present, '07:50', null, $device->id], [$day->status, $day->clock_in_at->format('H:i'), $day->clock_out_at, $day->attendance_device_id]);
        $late = $this->dayOf($this->staffA2);
        $this->assertSame([AttendanceStatus::Late, 40], [$late->status, $late->late_minutes]);
        $device->refresh();
        $this->assertSame(4, $device->punches_count);
        $this->assertStringContainsString('1 clock-in(s) refused', $device->last_problem);

        // Sent again (the device repeats when unsure): nothing doubles; clocking out in the afternoon
        $this->travelTo('2026-12-07 16:05');
        $this->push('CQZ7231260009', $body."KT{$a}\t2026-12-07 16:02:00\t1\t1\n")->assertOk();
        $this->assertSame(5, AttendancePunch::count());
        $day->refresh();
        $this->assertSame(['16:02', 0], [$day->clock_out_at->format('H:i'), $day->early_minutes]);

        // Other tables are acknowledged and ignored
        $this->call('POST', '/iclock/cdata?SN=CQZ7231260009&table=OPERLOG', [], [], [], ['CONTENT_TYPE' => 'text/plain'], "OPLOG 4\t0\t2026-12-07 08:00:00")->assertOk()->assertSee('OK');
        $this->assertSame(5, AttendancePunch::count());

        // Switched off: refused again
        $device->forceFill(['status' => 'disabled'])->save();
        $this->push('CQZ7231260009', "KT{$a}\t2026-12-07 16:04:00\t1\t1\n")->assertStatus(403);
    }

    public function test_a_device_held_to_its_office_addresses(): void
    {
        $device = $this->device(['allowed_ips' => '41.58.10.0/24, 102.89.3.4']);
        $line = "KT{$this->staffA->id}\t2026-12-07 07:50:00\t0\t1\n";
        $this->push($device->serial_number, $line, '197.210.1.1')->assertStatus(403);
        $this->assertStringContainsString('197.210.1.1', $device->fresh()->last_problem);
        $this->push($device->serial_number, $line, '41.58.10.77')->assertOk();
        $this->assertSame(1, AttendancePunch::count());
    }

    public function test_usb_uploads_device_ids_and_unknown_clock_ins(): void
    {
        $device = $this->device();
        $a = $this->staffA->id;
        $b = $this->staffB->id;
        $this->records[$b]->forceFill(['attendance_pin' => '17'])->save();

        // The device's own file: tab separated, IDs padded with zeros
        $dat = "     KT{$a}\t2026-12-04 07:45:00\t1\t0\t0\t0\n0017\t2026-12-04 08:05:00\t1\t0\t0\t0\n0017\t2026-12-04 16:30:00\t1\t1\t0\t0\n0042\t2026-12-04 07:58:00\t1\t0\t0\t0\nrubbish line\n";
        $this->actingAs($this->hr)->post(route('attendance.devices.upload', $device), ['file' => UploadedFile::fake()->createWithContent('1_attlog.dat', $dat)])
            ->assertSessionHasNoErrors()->assertSessionHas('status', fn ($s) => str_contains($s, '4 new clock-in(s)') && str_contains($s, '1 with a device ID no officer has') && str_contains($s, '1 line(s) not readable'));
        $friday = $this->dayOf($this->staffB, '2026-12-04');
        $this->assertSame(['08:05', '16:30'], [$friday->clock_in_at->format('H:i'), $friday->clock_out_at->format('H:i')]);
        $this->assertSame('upload', AttendancePunch::where('pin', '17')->value('source'));

        // A CSV export with a heading, separate date and time; repeated lines are skipped
        $csv = "AC-No.,Name,Date,Time,State\nKT{$a},A,04/12/2026,07:45,C/In\n42,X,05/12/2026,10:00,C/In\n";
        $this->actingAs($this->hr)->post(route('attendance.devices.upload', $device), ['file' => UploadedFile::fake()->createWithContent('export.csv', $csv)])
            ->assertSessionHas('status', fn ($s) => str_contains($s, '1 new clock-in(s)') && str_contains($s, '1 already here'));
        $this->actingAs($this->hr)->post(route('attendance.devices.upload', $device), ['file' => UploadedFile::fake()->createWithContent('bad.csv', "Name,Remark\nA,B\n")])
            ->assertSessionHasErrors('file');
        $this->actingAs($this->hr)->post(route('attendance.devices.upload', $device), ['file' => UploadedFile::fake()->create('photo.png', 5, 'image/png')])
            ->assertSessionHasErrors('file');

        // Clock-ins under device ID 42 wait for an officer; giving staff A2 that ID brings them onto their days
        $this->actingAs($this->hr)->get(route('attendance.devices.index'))->assertOk()->assertSee('Clock-ins nobody owns')->assertSee('42');
        $this->actingAs($this->hr)->post(route('attendance.devices.assign'), ['staff_record_id' => $this->records[$this->staffA2->id]->id, 'pin' => '042'])
            ->assertSessionHas('status', fn ($s) => str_contains($s, 'device ID 42') && str_contains($s, '2 earlier clock-in(s)'));
        $this->assertSame(0, AttendancePunch::whereNull('staff_record_id')->count());
        $this->assertSame('07:58', $this->dayOf($this->staffA2, '2026-12-04')->clock_in_at->format('H:i'));
        $this->actingAs($this->hr)->post(route('attendance.devices.assign'), ['staff_record_id' => $this->records[$a]->id, 'pin' => '42'])->assertSessionHasErrors('pin');
    }

    public function test_a_day_recorded_by_hand_stays_and_an_absence_is_settled_by_a_late_upload(): void
    {
        $device = $this->device();
        $service = app(AttendanceService::class);
        $this->travelTo('2026-12-07 17:35');
        $service->closeDay(today());
        $absent = AttendanceException::where('staff_record_id', $this->records[$this->staffA->id]->id)->sole();
        $this->assertSame('absent', $absent->kind->value);
        $this->dayOf($this->staffA2)?->delete();
        AttendanceDay::create(['staff_record_id' => $this->records[$this->staffA2->id]->id, 'user_id' => $this->staffA2->id, 'work_date' => '2026-12-07',
            'status' => AttendanceStatus::Present, 'clock_in_at' => '2026-12-07 08:00:00', 'recorded_by' => $this->hr->id]);

        // The clock was off the network that day; its USB file comes in the next day
        $this->travelTo('2026-12-08 09:00');
        $dat = "KT{$this->staffA->id}\t2026-12-07 07:59:00\t0\t1\nKT{$this->staffA->id}\t2026-12-07 16:01:00\t1\t1\nKT{$this->staffA2->id}\t2026-12-07 09:30:00\t0\t1\n";
        $this->actingAs($this->hr)->post(route('attendance.devices.upload', $device), ['file' => UploadedFile::fake()->createWithContent('1_attlog.dat', $dat)])->assertSessionHasNoErrors();
        $absent->refresh();
        $this->assertSame(['resolved', 'Fingerprint clock: in 07:59, out 16:01.'], [$absent->status, $absent->resolution_note]);
        $this->assertSame(AttendanceStatus::Present, $this->dayOf($this->staffA)->status);
        $this->assertSame('08:00', $this->dayOf($this->staffA2)->clock_in_at->format('H:i'));
    }

    public function test_fingerprint_clocks_only_closes_the_dashboard_button_where_a_clock_is_in_use(): void
    {
        $this->device();
        // While clocks are being set up both are allowed
        $this->actingAs($this->staffA)->post(route('attendance.clock-in'))->assertSessionHasNoErrors();
        $this->dayOf($this->staffA)->delete();

        Setting::put('attendance_clock_method', 'device');
        $this->actingAs($this->staffA)->post(route('attendance.clock-in'))->assertSessionHasErrors(['clock' => 'Clock in with your thumb on the fingerprint clock (Headquarters).']);
        $this->actingAs($this->staffA)->get(route('dashboard'))->assertOk()->assertSee('Use the fingerprint clock');
        $this->actingAs($this->staffA)->get(route('attendance.index'))->assertOk()->assertSee('fingerprint clock')->assertDontSee('Clock in</button>', false);

        // Funtua has no clock yet: its officers still use the dashboard
        $this->actingAs($this->staffB)->post(route('attendance.clock-in'))->assertSessionHasNoErrors();
        $this->assertNotNull($this->dayOf($this->staffB));
        // Once Funtua's clock is in use, they clock there
        $this->device(['name' => 'Funtua gate', 'serial_number' => 'CQZ7231260002', 'department_id' => $this->funtua->id]);
        $this->actingAs($this->staffB)->post(route('attendance.clock-out'))->assertSessionHasErrors(['clock' => 'Clock out with your thumb on the fingerprint clock (Funtua Area Office).']);
    }

    public function test_who_manages_the_clocks_and_reminders(): void
    {
        $ict = $this->userOfRank(Rank::Staff, ['name' => 'ICT Officer', 'directorate_id' => $this->b->id])->assignRole(Roles::ICT_MANAGER);
        $this->actingAs($this->staffA)->get(route('attendance.devices.index'))->assertForbidden();
        $this->actingAs($this->staffA)->post(route('attendance.devices.store'), ['name' => 'X', 'serial_number' => 'ABCD1234'])->assertForbidden();
        $this->actingAs($ict)->get(route('attendance.devices.index'))->assertOk()->assertSee('Fingerprint clocks')->assertSee('Cloud Server Setting');
        $this->actingAs($ict)->post(route('attendance.devices.store'), ['name' => 'Funtua gate', 'serial_number' => 'cqz7231260002', 'department_id' => $this->funtua->id, 'allowed_ips' => '41.58.10.0/24'])
            ->assertSessionHasNoErrors();
        $made = AttendanceDevice::where('name', 'Funtua gate')->sole();
        $this->assertSame(['CQZ7231260002', 'active', $this->funtua->id, $ict->id], [$made->serial_number, $made->status, $made->department_id, $made->approved_by]);
        $this->actingAs($ict)->post(route('attendance.devices.store'), ['name' => 'Again', 'serial_number' => 'CQZ7231260002'])->assertSessionHasErrors('serial_number');
        $this->actingAs($ict)->post(route('attendance.devices.store'), ['name' => 'Wrong office', 'serial_number' => 'CQZ7231260003', 'department_id' => $this->deptA->id])->assertSessionHasErrors('department_id');

        // A silent clock and a new one waiting: ICT and HR are told, the silent one once a day
        $silent = AttendanceDevice::where('name', 'Funtua gate')->first();
        $silent->forceFill(['last_seen_at' => now()->subHours(5)])->save();
        $this->get('/iclock/cdata?SN=CQZ7231260077');
        $this->travelTo('2026-12-07 10:00');
        $this->artisan('attendance:reminders')->assertSuccessful();
        Notification::assertSentTo($ict, OfficeNotice::class, fn ($n) => $n->headline === 'Fingerprint clocks' && str_contains($n->detail, '1 new device(s) waiting') && str_contains($n->detail, 'Funtua gate'));
        Notification::assertSentTo($this->hr, OfficeNotice::class, fn ($n) => $n->headline === 'Fingerprint clocks');
        $this->assertNotNull($silent->fresh()->reminded_at);
    }
}
