<?php

declare(strict_types=1);

namespace Optinet\SelcomPgw\Tests\Feature;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Optinet\SelcomPgw\Exceptions\SelcomException;
use Optinet\SelcomPgw\Selcom\Requests\CancelOrderRequest;
use Optinet\SelcomPgw\Selcom\Requests\OrderStatusRequest;
use Optinet\SelcomPgw\Selcom\SelcomTransport;
use Optinet\SelcomPgw\Tests\TestCase;

class SelcomTransportTest extends TestCase
{
    public function test_sends_properly_signed_get_request(): void
    {
        Http::fake([
            'apigwtest.selcommobile.com/v1/checkout/order-status*' => Http::response([
                'resultcode' => '000',
                'result' => 'SUCCESS',
                'data' => [[
                    'order_id' => 'order-123',
                    'payment_status' => 'COMPLETED',
                    'amount' => '10000',
                    'currency' => 'TZS',
                    'channel' => 'MPESA',
                ]],
            ], 200),
        ]);

        /** @var SelcomTransport $transport */
        $transport = $this->app->make(SelcomTransport::class);
        $result = $transport->send(new OrderStatusRequest('order-123'));

        $this->assertTrue($result->isCompleted());
        $this->assertSame('10000', $result->amount);

        Http::assertSent(function (Request $request) use ($transport): bool {
            $timestamp = $request->header('Timestamp')[0] ?? '';
            $expectedDigest = $transport->sign(['order_id' => 'order-123'], $timestamp);

            return $request->method() === 'GET'
                && $request->header('Authorization')[0] === 'SELCOM ' . base64_encode('test-api-key')
                && $request->header('Digest-Method')[0] === 'HS256'
                && $request->header('Signed-Fields')[0] === 'order_id'
                && $request->header('Digest')[0] === $expectedDigest;
        });
    }

    public function test_sends_delete_request_for_cancel_order(): void
    {
        Http::fake([
            'apigwtest.selcommobile.com/v1/checkout/cancel-order*' => Http::response([
                'resultcode' => '000',
                'result' => 'SUCCESS',
            ], 200),
        ]);

        /** @var SelcomTransport $transport */
        $transport = $this->app->make(SelcomTransport::class);
        $response = $transport->send(new CancelOrderRequest('order-456'));

        $this->assertSame('000', $response['resultcode']);
        Http::assertSent(fn (Request $request): bool => $request->method() === 'DELETE');
    }

    public function test_throws_selcom_exception_when_resultcode_is_not_000(): void
    {
        Http::fake([
            '*' => Http::response([
                'resultcode' => '401',
                'message' => 'Invalid digest signature',
            ], 401),
        ]);

        /** @var SelcomTransport $transport */
        $transport = $this->app->make(SelcomTransport::class);

        $this->expectException(SelcomException::class);
        $this->expectExceptionMessage('Selcom API error [401]: Invalid digest signature');

        $transport->send(new OrderStatusRequest('order-999'));
    }

    public function test_debug_info_never_exposes_secrets(): void
    {
        /** @var SelcomTransport $transport */
        $transport = $this->app->make(SelcomTransport::class);
        $debug = $transport->__debugInfo();

        $this->assertArrayNotHasKey('apiKey', $debug);
        $this->assertArrayNotHasKey('apiSecret', $debug);
        $this->assertSame('TILL123456', $debug['vendor']);
    }
}
