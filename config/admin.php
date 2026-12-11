<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Admin Credentials
    |--------------------------------------------------------------------------
    |
    | Twee accounts. 'username'/'password' is het personeelsaccount: dat ziet
    | de bestellingen maar geen omzet. Het eigenaar-account ziet daarnaast de
    | pagina Financieel en het maandoverzicht. Zonder ADMIN_OWNER_-regels in
    | .env bestaat er geen eigenaar-login en is Financieel voor niemand open.
    |
    */

    'username' => env('ADMIN_USERNAME', 'Printoperator_3'),
    'password' => env('ADMIN_PASSWORD', '#AeG$%^print_2026!'),

    'owner_username' => env('ADMIN_OWNER_USERNAME'),
    'owner_password' => env('ADMIN_OWNER_PASSWORD'),

    // Minuten zonder activiteit waarna de eigenaar opnieuw moet inloggen
    'owner_idle_minutes' => (int) env('ADMIN_OWNER_IDLE_MINUTES', 15),
];
