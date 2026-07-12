<?php

use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\AttendancePointCredentialController;
use App\Http\Controllers\OperatorAuthController;
use App\Http\Controllers\OperatorController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::prefix('t/{tenant}')->middleware(['tenant', 'tenant.session'])->group(function (): void {
    Route::get('operatore/login', [OperatorAuthController::class, 'create'])->name('operator.login');
    Route::post('operatore/login', [OperatorAuthController::class, 'store'])->middleware('throttle:10,1')->name('operator.login.store');
    Route::get('timbra/{type}/{token}', [AttendanceController::class, 'showCredential'])->where('type', 'nfc|qr')->middleware('throttle:60,1')->name('attendance.credential.show');
    Route::get('timbra/{token}', [AttendanceController::class, 'show'])->middleware('throttle:60,1')->name('attendance.show'); // legacy
    Route::middleware('auth:tenant_web')->group(function (): void {
        Route::post('operatore/logout', [OperatorAuthController::class, 'destroy'])->name('operator.logout');
        Route::get('operatore', [OperatorController::class, 'index'])->name('operator.home');
        Route::get('operatore/interventi', [OperatorController::class, 'index'])->name('operator.interventions');
        Route::get('operatore/interventi/{intervention}', [OperatorController::class, 'show'])->name('operator.interventions.show');
        Route::post('timbra/{type}/{token}', [AttendanceController::class, 'storeCredential'])->where('type', 'nfc|qr')->middleware('throttle:20,1')->name('attendance.credential.store');
        Route::post('timbra/{token}', [AttendanceController::class, 'store'])->middleware('throttle:20,1')->name('attendance.store');
        Route::get('admin/attendance-points/{point}/qr.svg', [AttendancePointCredentialController::class, 'qr'])->name('attendance-point.qr');
        Route::get('admin/attendance-points/{point}/qr.png', [AttendancePointCredentialController::class, 'png'])->name('attendance-point.qr.png');
        Route::get('admin/attendance-points/{point}/label', [AttendancePointCredentialController::class, 'label'])->name('attendance-point.label');
    });
});

Route::view('/offline', 'operator.offline')->name('offline');
Route::get('/manifest.webmanifest', fn () => response()->file(public_path('manifest.webmanifest'), ['Content-Type' => 'application/manifest+json']));
Route::get('/service-worker.js', fn () => response()->file(public_path('service-worker.js'), ['Content-Type' => 'application/javascript', 'Service-Worker-Allowed' => '/']));
