<?php

namespace App\Services\Hr;

use App\Models\AttendanceDevice;
use App\Models\AttendancePunch;
use App\Models\StaffRecord;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Fingerprint clocks (ZKTeco). A device sends its clock-ins to /iclock (the ADMS "push" protocol), or HR uploads the
 * attendance file exported from it on a USB stick. Each clock-in is kept once as a punch, matched to an officer by
 * their device ID (or file number), and the officer's day is worked out again (AttendanceService::fromDevice).
 *
 * A device that calls for the first time is listed as waiting for approval; until ICT or HR approve it nothing it
 * sends is accepted (the device keeps its records and sends them again once approved).
 */
class AttendanceDevices
{
    /** New devices waiting for approval are not added beyond this many. */
    private const MAX_PENDING = 20;

    public function __construct(private AttendanceService $attendance) {}

    /** The device behind a request, noting when and from where it was seen; a new serial number is listed as pending. */
    public function seen(string $serial, ?string $ip, ?string $firmware = null): ?AttendanceDevice
    {
        $serial = strtoupper(trim($serial));
        if (! preg_match('/^[A-Z0-9_-]{4,60}$/', $serial)) {
            return null;
        }
        $device = AttendanceDevice::where('serial_number', $serial)->first();
        if (! $device) {
            if (AttendanceDevice::where('status', 'pending')->count() >= self::MAX_PENDING) {
                return null;
            }
            $device = new AttendanceDevice(['name' => 'New device '.$serial, 'serial_number' => $serial]);
            $device->status = 'pending';
        }
        $device->forceFill(['last_seen_at' => now(), 'last_ip' => $ip, 'firmware' => $firmware ?: $device->firmware])->save();

        return $device;
    }

    /** May this request bring in clock-ins for the device (approved, and from an allowed address)? */
    public function accepts(AttendanceDevice $device, ?string $ip): bool
    {
        if (! $device->isActive()) {
            return false;
        }
        if (! $device->allowsIp($ip)) {
            $device->forceFill(['last_problem' => 'Refused a call from '.$ip.', which is not one of its addresses ('.now()->format('j M H:i').').'])->saveQuietly();

            return false;
        }

        return true;
    }

    /**
     * Clock-ins sent by the device (ATTLOG lines: user ID, date and time, state, verify method, work code ...).
     *
     * @return array{stored: int, repeated: int, unknown: int, refused: int}
     */
    public function receive(AttendanceDevice $device, string $body): array
    {
        $rows = [];
        foreach (preg_split('/\R/', $body) as $line) {
            $cells = explode("\t", trim($line));
            if (count($cells) >= 2) {
                $rows[] = ['pin' => $cells[0], 'time' => $cells[1], 'state' => $cells[2] ?? null, 'verify' => $cells[3] ?? null];
            }
        }

        return $this->store($device, $rows, 'push');
    }

    /**
     * The attendance file exported from a device on a USB stick: the device's own file (e.g. 1_attlog.dat, tab
     * separated: user ID, date and time, ...) or a CSV with a heading row naming the ID and the date and time (or a
     * date and a time column), as the ZKTeco desktop programs export it.
     *
     * @return array{stored: int, repeated: int, unknown: int, refused: int}
     */
    public function upload(AttendanceDevice $device, string $content, User $by): array
    {
        $content = (string) preg_replace('/^\xEF\xBB\xBF/', '', $content);
        $lines = array_values(array_filter(preg_split('/\R/', $content), fn ($l) => trim($l) !== ''));
        if (! $lines) {
            throw ValidationException::withMessages(['file' => 'The file is empty.']);
        }
        $split = fn (string $line) => array_map('trim', str_contains($line, "\t") ? explode("\t", $line) : str_getcsv($line));
        $first = $split($lines[0]);
        $rows = [];
        if (preg_match('/[a-z]{2}/i', implode(' ', $first)) && ! preg_match('/\d{4}-\d{2}-\d{2}/', implode(' ', $first))) {
            // A heading row: find the ID and the time columns
            $head = array_map(fn ($h) => strtolower((string) preg_replace('/[^a-z]/i', '', $h)), $first);
            $find = fn (array $names) => collect($names)->map(fn ($n) => array_search($n, $head, true))->first(fn ($i) => $i !== false);
            $id = $find(['acno', 'userid', 'pin', 'enrollnumber', 'enrollno', 'personid', 'staffid', 'filenumber', 'id', 'no']);
            $time = $find(['datetime', 'time', 'checktime', 'punchtime', 'attendancetime', 'clocktime']);
            $date = $find(['date']);
            $clock = $time !== null && $date !== null && $time !== $date ? $time : null;
            if ($id === null || ($time === null && $date === null)) {
                throw ValidationException::withMessages(['file' => 'The file needs a column with the user ID (e.g. "AC-No." or "User ID") and one with the date and time.']);
            }
            foreach (array_slice($lines, 1) as $line) {
                $c = $split($line);
                $when = $clock !== null ? trim(($c[$date] ?? '').' '.($c[$clock] ?? '')) : ($c[$time ?? $date] ?? '');
                $rows[] = ['pin' => $c[$id] ?? '', 'time' => $when, 'state' => null, 'verify' => null];
            }
        } else {
            foreach ($lines as $line) {
                $c = $split($line);
                $rows[] = ['pin' => $c[0] ?? '', 'time' => $c[1] ?? '', 'state' => $c[3] ?? null, 'verify' => $c[2] ?? null];
            }
        }
        if (count($rows) > 100000) {
            throw ValidationException::withMessages(['file' => 'The file has over 100,000 clock-ins. Export a shorter period.']);
        }
        $result = $this->store($device, $rows, 'upload', $by);
        activity('attendance')->causedBy($by)->performedOn($device)->event('uploaded')
            ->withProperties($result)->log('Uploaded clock-ins from '.$device->name);

        return $result;
    }

    /**
     * Keeps new punches (a punch already kept is skipped), links them to officers, and works out each day touched.
     *
     * @param  array<int, array{pin: string, time: string, state: mixed, verify: mixed}>  $rows
     * @return array{stored: int, repeated: int, unknown: int, refused: int}
     */
    public function store(AttendanceDevice $device, array $rows, string $source, ?User $by = null): array
    {
        $result = ['stored' => 0, 'repeated' => 0, 'unknown' => 0, 'refused' => 0];
        $touched = [];
        $known = [];
        $latest = $device->last_punch_at;
        foreach ($rows as $row) {
            $raw = trim((string) $row['pin']);
            $pin = $raw === '' ? '' : (ltrim($raw, '0') ?: '0'); // devices and exports differ in leading zeros
            $time = $this->time((string) $row['time']);
            if ($pin === '' || strlen($pin) > 30 || ! preg_match('/^[A-Za-z0-9\/._-]+$/', $pin) || ! $time || $time->gt(now()->addMinutes(10)) || $time->lt(now()->subYears(2))) {
                $result['refused']++;

                continue;
            }
            $key = $pin.'|'.$raw;
            $staff = array_key_exists($key, $known) ? $known[$key] : ($known[$key] = $this->staffFor($pin) ?? ($raw !== $pin ? $this->staffFor($raw) : null));
            $new = DB::table('attendance_punches')->insertOrIgnore([
                'attendance_device_id' => $device->id, 'pin' => $pin, 'punched_at' => $time->toDateTimeString(),
                'state' => is_numeric($row['state']) ? min(255, (int) $row['state']) : null,
                'verify' => is_numeric($row['verify']) ? min(255, (int) $row['verify']) : null,
                'source' => $source, 'staff_record_id' => $staff?->id, 'uploaded_by' => $by?->id, 'created_at' => now(),
            ]);
            if (! $new) {
                $result['repeated']++;

                continue;
            }
            $result['stored']++;
            $staff ? $touched[$staff->id.'|'.$time->toDateString()] = [$staff, $time] : $result['unknown']++;
            $latest = ! $latest || $time->gt($latest) ? $time : $latest;
        }
        foreach ($touched as [$staff, $time]) {
            $this->attendance->fromDevice($staff, $time);
        }
        if ($result['stored']) {
            $device->forceFill(['last_punch_at' => $latest, 'punches_count' => $device->punches_count + $result['stored']])->saveQuietly();
        }
        if ($result['refused']) {
            $device->forceFill(['last_problem' => $result['refused'].' clock-in(s) refused on '.now()->format('j M H:i').': unreadable, or the device clock is wrong.'])->saveQuietly();
        }

        return $result;
    }

    /** Gives an officer a device ID and brings in the punches already kept under it. */
    public function assign(StaffRecord $staff, ?string $pin, User $by): int
    {
        $pin = $pin === null || trim($pin) === '' ? null : (ltrim(trim($pin), '0') ?: '0');
        if ($pin !== null && ! preg_match('/^[A-Za-z0-9\/._-]{1,30}$/', $pin)) {
            throw ValidationException::withMessages(['pin' => 'A device ID is up to 30 letters and figures.']);
        }
        if ($pin !== null && StaffRecord::where('attendance_pin', $pin)->where('id', '!=', $staff->id)->exists()) {
            throw ValidationException::withMessages(['pin' => 'Another officer already has device ID '.$pin.'.']);
        }
        $staff->forceFill(['attendance_pin' => $pin])->saveQuietly();
        activity('attendance')->causedBy($by)->performedOn($staff)->event('device_id')
            ->withProperties(['pin' => $pin])->log('Set the fingerprint device ID of '.$staff->displayName());
        if ($pin === null) {
            return 0;
        }
        $punches = AttendancePunch::where('pin', $pin)->whereNull('staff_record_id')->get();
        AttendancePunch::whereKey($punches->modelKeys())->update(['staff_record_id' => $staff->id]);
        foreach ($punches->groupBy(fn ($p) => $p->punched_at->toDateString()) as $day => $items) {
            $this->attendance->fromDevice($staff, Carbon::parse($day));
        }

        return $punches->count();
    }

    /** The officer a device ID belongs to: their device ID, else their file number. */
    public function staffFor(string $pin): ?StaffRecord
    {
        return StaffRecord::where('attendance_pin', $pin)->first() ?? StaffRecord::where('file_number', $pin)->whereNull('attendance_pin')->first();
    }

    /** The reply to a device's first call: what to send and how often (ADMS options). */
    public function options(AttendanceDevice $device): string
    {
        $offset = (int) round(now()->utcOffset() / 60);

        return implode("\n", [
            'GET OPTION FROM: '.$device->serial_number,
            'ATTLOGStamp=None', 'OPERLOGStamp=9999', 'ATTPHOTOStamp=None',
            'ErrorDelay=60', 'Delay=30', 'TransTimes=00:00;14:05', 'TransInterval=1',
            'TransFlag=TransData AttLog', 'TimeZone='.$offset, 'Realtime=1', 'Encrypt=None',
        ])."\n";
    }

    private function time(string $value): ?Carbon
    {
        $value = trim($value);
        if ($value === '' || ! preg_match('/\d/', $value)) {
            return null;
        }
        foreach (['Y-m-d H:i:s', 'Y-m-d H:i', 'Y/m/d H:i:s', 'Y/m/d H:i', 'd/m/Y H:i:s', 'd/m/Y H:i', 'd-m-Y H:i:s', 'd-m-Y H:i'] as $format) {
            try {
                $t = Carbon::createFromFormat('!'.$format, $value);
                if ($t && $t->format($format) === $value) {
                    return $t;
                }
            } catch (Throwable) {
            }
        }
        try {
            return Carbon::parse($value);
        } catch (Throwable) {
            return null;
        }
    }
}
