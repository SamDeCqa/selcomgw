<?php

declare(strict_types=1);

namespace Optinet\SelcomPgw\Selcom\Requests;

use Optinet\SelcomPgw\Contracts\SelcomRequest;
use Optinet\SelcomPgw\Enums\HttpMethod;

/**
 * Cancels an unpaid Selcom checkout order.
 *
 * @implements SelcomRequest<array<string, mixed>>
 */
readonly class CancelOrderRequest implements SelcomRequest
{
    public function __construct(
        public string $orderId,
    ) {}

    public function method(): HttpMethod
    {
        return HttpMethod::DELETE;
    }

    public function endpoint(): string
    {
        return '/checkout/cancel-order';
    }

    public function payload(string $vendor): array
    {
        return [
            'order_id' => $this->orderId,
        ];
    }

    public function parseResponse(array $response): array
    {
        return $response;
    }
}
