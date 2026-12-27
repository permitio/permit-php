<?php

declare(strict_types=1);

namespace Permit\Tests\Unit\Json;

use Permit\Internal\Json\Decode;
use Permit\Internal\Json\InvalidReply;
use Permit\Tests\Support\Values;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class DecodeTest extends TestCase
{
    /** @return iterable<string, array{string, mixed}> */
    public static function values(): iterable
    {
        yield 'the largest integer of 64 bits' => ['9223372036854775807', PHP_INT_MAX];
        yield 'the smallest integer of 64 bits' => ['-9223372036854775808', PHP_INT_MIN];
        yield 'one more' => ['9223372036854775808', '9223372036854775808'];
        yield 'one less' => ['-9223372036854775809', '-9223372036854775809'];
        yield '30 digits' => [str_repeat('9', 30), str_repeat('9', 30)];
        yield 'a number with a zero fraction' => ['1.0', 1.0];
        yield 'a number with an exponent' => ['1e2', 100.0];
        yield 'true' => ['true', true];
        yield 'null' => ['null', null];
        yield 'an empty list' => ['[]', []];
        yield 'spaces around it' => [" [1]\r\n", [1]];
    }

    #[Test]
    #[DataProvider('values')]
    public function readsAValueExactly(string $json, mixed $value): void
    {
        self::assertSame($value, Decode::body($json));
    }

    #[Test]
    public function readsAnObjectAsAnObject(): void
    {
        self::assertEquals((object) ['a' => new \stdClass()], Decode::body('{"a":{}}'));
    }

    /** @return iterable<string, array{string}> */
    public static function brokenBodies(): iterable
    {
        yield 'a word' => ['x'];
        yield 'HTML' => ['<html></html>'];
        yield 'an object that is cut' => ['{"a":1'];
        yield 'text behind the value' => ['{"a":1}x'];
        yield 'two values' => ['{"a":1}{"a":1}'];
        yield 'true in another case' => ['{"a":TRUE}'];
        yield 'NaN' => ['NaN'];
        yield 'a comma at the end' => ['{"a":1,}'];
        yield 'single quotes' => ["{'a':1}"];
        yield 'a comment' => ['/* */{}'];
        yield 'a byte order mark' => ["\xEF\xBB\xBF{}"];
        yield 'invalid UTF-8' => ["{\"a\":\"\xC3\x28\"}"];
        yield 'a surrogate as UTF-8' => ["{\"a\":\"\xED\xA0\x80\"}"];
        yield 'half of an escaped pair' => ['{"a":"\ud800"}'];
        yield 'a name that starts with NUL' => ['{"\u0000a":1}'];
        yield 'too many levels' => [str_repeat('[', 513) . str_repeat(']', 513)];
        yield 'only a space' => [' '];
    }

    #[Test]
    #[DataProvider('brokenBodies')]
    public function refusesABodyThatIsNotOneJsonValue(string $json): void
    {
        $this->expectExceptionObject(new InvalidReply(
            'the body is not valid JSON, or has more than 512 levels',
        ));

        Decode::body($json);
    }

    #[Test]
    public function refusesAnEmptyBody(): void
    {
        $this->expectExceptionObject(new InvalidReply('the body is empty'));

        Decode::body('');
    }

    #[Test]
    public function refusesANameThatIsThereTwice(): void
    {
        $this->expectExceptionObject(new InvalidReply('an object in the body has a name twice'));

        Decode::body('{"allow":false,"allow":true}');
    }

    #[Test]
    public function keepsTheBodyOutOfTheException(): void
    {
        $shown = Values::trace(static fn(): mixed => Decode::body('{"a":"' . Values::SECRET));

        self::assertStringNotContainsString(Values::SECRET, $shown);
        self::assertStringNotContainsString(\JsonException::class, $shown);
    }
}
