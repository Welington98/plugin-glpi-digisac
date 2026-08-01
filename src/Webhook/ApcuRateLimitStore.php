<?php

namespace GlpiPlugin\Digisac\Webhook;

/**
 * APCu-backed rate limit counter. If APCu isn't available in the current
 * PHP setup, this degrades to "always allow" (returns 1 every time) rather
 * than failing - a webhook endpoint should stay reachable even without a
 * cache extension, rate limiting is a best-effort defense here, not the
 * primary security control (that's the webhook secret).
 */
class ApcuRateLimitStore implements RateLimitStore
{
    public function increment(string $key, int $ttlSeconds): int
    {
        if (!function_exists('apcu_add') || !function_exists('apcu_inc') || !function_exists('apcu_exists')) {
            return 1;
        }

        if (!apcu_exists($key)) {
            apcu_add($key, 0, $ttlSeconds);
        }

        $value = apcu_inc($key);

        // apcu_inc() returns false on failure at runtime (per APCu docs),
        // even though PHPStan's bundled stub types it as plain int.
        return $value === false ? 1 : $value; // @phpstan-ignore-line
    }
}
