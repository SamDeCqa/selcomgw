<?php

declare(strict_types=1);

namespace Optinet\SelcomPgw\Data;

use Optinet\SelcomPgw\Support\PhoneNormalizer;

/**
 * Immutable buyer and billing details required by Selcom checkout endpoints.
 *
 * Automatically normalizes Tanzanian phone numbers (e.g. "0712345678" -> "255712345678")
 * and derives first/last names from `name` when they are not provided explicitly.
 */
readonly class BuyerData
{
    public function __construct(
        public string $name,
        public string $email,
        public string $phone,
        public ?string $firstName = null,
        public ?string $lastName = null,
        public string $address1 = 'Dar es Salaam',
        public string $city = 'Dar es Salaam',
        public string $stateOrRegion = 'Dar es Salaam',
        public string $postcodeOrPobox = '14113',
        public string $country = 'TZ',
    ) {}

    /**
     * Returns the buyer's phone number formatted as digits-only MSISDN (e.g. "255712345678").
     */
    public function normalizedPhone(): string
    {
        return PhoneNormalizer::normalize($this->phone);
    }

    /**
     * Resolves the billing first name, falling back to the first word of `$name`.
     */
    public function resolvedFirstName(): string
    {
        if ($this->firstName !== null && trim($this->firstName) !== '') {
            return trim($this->firstName);
        }

        $parts = preg_split('/\s+/', trim($this->name), 2);

        return ($parts !== false && isset($parts[0]) && $parts[0] !== '')
            ? $parts[0]
            : $this->name;
    }

    /**
     * Resolves the billing last name, falling back to the remainder of `$name`.
     */
    public function resolvedLastName(): string
    {
        if ($this->lastName !== null && trim($this->lastName) !== '') {
            return trim($this->lastName);
        }

        $parts = preg_split('/\s+/', trim($this->name), 2);

        if ($parts !== false && isset($parts[1]) && $parts[1] !== '') {
            return $parts[1];
        }

        return $this->resolvedFirstName();
    }
}
