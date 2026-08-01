<?php

namespace GlpiPlugin\Digisac\Tests;

use GlpiPlugin\Digisac\Webhook\PayloadValidator;
use PHPUnit\Framework\TestCase;

class PayloadValidatorTest extends TestCase
{
    public function testValidBearerToken(): void
    {
        $validator = new PayloadValidator('s3cr3t');
        $this->assertTrue($validator->isValid('s3cr3t', null, null));
    }

    public function testValidCustomHeaderToken(): void
    {
        $validator = new PayloadValidator('s3cr3t');
        $this->assertTrue($validator->isValid(null, 's3cr3t', null));
    }

    public function testValidQueryToken(): void
    {
        $validator = new PayloadValidator('s3cr3t');
        $this->assertTrue($validator->isValid(null, null, 's3cr3t'));
    }

    public function testRejectsWrongToken(): void
    {
        $validator = new PayloadValidator('s3cr3t');
        $this->assertFalse($validator->isValid('wrong', null, null));
    }

    public function testRejectsWhenNoTokenProvided(): void
    {
        $validator = new PayloadValidator('s3cr3t');
        $this->assertFalse($validator->isValid(null, null, null));
    }

    public function testRejectsWhenExpectedSecretIsEmpty(): void
    {
        $validator = new PayloadValidator('');
        $this->assertFalse($validator->isValid('anything', null, null));
    }
}
