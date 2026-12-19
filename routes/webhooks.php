<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Cqa\SelcomPgw\Http\Controllers\SelcomWebhookController;

Route::post(
    (string) config('selcom.webhook.path', 'webhooks/selcom'),
    SelcomWebhookController::class,
)
    ->middleware(config('selcom.webhook.middleware', ['api']))
    ->name((string) config('selcom.webhook.route_name', 'selcom.webhook'));
