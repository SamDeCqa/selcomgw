<?php

declare(strict_types=1);

namespace Optinet\SelcomPgw\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Optinet\SelcomPgw\Contracts\Payable;
use Optinet\SelcomPgw\Contracts\SelcomRequest;
use Optinet\SelcomPgw\Enums\CheckoutMode;
use Optinet\SelcomPgw\Enums\PaymentStatus;
use Optinet\SelcomPgw\Events\PaymentCompleted;
use Optinet\SelcomPgw\Events\PaymentFlaggedForReview;
use Optinet\SelcomPgw\Jobs\ReconcileSelcomPaymentJob;
use Optinet\SelcomPgw\Models\Payment;
use Optinet\SelcomPgw\Selcom\Requests\CancelOrderRequest;
use Optinet\SelcomPgw\Selcom\Requests\CreateMinimalOrderRequest;
use Optinet\SelcomPgw\Selcom\Requests\CreateOrderRequest;
use Optinet\SelcomPgw\Selcom\Requests\OrderStatusRequest;
use Optinet\SelcomPgw\Selcom\Requests\WalletPaymentRequest;
use Optinet\SelcomPgw\Selcom\SelcomTransport;
use Optinet\SelcomPgw\Support\AmountHelper;

/**
 * Feature-agnostic payment lifecycle orchestrator.
 *
 * Works identically for Orders, Donations, Subscriptions, Invoices, or any Eloquent model
 * implementing the `Payable` contract, while enforcing all Selcom production safety rules:
 *
 * 1. Persist the Payment row BEFORE calling Selcom (crash & idempotency safety).
 * 2. Never trust webhook payloads blindly—verify via `/checkout/order-status`.
 * 3. Verify settled amount & currency against the persisted row; flag mismatches as `needs_review`.
 * 4. Run status transitions inside `DB::transaction()` with `lockForUpdate()` so `COMPLETED` is final.
 */
class PaymentProcessor
{
    public function __construct(
        private readonly SelcomTransport $selcom,
    ) {}

    /**
     * Starts a new Selcom checkout for any Payable model.
     *
     * @param  Model&Payable  $payable
     * @param  array<string, mixed>  $metadata  Optional extra data (e.g. `payment_methods`, `no_of_items`)
     */
    public function initiate(
        Model&Payable $payable,
        CheckoutMode $mode = CheckoutMode::MinimalHosted,
        array $metadata = [],
    ): Payment {
        $buyer = $payable->payableBuyer();

        // 1. Persist BEFORE calling Selcom so network timeouts never leave orphan payments
        /** @var Payment $payment */
        $payment = $payable->payments()->create([
            'uuid' => (string) Str::uuid(),
            'gateway' => 'selcom',
            'status' => PaymentStatus::Pending,
            'amount' => $payable->payableAmount(),
            'currency' => strtoupper($payable->payableCurrency()),
            'metadata' => $metadata,
        ]);

        $webhookUrl = $this->resolveWebhookUrl();

        // 2. Build and send the appropriate Selcom Request object
        $checkoutRequest = match ($mode) {
            CheckoutMode::FullHosted => CreateOrderRequest::fromPayable($payment, $payable, $buyer, $webhookUrl),
            CheckoutMode::MinimalHosted,
            CheckoutMode::WalletPush => CreateMinimalOrderRequest::fromPayable($payment, $payable, $buyer, $webhookUrl),
        };

        $result = $this->selcom->send($checkoutRequest);

        $payment->update([
            'status' => PaymentStatus::Processing,
            'gateway_reference' => $result->reference !== '' ? $result->reference : null,
            'checkout_url' => $result->paymentGatewayUrl,
        ]);

        // 3. Optional USSD wallet push immediately after minimal order creation
        if ($mode === CheckoutMode::WalletPush) {
            $this->selcom->send(new WalletPaymentRequest(
                orderId: $payment->uuid,
                msisdn: $buyer->phone,
            ));
        }

        // 4. Schedule safety-net reconciliation in case Selcom's webhook never arrives
        $delaySeconds = (int) config('selcom.reconciliation.delay_seconds', 180);
        if ($delaySeconds >= 0 && (bool) config('selcom.reconciliation.enabled', true)) {
            ReconcileSelcomPaymentJob::dispatch($payment->id)->delay(now()->addSeconds($delaySeconds));
        }

        return $payment->fresh() ?? $payment;
    }

    /**
     * Authoritatively verifies a payment's status against Selcom and updates the local ledger.
     * Called by webhooks, background polling jobs, or manual "Check Status" buttons.
     */
    public function reconcile(string $orderId): Payment
    {
        $status = $this->selcom->send(new OrderStatusRequest($orderId));

        return DB::transaction(function () use ($orderId, $status): Payment {
            $payment = Payment::query()
                ->where('uuid', $orderId)
                ->lockForUpdate()
                ->firstOrFail();

            // Finality guard: COMPLETED can never be overwritten
            if ($payment->status === PaymentStatus::Completed) {
                return $payment;
            }

            if ($status->isCompleted()) {
                // Amount & currency integrity guard
                $amountMatches = $status->amount !== null
                    && AmountHelper::matches((string) $payment->amount, $status->amount);

                $currencyMatches = $status->currency === null
                    || strtoupper($status->currency) === strtoupper($payment->currency);

                if (! $amountMatches || ! $currencyMatches) {
                    $payment->update([
                        'status' => PaymentStatus::NeedsReview,
                        'metadata' => array_merge($payment->metadata ?? [], [
                            'mismatch_payload' => $status->raw,
                        ]),
                    ]);

                    DB::afterCommit(static fn () => PaymentFlaggedForReview::dispatch($payment));

                    return $payment;
                }

                $payment->update([
                    'status' => PaymentStatus::Completed,
                    'channel' => $status->channel,
                    'gateway_reference' => $status->reference ?? $payment->gateway_reference,
                    'paid_at' => now(),
                ]);

                /** @var Payable|null $payable */
                $payable = $payment->payable;
                if ($payable instanceof Payable) {
                    $payable->onPaymentCompleted($payment);
                }

                DB::afterCommit(static fn () => PaymentCompleted::dispatch($payment));

                return $payment;
            }

            // Per Selcom spec: a FAILED attempt on an unexpired checkout order can still be retried
            // by the user on the same checkout link. Keep tracking until cancelled or expired.
            return $payment;
        });
    }

    /**
     * Cancels an unpaid Selcom checkout order and notifies the Payable model.
     */
    public function cancel(Payment $payment): Payment
    {
        $this->selcom->send(new CancelOrderRequest($payment->uuid));

        return DB::transaction(function () use ($payment): Payment {
            $locked = Payment::query()
                ->whereKey($payment->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status === PaymentStatus::Completed) {
                return $locked;
            }

            $locked->update(['status' => PaymentStatus::Cancelled]);

            /** @var Payable|null $payable */
            $payable = $locked->payable;
            if ($payable instanceof Payable) {
                $payable->onPaymentFailed($locked, 'Order cancelled');
            }

            return $locked;
        });
    }

    /**
     * Sends any custom `SelcomRequest` through the configured transport.
     *
     * @template TResponse
     *
     * @param  SelcomRequest<TResponse>  $request
     * @return TResponse
     */
    public function send(SelcomRequest $request): mixed
    {
        return $this->selcom->send($request);
    }

    private function resolveWebhookUrl(): ?string
    {
        $configuredUrl = config('selcom.webhook.url');

        if (is_string($configuredUrl) && $configuredUrl !== '') {
            return $configuredUrl;
        }

        $routeName = (string) config('selcom.webhook.route_name', 'selcom.webhook');

        return Route::has($routeName) ? route($routeName) : null;
    }
}
