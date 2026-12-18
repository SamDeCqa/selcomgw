<?php

declare(strict_types=1);

namespace Optinet\SelcomPgw\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Optinet\SelcomPgw\Models\Payment;

/**
 * Dispatched after a payment has been authoritatively verified as COMPLETED
 * and the database transaction has committed.
 *
 * Listen to this event to send receipts, push notifications, or trigger analytics.
 */
class PaymentCompleted
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public readonly Payment $payment,
    ) {}
}
