<?php

namespace GlpiPlugin\Digisac\Webhook;

/**
 * Validates that an incoming webhook request carries the secret configured
 * for this plugin. Pure logic (no GLPI/DB dependency), unit-testable.
 *
 * The exact mechanism Digisac uses to sign/authenticate webhook calls isn't
 * confirmed (its public docs don't detail it), so this accepts the secret
 * from any of the common candidate locations: a Bearer token, a custom
 * header, or a query string parameter. Whichever the real integration uses,
 * one of these will match.
 */
class PayloadValidator
{
    public function __construct(private string $expectedSecret)
    {
    }

    public function isValid(?string $bearerToken, ?string $customHeaderToken, ?string $queryToken): bool
    {
        if ($this->expectedSecret === '') {
            return false;
        }

        foreach ([$bearerToken, $customHeaderToken, $queryToken] as $candidate) {
            if ($candidate !== null && $candidate !== '' && hash_equals($this->expectedSecret, $candidate)) {
                return true;
            }
        }

        return false;
    }
}
