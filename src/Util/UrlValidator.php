<?php

namespace GlpiPlugin\Digisac\Util;

/**
 * Guards against the Digisac API base URL being pointed at an internal
 * network target (SSRF): only public, HTTPS hosts are accepted.
 */
class UrlValidator
{
    /**
     * Pure check: is this IP address publicly routable (not private,
     * loopback, link-local, or otherwise reserved)?
     */
    public static function isPubliclyRoutableIp(string $ip): bool
    {
        return (bool) filter_var(
            $ip,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
        );
    }

    /**
     * Resolves the URL's host and validates the whole thing is a safe,
     * public HTTPS endpoint. Not pure (does a DNS lookup).
     */
    public static function isSafeHttpsUrl(string $url): bool
    {
        $parts = parse_url($url);
        if ($parts === false || ($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])) {
            return false;
        }

        $host = $parts['host'];

        // A bare IP in the URL: validate it directly.
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return self::isPubliclyRoutableIp($host);
        }

        $resolved = gethostbyname($host);
        if ($resolved === $host) {
            // gethostbyname() returns the input unchanged when it fails
            // to resolve - treat that as invalid rather than risk a
            // false positive.
            return false;
        }

        return self::isPubliclyRoutableIp($resolved);
    }
}
