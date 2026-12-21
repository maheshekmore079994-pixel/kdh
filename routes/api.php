<?php

use App\Http\Controllers\PrintAgentController;
use Illuminate\Support\Facades\Route;

Route::prefix('print-agent/v1')->group(function () {
    Route::post('/enroll', [PrintAgentController::class, 'enroll'])->middleware('throttle:10,1,print-agent-enroll:');
    Route::post('/heartbeat', [PrintAgentController::class, 'heartbeat'])->middleware('throttle:120,1,print-agent-heartbeat:');
    Route::post('/claims', [PrintAgentController::class, 'claim'])->middleware('throttle:120,1,print-agent-claim:');
    Route::get('/attempts/{attempt_id}', [PrintAgentController::class, 'read'])->whereUuid('attempt_id')->middleware('throttle:120,1,print-agent-read:');
    Route::get('/attempts/{attempt_id}/content', [PrintAgentController::class, 'content'])->whereUuid('attempt_id')->middleware('throttle:30,1,print-agent-content:');
    Route::post('/attempts/{attempt_id}/begin', [PrintAgentController::class, 'begin'])->whereUuid('attempt_id')->middleware('throttle:60,1,print-agent-begin:');
    Route::post('/attempts/{attempt_id}/events', [PrintAgentController::class, 'event'])->whereUuid('attempt_id')->middleware('throttle:120,1,print-agent-event:');
});
