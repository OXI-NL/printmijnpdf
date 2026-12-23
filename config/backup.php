<?php

/*
 * Nachtelijke back-up naar Dropbox: de database, de facturen, creditnota's en labels, de PDF's van orders die nog
 * gemaakt moeten worden en .env, in één ZIP met wachtwoord. De site doet dit zelf (opdracht backup:run, via de
 * planner), los van de serverback-up van de hostingpartij. Ontbreekt een van de vier waarden met een ster, dan staat
 * de back-up uit; Admin → Back-up zegt welke. Uitleg: docs/back-up.md.
 */
return [

    'dropbox' => [
        // * Dezelfde Dropbox-app als het ERP mag: neem de drie waarden over uit de Environment daar.
        'app_key' => env('DROPBOX_APP_KEY'),
        'app_secret' => env('DROPBOX_APP_SECRET'),
        'refresh_token' => env('DROPBOX_REFRESH_TOKEN'),
        // Map in Dropbox. Bij een Dropbox-app met alleen een eigen app-map is dit een map daarbinnen.
        'folder' => env('BACKUP_DROPBOX_FOLDER', '/PrintMijnPDF-back-up'),
    ],

    // * Wachtwoord van de ZIP (AES-256). Bewaar het ook buiten de server: zonder is een back-up niet te openen.
    'password' => env('BACKUP_ARCHIVE_PASSWORD'),

    // Zo heten de bestanden in Dropbox: {naam}-{datum}_{tijd}.zip. Leeg = de hostnaam uit APP_URL
    // (printmijnpdf-nl-2026-12-01_0430.zip). Opruimen kijkt alleen naar bestanden die zo beginnen.
    'name' => env('BACKUP_NAME'),

    // Zoveel back-ups blijven in Dropbox staan; oudere ruimt de site na een gelukte back-up op.
    'keep' => (int) env('BACKUP_KEEP', 14),

    // Tijdstip van de nachtelijke back-up (uu:mm). Na het opruimen van oude PDF's (03:00) en de Mollie-kosten (04:00).
    'time' => env('BACKUP_TIME', '04:30'),

    // Het programma dat een MySQL-database wegschrijft. Leeg laten = het wordt op het zoekpad van de server gevonden.
    'mysqldump' => env('BACKUP_MYSQLDUMP', 'mysqldump'),

    // De databaseverbinding die in de back-up gaat. Leeg = de verbinding waar de site zelf mee werkt.
    'connection' => env('BACKUP_DB_CONNECTION'),

    // Mappen op de schijf 'local' (storage/app/private) die in hun geheel meegaan.
    'directories' => ['invoices', 'credit_notes', 'labels', 'financial_reports'],

    // De PDF van de klant gaat alleen mee zolang de order nog gemaakt moet worden. Bij deze standen niet meer:
    // de order is de deur uit of vervallen (dezelfde standen waarbij pdfs:cleanup de PDF na 7 dagen weghaalt).
    'skip_pdf_statuses' => ['shipped', 'delivered', 'cancelled', 'refunded'],

    // Losse bestanden die meegaan: [naam in de ZIP => pad op de server]. In .env staan de sleutels van Mollie,
    // PostNL en de mail.
    'files' => [
        '.env' => base_path('.env'),
    ],

    // Hier bouwt de site de dump en de ZIP op; na het versturen is de map weer leeg.
    'temp' => storage_path('app/backup-temp'),

];
