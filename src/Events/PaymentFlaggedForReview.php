<?php

declare(strict_types=1);

namespace Optinet\SelcomPgw\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Optinet\SelcomPgw\Models\Payment;

/**
 * Dispatched when Selcom reports COMPLETED, but the settled amount or currency
 * does not match the locally persisted Payment record.
 *
 * Listen to this event to alert your operations/finance team for manual inspection.
 */
class PaymentFlaggedForReview
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public readonly Payment $payment,
    ) {}
}
