<?php

namespace GlpiPlugin\Digisac\Tests;

use GlpiPlugin\Digisac\Util\PhoneNumber;
use PHPUnit\Framework\TestCase;

class PhoneNumberTest extends TestCase
{
    public function testNormalizeAddsDefaultCountryCode(): void
    {
        $this->assertSame('5511987654321', PhoneNumber::normalize('(11) 98765-4321'));
    }

    public function testNormalizeKeepsExistingCountryCode(): void
    {
        $this->assertSame('5511987654321', PhoneNumber::normalize('+55 11 98765-4321'));
    }

    public function testNormalizeReturnsNullForEmptyInput(): void
    {
        $this->assertNull(PhoneNumber::normalize('   '));
    }

    public function testEqualsComparesNormalizedForms(): void
    {
        $this->assertTrue(PhoneNumber::equals('(11) 98765-4321', '+5511987654321'));
        $this->assertFalse(PhoneNumber::equals('(11) 98765-4321', '(11) 91234-5678'));
    }
}
