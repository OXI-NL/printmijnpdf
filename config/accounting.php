<?php

/*
 * Standaardwaarden van Admin → Financieel → Boekhoudinstellingen. Wat de eigenaar daar opslaat gaat voor; deze waarden
 * gelden tot de eerste opgeslagen versie. De codes zijn opgegeven door de accountant (december 2026). Wat niet is
 * bevestigd, staat leeg: de controles melden dat, en de Exact-export blijft dan geblokkeerd.
 * Uitleg: docs/maandrapportage.md.
 */
return [

    'defaults' => [
        // Bedrijfsgegevens: gelijk aan die op de facturen (config/invoice.php)
        'company_name' => 'NIVO Druk & Multimedia B.V.',
        'trade_name' => 'PrintMijnPDF',
        'kvk_number' => '68331177',
        'btw_id' => 'NL857396183B01',
        'address' => env('INVOICE_COMPANY_ADDRESS', 'Exportweg 11'),
        'postcode' => env('INVOICE_COMPANY_POSTCODE', '2645 ED'),
        'city' => env('INVOICE_COMPANY_CITY', 'Delfgauw'),
        'currency' => 'EUR',

        // Exact
        'exact_product' => 'Exact Online',
        'exact_administration' => '',
        'journal_code' => '81',
        'journal_type' => 'Verkoopboek',
        'debtor_code' => '',
        'account_revenue' => '8200',
        // Tegenrekening van dagboek 81 volgens de accountant (23-12-2026). Leeg = het totaal staat direct op account_mollie.
        'account_debtors' => '1301',
        'account_mollie' => '1303',
        'account_mollie_fees' => '4441',
        'account_rounding' => '',
        'cost_center' => '',
        // Hoe de ontvangst op de Mollie-rekening komt: '', journal, debtor of separate
        'mollie_settlement' => '',
        'xml_format' => 'exact_online_gltransactions',
        'xsd_path' => '',
        'xsd_hash' => '',
        'xsd_name' => '',

        // Tarief => btw-code en btw-rekening in Exact, eventueel met een eigen omzetrekening. Het eerste tarief is het standaardtarief.
        // Deze lijst vertaalt alleen: het tarief en het btw-bedrag van een bestelling veranderen er nooit door.
        'vat_rates' => [
            ['rate' => '21.00', 'code' => '7', 'account' => '', 'vat_account' => '1821'],
        ],
    ],

    // Map op de schijf 'local' (storage/app/private): niet via het web bereikbaar, wel in de nachtelijke back-up
    'directory' => 'financial_reports',
    'xsd_directory' => 'financial_reports/xsd',

    'reference_prefix' => 'PMP',
];
