<?php

use App\Models\BackupRun;
use App\Services\Backup\BackupRunner;
use App\Services\Backup\BackupSettings;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote')->hourly();

// Dagelijks oude PDF's opruimen (ouder dan 7 dagen)
// Vereist cronjob: * * * * * cd /path && php artisan schedule:run >> /dev/null 2>&1
// Als je geen cronjob kunt instellen, draait deze cleanup niet automatisch.
Schedule::command('pdfs:cleanup --days=7')->daily()->at('03:00');

// Vangnet voor terugbetalingen. Normaal maakt de webhook de creditnota, zodra Mollie de terugstorting op
// 'processing' zet; voor 'queued' en 'pending' belt Mollie niet. Gaat die ene aanroep mis, dan probeert Mollie het
// 26 uur lang opnieuw en daarna nooit meer, en zou de terugbetaling stil uit de omzetcijfers blijven.
// Moet vóór sync-fees draaien: die zet de kosten van een terugstorting op de creditnota, en kan dat alleen als
// de creditnota al bestaat.
Schedule::command('mollie:sync-refunds --days=120')->daily()->at('03:45');

// Mollie-transactiekosten van nieuwe betalingen ophalen (staan pas op de balance na de betaling)
Schedule::command('mollie:sync-fees --days=14')->daily()->at('04:00');

// Maandrapportage (docs/maandrapportage.md), na de creditnota's en kosten van die nacht en zonder iets te versturen.
// Op de 1e een concept van de vorige maand; de 2e en 3e zijn een vangnet en doen niets als dat concept er al is.
Schedule::command('finance:monthly-draft')->cron('0 6 1-3 * *')->timezone('Europe/Amsterdam');
// Verandert er iets aan een maand die al definitief is, dan komt die op Correctie noodzakelijk.
Schedule::command('finance:detect-corrections')->dailyAt('05:30');

// Back-up naar Dropbox (docs/back-up.md): elke nacht, en binnen een minuut nadat iemand in de admin op "Nu een back-up
// maken" klikte. Op de achtergrond, zodat een back-up die lang duurt de andere taken niet ophoudt; BackupRunner zorgt
// er zelf voor dat er nooit twee tegelijk lopen. Zonder de waarden in de Environment doet de nachtelijke ronde niets.
Schedule::command('backup:run')->dailyAt(BackupSettings::time())->withoutOverlapping(BackupRunner::MAX_MINUTES)->runInBackground();
Schedule::command('backup:run --pending')->everyMinute()->withoutOverlapping(BackupRunner::MAX_MINUTES)->runInBackground()
    ->when(function () {
        try {
            return BackupRun::where('status', BackupRun::REQUESTED)->exists();
        } catch (\Throwable) {
            // De tabel is er nog niet (vóór de eerste migratie): dan is er ook niets aangevraagd.
            return false;
        }
    });
