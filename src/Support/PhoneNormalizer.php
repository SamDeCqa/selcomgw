<?php

declare(strict_types=1);

namespace Optinet\SelcomPgw\Support;

/**
 * Normalizes phone numbers into Selcom's expected MSISDN format (digits only, e.g. "255712345678").
 */
final class PhoneNormalizer
{
    /**
     * Converts local Tanzanian numbers like "0712 345 678" or "+255-712-345-678"
     * into "255712345678".
     */
    public static function normalize(string $phone, string $defaultCountryCode = '255'): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        if (strlen($digits) === 10 && str_starts_with($digits, '0')) {
            return $defaultCountryCode . substr($digits, 1);
        }

        return $digits;
    }
}
