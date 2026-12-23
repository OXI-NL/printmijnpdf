<?php

use App\Http\Controllers\OrderController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\AdminAccountingSettingsController;
use App\Http\Controllers\AdminBackupController;
use App\Http\Controllers\AdminFinanceController;
use App\Http\Controllers\AdminQuoteController;
use App\Http\Controllers\AdminReportController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\LandingPageController;
use App\Http\Controllers\LlmsController;
use App\Http\Controllers\QuoteController;
use App\Http\Controllers\SitemapController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
*/

// Sitemap
Route::get('/sitemap.xml', [SitemapController::class, 'index'])->name('sitemap');
Route::get('/llms.txt', [LlmsController::class, 'index'])->name('llms');

// Meldingen van de CSP in meekijkmodus (zie ContentSecurityPolicy-middleware).
// Alleen loggen; begrensd zodat niemand het log kan volschrijven.
Route::post('/csp-report', function (\Illuminate\Http\Request $request) {
    $report = json_decode(substr($request->getContent(), 0, 8192), true)['csp-report'] ?? null;

    if (is_array($report)) {
        \Illuminate\Support\Facades\Log::warning('CSP-melding', array_map(
            fn ($value) => is_string($value) ? substr($value, 0, 300) : null,
            array_intersect_key($report, array_flip([
                'document-uri', 'violated-directive', 'effective-directive',
                'blocked-uri', 'source-file', 'line-number',
            ])),
        ));
    }

    return response()->noContent();
})->middleware('throttle:30,1')->name('csp-report');

// Homepage / bestelformulier
Route::get('/', [OrderController::class, 'index'])->name('home');

// API endpoints
Route::post('/api/calculate-price', [OrderController::class, 'calculatePrice'])->name('api.calculate');
Route::post('/api/order', [OrderController::class, 'store'])->name('api.order');

// Contactformulier
Route::post('/api/contact', [ContactController::class, 'send'])->name('api.contact');
Route::post('/api/contact/custom-format', [ContactController::class, 'sendCustomFormat'])->name('api.contact.custom-format');

// Over ons, privacy en leveringsvoorwaarden
Route::view('/over-ons', 'legal.over-ons')->name('over-ons');
Route::view('/privacy', 'legal.privacy')->name('privacy');
Route::view('/leveringsvoorwaarden', 'legal.leveringsvoorwaarden')->name('leveringsvoorwaarden');

// Reviewlink voor de QR-code op het kaartje in elk pakket. Tijdelijke 302,
// zodat gedrukte kaartjes blijven werken als de Google-link ooit verandert.
Route::get('/review', fn () => redirect()->away(config('seo.google_review'), 302)
    ->header('X-Robots-Tag', 'noindex'))->name('review');

// SEO Landingspagina's
Route::prefix('/')->group(function () {
    Route::get('pdf-laten-printen', [LandingPageController::class, 'pdfLatenPrinten'])->name('landing.pdf');
    Route::get('pdf-naar-boekje', [LandingPageController::class, 'pdfNaarBoekje'])->name('landing.pdf-naar-boekje');
    Route::get('boekje-printen', [LandingPageController::class, 'boekjePrinten'])->name('landing.boekje-printen');
    Route::get('pdf-printen-met-spoed', [LandingPageController::class, 'spoed'])->name('landing.spoed');
    Route::get('prijzen', [LandingPageController::class, 'prijzen'])->name('landing.prijzen');
    Route::get('pdf-aanleveren', [LandingPageController::class, 'aanleveren'])->name('landing.aanleveren');
    Route::get('scriptie-printen', [LandingPageController::class, 'scriptie'])->name('landing.scriptie');
    Route::get('reader-printen', [LandingPageController::class, 'reader'])->name('landing.reader');
    Route::get('cursusmateriaal-printen', [LandingPageController::class, 'cursusmateriaal'])->name('landing.cursusmateriaal');
    Route::get('boekje-maken', [LandingPageController::class, 'boekje'])->name('landing.boekje');
    Route::get('handleiding-printen', [LandingPageController::class, 'handleiding'])->name('landing.handleiding');
    Route::get('zakelijk', [LandingPageController::class, 'zakelijk'])->name('landing.zakelijk');
    Route::get('liturgie-uitvaart-printen', [LandingPageController::class, 'uitvaart'])->name('landing.uitvaart');
    Route::get('boekje-bruiloft-printen', [LandingPageController::class, 'bruiloft'])->name('landing.bruiloft');
    Route::get('printen-zonder-printer', [LandingPageController::class, 'zonderPrinter'])->name('landing.zonder-printer');
    Route::get('printen-delft', [LandingPageController::class, 'delft'])->name('landing.delft');
});

// Mollie webhook (CSRF uitgezonderd in bootstrap/app.php)
Route::post('/webhook/mollie', [OrderController::class, 'webhook'])->name('webhook.mollie');

// Order pagina's
Route::get('/bestelling/{orderNumber}', [OrderController::class, 'complete'])->name('order.complete');
Route::post('/bestelling/{orderNumber}/aankoop-gemeten', [OrderController::class, 'confirmPurchaseTracked'])
    ->middleware('throttle:30,1')
    ->name('order.purchase-tracked');
Route::get('/status/{orderNumber}', [OrderController::class, 'status'])->name('order.status');

// Prijsvoorstel voor een afwijkend formaat: persoonlijke link uit de mail
Route::get('/maatwerk/{token}', [QuoteController::class, 'show'])->name('quote.show');
Route::post('/maatwerk/{token}', [QuoteController::class, 'pay'])
    ->middleware('throttle:10,1')
    ->name('quote.pay');
Route::post('/maatwerk/{token}/pdf', [QuoteController::class, 'upload'])
    ->middleware('throttle:10,1')
    ->name('quote.upload');

// Admin login routes
Route::get('/admin/login', [AuthController::class, 'showLogin'])->name('admin.login');
Route::post('/admin/login', [AuthController::class, 'login'])->name('admin.login.submit');
Route::post('/admin/logout', [AuthController::class, 'logout'])->name('admin.logout');

// Admin routes (beveiligd met AdminAuth middleware)
Route::prefix('admin')->middleware(\App\Http\Middleware\AdminAuth::class)->group(function () {
    Route::get('/orders', [AdminController::class, 'orders'])->name('admin.orders');
    Route::get('/orders/{orderNumber}/pdf', [AdminController::class, 'downloadPdf'])->name('admin.order.pdf');
    Route::get('/orders/{orderNumber}/imposed', [AdminController::class, 'downloadImposedPdf'])->name('admin.order.imposed');
    Route::post('/orders/{orderNumber}/impose', [AdminController::class, 'generateImposition'])->name('admin.order.impose');
    Route::get('/orders/{orderNumber}/pakbon', [AdminController::class, 'pakbon'])->name('admin.order.pakbon');
    Route::post('/orders/{orderNumber}/label', [AdminController::class, 'createLabel'])->name('admin.order.label.create');
    Route::get('/orders/{orderNumber}/label', [AdminController::class, 'label'])->name('admin.order.label');
    Route::post('/orders/{orderNumber}/ship',[AdminController::class, 'updateStatus'])->name('admin.order.ship');
    // Herdruk, vervanging of nalevering: extra zending met eigen label en mail
    Route::post('/orders/{orderNumber}/reship/label', [AdminController::class, 'createReshipLabel'])->name('admin.order.reship.label');
    Route::post('/orders/{orderNumber}/reship', [AdminController::class, 'reship'])->name('admin.order.reship');
    Route::get('/orders/{orderNumber}/shipments/{sequence}/label', [AdminController::class, 'shipmentLabel'])->whereNumber('sequence')->name('admin.order.shipment.label');
    Route::delete('/orders/{orderNumber}', [AdminController::class, 'destroy'])->name('admin.order.delete');
    Route::post('/orders/bulk-delete', [AdminController::class, 'bulkDestroy'])->name('admin.orders.bulk-delete');
    Route::post('/orders/bulk-archive', [AdminController::class, 'bulkArchive'])->name('admin.orders.bulk-archive');
    Route::post('/orders/bulk-unarchive', [AdminController::class, 'bulkUnarchive'])->name('admin.orders.bulk-unarchive');

    // Facturatie
    Route::post('/orders/{orderNumber}/invoice', [AdminController::class, 'createInvoice'])->name('admin.order.invoice.create');
    Route::get('/orders/{orderNumber}/invoice', [AdminController::class, 'downloadInvoice'])->name('admin.order.invoice.download');
    Route::post('/orders/{orderNumber}/invoice/resend', [AdminController::class, 'resendInvoice'])->name('admin.order.invoice.resend');
    Route::get('/credit-notes/{creditNumber}', [AdminController::class, 'downloadCreditNote'])->name('admin.credit-note.download');
    // Omzet en maandoverzicht: alleen het eigenaar-account
    Route::middleware(\App\Http\Middleware\OwnerAuth::class)->group(function () {
        Route::get('/financieel', [AdminFinanceController::class, 'index'])->name('admin.finance');
        Route::get('/invoices/monthly', [AdminController::class, 'monthlySummary'])->name('admin.invoices.monthly');
        // Maandrapportage en Exact-export (docs/maandrapportage.md)
        Route::controller(AdminReportController::class)->prefix('/financieel/maandrapportage')->group(function () {
            Route::get('/', 'index')->name('admin.reports');
            Route::post('/los-geboekt', 'storeSeparate')->name('admin.reports.separate.store');
            Route::delete('/los-geboekt/{booking}', 'destroySeparate')->name('admin.reports.separate.destroy')->whereNumber('booking');
            Route::get('/{period}/pdf', 'previewPdf')->name('admin.reports.preview')->where('period', '\d{4}-\d{2}');
            Route::post('/{period}/controleren', 'check')->name('admin.reports.check')->where('period', '\d{4}-\d{2}');
            Route::post('/{period}/proefbestand', 'trialXml')->name('admin.reports.trial')->where('period', '\d{4}-\d{2}');
            Route::get('/rapport/{report}/pdf', 'pdf')->name('admin.reports.pdf')->whereNumber('report');
            Route::post('/rapport/{report}/xml', 'xml')->name('admin.reports.xml')->whereNumber('report');
            Route::post('/rapport/{report}/zip', 'zip')->name('admin.reports.zip')->whereNumber('report');
            Route::post('/rapport/{report}/definitief', 'finalize')->name('admin.reports.finalize')->whereNumber('report');
            Route::post('/rapport/{report}/verwerkt', 'processed')->name('admin.reports.processed')->whereNumber('report');
            Route::delete('/rapport/{report}/verwerkt', 'undoProcessed')->name('admin.reports.processed.undo')->whereNumber('report');
        });
        Route::get('/financieel/boekhoudinstellingen', [AdminAccountingSettingsController::class, 'edit'])->name('admin.accounting');
        Route::post('/financieel/boekhoudinstellingen', [AdminAccountingSettingsController::class, 'update'])->name('admin.accounting.update');
        Route::post('/financieel/boekhoudinstellingen/proefimport', [AdminAccountingSettingsController::class, 'confirmTrial'])->name('admin.accounting.trial');
    });
    // Aanvragen afwijkend formaat: prijs invullen en prijsvoorstel mailen
    Route::get('/aanvragen', [AdminQuoteController::class, 'index'])->name('admin.quotes');
    // Telefonische aanvraag; moet vóór {quote} staan
    Route::get('/aanvragen/nieuw', [AdminQuoteController::class, 'create'])->name('admin.quotes.create');
    Route::post('/aanvragen', [AdminQuoteController::class, 'store'])->name('admin.quotes.store');
    Route::get('/aanvragen/{quote}', [AdminQuoteController::class, 'show'])->name('admin.quotes.show');
    Route::get('/aanvragen/{quote}/pdf', [AdminQuoteController::class, 'pdf'])->name('admin.quotes.pdf');
    Route::post('/aanvragen/{quote}/voorstel', [AdminQuoteController::class, 'propose'])->name('admin.quotes.propose');
    Route::post('/aanvragen/{quote}/nieuwe-pdf', [AdminQuoteController::class, 'requestNewPdf'])->name('admin.quotes.new-pdf');
    Route::post('/aanvragen/{quote}/archiveer', [AdminQuoteController::class, 'archive'])->name('admin.quotes.archive');
    Route::post('/aanvragen/{quote}/herstel', [AdminQuoteController::class, 'unarchive'])->name('admin.quotes.unarchive');

    // Back-up naar Dropbox (docs/back-up.md)
    Route::get('/back-up', [AdminBackupController::class, 'index'])->name('admin.backup');
    Route::post('/back-up/test', [AdminBackupController::class, 'test'])->name('admin.backup.test');
    Route::post('/back-up/nu', [AdminBackupController::class, 'request'])->name('admin.backup.request');
});
