<?php

use App\Http\Controllers\Device\AdmsController;
use App\Http\Controllers\Device\KioskController;
use Illuminate\Support\Facades\Route;

/*
| Machine & kiosk endpoints – no session / CSRF (see bootstrap/app.php).
*/

// ZKTeco-family ADMS push. Both /iclock/cdata and /iclock/cdata.aspx are used by firmware.
foreach (['iclock/cdata', 'iclock/cdata.aspx'] as $path) {
    Route::get($path, [AdmsController::class, 'handshake']);
    Route::post($path, [AdmsController::class, 'receive']);
}
Route::get('iclock/getrequest', [AdmsController::class, 'getRequest']);
Route::get('iclock/getrequest.aspx', [AdmsController::class, 'getRequest']);
Route::post('iclock/devicecmd', [AdmsController::class, 'deviceCmd']);
Route::post('iclock/devicecmd.aspx', [AdmsController::class, 'deviceCmd']);

// Dynamic QR kiosk at the gate
Route::get('kiosk/{token}', [KioskController::class, 'show'])->name('kiosk.show');
Route::get('kiosk/{token}/code', [KioskController::class, 'code'])->name('kiosk.code');
