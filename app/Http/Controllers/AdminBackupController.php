<?php

namespace App\Http\Controllers;

use App\Models\BackupRun;
use App\Services\Backup\BackupDiagnostics;
use App\Services\Backup\BackupHealth;
use App\Services\Backup\BackupSettings;
use App\Services\Backup\DatabaseDumper;

/**
 * Admin → Back-up: staat de nachtelijke back-up naar Dropbox aan, is de laatste gelukt, en de knoppen om te testen
 * en om er nu een te maken. Uitleg voor de beheerder: docs/back-up.md.
 */
class AdminBackupController extends Controller
{
    public function index()
    {
        return view('admin.backup', [
            'missing' => BackupSettings::missing(),
            'folder' => BackupSettings::folder(),
            'time' => BackupSettings::time(),
            'keep' => BackupSettings::keep(),
            'driver' => DatabaseDumper::driver(),
            'notice' => BackupHealth::notice(),
            'lastSucceeded' => BackupRun::lastSucceeded(),
            'active' => BackupRun::whereIn('status', [BackupRun::REQUESTED, BackupRun::RUNNING])->orderBy('id')->first(),
            'runs' => BackupRun::orderByDesc('id')->limit(15)->get(),
            'checks' => session('backup_checks'),
        ]);
    }

    /**
     * Test back-up: controleert de instellingen, de server en de verbinding met Dropbox. Verstuurt niets.
     */
    public function test(BackupDiagnostics $diagnostics)
    {
        return redirect()->route('admin.backup')->with('backup_checks', $diagnostics->run());
    }

    /**
     * Nu een back-up maken: zet een aanvraag klaar die de planner binnen een minuut oppakt. Een back-up kan te lang
     * duren om op een schermaanroep te laten wachten.
     */
    public function request()
    {
        if (! BackupSettings::isConfigured()) {
            return redirect()->route('admin.backup')->with('error', 'De back-up is niet ingesteld: '.implode(', ', BackupSettings::missing()).'.');
        }
        if (BackupRun::hasActive()) {
            return redirect()->route('admin.backup')->with('error', 'Er is al een back-up aangevraagd of bezig. Wacht tot die klaar is.');
        }

        BackupRun::create(['status' => BackupRun::REQUESTED, 'requested_by' => session('admin_username')]);

        return redirect()->route('admin.backup')->with('success', 'De back-up is aangevraagd en start binnen een minuut. Ververs deze pagina om de uitkomst te zien.');
    }
}
