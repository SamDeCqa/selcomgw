<?php

declare(strict_types=1);

namespace Optinet\SelcomPgw\Facades;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Facade;
use Optinet\SelcomPgw\Contracts\Payable;
use Optinet\SelcomPgw\Contracts\SelcomRequest;
use Optinet\SelcomPgw\Enums\CheckoutMode;
use Optinet\SelcomPgw\Models\Payment;
use Optinet\SelcomPgw\Services\PaymentProcessor;

/**
 * Convenience facade for starting, reconciling, and cancelling Selcom payments.
 *
 * @method static Payment initiate(Model&Payable $payable, CheckoutMode $mode = CheckoutMode::MinimalHosted, array<string, mixed> $metadata = [])
 * @method static Payment reconcile(string $orderId)
 * @method static Payment cancel(Payment $payment)
 * @method static mixed send(SelcomRequest $request)
 *
 * @see PaymentProcessor
 */
class Selcom extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return PaymentProcessor::class;
    }
}
