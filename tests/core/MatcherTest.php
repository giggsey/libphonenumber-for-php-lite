<?php

declare(strict_types=1);

namespace libphonenumber\Tests\core;

use libphonenumber\Matcher;
use libphonenumber\MatcherAPIInterface;
use libphonenumber\PhoneNumberDesc;
use libphonenumber\RegexBasedMatcher;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionProperty;

class MatcherTest extends TestCase
{
    public function testRegexBasedMatcher(): void
    {
        $this->checkMatcherBehavesAsExpected(new RegexBasedMatcher());
    }

    /**
     * @return array<string,array{string,string,bool,bool,bool}> A pattern and a subject, and whether
     *                                                           matches(), lookingAt() and find() succeed
     */
    public static function searches(): array
    {
        // A Matcher takes the subject through mb_substr(). Since PHP 8.3 that replaces the malformed
        // parts of a string with "?". Before, they stay, and then no pattern matches.
        $cleaned = PHP_VERSION_ID >= 80300;

        return [
            'the whole subject' => ['\\d+', '123', true, true, true],
            'the start' => ['\\d+', '123a', false, true, true],
            'the end' => ['\\d+', 'a123', false, false, true],
            'nowhere' => ['\\d+', 'abc', false, false, false],
            'the second alternative' => ['1|12', '12', true, true, true],
            'the end with the second alternative' => ['1|2', '32', false, false, true],
            'upper and lower case' => ['EXT', 'ext', true, true, true],
            'a slash' => ['1/2', '1/2', true, true, true],
            'other digits' => ['\\p{Nd}+', '١٢', true, true, true],
            'malformed, the whole subject' => ['\\?\\d+', "\xFF12", $cleaned, $cleaned, $cleaned],
            'malformed, the start' => ['\\?\\d', "\xFF12", false, $cleaned, $cleaned],
            'malformed, the end' => ['\\d+', "\xFF12", false, false, $cleaned],
            'malformed, nowhere' => ['[a-z]', "\xFF12", false, false, false],
        ];
    }

    /**
     * The static methods give the same answer as the methods of a Matcher.
     */
    #[DataProvider('searches')]
    public function testSearchingWithAndWithoutAMatcher(string $pattern, string $subject, bool $matches, bool $lookingAt, bool $find): void
    {
        self::assertSame($matches, (new Matcher($pattern, $subject))->matches());
        self::assertSame($matches, Matcher::isMatch($pattern, $subject));

        self::assertSame($lookingAt, (new Matcher($pattern, $subject))->lookingAt());
        self::assertSame($lookingAt, Matcher::isLookingAt($pattern, $subject));
        self::assertSame($lookingAt, Matcher::createIfLookingAt($pattern, $subject) !== null);

        self::assertSame($find, (new Matcher($pattern, $subject))->find());
        self::assertSame($find, Matcher::isFound($pattern, $subject));
    }

    public function testMatcherMadeForAMatchHasItsGroups(): void
    {
        // Malformed UTF-8 only matches since PHP 8.3, see searches().
        foreach (PHP_VERSION_ID >= 80300 ? ['12é34', "12\xFF34"] : ['12é34'] as $subject) {
            $matcher = Matcher::createIfLookingAt('(\\d)(\\d)', $subject);

            self::assertNotNull($matcher);
            self::assertSame(2, $matcher->groupCount());
            self::assertSame(['12', '1', '2'], [$matcher->group(), $matcher->group(1), $matcher->group(2)]);
            self::assertSame([0, 2], [$matcher->start(), $matcher->end()]);
            self::assertSame([1, 2], [$matcher->start(2), $matcher->end(2)]);
            self::assertTrue($matcher->find(3));
            self::assertSame([3, 5], [$matcher->start(), $matcher->end()]);
        }
    }

    public function testReplace(): void
    {
        self::assertSame('2143', Matcher::replaceAllIn('(\\d)(\\d)', '1234', '$2$1'));
        self::assertSame('2143', (new Matcher('(\\d)(\\d)', '1234'))->replaceAll('$2$1'));
        self::assertSame('2134', (new Matcher('(\\d)(\\d)', '1234'))->replaceFirst('$2$1'));
        self::assertSame('1-2-3', Matcher::replaceAllIn('/', '1/2/3', '-'));
        self::assertSame('1-2/3', (new Matcher('/', '1/2/3'))->replaceFirst('-'));
        // Unlike a search, this ignores white space in the pattern, and upper and lower case differ.
        self::assertSame('-A', Matcher::replaceAllIn(' a ', 'aA', '-'));
    }

    /**
     * Making a regular expression takes longer than most searches, so the static methods and the
     * methods of a Matcher use the ones that are kept.
     */
    public function testUsesTheRegularExpressionsThatAreKept(): void
    {
        $kept = new ReflectionProperty(Matcher::class, 'regexCache');
        $before = $kept->getValue();

        try {
            $kept->setValue(null, ['matches' => ['a' => '/^b$/'], 'lookingAt' => ['a' => '/^b/'], 'find' => ['a' => '/b/'], 'replace' => ['a' => '/b/']]);

            self::assertTrue(Matcher::isMatch('a', 'b'));
            self::assertTrue((new Matcher('a', 'b'))->matches());
            self::assertTrue(Matcher::isLookingAt('a', 'bc'));
            self::assertNotNull(Matcher::createIfLookingAt('a', 'bc'));
            self::assertTrue(Matcher::isFound('a', 'cb'));
            self::assertSame('cc', Matcher::replaceAllIn('a', 'cb', 'c'));
            self::assertSame('cc', (new Matcher('a', 'cb'))->replaceFirst('c'));
        } finally {
            $kept->setValue(null, $before);
        }
    }

    /**
     * A process that makes its own patterns must not keep more and more of them.
     */
    public function testKeepsALimitedNumberOfPatterns(): void
    {
        $limit = (new ReflectionClass(Matcher::class))->getConstant('MAX_CACHED_REGEXES');
        self::assertIsInt($limit);
        $kept = new ReflectionProperty(Matcher::class, 'regexCache');
        $before = $kept->getValue();

        try {
            $kept->setValue(null, ['matches' => array_fill(0, $limit - 1, ''), 'find' => ['a' => '/(?:a)/ui']]);

            self::assertTrue(Matcher::isMatch('b', 'b'));
            self::assertCount($limit, $kept->getValue()['matches']);

            self::assertTrue(Matcher::isMatch('c', 'c'));
            // Only the ones of that kind of search go.
            self::assertSame(['c'], array_keys($kept->getValue()['matches']));
            self::assertSame(['a'], array_keys($kept->getValue()['find']));
        } finally {
            $kept->setValue(null, $before);
        }
    }

    private function checkMatcherBehavesAsExpected(MatcherAPIInterface $matcher): void
    {
        $desc = $this->createDesc('');

        // Test if there is no matcher data.
        $this->assertInvalid($matcher, '1', $desc);

        $desc = $this->createDesc('9\\d{2}');
        $this->assertInvalid($matcher, '91', $desc);
        $this->assertInvalid($matcher, '81', $desc);
        $this->assertMatched($matcher, '911', $desc);
        $this->assertInvalid($matcher, '811', $desc);
        $this->assertTooLong($matcher, '9111', $desc);
        $this->assertInvalid($matcher, '8111', $desc);

        $desc = $this->createDesc('\\d{1,2}');
        $this->assertMatched($matcher, '2', $desc);
        $this->assertMatched($matcher, '20', $desc);

        $desc = $this->createDesc('20?');
        $this->assertMatched($matcher, '2', $desc);
        $this->assertMatched($matcher, '20', $desc);

        $desc = $this->createDesc('2|20');
        $this->assertMatched($matcher, '2', $desc);
        // Subtle case where lookingAt() and matches() result in different ends().
        $this->assertMatched($matcher, '20', $desc);
    }

    /**
     * Helper method to set national number fields in the PhoneNumberDesc proto. Empty fields won't be
     * set.
     */
    private function createDesc(string $nationalNumberPattern): PhoneNumberDesc
    {
        $desc = new PhoneNumberDesc();
        if ($nationalNumberPattern !== '') {
            $desc->setNationalNumberPattern($nationalNumberPattern);
        }

        return $desc;
    }

    private function assertMatched(MatcherAPIInterface $matcher, string $number, PhoneNumberDesc $desc): void
    {
        self::assertTrue($matcher->matchNationalNumber($number, $desc, false), "{$number} should have matched {$this->descToString($desc)}");
        self::assertTrue($matcher->matchNationalNumber($number, $desc, true), "{$number} should have matched {$this->descToString($desc)}");
    }

    private function assertInvalid(MatcherAPIInterface $matcher, string $number, PhoneNumberDesc $desc): void
    {
        self::assertFalse($matcher->matchNationalNumber($number, $desc, false), "{$number} should not have matched {$this->descToString($desc)}");
        self::assertFalse($matcher->matchNationalNumber($number, $desc, true), "{$number} should  not have matched {$this->descToString($desc)}");
    }

    private function assertTooLong(MatcherAPIInterface $matcher, string $number, PhoneNumberDesc $desc): void
    {
        self::assertFalse($matcher->matchNationalNumber($number, $desc, false), "{$number} should have been too long for {$this->descToString($desc)}");
        self::assertTrue($matcher->matchNationalNumber($number, $desc, true), "{$number} should have been too long for {$this->descToString($desc)}");
    }

    private function descToString(PhoneNumberDesc $desc): string
    {
        $string = 'pattern: ';
        if ($desc->hasNationalNumberPattern()) {
            $string .= $desc->getNationalNumberPattern();
        } else {
            $string .= 'none';
        }

        return $string;
    }
}
