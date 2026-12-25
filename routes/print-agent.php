<?php

use App\Http\Controllers\Api\PrintAgentController;
use App\Http\Middleware\AuthenticatePrintDevice;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Shop print agent device API — /api/print-agent/v1 (see docs/print-agent-v1.openapi.json)
|--------------------------------------------------------------------------
| Mounted from bootstrap/app.php without the web middleware (no session, no CSRF). Bearer device credentials only.
*/

Route::post('enroll', [PrintAgentController::class, 'enroll'])->middleware('throttle:print-agent-enroll')->name('enroll');

Route::middleware(AuthenticatePrintDevice::class)->group(function (): void {
    Route::post('heartbeat', [PrintAgentController::class, 'heartbeat'])->name('heartbeat');
    Route::post('claims', [PrintAgentController::class, 'claims'])->name('claims');
    Route::get('attempts/{attempt}', [PrintAgentController::class, 'show'])->whereUuid('attempt')->name('attempts.show');
    Route::get('attempts/{attempt}/content', [PrintAgentController::class, 'content'])->whereUuid('attempt')->name('attempts.content');
    Route::post('attempts/{attempt}/begin', [PrintAgentController::class, 'begin'])->whereUuid('attempt')->name('attempts.begin');
    Route::post('attempts/{attempt}/events', [PrintAgentController::class, 'events'])->whereUuid('attempt')->name('attempts.events');
});
