<?php

use App\Http\Controllers\IclockController;
use Illuminate\Support\Facades\Route;

/*
| Fingerprint clocks (ZKTeco ADMS push). Loaded outside the "web" group: no session, cookies or CSRF token,
| which a device cannot send. Each device must be approved in Attendance → Fingerprint clocks.
*/
Route::prefix('iclock')->middleware('throttle:240,1')->controller(IclockController::class)->group(function () {
    Route::match(['get', 'post'], 'cdata', 'cdata')->name('iclock.cdata');
    Route::match(['get', 'post'], 'cdata.aspx', 'cdata');
    Route::get('getrequest', 'getrequest')->name('iclock.getrequest');
    Route::get('getrequest.aspx', 'getrequest');
    Route::post('devicecmd', 'devicecmd')->name('iclock.devicecmd');
    Route::post('devicecmd.aspx', 'devicecmd');
    Route::get('ping', 'getrequest');
});
