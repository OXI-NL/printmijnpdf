<?php

namespace App\Services\Accounting;

use App\Models\AccountingSetting;
use App\Models\CreditNote;
use App\Models\FinancialReport;
use App\Models\FinancialReportEvent;
use App\Models\Order;
use App\Services\Accounting\Xml\ExactXml;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use ZipArchive;

/**
 * De levensloop van een maandrapportage: concept → gecontroleerd → definitief → geëxporteerd → verwerkt in Exact.
 *
 * Definitief betekent bevroren: cijfers, instellingen, PDF en XML veranderen daarna niet meer. Verandert er later iets aan
 * de maand, dan bevat een correctierapportage alleen het verschil met alles wat al definitief is. Zo wordt dezelfde
 * omzet nooit twee keer geboekt.
 */
class ReportManager
{
    /** Deze instellingen staan in de PDF. De XML moet er precies bij passen. */
    private const BOOKING_SETTINGS = ['journal_code', 'journal_type', 'account_revenue', 'account_debtors', 'account_mollie', 'vat_rates', 'currency'];

    /**
     * De rapportage zoals die er nu uit zou zien. Schrijft niets weg.
     *
     * @return array{data: array, settings: array, checks: array, hash: string}
     */
    public static function preview(Period $period, ?string $bookingDate = null): array
    {
        $data = self::assemble($period, $bookingDate);
        $settings = AccountingSetting::forDate(CarbonImmutable::parse($data['booking_date']));
        $data['booking'] = Ledger::booking($data, $settings);

        return [
            'data' => $data,
            'settings' => $settings,
            'checks' => ReportChecks::run($period, $data, $settings),
            'hash' => hash('sha256', json_encode([Ledger::hash($data['sales'], $data['credits']), $data['booking_date'], $settings])),
        ];
    }

    private static function assemble(Period $period, ?string $bookingDate): array
    {
        $finals = self::finals($period);
        $lines = Ledger::lines($period);
        $corrections = $finals->count();
        $missing = [];

        if ($corrections > 0) {
            [$lines['sales'], $missingSales] = self::difference($lines['sales'], $finals, 'sales');
            [$lines['credits'], $missingCredits] = self::difference($lines['credits'], $finals, 'credits');
            $missing = array_merge($missingSales, $missingCredits);
        }

        $prefix = config('accounting.reference_prefix');
        $suffix = $corrections > 0 ? "-C{$corrections}" : '';

        return [
            'kind' => $corrections > 0 ? 'correctie' : 'regulier',
            'version' => $corrections + 1,
            'period' => $period->key(),
            'period_label' => $period->label(),
            'report_number' => sprintf('%s-MR-%s-%02d', $prefix, $period->key(), $corrections + 1),
            'booking_reference' => "{$prefix}-{$period->key()}{$suffix}",
            'booking_date' => $bookingDate ?? $period->end()->toDateString(),
            'description' => ($corrections > 0 ? 'Correctie omzet' : 'Omzet').' PrintMijnPDF – '.$period->label(),
            'missing_orders' => $missing,
            'mollie' => MollieReconciliation::statement($period),
        ] + $lines + Ledger::summarize($lines['sales'], $lines['credits']);
    }

    private static function finals(Period $period)
    {
        return FinancialReport::where('year', $period->year)->where('month', $period->month)->whereNotNull('finalized_at')->orderBy('version')->get();
    }

    /**
     * Wat er nu staat min alles wat al definitief is, per bestelling of creditnota.
     *
     * @return array{0: array, 1: string[]} de verschilregels, en de nummers die uit de database zijn verdwenen
     */
    private static function difference(array $current, $finals, string $type): array
    {
        $fields = ['excl', 'vat', 'incl'];
        $booked = [];
        foreach ($finals as $report) {
            foreach ($report->data[$type] as $line) {
                if ($line['separate'] !== null) {
                    continue;
                }
                $id = $line['key'].'|'.$line['rate'];
                if (! isset($booked[$id])) {
                    $booked[$id] = $line;

                    continue;
                }
                foreach ($fields as $field) {
                    $booked[$id][$field] += $line[$field];
                }
            }
        }

        $result = [];
        foreach ($current as $line) {
            if ($line['separate'] !== null) {
                continue; // telt niet mee in de boeking; stond hij er eerder wel in, dan gaat hij er hieronder uit
            }
            $id = $line['key'].'|'.$line['rate'];
            $earlier = $booked[$id] ?? null;
            unset($booked[$id]);
            if ($earlier !== null) {
                foreach ($fields as $field) {
                    $line[$field] -= $earlier[$field];
                }
                $line['fee'] = 0; // de kosten stonden al in de eerdere rapportage
            }
            if ($line['excl'] !== 0 || $line['vat'] !== 0) {
                $result[] = $line;
            }
        }

        $missing = [];
        foreach ($booked as $line) {
            if ($line['excl'] === 0 && $line['vat'] === 0) {
                continue;
            }
            $exists = $type === 'sales'
                ? Order::where('order_number', $line['number'])->exists()
                : CreditNote::where('credit_number', $line['credit_number'])->exists();
            if (! $exists) {
                // Een verwijderde rij is geen terugbetaling. De omzet blijft staan en de controle slaat alarm.
                $missing[] = $line['credit_number'] ?? $line['number'];

                continue;
            }
            foreach ($fields as $field) {
                $line[$field] = -$line[$field];
            }
            $line['fee'] = 0;
            $result[] = $line;
        }

        return [$result, $missing];
    }

    /** Is er na het definitief maken iets aan deze maand veranderd? */
    public static function hasDifference(Period $period): bool
    {
        $data = self::assemble($period, null);

        return $data['kind'] === 'correctie' && ($data['sales'] !== [] || $data['credits'] !== []);
    }

    /** Ververst het concept. Met $verify (de knop Rapportage controleren) wordt het daarna 'gecontroleerd', als dat kan. */
    public static function refresh(Period $period, ?string $user, bool $verify, ?string $bookingDate = null): FinancialReport
    {
        return self::locked($period, function () use ($period, $user, $verify, $bookingDate) {
            if (! $period->start()->isPast()) {
                throw new ReportException('Deze maand moet nog beginnen.');
            }
            MollieReconciliation::sync($period);

            $preview = self::preview($period, $bookingDate);
            $data = $preview['data'];
            if ($data['kind'] === 'correctie' && $data['sales'] === [] && $data['credits'] === []) {
                FinancialReport::where('year', $period->year)->where('month', $period->month)->whereNull('finalized_at')->get()
                    ->each(function (FinancialReport $draft) {
                        $draft->hasMany(FinancialReportEvent::class)->update(['financial_report_id' => null]);
                        $draft->delete();
                    });
                self::markCorrectionState($period);
                throw new ReportException($data['missing_orders'] === []
                    ? 'Er is niets veranderd sinds de definitieve rapportage. Een correctie is niet nodig.'
                    : 'Deze regels zijn uit de database verdwenen: '.implode(', ', $data['missing_orders']).'. Zoek eerst uit waarom; er is geen correctie gemaakt.');
            }

            $passed = ReportChecks::result($preview['checks'], 'rapport') !== 'block';
            $report = FinancialReport::updateOrCreate(
                ['year' => $period->year, 'month' => $period->month, 'version' => $data['version']],
                [
                    'kind' => $data['kind'],
                    'status' => $verify && $passed ? FinancialReport::CHECKED : FinancialReport::CONCEPT,
                    'report_number' => $data['report_number'],
                    'booking_reference' => $data['booking_reference'],
                    'booking_date' => $data['booking_date'],
                    'settings' => $preview['settings'],
                    'data' => $data,
                    'checks' => $preview['checks'],
                    'data_hash' => $preview['hash'],
                    'check_result' => ReportChecks::result($preview['checks']),
                    'generated_at' => now(),
                    'generated_by' => $user,
                ],
            );
            FinancialReportEvent::log($verify ? 'gecontroleerd' : 'concept gemaakt', $user, $report, 'Uitkomst: '.$report->check_result);
            self::markCorrectionState($period);

            return $report;
        });
    }

    public static function finalize(FinancialReport $report, ?string $user): FinancialReport
    {
        $period = $report->period();

        return self::locked($period, function () use ($report, $period, $user) {
            $report->refresh();
            if ($report->isFinal()) {
                throw new ReportException('Deze rapportage is al definitief.');
            }
            if ($report->status !== FinancialReport::CHECKED) {
                throw new ReportException('Controleer de rapportage eerst.');
            }

            // Opnieuw uit de bron: wat definitief wordt, is precies wat er is gecontroleerd.
            $preview = self::preview($period, $report->booking_date->toDateString());
            if ($preview['hash'] !== $report->data_hash) {
                $report->update(['status' => FinancialReport::CONCEPT]);
                throw new ReportException('De cijfers of instellingen zijn veranderd sinds de controle. Controleer de rapportage opnieuw.');
            }
            if (ReportChecks::result($preview['checks'], 'rapport') === 'block') {
                throw new ReportException('Er zijn nog blokkades. Los die eerst op.');
            }

            $report->fill([
                'data' => $preview['data'],
                'settings' => $preview['settings'],
                'checks' => $preview['checks'],
                'check_result' => ReportChecks::result($preview['checks']),
                'status' => FinancialReport::FINAL,
                'generated_at' => now(),
                'generated_by' => $user,
                'finalized_at' => now(),
                'finalized_by' => $user,
            ]);
            $pdf = ReportPdf::forReport($report);
            $report->pdf_path = self::path($report, 'pdf');
            $report->pdf_hash = hash('sha256', $pdf);
            self::write($report->pdf_path, $pdf);

            DB::transaction(function () use ($report, $user) {
                $report->save();
                FinancialReport::where('year', $report->year)->where('month', $report->month)
                    ->where('version', '<', $report->version)->where('correction_state', FinancialReport::NEEDED)
                    ->update(['correction_state' => FinancialReport::CORRECTED]);
                FinancialReportEvent::log('definitief gemaakt', $user, $report, 'PDF sha256 '.$report->pdf_hash);
            });

            return $report;
        });
    }

    /** De XML van een definitieve rapportage. De eerste keer gemaakt en bewaard, daarna altijd hetzelfde bestand. */
    public static function exportXml(FinancialReport $report, ?string $user): string
    {
        return self::locked($report->period(), function () use ($report, $user) {
            $report->refresh();
            if (! $report->isFinal()) {
                throw new ReportException('Maak de rapportage eerst definitief.');
            }
            if ($report->xml_path !== null) {
                FinancialReportEvent::log('XML opnieuw gedownload', $user, $report);

                return self::read($report->xml_path, $report->xml_hash);
            }
            if ($report->processed_at !== null) {
                throw new ReportException('Deze maand is al verwerkt in Exact zonder XML. Een bestand maken zou tot een dubbele boeking kunnen leiden.');
            }

            $settings = AccountingSetting::forDate($report->booking_date);
            foreach (self::BOOKING_SETTINGS as $key) {
                if ($settings[$key] !== $report->settings[$key]) {
                    throw new ReportException('De rekeningen of btw-codes zijn gewijzigd nadat deze rapportage definitief werd. De XML zou niet meer bij de PDF passen.');
                }
            }
            $blockers = ReportChecks::xmlBlockers(ReportChecks::runExact($report->period(), $report->data, $settings));
            if ($blockers !== []) {
                throw new ReportException('De XML is geblokkeerd. '.implode(' ', array_map(fn ($check) => "{$check['label']}: {$check['message']}", $blockers)));
            }

            $xml = ExactXml::format($settings)->build(ReportChecks::xmlInput($report->data), $settings);
            $path = self::path($report, 'xml');
            self::write($path, $xml);
            DB::transaction(function () use ($report, $user, $settings, $xml, $path) {
                $report->update([
                    'xml_path' => $path,
                    'xml_hash' => hash('sha256', $xml),
                    'xml_settings' => $settings,
                    'exported_at' => now(),
                    'exported_by' => $user,
                    'status' => FinancialReport::EXPORTED,
                ]);
                FinancialReportEvent::log('XML geëxporteerd', $user, $report, 'sha256 '.$report->xml_hash);
            });

            return $xml;
        });
    }

    /** Proefbestand voor de proefimport: zelfde inhoud, maar telt niet als export. */
    public static function trialXml(Period $period, ?string $user): string
    {
        $final = self::finals($period)->last();
        $data = $final?->data;
        $settings = $final ? AccountingSetting::forDate($final->booking_date) : null;
        if (! $final) {
            ['data' => $data, 'settings' => $settings] = self::preview($period);
        }
        $blockers = ReportChecks::xmlBlockers(ReportChecks::runExact($period, $data, $settings), trial: true);
        if ($blockers !== []) {
            throw new ReportException('Een proefbestand kan nog niet. '.implode(' ', array_map(fn ($check) => "{$check['label']}: {$check['message']}", $blockers)));
        }
        FinancialReportEvent::log('proefbestand gedownload', $user, $final, $data['booking_reference']);

        return ExactXml::format($settings)->build(ReportChecks::xmlInput($data), $settings);
    }

    public static function pdf(FinancialReport $report, ?string $user): string
    {
        if (! $report->isFinal()) {
            // Een concept toont altijd de cijfers van nu, net als de pagina.
            $preview = self::preview($report->period(), $report->booking_date->toDateString());

            return ReportPdf::render($preview['data'], $preview['settings'], $preview['checks']);
        }
        FinancialReportEvent::log('PDF gedownload', $user, $report);

        return self::read($report->pdf_path, $report->pdf_hash);
    }

    /** PDF en XML bij elkaar. Is de XML nog geblokkeerd, dan staat de reden in een tekstbestand. */
    public static function zip(FinancialReport $report, ?string $user): string
    {
        $files = [$report->filename('pdf') => self::pdf($report, $user)];
        try {
            $files[$report->filename('xml')] = self::exportXml($report, $user);
            $path = self::path($report, 'zip');
        } catch (ReportException $e) {
            $files['XML_ONTBREEKT.txt'] = "Er zit geen XML voor Exact in dit bestand.\r\n\r\n".$e->getMessage()."\r\n";
            $path = null;
        }
        if ($path !== null && Storage::disk('local')->exists($path)) {
            return Storage::disk('local')->get($path);
        }

        $zip = self::makeZip($files, $report->finalized_at?->getTimestamp());
        if ($path !== null) {
            self::write($path, $zip);
        }

        return $zip;
    }

    /** @param  array<string, string>  $files */
    public static function makeZip(array $files, ?int $modified = null): string
    {
        $temp = tempnam(sys_get_temp_dir(), 'pmp-zip');
        try {
            $zip = new ZipArchive;
            if ($zip->open($temp, ZipArchive::OVERWRITE) !== true) {
                throw new ReportException('Het ZIP-bestand kon niet worden gemaakt.');
            }
            foreach ($files as $name => $content) {
                $zip->addFromString($name, $content);
                $zip->setMtimeName($name, $modified ?? time()); // vaste tijd: een herhaalde download blijft hetzelfde bestand
            }
            $zip->close();

            return (string) file_get_contents($temp);
        } finally {
            @unlink($temp);
        }
    }

    public static function markProcessed(FinancialReport $report, ?string $user): void
    {
        self::locked($report->period(), function () use ($report, $user) {
            $report->refresh();
            if (! $report->isFinal()) {
                throw new ReportException('Maak de rapportage eerst definitief.');
            }
            if ($report->processed_at !== null) {
                throw new ReportException('Deze rapportage was al als verwerkt gemarkeerd.');
            }
            $report->update(['status' => FinancialReport::PROCESSED, 'processed_at' => now(), 'processed_by' => $user]);
            FinancialReportEvent::log('verwerkt in Exact', $user, $report, $report->exported_at ? null : 'Zonder XML-export: met de hand geboekt.');
        });
    }

    /** Te vroeg als verwerkt gemarkeerd: terug naar definitief, zodat de XML alsnog kan. Alleen zolang er geen XML is. */
    public static function undoProcessed(FinancialReport $report, ?string $user): void
    {
        self::locked($report->period(), function () use ($report, $user) {
            $report->refresh();
            if ($report->processed_at === null) {
                throw new ReportException('Deze rapportage staat niet op verwerkt.');
            }
            if ($report->xml_path !== null) {
                throw new ReportException('Voor deze rapportage is al een XML gemaakt. Die kun je gewoon opnieuw downloaden.');
            }
            $report->update(['status' => FinancialReport::FINAL, 'processed_at' => null, 'processed_by' => null]);
            FinancialReportEvent::log('verwerkt teruggedraaid', $user, $report, 'De boeking stond nog niet in Exact.');
        });
    }

    /** Zet of wist de status 'Correctie noodzakelijk' op de laatste definitieve rapportage van een maand. */
    public static function markCorrectionState(Period $period): bool
    {
        $last = self::finals($period)->last();
        if ($last === null) {
            return false;
        }
        $needed = self::hasDifference($period);
        if ($needed !== ($last->correction_state === FinancialReport::NEEDED)) {
            $last->update(['correction_state' => $needed ? FinancialReport::NEEDED : null]);
            FinancialReportEvent::log($needed ? 'correctie noodzakelijk' : 'correctie niet meer nodig', null, $last);
        }

        return $needed;
    }

    private static function locked(Period $period, callable $callback): mixed
    {
        $lock = Cache::lock('maandrapportage-'.$period->key(), 300);
        if (! $lock->get()) {
            throw new ReportException('Deze rapportage wordt al bijgewerkt. Probeer het over een minuut opnieuw.');
        }
        try {
            return $callback();
        } finally {
            $lock->release();
        }
    }

    private static function path(FinancialReport $report, string $type): string
    {
        return config('accounting.directory')."/{$report->year}/{$report->report_number}/".$report->filename($type);
    }

    private static function write(string $path, string $contents): void
    {
        if (! Storage::disk('local')->put($path, $contents)) {
            throw new ReportException('Het bestand kon niet worden opgeslagen.');
        }
    }

    /** Een bewaard bestand gaat alleen de deur uit als het nog precies hetzelfde is. */
    private static function read(string $path, string $hash): string
    {
        $contents = Storage::disk('local')->get($path);
        if ($contents === null || hash('sha256', $contents) !== $hash) {
            throw new ReportException('Het bewaarde bestand ontbreekt of is gewijzigd. Haal het terug uit de back-up.');
        }

        return $contents;
    }
}
