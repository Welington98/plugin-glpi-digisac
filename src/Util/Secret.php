<?php

namespace GlpiPlugin\Digisac\Util;

use GLPIKey;

/**
 * Thin wrapper around GLPI's own secret encryption (GLPIKey), used to store
 * the Digisac API token and webhook secret encrypted at rest, the same way
 * GLPI core stores LDAP/IMAP passwords.
 */
class Secret
{
    public static function encrypt(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return $value;
        }

        return (new GLPIKey())->encrypt($value);
    }

    public static function decrypt(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return $value;
        }

        return (new GLPIKey())->decrypt($value);
    }

    /**
     * Mask a secret for safe display/logging, e.g. "Bearer ****1234".
     */
    public static function mask(?string $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        $length = strlen($value);
        if ($length <= 4) {
            return str_repeat('*', $length);
        }

        return str_repeat('*', $length - 4) . substr($value, -4);
    }
}
