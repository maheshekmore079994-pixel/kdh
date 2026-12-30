<?php

use App\Http\Controllers\PrintAgentSetupController;
use App\Http\Controllers\RazorpayWebhookController;
use App\Http\Controllers\ScanPrintController;
use App\Http\Controllers\SetupController;
use App\Http\Controllers\Site\EnquiryController;
use App\Http\Controllers\Site\PageController;
use App\Http\Controllers\Site\SitemapController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public website (no authentication)
|--------------------------------------------------------------------------
*/
Route::get('/', [PageController::class, 'home'])->name('home');
Route::get('/about', [PageController::class, 'about'])->name('site.about');
Route::get('/services', [PageController::class, 'services'])->name('site.services');
Route::get('/services/{slug}', [PageController::class, 'service'])->name('site.service');
Route::get('/mr', [PageController::class, 'marathi'])->name('site.marathi');
Route::get('/contact', [PageController::class, 'contact'])->name('site.contact');
Route::get('/privacy-policy', [PageController::class, 'privacy'])->name('site.privacy');
Route::get('/terms', [PageController::class, 'terms'])->name('site.terms');
Route::post('/enquiry', [EnquiryController::class, 'store'])->middleware('throttle:5,1')->name('site.enquiry');
Route::get('/sitemap.xml', SitemapController::class)->name('site.sitemap');

/*
|--------------------------------------------------------------------------
| Account settings (profile, appearance, security) from the starter kit
|--------------------------------------------------------------------------
*/
require __DIR__.'/settings.php';

/*
|--------------------------------------------------------------------------
| First-run setup (only while no users exist; 404 afterwards)
|--------------------------------------------------------------------------
*/
Route::get('/setup', [SetupController::class, 'show'])->name('setup');
Route::post('/setup', [SetupController::class, 'store'])->middleware('throttle:5,1')->name('setup.store');

Route::prefix('scan-print')->name('scan-print.')->group(function () {
    Route::get('/', [ScanPrintController::class, 'customer'])->name('customer');
    Route::post('/', [ScanPrintController::class, 'store'])->middleware('throttle:5,1,scan-print-upload:')->name('store');
    Route::get('/editor', [ScanPrintController::class, 'editor'])->name('editor');
    Route::post('/prepare', [ScanPrintController::class, 'prepare'])->middleware('throttle:5,1,scan-print-prepare:')->name('prepare');
    Route::post('/prepare-batch', [ScanPrintController::class, 'prepareBatch'])->middleware('throttle:5,1,scan-print-prepare:')->name('prepare-batch');
    Route::get('/draft/{draft}/preview', [ScanPrintController::class, 'draftPreview'])->whereUuid('draft')->middleware('throttle:60,1,scan-print-preview:')->name('draft-preview');
    Route::post('/confirm', [ScanPrintController::class, 'confirmDraft'])->middleware('throttle:10,1,scan-print-confirm:')->name('confirm-draft');
    Route::post('/new', [ScanPrintController::class, 'newOrder'])->name('new');
    Route::get('/status/{token}', [ScanPrintController::class, 'status'])->whereUuid('token')->middleware('throttle:60,1,scan-print-status:')->name('status');
    Route::post('/status/{token}/check', [ScanPrintController::class, 'checkPayment'])->whereUuid('token')->middleware('throttle:6,1,scan-print-check:')->name('payment.check');
    Route::post('/payment/verify', [ScanPrintController::class, 'verifyPayment'])->middleware('throttle:20,1,scan-print-verify:')->name('payment.verify');
    Route::post('/webhooks/razorpay', RazorpayWebhookController::class)->middleware('throttle:120,1')->name('webhooks.razorpay');

    // Shop PC installer: script, package and checksum. No secrets; the pairing code never appears in a URL.
    Route::prefix('agent')->name('agent.')->middleware('throttle:30,1,scan-print-agent:')->group(function (): void {
        Route::get('/setup.ps1', [PrintAgentSetupController::class, 'script'])->name('setup');
        Route::get('/manifest', [PrintAgentSetupController::class, 'manifest'])->name('manifest');
        Route::get('/package', [PrintAgentSetupController::class, 'package'])->name('package');
    });
});
