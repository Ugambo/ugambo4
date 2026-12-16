<?php

namespace App\Http\Controllers;

use App\Services\Hr\AttendanceDevices;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * /iclock/…: where ZKTeco fingerprint clocks send their clock-ins (the ADMS "push" protocol, set on the device as
 * the cloud server address). Plain text in and out, no session or sign-in: a device is known by its serial number,
 * must be approved in Attendance → Fingerprint clocks, and may be held to its office's internet addresses.
 * Anything not accepted is answered with an error, so the device keeps its records and sends them again later.
 */
class IclockController extends Controller
{
    public function __construct(private AttendanceDevices $devices) {}

    /** GET cdata: the device's first call; POST cdata: clock-ins (table ATTLOG) and other records. */
    public function cdata(Request $request): Response
    {
        $device = $this->devices->seen((string) $request->query('SN', ''), $request->ip(), $request->query('pushver') ? 'push '.$request->query('pushver') : null);
        if (! $device) {
            return $this->text('Unknown device', 400);
        }
        if (! $this->devices->accepts($device, $request->ip())) {
            return $this->text('Device not approved', 403);
        }
        if ($request->isMethod('get')) {
            return $this->text($this->devices->options($device));
        }
        if (strtoupper((string) $request->query('table')) !== 'ATTLOG') {
            return $this->text('OK'); // operation logs, photos, user details: not needed here
        }
        $result = $this->devices->receive($device, (string) $request->getContent());

        return $this->text('OK: '.($result['stored'] + $result['repeated'] + $result['refused']));
    }

    /** The device asks for commands; there are none. */
    public function getrequest(Request $request): Response
    {
        $device = $this->devices->seen((string) $request->query('SN', ''), $request->ip());

        return $device && $this->devices->accepts($device, $request->ip()) ? $this->text('OK') : $this->text('Device not approved', 403);
    }

    /** The device reports the result of a command. */
    public function devicecmd(): Response
    {
        return $this->text('OK');
    }

    private function text(string $body, int $status = 200): Response
    {
        return response($body, $status, ['Content-Type' => 'text/plain; charset=UTF-8', 'Cache-Control' => 'no-store']);
    }
}
