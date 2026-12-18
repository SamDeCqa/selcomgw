<?php

declare(strict_types=1);

namespace Optinet\SelcomPgw\Selcom\Requests;

use Illuminate\Support\Str;
use Optinet\SelcomPgw\Contracts\SelcomRequest;
use Optinet\SelcomPgw\Enums\HttpMethod;
use Optinet\SelcomPgw\Support\PhoneNormalizer;

/**
 * Triggers a USSD mobile money push prompt directly on the customer's phone
 * immediately after creating a minimal order.
 *
 * @implements SelcomRequest<array<string, mixed>>
 */
readonly class WalletPaymentRequest implements SelcomRequest
{
    public string $transId;

    public string $msisdn;

    public function __construct(
        public string $orderId,
        string $msisdn,
        ?string $transId = null,
    ) {
        $this->transId = $transId ?? (string) Str::uuid();
        $this->msisdn = PhoneNormalizer::normalize($msisdn);
    }

    public function method(): HttpMethod
    {
        return HttpMethod::POST;
    }

    public function endpoint(): string
    {
        return '/checkout/wallet-payment';
    }

    public function payload(string $vendor): array
    {
        return [
            'transid' => $this->transId,
            'order_id' => $this->orderId,
            'msisdn' => $this->msisdn,
        ];
    }

    public function parseResponse(array $response): array
    {
        return $response;
    }
}
