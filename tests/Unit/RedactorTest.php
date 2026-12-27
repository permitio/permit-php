<?php

declare(strict_types=1);

namespace Permit\Tests\Unit;

use Permit\Internal\Redactor;
use Permit\Tests\Support\Values;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class RedactorTest extends TestCase
{
    private const string KEY = 'canary-canary-canary';

    /** @return iterable<array{string, string}> */
    public static function texts(): iterable
    {
        yield ['bad key canary-canary-canary!', 'bad key [REDACTED]!'];
        yield ['another permit_key_AbC-1_2 here', 'another [REDACTED] here'];
        yield ['Authorization: Bearer abc.def then', 'Authorization: [REDACTED] then'];
        yield ['authorization=abc then', 'authorization=[REDACTED] then'];
        yield ['Authorization: Basic dXNlcjpwYXNz then', 'Authorization: [REDACTED] then'];
        yield [
            '{"authorization": ["Basic dXNlcjpwYXNz"]}',
            '{"authorization": ["[REDACTED]"]}',
        ];
        yield ["{'authorization': 'Basic dXNlcjpwYXNz'}", "{'authorization': '[REDACTED]'}"];
        yield ['Authorization: Token abc.def then', 'Authorization: [REDACTED] then'];
        yield ['Authorization: canary-canary-canary-more then', 'Authorization: [REDACTED] then'];
        yield ['authorization=Api-Key abc then', 'authorization=[REDACTED] then'];
        yield ['the bearer token is not valid', 'the bearer [REDACTED] is not valid'];
        yield ['the token is not valid', 'the token is not valid'];
        yield ['basic access was denied', 'basic access was denied'];
        yield ['header value Bearer abc then', 'header value Bearer [REDACTED] then'];
        yield ['user alice was not found', 'user alice was not found'];
        yield ['', ''];
    }

    #[Test]
    #[DataProvider('texts')]
    public function removesCredentials(string $text, string $expected): void
    {
        $redactor = Redactor::of(self::KEY);

        self::assertSame($expected, $redactor->clean($text));
        self::assertSame($expected, $redactor->clean($expected));
    }

    /** @return iterable<string, array{string, string}> A secret, and a form of it */
    public static function forms(): iterable
    {
        yield 'as it is' => ['pass word/é"1', 'pass word/é"1'];
        yield 'in JSON' => ['pass word/é"1', 'pass word/é\"1'];
        yield 'in JSON of ASCII' => ['pass word/é"1', 'pass word/\u00e9\"1'];
        yield 'in JSON with escaped slashes' => ['pass word/é"1', 'pass word\/é\"1'];
        yield 'in JSON of ASCII with escaped slashes' => [
            'pass word/é"1',
            'pass word\/\u00e9\"1',
        ];
        yield 'in a URL' => ['pass word/é"1', 'pass%20word%2F%C3%A9%221'];
        yield 'with a line break' => ["pass\nword", "pass\nword"];
        yield 'with a line break in JSON' => ["pass\nword", 'pass\nword'];
        yield 'on one line' => ["pass\nword", 'pass word'];
        yield 'on two lines' => ['pass word', "pass\nword"];
        yield 'on two lines of another kind' => ['pass word', "pass\u{2028}word"];
        yield 'with other control characters' => ["pass\u{85}word", "pass\u{85}word"];
        yield 'with a control character in JSON' => ["pass\"\u{85}word", "pass\\\"\u{85}word"];
        yield 'only digits' => ['12345678', '12345678'];
        yield 'not valid UTF-8' => ["pass\xFFword", "pass\xFFword"];
        yield 'very short' => ['x', 'x'];
    }

    #[Test]
    #[DataProvider('forms')]
    public function removesEachFormOfASecretOfTheCall(string $secret, string $form): void
    {
        $redactor = Redactor::of(self::KEY)->with([$secret]);

        self::assertSame('a [REDACTED] b', $redactor->clean("a {$form} b"));
    }

    #[Test]
    public function removesTheLongestSecretFirst(): void
    {
        $redactor = Redactor::of(self::KEY)->with(['pass', 'password-1', 'E', 'word']);

        self::assertSame('[REDACTED] and [REDACTED]', $redactor->clean('password-1 and pass'));
    }

    #[Test]
    public function keepsTheApiKeyAndEarlierSecrets(): void
    {
        $redactor = Redactor::of(self::KEY)->with(['one'])->with(['two'])->with([]);

        self::assertSame(
            '[REDACTED] [REDACTED] [REDACTED]',
            $redactor->clean('one two ' . self::KEY),
        );
    }

    #[Test]
    public function leavesTextAloneThatLooksLikeAPlaceholderKey(): void
    {
        self::assertSame('the latest contest', Redactor::of('test')->clean('the latest contest'));
        self::assertSame('a [REDACTED] b', Redactor::of('8letters')->clean('a 8letters b'));
    }

    #[Test]
    public function ignoresABlankSecret(): void
    {
        $redactor = Redactor::of(self::KEY)->with(['', ' ', "\0", "\r\n"]);

        self::assertSame('a b', $redactor->clean('a b'));
    }

    #[Test]
    public function writesOneLine(): void
    {
        $text = "\r\na\r\nb\u{2028}c\u{2029}d\u{85}e\tf\x1B[31mg\x7Fh\n";

        self::assertSame('a  b c d e f [31mg h', Redactor::of(self::KEY)->clean($text));
    }

    #[Test]
    public function repairsTextThatIsNotUtf8(): void
    {
        $clean = Redactor::of(self::KEY)->clean("a\xC3\x28 permit_key_FAKE " . self::KEY);

        self::assertSame("a\u{FFFD}( [REDACTED] [REDACTED]", $clean);
    }

    #[Test]
    public function cutsALongText(): void
    {
        $redactor = Redactor::of(self::KEY);

        self::assertSame(str_repeat('é', 1024), $redactor->clean(str_repeat('é', 1024)));
        self::assertSame(
            str_repeat('é', 1021) . '...',
            $redactor->clean(str_repeat('é', 1025)),
        );
        self::assertSame(
            str_repeat('x', 1021) . '...',
            $redactor->clean(str_repeat('x', 60_000_000)),
        );
    }

    /** @return iterable<string, array{string}> Text around a secret, so that a cut can hit it */
    public static function longTexts(): iterable
    {
        foreach ([1000, 1015, 1024, 16_370, 16_380, 16_384] as $length) {
            yield "{$length} letters" => [str_repeat('x', $length)];
            yield "{$length} spaces" => [str_repeat(' ', $length)];
            yield "a token of {$length} letters" => ['Bearer ' . str_repeat('x', $length) . ' '];
        }
    }

    #[Test]
    #[DataProvider('longTexts')]
    public function leavesNoPartOfASecretAtACut(string $before): void
    {
        $redactor = Redactor::of(self::KEY)->with(['secret phrase']);
        foreach ([self::KEY, "secret\nphrase", 'secret%20phrase'] as $secret) {
            $clean = $redactor->clean($before . $secret . str_repeat('y', 100));

            self::assertDoesNotMatchRegularExpression('/can|sec/', $clean);
        }
    }

    #[Test]
    public function showsNoSecret(): void
    {
        $redactor = Redactor::of(Values::SECRET)->with(['another-secret']);

        foreach (Values::forms($redactor) as $form => $text) {
            self::assertStringNotContainsString(Values::SECRET, $text, $form);
            self::assertStringNotContainsString('another-secret', $text, $form);
        }
    }
}
