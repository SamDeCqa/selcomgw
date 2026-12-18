<?php

declare(strict_types=1);

namespace Optinet\SelcomPgw\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Optinet\SelcomPgw\Jobs\ReconcileSelcomPaymentJob;
use Optinet\SelcomPgw\Models\Payment;

/**
 * Single webhook endpoint for every Payable model in your application.
 *
 * Security & reliability flow:
 * 1. Deduplicates rapid duplicate deliveries using an atomic cache lock.
 * 2. Responds HTTP 200 immediately so Selcom never times out.
 * 3. Dispatches `ReconcileSelcomPaymentJob` to verify payment finality directly
 *    against Selcom's authoritative `/checkout/order-status` endpoint.
 */
class SelcomWebhookController
{
    public function __invoke(Request $request): JsonResponse
    {
        $orderId = $request->string('order_id')->trim()->toString();

        if ($orderId === '') {
            return response()->json(['status' => 'ignored'], 200);
        }

        // Deduplicate rapid duplicate deliveries (atomic cache lock)
        $dedupePayload = implode('|', [
            $orderId,
            (string) $request->input('transid', ''),
            (string) $request->input('payment_status', ''),
        ]);

        $dedupeKey = 'selcom:webhook:' . hash('sha256', $dedupePayload);
        $dedupeHours = max(1, (int) config('selcom.webhook.dedupe_ttl_hours', 24));

        if (! Cache::add($dedupeKey, true, now()->addHours($dedupeHours))) {
            return response()->json(['status' => 'duplicate'], 200);
        }

        $payment = Payment::query()->where('uuid', $orderId)->first();

        if ($payment && ! $payment->isTerminal()) {
            ReconcileSelcomPaymentJob::dispatch($payment->id);
        }

        return response()->json(['status' => 'accepted'], 200);
    }
}
