<?php

namespace App\Http\Controllers;

use App\Models\AccountingSetting;
use App\Models\FinancialReport;
use App\Models\FinancialReportEvent;
use App\Models\SeparateBooking;
use App\Services\Accounting\Ledger;
use App\Services\Accounting\Period;
use App\Services\Accounting\ReportChecks;
use App\Services\Accounting\ReportException;
use App\Services\Accounting\ReportManager;
use App\Services\Accounting\ReportPdf;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Maandrapportage: alleen voor het eigenaar-account (OwnerAuth) */
class AdminReportController extends Controller
{
    public function index(Request $request)
    {
        $previous = Period::previous();
        try {
            $period = new Period((int) $request->input('jaar', $previous->year), (int) $request->input('maand', $previous->month));
        } catch (\InvalidArgumentException) {
            $period = $previous;
        }
        if (! $period->start()->isPast()) {
            $period = $previous;
        }

        $versions = FinancialReport::where('year', $period->year)->where('month', $period->month)->orderBy('version')->get();
        $report = $versions->firstWhere('version', (int) $request->input('versie')) ?? $versions->last();

        $stale = false;
        if ($report?->isFinal()) {
            // Bevroren cijfers. Alleen wat er voor de XML nog moet gebeuren kijken we opnieuw na.
            $data = $report->data;
            $settings = $report->settings;
            $checks = array_filter($report->checks, fn ($check) => $check['scope'] === 'rapport');
            $exact = $report->xml_path !== null ? [] : ReportChecks::runExact($period, $data, AccountingSetting::forDate($report->booking_date));
        } else {
            $preview = ReportManager::preview($period, $report?->booking_date->toDateString());
            ['data' => $data, 'settings' => $settings] = $preview;
            $checks = array_filter($preview['checks'], fn ($check) => $check['scope'] === 'rapport');
            $exact = array_filter($preview['checks'], fn ($check) => $check['scope'] === 'xml');
            $stale = $report !== null && $report->data_hash !== $preview['hash'];
        }

        return view('admin.reports', [
            'period' => $period,
            'versions' => $versions,
            'report' => $report,
            'data' => $data,
            'settings' => $settings,
            'checks' => $checks,
            'exact' => $exact,
            'result' => ReportChecks::result($checks),
            'xmlResult' => $exact === [] ? null : ReportChecks::result($exact),
            'stale' => $stale,
            'xmlReady' => $report?->isFinal() && ($report->xml_path !== null || ($report->processed_at === null && ReportChecks::xmlBlockers($exact) === [])),
            'trialReady' => $exact !== [] && ReportChecks::xmlBlockers($exact) !== [] && ReportChecks::xmlBlockers($exact, trial: true) === [],
            'needsCorrection' => $versions->last()?->isFinal() && ReportManager::hasDifference($period),
            'archive' => FinancialReport::orderByDesc('year')->orderByDesc('month')->orderByDesc('version')
                ->get(['id', 'year', 'month', 'version', 'kind', 'status', 'correction_state', 'booking_reference', 'finalized_at', 'exported_at', 'processed_at', 'check_result'])
                ->map(fn (FinancialReport $row) => [$row, FinancialReport::whereKey($row->id)->value('data')['totals']['net']]),
            'separate' => SeparateBooking::orderByDesc('id')->get(),
            'events' => $report ? $report->events()->limit(30)->get() : collect(),
            'currentYear' => (int) now()->year,
        ]);
    }

    public function check(Request $request, string $period): RedirectResponse
    {
        $request->validate(['boekingsdatum' => 'nullable|in:oorspronkelijk,huidig']);
        $period = $this->period($period);
        $hasFinal = FinancialReport::where('year', $period->year)->where('month', $period->month)->whereNotNull('finalized_at')->exists();
        // Alleen een correctie mag in een latere maand worden geboekt.
        $date = $hasFinal && $request->input('boekingsdatum') === 'huidig' ? CarbonImmutable::now()->endOfMonth()->toDateString() : null;

        return $this->attempt($period, function () use ($period, $date) {
            $report = ReportManager::refresh($period, $this->user(), true, $date);

            return $report->status === FinancialReport::CHECKED
                ? 'De rapportage is gecontroleerd en kan definitief worden gemaakt.'
                : 'De rapportage is nagelopen, maar er zijn nog blokkades. Zie de controles.';
        });
    }

    public function finalize(FinancialReport $report): RedirectResponse
    {
        return $this->attempt($report->period(), function () use ($report) {
            ReportManager::finalize($report, $this->user());

            return "{$report->booking_reference} is definitief. De cijfers en de PDF liggen nu vast.";
        });
    }

    public function processed(FinancialReport $report): RedirectResponse
    {
        return $this->attempt($report->period(), function () use ($report) {
            ReportManager::markProcessed($report, $this->user());

            return "{$report->booking_reference} staat op Verwerkt in Exact.";
        });
    }

    public function undoProcessed(FinancialReport $report): RedirectResponse
    {
        return $this->attempt($report->period(), function () use ($report) {
            ReportManager::undoProcessed($report, $this->user());

            return "{$report->booking_reference} staat weer op Definitief. Download nu de XML en importeer die één keer in Exact.";
        });
    }

    public function previewPdf(string $period): Response
    {
        $period = $this->period($period);
        $preview = ReportManager::preview($period);

        return $this->download(ReportPdf::render($preview['data'], $preview['settings'], $preview['checks']), FinancialReport::filenameFor('pdf', $period), 'application/pdf');
    }

    public function pdf(FinancialReport $report): Response|RedirectResponse
    {
        return $this->attempt($report->period(), fn () => $this->download(ReportManager::pdf($report, $this->user()), $report->filename('pdf'), 'application/pdf'));
    }

    public function xml(FinancialReport $report): Response|RedirectResponse
    {
        return $this->attempt($report->period(), fn () => $this->download(ReportManager::exportXml($report, $this->user()), $report->filename('xml'), 'application/xml'));
    }

    public function zip(FinancialReport $report): Response|RedirectResponse
    {
        return $this->attempt($report->period(), fn () => $this->download(ReportManager::zip($report, $this->user()), $report->filename('zip'), 'application/zip'));
    }

    public function trialXml(string $period): Response|RedirectResponse
    {
        $period = $this->period($period);
        $name = str_replace('.xml', '_PROEF.xml', FinancialReport::filenameFor('xml', $period));

        return $this->attempt($period, fn () => $this->download(ReportManager::trialXml($period, $this->user()), $name, 'application/xml'));
    }

    public function storeSeparate(Request $request): RedirectResponse
    {
        $input = $request->validate([
            'order_number' => 'required|string|max:50|unique:separate_bookings,order_number',
            'exact_reference' => 'required|string|max:100',
        ], [
            'order_number.unique' => 'Deze bestelling was al geregistreerd.',
            'exact_reference.required' => 'Vul het boekstuk- of factuurnummer uit Exact in.',
        ]);
        $order = Ledger::sales()->where('order_number', $input['order_number'])->first();
        if ($order === null) {
            return redirect()->back()->withInput()->with('error', 'Er is geen betaalde bestelling met dit nummer.');
        }

        SeparateBooking::create($input + ['registered_by' => $this->user()]);
        FinancialReportEvent::log('los geboekte factuur geregistreerd', $this->user(), null, "{$input['order_number']}: {$input['exact_reference']}");

        return redirect()->back()->with('success', "{$input['order_number']} telt niet meer mee in de verzamelboeking. Controleer de rapportage opnieuw.");
    }

    public function destroySeparate(SeparateBooking $booking): RedirectResponse
    {
        $booking->delete();
        FinancialReportEvent::log('los geboekte factuur verwijderd', $this->user(), null, "{$booking->order_number}: {$booking->exact_reference}");

        return redirect()->back()->with('success', "{$booking->order_number} telt weer mee in de verzamelboeking. Controleer de rapportage opnieuw.");
    }

    private function period(string $key): Period
    {
        try {
            return Period::parse($key);
        } catch (\InvalidArgumentException) {
            abort(404);
        }
    }

    private function user(): string
    {
        return (string) session('admin_username', 'onbekend');
    }

    /** Een ReportException is een uitleg voor de eigenaar en komt als melding op de pagina. */
    private function attempt(Period $period, callable $action): Response|RedirectResponse
    {
        $page = redirect()->route('admin.reports', ['jaar' => $period->year, 'maand' => $period->month]);
        try {
            $result = $action();
        } catch (ReportException $e) {
            return $page->with('error', $e->getMessage());
        }

        return is_string($result) ? $page->with('success', $result) : $result;
    }

    private function download(string $contents, string $name, string $type): Response
    {
        return response($contents, 200, [
            'Content-Type' => $type,
            'Content-Disposition' => 'attachment; filename="'.$name.'"',
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
