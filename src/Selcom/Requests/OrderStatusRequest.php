<?php

declare(strict_types=1);

namespace Optinet\SelcomPgw\Selcom\Requests;

use Optinet\SelcomPgw\Contracts\SelcomRequest;
use Optinet\SelcomPgw\Data\OrderStatusResult;
use Optinet\SelcomPgw\Enums\HttpMethod;

/**
 * Queries Selcom's authoritative status endpoint for a given order ID.
 *
 * @implements SelcomRequest<OrderStatusResult>
 */
readonly class OrderStatusRequest implements SelcomRequest
{
    public function __construct(
        public string $orderId,
    ) {}

    public function method(): HttpMethod
    {
        return HttpMethod::GET;
    }

    public function endpoint(): string
    {
        return '/checkout/order-status';
    }

    public function payload(string $vendor): array
    {
        return [
            'order_id' => $this->orderId,
        ];
    }

    public function parseResponse(array $response): OrderStatusResult
    {
        return OrderStatusResult::fromResponse($response);
    }
}
