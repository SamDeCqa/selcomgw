<?php

declare(strict_types=1);

namespace Optinet\SelcomPgw\Console;

use Illuminate\Console\Command;
use Optinet\SelcomPgw\Exceptions\SelcomException;
use Optinet\SelcomPgw\Models\Payment;
use Optinet\SelcomPgw\Services\PaymentProcessor;

/**
 * Manually reconciles a single Selcom order or all unfinished payments in the database.
 *
 * Usage:
 *   php artisan selcom:reconcile                          # Reconcile all pending/processing payments
 *   php artisan selcom:reconcile 11111111-1111-4111-...   # Reconcile one specific order UUID
 */
class ReconcileSelcomPaymentsCommand extends Command
{
    protected $signature = 'selcom:reconcile {orderId? : Optional payment UUID to reconcile}';

    protected $description = 'Verify unfinished Selcom payments against Selcom order-status API';

    public function handle(PaymentProcessor $processor): int
    {
        $orderId = $this->argument('orderId');

        if (is_string($orderId) && $orderId !== '') {
            return $this->reconcileSingle($processor, $orderId);
        }

        $payments = Payment::query()->unfinished()->get();

        if ($payments->isEmpty()) {
            $this->components->info('No unfinished Selcom payments found.');

            return self::SUCCESS;
        }

        $this->components->info("Reconciling {$payments->count()} unfinished payment(s)...");

        $failed = 0;

        foreach ($payments as $payment) {
            try {
                $updated = $processor->reconcile($payment->uuid);
                $this->line("  - {$updated->uuid}: {$updated->status->label()}");
            } catch (SelcomException $exception) {
                $failed++;
                $this->components->error("  - {$payment->uuid}: {$exception->getMessage()}");
            }
        }

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }

    private function reconcileSingle(PaymentProcessor $processor, string $orderId): int
    {
        try {
            $updated = $processor->reconcile($orderId);
            $this->components->info("Payment {$updated->uuid} status: {$updated->status->label()}");

            return self::SUCCESS;
        } catch (SelcomException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }
    }
}
