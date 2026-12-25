<?php

use App\Http\Middleware\EnsureUserIsActive;
use App\Services\PrintAgent\PrintAgentException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: [__DIR__.'/../routes/web.php', __DIR__.'/../routes/app.php'],
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            // Device API for the shop print agent: bearer credentials, no session or CSRF, its own rate limiter.
            Route::middleware(['throttle:print-agent'])->prefix('api/print-agent/v1')->name('print-agent.')
                ->group(base_path('routes/print-agent.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'active' => EnsureUserIsActive::class,
        ]);
        // Razorpay signs its webhooks with its own secret (verified in the controller); it cannot carry a CSRF token.
        $middleware->validateCsrfTokens(except: ['scan-print/webhooks/razorpay']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(fn (PrintAgentException $e) => response()->json(['code' => $e->errorCode, 'message' => $e->getMessage()], $e->status)->header('Cache-Control', 'no-store'));
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
