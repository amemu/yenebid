<?php

return [

    'currency' => env('WALLET_CURRENCY', 'ETB'),

    'algorithm' => 'lub-v1',

    /*
    | Auction timestamps use the application timezone (Africa/Addis_Ababa by default).
    | A bid is on time only when the server clock is strictly before closes_at.
    */

    'chapa' => [
        'secret' => env('CHAPA_SECRET_KEY'),
        'base_url' => rtrim(env('CHAPA_BASE_URL', 'https://api.chapa.co/v1'), '/'),
        'webhook_secret' => env('CHAPA_WEBHOOK_SECRET'),
    ],

    'starpay' => [
        'secret' => env('STARPAY_SECRET_KEY'),
        'webhook_secret' => env('STARPAY_WEBHOOK_SECRET'),
        'base_url' => rtrim(env('STARPAY_BASE_URL', 'https://api.starpayethiopia.com/v1/starpay-api/erp'), '/'),
        // WAMP/local often lacks a CA bundle; disable only outside production unless explicitly set.
        'verify_ssl' => filter_var(env('STARPAY_VERIFY_SSL', true), FILTER_VALIDATE_BOOLEAN),
    ],
    'arifpay' => [
        'api_key' => env('ARIFPAY_API_KEY'),
        'base_url' => rtrim(env('ARIFPAY_BASE_URL', 'https://gateway.arifpay.org'), '/'),
    ],

    'backup' => [
        'mysqldump' => env('MYSQLDUMP_PATH', 'mysqldump'),
    ],

];
