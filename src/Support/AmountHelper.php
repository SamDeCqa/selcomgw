<?php

declare(strict_types=1);

namespace Optinet\SelcomPgw\Support;

/**
 * Helpers for formatting and comparing monetary amounts safely without float rounding bugs.
 */
final class AmountHelper
{
    /**
     * Normalizes whole-number amounts (e.g. "25000.00" -> 25000) so the value
     * included in Selcom's HS256 signature string matches the JSON body byte-for-byte.
     */
    public static function formatForSelcom(string $amount): int|string
    {
        $trimmed = trim($amount);

        if (preg_match('/^\d+\.00$/', $trimmed) === 1) {
            return (int) $trimmed;
        }

        return $trimmed;
    }

    /**
     * Checks whether two monetary strings represent the exact same amount up to 2 decimal places.
     * Uses PHP's bcmath extension when available, with an exact integer-cents fallback.
     */
    public static function matches(string $expected, string $actual): bool
    {
        $normalizedExpected = self::normalizeDecimal($expected);
        $normalizedActual = self::normalizeDecimal($actual);

        if ($normalizedExpected === null || $normalizedActual === null) {
            return false;
        }

        if (function_exists('bccomp')) {
            return bccomp($normalizedExpected, $normalizedActual, 2) === 0;
        }

        return self::toMinorUnits($normalizedExpected) === self::toMinorUnits($normalizedActual);
    }

    private static function normalizeDecimal(string $value): ?string
    {
        $trimmed = trim($value);

        if (preg_match('/^(-?)(\d+)(?:\.(\d+))?$/', $trimmed, $matches) !== 1) {
            return null;
        }

        $sign = $matches[1];
        $whole = ltrim($matches[2], '0');
        $whole = $whole === '' ? '0' : $whole;
        $fraction = substr(str_pad($matches[3] ?? '', 2, '0'), 0, 2);

        return "{$sign}{$whole}.{$fraction}";
    }

    private static function toMinorUnits(string $normalized): string
    {
        [$whole, $fraction] = explode('.', $normalized);
        $sign = str_starts_with($whole, '-') ? '-' : '';
        $wholeDigits = ltrim(ltrim($whole, '-'), '0');

        return $sign . ($wholeDigits === '' ? '0' : $wholeDigits) . $fraction;
    }
}
