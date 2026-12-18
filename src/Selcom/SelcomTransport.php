<?php

declare(strict_types=1);

namespace Optinet\SelcomPgw\Selcom;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Optinet\SelcomPgw\Contracts\SelcomRequest;
use Optinet\SelcomPgw\Enums\HttpMethod;
use Optinet\SelcomPgw\Exceptions\SelcomException;
use SensitiveParameter;

/**
 * Low-level HTTP transport that handles Selcom's HS256 signing protocol once
 * for all GET, POST, and DELETE requests.
 *
 * You rarely need to touch this class directly—pass any `SelcomRequest` object
 * to `send()` and it takes care of headers, timestamps, signing, and error handling.
 */
class SelcomTransport
{
    public function __construct(
        private readonly string $baseUrl,
        private readonly string $vendor,
        #[SensitiveParameter] private readonly string $apiKey,
        #[SensitiveParameter] private readonly string $apiSecret,
        private readonly string $timezone = 'Africa/Dar_es_Salaam',
        private readonly int $timeout = 30,
    ) {}

    /**
     * Signs and sends a SelcomRequest object, then parses and returns its typed response.
     *
     * @template TResponse
     *
     * @param  SelcomRequest<TResponse>  $request
     * @return TResponse
     *
     * @throws SelcomException
     */
    public function send(SelcomRequest $request): mixed
    {
        $this->ensureConfigured();

        $payload = array_filter(
            $request->payload($this->vendor),
            static fn (mixed $value): bool => $value !== null && $value !== '',
        );

        $timestamp = CarbonImmutable::now($this->timezone)->toIso8601String();
        $signedFields = implode(',', array_keys($payload));
        $digest = $this->sign($payload, $timestamp);

        $pending = Http::baseUrl(rtrim($this->baseUrl, '/'))
            ->timeout($this->timeout)
            ->acceptJson()
            ->withHeaders([
                'Cache-Control' => 'no-cache',
                'Authorization' => 'SELCOM ' . base64_encode($this->apiKey),
                'Digest-Method' => 'HS256',
                'Digest' => $digest,
                'Timestamp' => $timestamp,
                'Signed-Fields' => $signedFields,
            ]);

        try {
            $response = match ($request->method()) {
                HttpMethod::GET => $pending->get($request->endpoint(), $payload),
                HttpMethod::POST => $pending->asJson()->post($request->endpoint(), $payload),
                HttpMethod::DELETE => $pending->delete($request->endpoint(), $payload),
            };
        } catch (ConnectionException $exception) {
            throw new SelcomException(
                message: 'Selcom network error: ' . $exception->getMessage(),
                previous: $exception,
            );
        }

        $body = $response->json();

        if (! is_array($body)) {
            throw new SelcomException(
                message: 'Invalid JSON response from Selcom.',
                httpStatus: $response->status(),
                code: $response->status(),
            );
        }

        if (! $response->successful() || ($body['resultcode'] ?? null) !== '000') {
            throw SelcomException::fromResponse($body, $response->status());
        }

        return $request->parseResponse($body);
    }

    /**
     * Computes Selcom's HS256 base64 digest over `timestamp=...&field1=value1&...`.
     *
     * @param  array<string, scalar>  $payload
     */
    public function sign(array $payload, string $timestamp): string
    {
        $signData = "timestamp={$timestamp}";

        foreach ($payload as $key => $value) {
            $signData .= "&{$key}={$value}";
        }

        return base64_encode(hash_hmac('sha256', $signData, $this->apiSecret, true));
    }

    /**
     * Prevents API keys and secrets from leaking into var_dump() or dd() output.
     *
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'baseUrl' => $this->baseUrl,
            'vendor' => $this->vendor,
            'timezone' => $this->timezone,
            'timeout' => $this->timeout,
        ];
    }

    private function ensureConfigured(): void
    {
        if ($this->baseUrl === '' || $this->vendor === '' || $this->apiKey === '' || $this->apiSecret === '') {
            throw new SelcomException(
                'Selcom credentials are not configured. Set SELCOM_BASE_URL, SELCOM_VENDOR, SELCOM_API_KEY, and SELCOM_API_SECRET in your .env file.'
            );
        }
    }
}
