<?php

namespace GlpiPlugin\Digisac\Tests;

use GlpiPlugin\Digisac\Webhook\RateLimitStore;
use GlpiPlugin\Digisac\Webhook\RateLimiter;
use PHPUnit\Framework\TestCase;

class InMemoryRateLimitStore implements RateLimitStore
{
    private array $counts = [];

    public function increment(string $key, int $ttlSeconds): int
    {
        $this->counts[$key] = ($this->counts[$key] ?? 0) + 1;

        return $this->counts[$key];
    }
}

class RateLimiterTest extends TestCase
{
    public function testAllowsUpToMaxRequests(): void
    {
        $limiter = new RateLimiter(new InMemoryRateLimitStore(), 3, 60);

        $this->assertTrue($limiter->allow('1.2.3.4'));
        $this->assertTrue($limiter->allow('1.2.3.4'));
        $this->assertTrue($limiter->allow('1.2.3.4'));
    }

    public function testRejectsBeyondMaxRequests(): void
    {
        $limiter = new RateLimiter(new InMemoryRateLimitStore(), 2, 60);

        $this->assertTrue($limiter->allow('1.2.3.4'));
        $this->assertTrue($limiter->allow('1.2.3.4'));
        $this->assertFalse($limiter->allow('1.2.3.4'));
    }

    public function testTracksKeysIndependently(): void
    {
        $limiter = new RateLimiter(new InMemoryRateLimitStore(), 1, 60);

        $this->assertTrue($limiter->allow('1.2.3.4'));
        $this->assertTrue($limiter->allow('5.6.7.8'));
        $this->assertFalse($limiter->allow('1.2.3.4'));
    }
}
