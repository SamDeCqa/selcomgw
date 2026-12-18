<?php

declare(strict_types=1);

namespace Optinet\SelcomPgw\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Optinet\SelcomPgw\Concerns\HasSelcomPayments;
use Optinet\SelcomPgw\Contracts\Payable;
use Optinet\SelcomPgw\Data\BuyerData;
use Optinet\SelcomPgw\Models\Payment;

/**
 * Minimal example model showing how any Eloquent model plugs into Selcom PGW.
 *
 * @property int $id
 * @property string $amount
 * @property string $currency
 * @property string $status
 * @property string|null $failure_reason
 */
class FakeOrder extends Model implements Payable
{
    use HasSelcomPayments;

    protected $table = 'fake_orders';

    protected $guarded = [];

    public function payableAmount(): string
    {
        return (string) $this->amount;
    }

    public function payableCurrency(): string
    {
        return (string) ($this->currency ?? 'TZS');
    }

    public function payableBuyer(): BuyerData
    {
        return new BuyerData(
            name: 'Asha Juma',
            email: 'asha@example.com',
            phone: '0712 345 678',
        );
    }

    public function payableReturnUrl(): ?string
    {
        return 'https://shop.example.com/orders/' . $this->id . '/thank-you';
    }

    public function payableCancelUrl(): ?string
    {
        return 'https://shop.example.com/orders/' . $this->id . '/cancelled';
    }

    public function onPaymentCompleted(Payment $payment): void
    {
        $this->update(['status' => 'paid']);
    }

    public function onPaymentFailed(Payment $payment, ?string $reason = null): void
    {
        $this->update([
            'status' => 'failed',
            'failure_reason' => $reason,
        ]);
    }
}
