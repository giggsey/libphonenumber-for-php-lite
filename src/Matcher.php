<?php

declare(strict_types=1);

namespace libphonenumber;

use function count;
use function mb_strlen;
use function mb_substr;
use function preg_match;
use function preg_replace;
use function str_replace;
use function substr;

/**
 * Matcher for various regex matching
 *
 * Note that this is NOT the same as google's java PhoneNumberMatcher class.
 * This class is a minimal port of java's built-in matcher class, whereas PhoneNumberMatcher
 * is designed to recognize phone numbers embedded in any text.
 *
 * @internal
 */
class Matcher
{
    private const MAX_CACHED_REGEXES = 5000;

    /**
     * The complete regular expressions, by the type of match and the pattern.
     *
     * @var array<string,array<string,string>>
     */
    private static array $regexCache = [];

    protected string $pattern;

    protected string $subject = '';

    /**
     * @var array<int,mixed>
     */
    protected array $groups = [];

    private int $searchIndex = 0;

    public function __construct(string $pattern, string $subject)
    {
        $this->pattern = $pattern;
        $this->subject = $subject;
    }

    protected function doMatch(string $type = 'find', int $offset = 0): bool
    {
        $regex = self::regex($type, $this->pattern);

        $search = mb_substr($this->subject, $offset, null, 'UTF-8');

        $result = preg_match($regex, $search, $groups, PREG_OFFSET_CAPTURE);

        if ($result === 1) {
            // Expand $groups into $this->groups, but being multi-byte aware

            $positions = [];

            foreach ($groups as $group) {
                $positions[] = [
                    $group[0],
                    $offset + mb_strlen(substr($search, 0, $group[1]), 'UTF-8'),
                ];
            }

            $this->groups = $positions;
        }

        return ($result === 1);
    }

    /**
     * The complete regular expression for a pattern. Like RegexCache in the Java version, this keeps
     * them, because building one again takes longer than most searches.
     */
    private static function regex(string $type, string $pattern): string
    {
        return self::$regexCache[$type][$pattern] ?? self::buildRegex($type, $pattern);
    }

    private static function buildRegex(string $type, string $pattern): string
    {
        // The metadata has far fewer patterns than this. The limit is for callers that make their own.
        if (isset(self::$regexCache[$type]) && count(self::$regexCache[$type]) >= self::MAX_CACHED_REGEXES) {
            self::$regexCache[$type] = [];
        }

        $escapedPattern = str_replace('/', '\/', $pattern);

        return self::$regexCache[$type][$pattern] = match ($type) {
            'matches' => '/^(?:' . $escapedPattern . ')\z/ui',
            'lookingAt' => '/^(?:' . $escapedPattern . ')/ui',
            // A pattern that has a character of more than one byte is searched by character, as in
            // Java. Searched by bytes, each byte of such a character counts on its own inside a
            // character class, and the search can replace half of a character of the subject.
            'replace' => '/' . $escapedPattern . (preg_match('/[^\x00-\x7F]/u', $pattern) === 1 ? '/xu' : '/x'),
            default => '/(?:' . $escapedPattern . ')/ui',
        };
    }

    /**
     * The same as matches() on a new Matcher, for when only the result is needed.
     */
    public static function isMatch(string $pattern, string $subject): bool
    {
        return self::test('matches', $pattern, $subject);
    }

    /**
     * The same as lookingAt() on a new Matcher, for when only the result is needed.
     */
    public static function isLookingAt(string $pattern, string $subject): bool
    {
        return self::test('lookingAt', $pattern, $subject);
    }

    /**
     * The same as find() on a new Matcher, for when only the result is needed.
     */
    public static function isFound(string $pattern, string $subject): bool
    {
        return self::test('find', $pattern, $subject);
    }

    /**
     * A new Matcher after a successful lookingAt(), or null when the pattern does not match there.
     * Most of the time it does not, and then no Matcher is made.
     */
    public static function createIfLookingAt(string $pattern, string $subject): ?self
    {
        if (!self::isLookingAt($pattern, $subject)) {
            return null;
        }

        $matcher = new self($pattern, $subject);
        $matcher->lookingAt();

        return $matcher;
    }

    /**
     * The same as replaceAll() on a new Matcher.
     */
    public static function replaceAllIn(string $pattern, string $subject, string $replacement): string
    {
        return self::replace($pattern, $subject, $replacement, -1);
    }

    /**
     * @param int $limit The most replacements to make, or -1 for all of them
     */
    private static function replace(string $pattern, string $subject, string $replacement, int $limit): string
    {
        $result = preg_replace(self::$regexCache['replace'][$pattern] ?? self::buildRegex('replace', $pattern), $replacement, $subject, $limit);

        // The search by character fails for a subject that is not valid UTF-8. That subject can only
        // be searched by bytes.
        return $result ?? preg_replace('/' . str_replace('/', '\/', $pattern) . '/x', $replacement, $subject, $limit);
    }

    private static function test(string $type, string $pattern, string $subject): bool
    {
        $result = preg_match(self::$regexCache[$type][$pattern] ?? self::buildRegex($type, $pattern), $subject);

        // It fails when the subject is not valid UTF-8. A Matcher takes the subject through mb_substr(),
        // which cleans it since PHP 8.3.
        return $result === false ? (new self($pattern, $subject))->doMatch($type) : $result === 1;
    }

    public function matches(): bool
    {
        return $this->doMatch('matches');
    }

    public function lookingAt(): bool
    {
        return $this->doMatch('lookingAt');
    }

    public function find(?int $offset = null): bool
    {
        if ($offset === null) {
            $offset = $this->searchIndex;
        }

        // Increment search index for the next time we call this
        $this->searchIndex++;
        return $this->doMatch('find', $offset);
    }

    public function groupCount(): ?int
    {
        if ($this->groups === []) {
            return null;
        }

        return count($this->groups) - 1;
    }

    public function group(?int $group = null): ?string
    {
        if ($group === null) {
            $group = 0;
        }
        return $this->groups[$group][0] ?? null;
    }

    public function end(?int $group = null): ?int
    {
        if ($group === null) {
            $group = 0;
        }
        if (!isset($this->groups[$group])) {
            return null;
        }
        return $this->groups[$group][1] + mb_strlen($this->groups[$group][0], 'UTF-8');
    }

    public function start(?int $group = null): mixed
    {
        if ($group === null) {
            $group = 0;
        }
        if (!isset($this->groups[$group])) {
            return null;
        }

        return $this->groups[$group][1];
    }

    public function replaceFirst(string $replacement): string
    {
        return self::replace($this->pattern, $this->subject, $replacement, 1);
    }

    public function replaceAll(string $replacement): string
    {
        return self::replace($this->pattern, $this->subject, $replacement, -1);
    }

    public function reset(string $input = ''): static
    {
        $this->subject = $input;

        return $this;
    }
}
