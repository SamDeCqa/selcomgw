<?php

declare(strict_types=1);

namespace Optinet\SelcomPgw\Tests\Feature;

use Illuminate\Support\Facades\Queue;
use Optinet\SelcomPgw\Enums\PaymentStatus;
use Optinet\SelcomPgw\Jobs\ReconcileSelcomPaymentJob;
use Optinet\SelcomPgw\Tests\Fixtures\FakeOrder;
use Optinet\SelcomPgw\Tests\TestCase;

class SelcomWebhookControllerTest extends TestCase
{
    public function test_webhook_dispatches_reconciliation_and_deduplicates_retries(): void
    {
        Queue::fake();

        $order = FakeOrder::create(['amount' => '25000.00', 'currency' => 'TZS']);
        $payment = $order->payments()->create([
            'uuid' => '55555555-5555-4555-8555-555555555555',
            'gateway' => 'selcom',
            'status' => PaymentStatus::Processing,
            'amount' => '25000.00',
            'currency' => 'TZS',
        ]);

        $payload = [
            'order_id' => $payment->uuid,
            'transid' => 'TX-100',
            'payment_status' => 'COMPLETED',
        ];

        $this->postJson(route('selcom.webhook'), $payload)
            ->assertOk()
            ->assertExactJson(['status' => 'accepted']);

        // Second identical delivery is deduplicated immediately
        $this->postJson(route('selcom.webhook'), $payload)
            ->assertOk()
            ->assertExactJson(['status' => 'duplicate']);

        Queue::assertPushed(ReconcileSelcomPaymentJob::class, 1);
    }

    public function test_webhook_ignores_missing_order_id(): void
    {
        Queue::fake();

        $this->postJson(route('selcom.webhook'), [])
            ->assertOk()
            ->assertExactJson(['status' => 'ignored']);

        Queue::assertNothingPushed();
    }

    public function test_webhook_does_not_dispatch_for_terminal_payments(): void
    {
        Queue::fake();

        $order = FakeOrder::create(['amount' => '25000.00', 'currency' => 'TZS']);
        $payment = $order->payments()->create([
            'uuid' => '66666666-6666-4666-8666-666666666666',
            'gateway' => 'selcom',
            'status' => PaymentStatus::Completed,
            'amount' => '25000.00',
            'currency' => 'TZS',
        ]);

        $this->postJson(route('selcom.webhook'), [
            'order_id' => $payment->uuid,
            'transid' => 'TX-200',
            'payment_status' => 'COMPLETED',
        ])->assertOk();

        Queue::assertNothingPushed();
    }
}
