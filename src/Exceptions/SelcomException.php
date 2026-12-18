<?php

declare(strict_types=1);

namespace Optinet\SelcomPgw\Exceptions;

use RuntimeException;
use Throwable;

/**
 * Thrown whenever Selcom returns a non-success response, invalid JSON, or a network error occurs.
 */
class SelcomException extends RuntimeException
{
    /**
     * @param  array<string, mixed>|null  $responseBody
     */
    public function __construct(
        string $message,
        public readonly ?string $resultCode = null,
        public readonly ?int $httpStatus = null,
        public readonly ?array $responseBody = null,
        int $code = 0,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $code, $previous);
    }

    /**
     * Builds a descriptive exception directly from a Selcom error response payload.
     *
     * @param  array<string, mixed>  $body
     */
    public static function fromResponse(array $body, int $httpStatus): self
    {
        $resultCode = isset($body['resultcode']) ? (string) $body['resultcode'] : null;
        $rawMessage = $body['message'] ?? $body['result'] ?? 'Unknown Selcom API error.';
        $message = is_string($rawMessage) && $rawMessage !== ''
            ? $rawMessage
            : 'Unknown Selcom API error.';

        if ($resultCode !== null) {
            $message = "Selcom API error [{$resultCode}]: {$message}";
        }

        return new self(
            message: $message,
            resultCode: $resultCode,
            httpStatus: $httpStatus,
            responseBody: $body,
            code: $httpStatus,
        );
    }
}
