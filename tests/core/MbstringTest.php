<?php

declare(strict_types=1);

namespace libphonenumber\Tests\core;

use Iterator;
use libphonenumber\PhoneNumber;
use libphonenumber\PhoneNumberFormat;
use libphonenumber\PhoneNumberMatch;
use libphonenumber\PhoneNumberUtil;
use libphonenumber\ValidationResult;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

use function mb_internal_encoding;

/**
 * The results must not depend on the internal encoding of the application.
 */
class MbstringTest extends TestCase
{
    private string $internalEncoding;

    protected function setUp(): void
    {
        PhoneNumberUtil::resetInstance();
        $this->internalEncoding = mb_internal_encoding();
    }

    protected function tearDown(): void
    {
        mb_internal_encoding($this->internalEncoding);
    }

    /**
     * @return Iterator<string, array{string}>
     */
    public static function internalEncodings(): Iterator
    {
        foreach (['UTF-8', 'EUC-JP', 'SJIS', 'BIG-5', 'ISO-8859-1', 'Windows-1252', 'UTF-16'] as $encoding) {
            yield $encoding => [$encoding];
        }
    }

    #[DataProvider('internalEncodings')]
    public function testParseDoesNotDependOnInternalEncoding(string $encoding): void
    {
        mb_internal_encoding($encoding);
        $phoneUtil = PhoneNumberUtil::getInstance();

        $arabic = $phoneUtil->parse('+٤٤ ٢٠ ٧٩٤٦ ٠٠٠٠', 'GB');
        self::assertSame('+442079460000', $phoneUtil->format($arabic, PhoneNumberFormat::E164));

        $fullWidth = $phoneUtil->parse('＋３９　０２　１２３４　５６７８', 'IT');
        self::assertSame('+390212345678', $phoneUtil->format($fullWidth, PhoneNumberFormat::E164));

        $extension = $phoneUtil->parse('٠٢٠ ٧٩٤٦ ٠٠٠٠ доб. ٥٥', 'GB');
        self::assertSame('٥٥', $extension->getExtension());
        self::assertSame('020 7946 0000', $phoneUtil->format($extension->clearExtension(), PhoneNumberFormat::NATIONAL));
    }

    #[DataProvider('internalEncodings')]
    public function testEndOfAMatchDoesNotDependOnInternalEncoding(string $encoding): void
    {
        mb_internal_encoding($encoding);
        $match = new PhoneNumberMatch(10, '０２０ ７９４６ ００００', new PhoneNumber());

        self::assertSame(23, $match->end());
    }

    public function testLengthOfANationalNumberWithWideDigits(): void
    {
        $number = (new PhoneNumber())->setCountryCode(44)->setNationalNumber('２０７９４６００００');

        self::assertSame(ValidationResult::IS_POSSIBLE, PhoneNumberUtil::getInstance()->isPossibleNumberWithReason($number));
        self::assertSame(ValidationResult::IS_POSSIBLE, PhoneNumberUtilWithoutShortcuts::getInstance()->isPossibleNumberWithReason($number));
    }
}
