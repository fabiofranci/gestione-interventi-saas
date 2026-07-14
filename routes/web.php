<?php

use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\AttendancePointCredentialController;
use App\Http\Controllers\FreeAttendanceController;
use App\Http\Controllers\InterventionCalendarController;
use App\Http\Controllers\OfflineAttendanceSyncController;
use App\Http\Controllers\OperatorAuthController;
use App\Http\Controllers\OperatorController;
use App\Http\Controllers\OperatorCredentialController;
use App\Http\Controllers\OperatorOfflineDataController;
use App\Http\Controllers\SiteGeocodingController;
use App\Services\TenantManager;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

Route::get('/', function () {
    return view('welcome');
});

Route::prefix('t/{tenant}')->middleware(['tenant', 'tenant.session'])->group(function (): void {
    Route::get('operatore/manifest.webmanifest', function (string $tenant) {
        $currentTenant = app(TenantManager::class)->current();
        abort_unless($currentTenant?->slug === $tenant, 404);

        $operatorUrl = "/t/{$currentTenant->slug}/operatore";

        return response()->json([
            'name' => "Gestione Interventi – {$currentTenant->name}",
            'short_name' => Str::limit($currentTenant->name, 20, ''),
            'description' => 'App operatore per interventi, timbrature e operatività sul campo.',
            'id' => $operatorUrl,
            'start_url' => $operatorUrl,
            'scope' => $operatorUrl,
            'display' => 'standalone',
            'display_override' => ['window-controls-overlay', 'standalone', 'minimal-ui'],
            'orientation' => 'portrait',
            'background_color' => '#F8FAFC',
            'theme_color' => '#2563EB',
            'icons' => [
                ['src' => '/images/brand/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => '/images/brand/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => '/images/brand/icon-maskable-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'maskable'],
                ['src' => '/images/brand/icon-maskable-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ],
            'shortcuts' => [
                ['name' => 'Interventi di oggi', 'short_name' => 'Oggi', 'url' => $operatorUrl, 'icons' => [['src' => '/images/brand/icon-192.png', 'sizes' => '192x192']]],
                ['name' => 'Timbratura', 'short_name' => 'Timbratura', 'url' => "{$operatorUrl}#attendance-actions", 'icons' => [['src' => '/images/brand/icon-192.png', 'sizes' => '192x192']]],
            ],
        ], 200, [
            'Content-Type' => 'application/manifest+json',
            'Cache-Control' => 'private, no-cache',
        ]);
    })->name('operator.manifest');
    Route::get('manifest.webmanifest', fn (string $tenant) => redirect()->route('operator.manifest', ['tenant' => $tenant]))
        ->name('operator.manifest.legacy');
    Route::get('operatore/login', [OperatorAuthController::class, 'create'])->name('operator.login');
    Route::post('operatore/login', [OperatorAuthController::class, 'store'])->middleware('throttle:10,1')->name('operator.login.store');
    Route::get('timbra/{type}/{token}', [AttendanceController::class, 'showCredential'])->where('type', 'nfc|qr')->middleware('throttle:60,1')->name('attendance.credential.show');
    Route::get('timbra/{token}', [AttendanceController::class, 'show'])->middleware('throttle:60,1')->name('attendance.show'); // legacy
    Route::middleware('auth:tenant_web')->group(function (): void {
        Route::post('operatore/logout', [OperatorAuthController::class, 'destroy'])->name('operator.logout');
        Route::get('operatore', [OperatorController::class, 'index'])->name('operator.home');
        Route::get('operatore/interventi', [OperatorController::class, 'index'])->name('operator.interventions');
        Route::get('operatore/interventi/{intervention}', [OperatorController::class, 'show'])->name('operator.interventions.show');
        Route::post('operatore/credentials/resolve', [OperatorCredentialController::class, 'resolve'])->middleware('throttle:30,1')->name('operator.credentials.resolve');
        Route::post('operatore/offline-data/sync', OperatorOfflineDataController::class)->middleware('throttle:12,1')->name('operator.offline-data.sync');
        Route::post('operatore/offline-attendance/sync', OfflineAttendanceSyncController::class)->middleware('throttle:12,1')->name('operator.offline-attendance.sync');
        Route::post('operatore/timbratura-libera', FreeAttendanceController::class)->middleware('throttle:20,1')->name('operator.free-attendance.store');
        Route::post('timbra/{type}/{token}', [AttendanceController::class, 'storeCredential'])->where('type', 'nfc|qr')->middleware('throttle:20,1')->name('attendance.credential.store');
        Route::post('timbra/{token}', [AttendanceController::class, 'store'])->middleware('throttle:20,1')->name('attendance.store');
        Route::get('admin/attendance-points/{point}/qr.svg', [AttendancePointCredentialController::class, 'qr'])->name('attendance-point.qr');
        Route::get('admin/attendance-points/{point}/qr.png', [AttendancePointCredentialController::class, 'png'])->name('attendance-point.qr.png');
        Route::get('admin/attendance-points/{point}/label', [AttendancePointCredentialController::class, 'label'])->name('attendance-point.label');
        Route::get('admin/attachments/{attachment}/download', [AttachmentController::class, 'download'])->middleware('throttle:60,1')->name('attachments.download');
        Route::get('admin/attachments/{attachment}/preview', [AttachmentController::class, 'preview'])->middleware('throttle:60,1')->name('attachments.preview');
        Route::post('admin/sites/{site}/geocoding/search', [SiteGeocodingController::class, 'search'])->middleware('throttle:10,1')->name('sites.geocoding.search');
        Route::post('admin/sites/{site}/geocoding/reverse', [SiteGeocodingController::class, 'reverse'])->middleware('throttle:10,1')->name('sites.geocoding.reverse');
        Route::post('admin/sites/{site}/coordinates', [SiteGeocodingController::class, 'update'])->middleware('throttle:20,1')->name('sites.coordinates.update');
        Route::get('admin/calendar/interventions', [InterventionCalendarController::class, 'index'])->middleware('throttle:60,1')->name('calendar.interventions.index');
        Route::patch('admin/calendar/interventions/{publicId}/schedule', [InterventionCalendarController::class, 'update'])->middleware('throttle:30,1')->name('calendar.interventions.update');
    });
});

Route::view('/offline', 'operator.offline')->name('offline');
Route::get('/manifest.webmanifest', fn () => response()->file(public_path('manifest.webmanifest'), ['Content-Type' => 'application/manifest+json']));
Route::get('/service-worker.js', fn () => response()->file(public_path('service-worker.js'), ['Content-Type' => 'application/javascript', 'Service-Worker-Allowed' => '/']));
