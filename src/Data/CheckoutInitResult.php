<?php

declare(strict_types=1);

namespace Optinet\SelcomPgw\Data;

/**
 * Typed result returned by Selcom when creating a checkout order.
 *
 * Automatically decodes Selcom's base64-encoded payment gateway URL and QR payload.
 */
readonly class CheckoutInitResult
{
    /**
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public string $reference,
        public string $resultCode,
        public ?string $paymentGatewayUrl,
        public ?string $paymentToken,
        public ?string $qrCode,
        public array $raw,
    ) {}

    /**
     * @param  array<string, mixed>  $response
     */
    public static function fromResponse(array $response): self
    {
        $item = data_get($response, 'data.0', []);
        $item = is_array($item) ? $item : [];

        return new self(
            reference: (string) ($response['reference'] ?? ''),
            resultCode: (string) ($response['resultcode'] ?? ''),
            paymentGatewayUrl: self::decodeBase64($item['payment_gateway_url'] ?? null),
            paymentToken: isset($item['payment_token']) ? (string) $item['payment_token'] : null,
            qrCode: self::decodeBase64($item['qr'] ?? null),
            raw: $response,
        );
    }

    private static function decodeBase64(mixed $value): ?string
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        $decoded = base64_decode($value, true);

        return $decoded !== false ? $decoded : null;
    }
}
