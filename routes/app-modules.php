<?php

use App\Http\Controllers\DocumentController;
use App\Http\Controllers\PrintController;
use App\Http\Controllers\ReportExportController;
use App\Http\Controllers\ScanPrintController;
use App\Livewire\Billing\Invoices;
use App\Livewire\Billing\InvoiceShow;
use App\Livewire\Billing\Payments;
use App\Livewire\Billing\Pos;
use App\Livewire\Customers\Index;
use App\Livewire\Customers\Show;
use App\Livewire\Inventory\Products;
use App\Livewire\Inventory\ProductShow;
use App\Livewire\Inventory\Stock;
use App\Livewire\Jobs\Form;
use App\Livewire\Purchases\Suppliers;
use App\Livewire\ScanPrint\Queue;
use App\Livewire\Tools\CashCounter;
use App\Livewire\Tools\DateCalculator;
use App\Livewire\Tools\DocumentStudio;
use App\Livewire\Tools\ImageToolkit;
use App\Livewire\Tools\Index as ToolsIndex;
use App\Livewire\Tools\PdfCompressor;
use App\Livewire\Tools\PdfToolkit;
use App\Livewire\Tools\PhotoStudio;
use App\Livewire\Tools\PrintCalculator;
use App\Livewire\Tools\QrBarcodeStudio;
use App\Livewire\Website\Enquiries;
use Illuminate\Support\Facades\Route;

/*
| Module routes (included inside the authenticated /app group from routes/app.php).
| All modules are implemented; see docs/DEVELOPMENT_PLAN.md for status.
*/

// Customers
Route::get('customers', Index::class)->name('customers.index');
Route::get('customers/{customer}', Show::class)->name('customers.show');

// Billing
Route::get('pos', Pos::class)->name('pos');
Route::get('invoices', Invoices::class)->name('invoices.index');
Route::get('invoices/{invoice}', InvoiceShow::class)->name('invoices.show');
Route::get('payments', Payments::class)->name('payments.index');

// Print & PDF
Route::get('print/invoice/{invoice}/{format?}', [PrintController::class, 'invoice'])->name('print.invoice');
Route::get('print/payment/{payment}', [PrintController::class, 'payment'])->name('print.payment');
Route::get('print/job/{job}', [PrintController::class, 'job'])->name('print.job');
Route::get('print/rate-card', [PrintController::class, 'rateCard'])->name('print.rate-card');
Route::get('pdf/invoice/{invoice}/{format?}', [PrintController::class, 'invoicePdf'])->name('pdf.invoice');
Route::get('pdf/job/{job}', [PrintController::class, 'jobPdf'])->name('pdf.job');

// Jobs
Route::get('jobs', App\Livewire\Jobs\Index::class)->name('jobs.index');
Route::get('jobs/create', Form::class)->name('jobs.create');
Route::get('jobs/{job}', App\Livewire\Jobs\Show::class)->name('jobs.show');
Route::get('jobs/{job}/edit', Form::class)->name('jobs.edit');

// Expenses
Route::get('expenses', App\Livewire\Expenses\Index::class)->name('expenses.index');

// Inventory & purchases
Route::get('products', Products::class)->name('products.index');
Route::get('products/{product}', ProductShow::class)->name('products.show');
Route::get('stock', Stock::class)->name('stock.index');
Route::get('suppliers', Suppliers::class)->name('suppliers.index');
Route::get('purchases', App\Livewire\Purchases\Index::class)->name('purchases.index');
Route::get('purchases/create', App\Livewire\Purchases\Form::class)->name('purchases.create');
Route::get('purchases/{purchase}', App\Livewire\Purchases\Show::class)->name('purchases.show');

// Reports & tools
Route::get('reports', App\Livewire\Reports\Index::class)->name('reports.index');
Route::get('reports/{report}', App\Livewire\Reports\Show::class)->name('reports.show');
Route::get('export/{report}/{format}', [ReportExportController::class, 'export'])->name('reports.export');
Route::get('tools/print-calculator', PrintCalculator::class)->name('tools.calculator');
Route::get('tools', ToolsIndex::class)->name('tools.index');
Route::get('tools/photo-studio', PhotoStudio::class)->name('tools.photo-studio');
Route::get('tools/document-studio', DocumentStudio::class)->name('tools.document-studio');
Route::get('tools/image-toolkit', ImageToolkit::class)->name('tools.image-toolkit');

Route::get('tools/pdf-toolkit', PdfToolkit::class)->name('tools.pdf-toolkit');
Route::get('tools/qr-barcode-studio', QrBarcodeStudio::class)->name('tools.qr-barcode-studio');
Route::get('tools/pdf-compressor', PdfCompressor::class)->name('tools.pdf-compressor');
Route::get('tools/cash-counter', CashCounter::class)->name('tools.cash-counter');
Route::get('tools/date-calculator', DateCalculator::class)->name('tools.date-calculator');

// Website management
Route::get('enquiries', Enquiries::class)->name('enquiries.index');

// Documents (private download)
Route::get('documents/{document}/download', [DocumentController::class, 'download'])
    ->middleware('throttle:60,1')->name('documents.download');

Route::prefix('scan-print')->name('scan-print.')->middleware('can:jobs')->group(function () {
    Route::get('/', Queue::class)->name('index');
    Route::get('/qr', [ScanPrintController::class, 'qr'])->name('qr');
    Route::get('/{order}/document', [ScanPrintController::class, 'document'])->middleware('throttle:60,1')->name('document');
    Route::post('/{order}/action', [ScanPrintController::class, 'action'])->middleware('throttle:60,1')->name('action');
});
