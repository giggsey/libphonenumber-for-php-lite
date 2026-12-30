<?php

declare(strict_types=1);

namespace libphonenumber\Tests\Issues;

use libphonenumber\NumberParseException;
use libphonenumber\PhoneNumberUtil;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Some regular expressions are built once in each process, by the first call that needs them. This
 * test builds them again, so that it checks the result whatever ran before.
 */
class PatternsBuiltOnceTest extends TestCase
{
    private PhoneNumberUtil $phoneUtil;

    protected function setUp(): void
    {
        PhoneNumberUtil::resetInstance();
        $this->phoneUtil = PhoneNumberUtil::getInstance();
    }

    public function testPhoneContextPatterns(): void
    {
        (new ReflectionMethod(PhoneNumberUtil::class, 'initRFC3966Patterns'))->invoke(null);

        $valid = [
            'example.com', 'EXAMPLE.COM', 'a', 'a.', 'a1', 'a-b', 'a--b', 'a1-b2-3c', 'a.b.c', '1.a',
            '1-2.a', '1a--2b.c3-d4.', '+1', '+1-650', '+(1).650-', '+-1', '+١٢',
        ];
        foreach ($valid as $context) {
            self::assertTrue($this->isPhoneContextValid($context), $context);
        }

        $invalid = [
            '1', '64', 'a.1', 'a.1b', '-a', 'a-', '-a.b', 'a-.b', 'a.-b', '.a', 'a..b', 'a.b..', 'a_b',
            'a b', 'a.b_', '+', '+-', '+a', '+1a', '1+2', '+1 2', '++1',
        ];
        foreach ($invalid as $context) {
            self::assertFalse($this->isPhoneContextValid($context), $context);
        }
    }

    private function isPhoneContextValid(string $context): bool
    {
        try {
            $this->phoneUtil->parse('tel:6502530000;phone-context=' . $context, 'US');
        } catch (NumberParseException $e) {
            // A calling code that does not exist is a different error
            return $e->getErrorType() !== NumberParseException::NOT_A_NUMBER;
        }

        return true;
    }
}
