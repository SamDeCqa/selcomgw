<?php

declare(strict_types=1);

namespace Optinet\SelcomPgw\Contracts;

use Optinet\SelcomPgw\Enums\HttpMethod;

/**
 * Contract implemented by every Selcom API endpoint class.
 *
 * Adding a new Selcom API endpoint (e.g. Utility Payments, Stored Cards, Disbursements)
 * only requires creating a new class that implements this interface—no changes to
 * SelcomTransport are needed (Open/Closed Principle).
 *
 * @template TResponse
 */
interface SelcomRequest
{
    /**
     * HTTP verb to use when sending this request to Selcom.
     */
    public function method(): HttpMethod;

    /**
     * Endpoint path relative to the configured Selcom base URL (e.g. '/checkout/order-status').
     */
    public function endpoint(): string;

    /**
     * Key-value payload sent to Selcom and included in the HS256 signature.
     * Any keys with null or empty-string values are automatically stripped before signing.
     *
     * @return array<string, scalar|null>
     */
    public function payload(string $vendor): array;

    /**
     * Converts the raw JSON response array from Selcom into a typed DTO or array.
     *
     * @param  array<string, mixed>  $response
     * @return TResponse
     */
    public function parseResponse(array $response): mixed;
}
