<?php

declare(strict_types=1);

namespace Optinet\SelcomPgw\Data;

/**
 * Typed result returned by Selcom's `/checkout/order-status` endpoint.
 */
readonly class OrderStatusResult
{
    /**
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public string $orderId,
        public string $paymentStatus,
        public ?string $amount,
        public ?string $currency,
        public ?string $channel,
        public ?string $reference,
        public ?string $transId,
        public ?string $msisdn,
        public array $raw,
    ) {}

    /**
     * @param  array<string, mixed>  $response
     */
    public static function fromResponse(array $response): self
    {
        $item = data_get($response, 'data.0', []);
        $item = is_array($item) ? $item : [];

        $reference = $item['reference'] ?? $response['reference'] ?? null;

        return new self(
            orderId: (string) ($item['order_id'] ?? ''),
            paymentStatus: strtoupper((string) ($item['payment_status'] ?? 'UNKNOWN')),
            amount: isset($item['amount']) ? (string) $item['amount'] : null,
            currency: isset($item['currency']) ? (string) $item['currency'] : null,
            channel: isset($item['channel']) ? (string) $item['channel'] : null,
            reference: is_string($reference) && $reference !== '' ? $reference : null,
            transId: isset($item['transid']) ? (string) $item['transid'] : null,
            msisdn: isset($item['msisdn']) ? (string) $item['msisdn'] : null,
            raw: $response,
        );
    }

    public function isCompleted(): bool
    {
        return $this->paymentStatus === 'COMPLETED';
    }

    public function isPending(): bool
    {
        return in_array($this->paymentStatus, ['PENDING', 'INPROGRESS', 'AMBIGUOUS'], true);
    }

    public function isCancelled(): bool
    {
        return in_array($this->paymentStatus, ['CANCELLED', 'USERCANCELLED'], true);
    }

    public function isFailed(): bool
    {
        return in_array($this->paymentStatus, ['FAILED', 'REJECTED'], true);
    }
}
