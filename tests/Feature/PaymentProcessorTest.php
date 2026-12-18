<?php

declare(strict_types=1);

namespace Optinet\SelcomPgw\Tests\Feature;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Optinet\SelcomPgw\Enums\CheckoutMode;
use Optinet\SelcomPgw\Enums\PaymentStatus;
use Optinet\SelcomPgw\Events\PaymentCompleted;
use Optinet\SelcomPgw\Events\PaymentFlaggedForReview;
use Optinet\SelcomPgw\Facades\Selcom;
use Optinet\SelcomPgw\Jobs\ReconcileSelcomPaymentJob;
use Optinet\SelcomPgw\Tests\Fixtures\FakeOrder;
use Optinet\SelcomPgw\Tests\TestCase;

class PaymentProcessorTest extends TestCase
{
    public function test_initiate_minimal_hosted_persists_payment_and_dispatches_reconciliation(): void
    {
        Queue::fake();

        $gatewayUrl = 'https://pay.selcommobile.com/checkout/xyz';
        Http::fake([
            '*/checkout/create-order-minimal' => Http::response([
                'resultcode' => '000',
                'reference' => 'SELCOM-REF-1',
                'data' => [[
                    'payment_gateway_url' => base64_encode($gatewayUrl),
                ]],
            ], 200),
        ]);

        $order = FakeOrder::create(['amount' => '25000.00', 'currency' => 'TZS']);

        $payment = Selcom::initiate($order, CheckoutMode::MinimalHosted);

        $this->assertSame(PaymentStatus::Processing, $payment->status);
        $this->assertSame('SELCOM-REF-1', $payment->gateway_reference);
        $this->assertSame($gatewayUrl, $payment->checkout_url);
        $this->assertSame('25000.00', (string) $payment->amount);
        $this->assertSame($order->id, $payment->payable->id);

        Queue::assertPushed(ReconcileSelcomPaymentJob::class, fn ($job) => $job->paymentId === $payment->id);
    }

    public function test_initiate_wallet_push_sends_minimal_order_and_ussd_push(): void
    {
        Queue::fake();

        Http::fake([
            '*/checkout/create-order-minimal' => Http::response([
                'resultcode' => '000',
                'reference' => 'SELCOM-REF-2',
                'data' => [[
                    'payment_gateway_url' => base64_encode('https://pay.selcommobile.com/fallback'),
                ]],
            ], 200),
            '*/checkout/wallet-payment' => Http::response([
                'resultcode' => '000',
                'result' => 'SUCCESS',
            ], 200),
        ]);

        $order = FakeOrder::create(['amount' => '15000.00', 'currency' => 'TZS']);

        $payment = Selcom::initiate($order, CheckoutMode::WalletPush);

        $this->assertSame(PaymentStatus::Processing, $payment->status);

        Http::assertSent(fn (Request $r): bool => str_ends_with($r->url(), '/checkout/create-order-minimal'));
        Http::assertSent(function (Request $r) use ($payment): bool {
            return str_ends_with($r->url(), '/checkout/wallet-payment')
                && $r['order_id'] === $payment->uuid
                && $r['msisdn'] === '255712345678';
        });
    }

    public function test_reconcile_completes_payment_fulfills_payable_and_dispatches_event(): void
    {
        Event::fake([PaymentCompleted::class]);
        Queue::fake();

        $order = FakeOrder::create(['amount' => '25000.00', 'currency' => 'TZS']);
        $payment = $order->payments()->create([
            'uuid' => '11111111-1111-4111-8111-111111111111',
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
                    'reference' => 'MPESA-999',
                ]],
            ], 200),
        ]);

        $updated = Selcom::reconcile($payment->uuid);

        $this->assertSame(PaymentStatus::Completed, $updated->status);
        $this->assertSame('MPESA', $updated->channel);
        $this->assertSame('MPESA-999', $updated->gateway_reference);
        $this->assertNotNull($updated->paid_at);
        $this->assertSame('paid', $order->fresh()->status);

        Event::assertDispatched(PaymentCompleted::class, fn ($event) => $event->payment->id === $payment->id);
    }

    public function test_reconcile_flags_payment_for_review_when_amount_mismatches(): void
    {
        Event::fake([PaymentCompleted::class, PaymentFlaggedForReview::class]);

        $order = FakeOrder::create(['amount' => '25000.00', 'currency' => 'TZS']);
        $payment = $order->payments()->create([
            'uuid' => '22222222-2222-4222-8222-222222222222',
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
                    'amount' => '100', // Tampered / mismatched amount!
                    'currency' => 'TZS',
                ]],
            ], 200),
        ]);

        $updated = Selcom::reconcile($payment->uuid);

        $this->assertSame(PaymentStatus::NeedsReview, $updated->status);
        $this->assertSame('pending', $order->fresh()->status);
        $this->assertArrayHasKey('mismatch_payload', $updated->metadata);

        Event::assertNotDispatched(PaymentCompleted::class);
        Event::assertDispatched(PaymentFlaggedForReview::class, fn ($event) => $event->payment->id === $payment->id);
    }

    public function test_completed_payment_is_final_and_cannot_be_overwritten(): void
    {
        Event::fake([PaymentCompleted::class]);

        $order = FakeOrder::create(['amount' => '25000.00', 'currency' => 'TZS', 'status' => 'paid']);
        $payment = $order->payments()->create([
            'uuid' => '33333333-3333-4333-8333-333333333333',
            'gateway' => 'selcom',
            'status' => PaymentStatus::Completed,
            'amount' => '25000.00',
            'currency' => 'TZS',
            'paid_at' => now(),
        ]);

        Http::fake([
            '*/checkout/order-status*' => Http::response([
                'resultcode' => '000',
                'data' => [[
                    'order_id' => $payment->uuid,
                    'payment_status' => 'COMPLETED',
                    'amount' => '1', // Even if a later response looks weird, COMPLETED is final
                ]],
            ], 200),
        ]);

        $updated = Selcom::reconcile($payment->uuid);

        $this->assertSame(PaymentStatus::Completed, $updated->status);
        Event::assertNotDispatched(PaymentCompleted::class);
    }

    public function test_cancel_updates_payment_status_and_notifies_payable(): void
    {
        Http::fake([
            '*/checkout/cancel-order*' => Http::response([
                'resultcode' => '000',
                'result' => 'SUCCESS',
            ], 200),
        ]);

        $order = FakeOrder::create(['amount' => '10000.00', 'currency' => 'TZS']);
        $payment = $order->payments()->create([
            'uuid' => '44444444-4444-4444-8444-444444444444',
            'gateway' => 'selcom',
            'status' => PaymentStatus::Processing,
            'amount' => '10000.00',
            'currency' => 'TZS',
        ]);

        $cancelled = Selcom::cancel($payment);

        $this->assertSame(PaymentStatus::Cancelled, $cancelled->status);
        $this->assertSame('failed', $order->fresh()->status);
        $this->assertSame('Order cancelled', $order->fresh()->failure_reason);
    }
}
