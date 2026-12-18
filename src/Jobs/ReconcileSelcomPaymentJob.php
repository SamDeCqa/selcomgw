<?php

declare(strict_types=1);

namespace Optinet\SelcomPgw\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Optinet\SelcomPgw\Models\Payment;
use Optinet\SelcomPgw\Services\PaymentProcessor;

/**
 * Background reconciliation job that polls Selcom's `order-status` endpoint.
 *
 * Per Selcom guidance, transactions that remain `INPROGRESS` or `AMBIGUOUS`
 * should be polled at 3-minute (180s) intervals until they reach a terminal state.
 */
class ReconcileSelcomPaymentJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries;

    public function __construct(
        public readonly int $paymentId,
    ) {
        $this->tries = max(1, (int) config('selcom.reconciliation.tries', 5));

        $queue = config('selcom.reconciliation.queue');
        if (is_string($queue) && $queue !== '') {
            $this->onQueue($queue);
        }
    }

    public function handle(PaymentProcessor $processor): void
    {
        $payment = Payment::find($this->paymentId);

        if (! $payment || $payment->isTerminal()) {
            return;
        }

        $updated = $processor->reconcile($payment->uuid);

        if (! $updated->isTerminal() && $this->attempts() < $this->tries) {
            $interval = max(10, (int) config('selcom.reconciliation.interval_seconds', 180));
            $this->release($interval);
        }
    }
}
