<?php

declare(strict_types=1);

namespace Optinet\SelcomPgw\Concerns;

use Illuminate\Database\Eloquent\Relations\MorphMany;
use Optinet\SelcomPgw\Models\Payment;

/**
 * Drop-in trait for Eloquent models implementing the `Payable` contract.
 *
 * Gives your model the polymorphic `payments()` relationship plus sensible defaults
 * for currency and redirect URLs so you only write the methods unique to your model.
 */
trait HasSelcomPayments
{
    /**
     * @return MorphMany<Payment, $this>
     */
    public function payments(): MorphMany
    {
        return $this->morphMany(Payment::class, 'payable');
    }

    /**
     * Returns the most recent payment attempt for this model, if any.
     */
    public function latestPayment(): ?Payment
    {
        return $this->payments()->latest('id')->first();
    }

    public function payableCurrency(): string
    {
        return (string) config('selcom.currency', 'TZS');
    }

    public function payableReturnUrl(): ?string
    {
        return null;
    }

    public function payableCancelUrl(): ?string
    {
        return null;
    }
}
