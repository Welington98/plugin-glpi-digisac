<?php

namespace GlpiPlugin\Digisac\Util;

/**
 * Pure phone number normalization helper (no GLPI dependency, unit-testable).
 */
class PhoneNumber
{
    /**
     * Normalize a phone number to E.164-ish digits-only form, defaulting to
     * the Brazilian country code (55) when none is present.
     *
     * @param string $number     Raw phone number (may contain spaces, dashes,
     *                           parentheses, a leading "+", etc.)
     * @param string $defaultCountryCode Country code to prefix when the
     *                                   number doesn't already start with one
     *
     * @return string|null Digits-only number prefixed by country code, or
     *                      null if the input has no usable digits.
     */
    public static function normalize(string $number, string $defaultCountryCode = '55'): ?string
    {
        $digits = preg_replace('/\D+/', '', $number);

        if ($digits === '' || $digits === null) {
            return null;
        }

        // Already has a country code (assume any number longer than a
        // national Brazilian number with area code is already prefixed).
        if (strlen($digits) > 11 && str_starts_with($digits, $defaultCountryCode)) {
            return $digits;
        }

        if (strlen($digits) <= 11) {
            return $defaultCountryCode . $digits;
        }

        return $digits;
    }

    /**
     * Compare two phone numbers after normalization.
     */
    public static function equals(string $a, string $b, string $defaultCountryCode = '55'): bool
    {
        $normalizedA = self::normalize($a, $defaultCountryCode);
        $normalizedB = self::normalize($b, $defaultCountryCode);

        return $normalizedA !== null && $normalizedA === $normalizedB;
    }
}
