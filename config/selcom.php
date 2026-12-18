<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Selcom API Base URL
    |--------------------------------------------------------------------------
    |
    | Sandbox:    https://apigwtest.selcommobile.com/v1
    | Production: https://apigw.selcommobile.com/v1
    |
    */
    'base_url' => env('SELCOM_BASE_URL', 'https://apigwtest.selcommobile.com/v1'),

    /*
    |--------------------------------------------------------------------------
    | Selcom Merchant Credentials
    |--------------------------------------------------------------------------
    |
    | Provided by Selcom when you register your merchant account.
    | Keep SELCOM_API_KEY and SELCOM_API_SECRET strictly in your .env file.
    |
    */
    'vendor' => env('SELCOM_VENDOR', ''),
    'api_key' => env('SELCOM_API_KEY', ''),
    'api_secret' => env('SELCOM_API_SECRET', ''),

    /*
    |--------------------------------------------------------------------------
    | Defaults & HTTP Settings
    |--------------------------------------------------------------------------
    */
    'currency' => env('SELCOM_CURRENCY', 'TZS'),
    'timezone' => env('SELCOM_TIMEZONE', 'Africa/Dar_es_Salaam'),
    'timeout' => (int) env('SELCOM_TIMEOUT', 30),

    /*
    |--------------------------------------------------------------------------
    | Database Table & Migrations
    |--------------------------------------------------------------------------
    |
    | Change `table_name` if your application already has a `payments` table.
    | Set `load_migrations` to false if you published and customized the migration.
    |
    */
    'table_name' => env('SELCOM_TABLE_NAME', 'payments'),
    'load_migrations' => true,

    /*
    |--------------------------------------------------------------------------
    | Webhook Configuration
    |--------------------------------------------------------------------------
    |
    | By default, this package registers a single POST route at `/webhooks/selcom`
    | that handles callbacks for every Payable model in your app (no CSRF needed).
    |
    | Set `url` only if you want to override the auto-generated route URL (for
    | example, when testing locally with ngrok or Cloudflare Tunnel).
    |
    */
    'webhook' => [
        'enabled' => true,
        'path' => env('SELCOM_WEBHOOK_PATH', 'webhooks/selcom'),
        'route_name' => 'selcom.webhook',
        'middleware' => ['api'],
        'url' => env('SELCOM_WEBHOOK_URL'),
        'dedupe_ttl_hours' => 24,
    ],

    /*
    |--------------------------------------------------------------------------
    | Background Reconciliation Polling
    |--------------------------------------------------------------------------
    |
    | Selcom recommends checking `order-status` after 3 minutes (180 seconds)
    | and polling at 3-minute intervals for INPROGRESS or AMBIGUOUS transactions.
    |
    */
    'reconciliation' => [
        'enabled' => true,
        'delay_seconds' => (int) env('SELCOM_RECONCILE_DELAY', 180),
        'interval_seconds' => (int) env('SELCOM_RECONCILE_INTERVAL', 180),
        'tries' => (int) env('SELCOM_RECONCILE_TRIES', 5),
        'queue' => env('SELCOM_RECONCILE_QUEUE'),
    ],
];
