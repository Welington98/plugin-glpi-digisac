<?php

namespace GlpiPlugin\Digisac\Tests;

use GlpiPlugin\Digisac\Util\UrlValidator;
use PHPUnit\Framework\TestCase;

class UrlValidatorTest extends TestCase
{
    public function testRejectsPrivateIp(): void
    {
        $this->assertFalse(UrlValidator::isPubliclyRoutableIp('192.168.1.10'));
        $this->assertFalse(UrlValidator::isPubliclyRoutableIp('10.0.0.5'));
        $this->assertFalse(UrlValidator::isPubliclyRoutableIp('127.0.0.1'));
        $this->assertFalse(UrlValidator::isPubliclyRoutableIp('169.254.1.1'));
    }

    public function testAcceptsPublicIp(): void
    {
        $this->assertTrue(UrlValidator::isPubliclyRoutableIp('8.8.8.8'));
    }

    public function testRejectsNonHttpsScheme(): void
    {
        $this->assertFalse(UrlValidator::isSafeHttpsUrl('http://example.com'));
    }

    public function testRejectsUrlWithoutHost(): void
    {
        $this->assertFalse(UrlValidator::isSafeHttpsUrl('https://'));
    }

    public function testRejectsHttpsUrlWithPrivateIpHost(): void
    {
        $this->assertFalse(UrlValidator::isSafeHttpsUrl('https://192.168.0.1/api'));
    }

    public function testRejectsHttpsUrlWithLoopbackIpHost(): void
    {
        $this->assertFalse(UrlValidator::isSafeHttpsUrl('https://127.0.0.1/api'));
    }
}
