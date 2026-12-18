<?php

declare(strict_types=1);

namespace Optinet\SelcomPgw\Contracts;

use Illuminate\Database\Eloquent\Relations\MorphMany;
use Optinet\SelcomPgw\Data\BuyerData;
use Optinet\SelcomPgw\Models\Payment;

/**
 * Implement this interface on any Eloquent model that can be paid for
 * (for example: Order, Donation, Subscription, Invoice).
 *
 * Tip: Use the `HasSelcomPayments` trait on your model to get `payments()`,
 * `payableCurrency()`, `payableReturnUrl()`, and `payableCancelUrl()` out of the box.
 */
interface Payable
{
    /**
     * Polymorphic relationship to all Payment attempts for this model.
     *
     * @return MorphMany<Payment, covariant \Illuminate\Database\Eloquent\Model>
     */
    public function payments(): MorphMany;

    /**
     * Amount to charge as a numeric string (e.g. "25000.00") to avoid floating-point drift.
     */
    public function payableAmount(): string;

    /**
     * Three-letter ISO currency code (e.g. "TZS", "USD").
     */
    public function payableCurrency(): string;

    /**
     * Buyer details needed to initiate checkout or send a USSD wallet push.
     */
    public function payableBuyer(): BuyerData;

    /**
     * Optional URL to redirect the customer to after a successful hosted checkout.
     */
    public function payableReturnUrl(): ?string;

    /**
     * Optional URL to redirect the customer to if they cancel hosted checkout.
     */
    public function payableCancelUrl(): ?string;

    /**
     * Domain-specific fulfillment (e.g. mark order as paid, unlock subscription, increment fundraiser total).
     * Runs inside the same database transaction as the Payment status update.
     */
    public function onPaymentCompleted(Payment $payment): void;

    /**
     * Domain-specific handler when a payment fails or is cancelled.
     */
    public function onPaymentFailed(Payment $payment, ?string $reason = null): void;
}
