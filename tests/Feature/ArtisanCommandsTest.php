<?php

declare(strict_types=1);

namespace Optinet\SelcomPgw\Tests\Feature;

use Illuminate\Support\Facades\Http;
use Optinet\SelcomPgw\Enums\PaymentStatus;
use Optinet\SelcomPgw\Models\Payment;
use Optinet\SelcomPgw\Tests\Fixtures\FakeOrder;
use Optinet\SelcomPgw\Tests\TestCase;

class ArtisanCommandsTest extends TestCase
{
    public function test_selcom_install_command_runs_successfully(): void
    {
        $this->artisan('selcom:install')
            ->expectsOutputToContain('Installing Selcom PGW for Laravel')
            ->expectsOutputToContain('SELCOM_VENDOR=TILL123456')
            ->assertSuccessful();
    }

    public function test_selcom_reconcile_command_updates_unfinished_payments(): void
    {
        $order = FakeOrder::create(['amount' => '25000.00', 'currency' => 'TZS']);
        $payment = $order->payments()->create([
            'uuid' => '77777777-7777-4777-8777-777777777777',
            'gateway' => 'selcom',
            'status' => PaymentStatus::Processing,
            'amount' => '25000.00',
            'currency' => 'TZS',
        ]);

        Http::fake([
            '*/checkout/order-status*' => Http::response([
                'resultcode' => '000',
                'data' => [[
                    'order_id' => $payment->uuid,
                    'payment_status' => 'COMPLETED',
                    'amount' => '25000',
                    'currency' => 'TZS',
                    'channel' => 'MPESA',
                ]],
            ], 200),
        ]);

        $this->artisan('selcom:reconcile')
            ->expectsOutputToContain($payment->uuid)
            ->expectsOutputToContain('Completed')
            ->assertSuccessful();

        $this->assertSame(PaymentStatus::Completed, $payment->fresh()->status);
        $this->assertSame(0, Payment::unfinished()->count());
        $this->assertSame(1, Payment::completed()->count());
    }

    public function test_selcom_reconcile_command_handles_single_order_id(): void
    {
        $order = FakeOrder::create(['amount' => '10000.00', 'currency' => 'TZS']);
        $payment = $order->payments()->create([
            'uuid' => '88888888-8888-4888-8888-888888888888',
            'gateway' => 'selcom',
            'status' => PaymentStatus::Pending,
            'amount' => '10000.00',
            'currency' => 'TZS',
        ]);

        Http::fake([
            '*/checkout/order-status*' => Http::response([
                'resultcode' => '000',
                'data' => [[
                    'order_id' => $payment->uuid,
                    'payment_status' => 'COMPLETED',
                    'amount' => '500', // Triggers NeedsReview
                    'currency' => 'TZS',
                ]],
            ], 200),
        ]);

        $this->artisan('selcom:reconcile', ['orderId' => $payment->uuid])
            ->expectsOutputToContain('Needs Review')
            ->assertSuccessful();

        $this->assertSame(1, Payment::needsReview()->count());
    }
}
