<?php

declare(strict_types=1);

namespace Permit\Tests\Unit\Json;

use Permit\Internal\Json\Decode;
use Permit\Internal\Json\InvalidReply;
use Permit\Internal\Json\Read;
use Permit\Internal\Json\Write;
use Permit\Tests\Support\Values;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ReadTest extends TestCase
{
    /** @return iterable<string, array{\Closure(mixed, string): mixed, string, mixed}> */
    public static function values(): iterable
    {
        yield 'a text' => [Read::string(...), '"a"', 'a'];
        yield 'an empty text' => [Read::string(...), '""', ''];
        yield 'an integer' => [Read::integer(...), '-3', -3];
        yield 'true' => [Read::boolean(...), 'true', true];
        yield 'false' => [Read::boolean(...), 'false', false];
        yield 'a list' => [Read::listOf(Read::integer(...)), '[1,2]', [1, 2]];
        yield 'an empty list' => [Read::listOf(Read::integer(...)), '[]', []];
        yield 'a map' => [
            Read::mapOf(Read::integer(...)),
            '{"a":1,"12":2,"":3}',
            ['a' => 1, 12 => 2, '' => 3],
        ];
        yield 'one text as a list' => [Read::texts(...), '"a"', ['a']];
        yield 'a list of texts' => [Read::texts(...), '["a","b"]', ['a', 'b']];
        yield 'an object of any content' => [
            Read::object(...),
            '{"a":{"b":[1,{"c":null}]},"big":18446744073709551616}',
            ['a' => ['b' => [1, ['c' => null]]], 'big' => '18446744073709551616'],
        ];
        yield 'null as any value' => [Read::any(...), 'null', null];
    }

    /** @param \Closure(mixed, string): mixed $read */
    #[Test]
    #[DataProvider('values')]
    public function returnsTheValue(\Closure $read, string $json, mixed $value): void
    {
        self::assertSame($value, $read(Decode::body($json), 'reply'));
    }

    /** @return iterable<string, array{\Closure(mixed, string): mixed, list<string>, string}> */
    public static function otherTypes(): iterable
    {
        yield 'a text' => [
            Read::string(...),
            ['1', 'true', 'null', '[]', '{}'],
            'reply is not a text',
        ];
        yield 'an integer' => [
            Read::integer(...),
            ['"1"', '1.0', '1e3', '9223372036854775808', 'true', 'null'],
            'reply is not an integer of 64 bits',
        ];
        yield 'true or false' => [
            Read::boolean(...),
            ['1', '0', '"true"', '""', 'null', '[]', '{}'],
            'reply is not true or false',
        ];
        yield 'a list' => [
            Read::listOf(Read::any(...)),
            ['{"0":1}', '{}', '"a"', 'null'],
            'reply is not a list',
        ];
        yield 'a map' => [
            Read::mapOf(Read::any(...)),
            ['[]', '["a"]', '"a"', 'null'],
            'reply is not an object',
        ];
        yield 'an object' => [Read::object(...), ['[]', '1', 'null'], 'reply is not an object'];
        yield 'fields' => [Read::fields(...), ['[]', '"a"', 'null'], 'reply is not an object'];
        yield 'texts' => [Read::texts(...), ['1', '{}', 'null'], 'reply is not a list'];
        yield 'a secret' => [Read::secret(...), ['1', 'null', '{}'], 'reply is not a text'];
    }

    /**
     * @param \Closure(mixed, string): mixed $read
     * @param list<string> $jsons
     */
    #[Test]
    #[DataProvider('otherTypes')]
    public function refusesAnyOtherType(\Closure $read, array $jsons, string $message): void
    {
        foreach ($jsons as $json) {
            try {
                $read(Decode::body($json), 'reply');
                self::fail("{$json} was read.");
            } catch (InvalidReply $e) {
                self::assertSame($message, $e->getMessage(), $json);
            }
        }
    }

    /** @return iterable<string, array{string, string}> */
    public static function times(): iterable
    {
        yield 'UTC' => ['2026-01-02T03:04:05Z', '2026-01-02T03:04:05.000000+00:00'];
        yield 'an offset' => ['2026-01-02T03:04:05+02:30', '2026-01-02T03:04:05.000000+02:30'];
        yield 'no zone' => ['2026-01-02T03:04:05', '2026-01-02T03:04:05.000000+00:00'];
        yield 'a fraction' => ['2026-01-02T03:04:05.123456', '2026-01-02T03:04:05.123456+00:00'];
        yield 'one digit' => ['2026-01-02T03:04:05.5Z', '2026-01-02T03:04:05.500000+00:00'];
        yield 'nanoseconds' => [
            '2026-01-02T03:04:05.123456789Z',
            '2026-01-02T03:04:05.123456+00:00',
        ];
        yield 'small letters' => ['2026-01-02t03:04:05z', '2026-01-02T03:04:05.000000+00:00'];
        yield 'the 29th of February' => [
            '2028-02-29T00:00:00Z',
            '2028-02-29T00:00:00.000000+00:00',
        ];
    }

    #[Test]
    #[DataProvider('times')]
    public function readsATime(string $text, string $time): void
    {
        $zone = date_default_timezone_get();
        date_default_timezone_set('Asia/Tokyo');
        try {
            $read = Read::time($text, 'reply');
        } finally {
            date_default_timezone_set($zone);
        }

        self::assertSame($time, $read->format('Y-m-d\TH:i:s.uP'));
    }

    /** @return iterable<string, array{mixed}> */
    public static function noTimes(): iterable
    {
        yield 'a word' => ['now'];
        yield 'nothing' => [''];
        yield 'a date' => ['2026-01-02'];
        yield 'a number' => [1767323045];
        yield 'a day that does not exist' => ['2026-02-30T00:00:00Z'];
        yield 'a month that does not exist' => ['2026-13-02T00:00:00Z'];
        yield 'an hour that does not exist' => ['2026-01-02T24:00:00Z'];
        yield 'a second that does not exist' => ['2026-01-02T23:59:60Z'];
        yield 'an offset that does not exist' => ['2026-01-02T03:04:05+99:99'];
        yield 'digits without a point' => ['2026-01-02T03:04:05123Z'];
        yield 'a line break at the end' => ["2026-01-02T03:04:05Z\n"];
        yield 'more text' => ['2026-01-02T03:04:05Z tomorrow'];
    }

    #[Test]
    #[DataProvider('noTimes')]
    public function refusesATimeThatDoesNotExist(mixed $value): void
    {
        $this->expectExceptionObject(new InvalidReply('reply is not a time'));

        Read::time($value, 'reply');
    }

    /** @return iterable<string, array{string}> */
    public static function contents(): iterable
    {
        yield 'an empty object' => ['{"a":{}}'];
        yield 'an empty list' => ['{"a":[]}'];
        yield 'an object that looks like a list' => ['{"a":{"0":"x","1":{"0":{}}}}'];
        yield 'a number as the name' => ['{"12":{"7":"x"}}'];
        yield 'numbers' => ['{"a":[1,1.0,0.1,-9223372036854775808]}'];
        yield 'an empty name' => ['{"":{"":null}}'];
    }

    #[Test]
    #[DataProvider('contents')]
    public function readsAttributesSoThatTheyCanBeWrittenBack(string $json): void
    {
        $attributes = Read::object(Decode::body($json), 'reply');

        self::assertSame($json, Write::encode($attributes, 'attributes'));
    }

    #[Test]
    public function namesThePlaceAndHidesTheNamesOfTheData(): void
    {
        $read = Read::mapOf(Read::listOf(Read::string(...)));

        $this->expectExceptionObject(new InvalidReply('reply.*[1] is not a text'));

        $read(Decode::body('{"alice@example.com":["a",1]}'), 'reply');
    }

    #[Test]
    public function cutsALongPlace(): void
    {
        $this->expectExceptionObject(new InvalidReply(
            str_repeat('a', 197) . '... is not a text',
        ));

        Read::string(1, str_repeat('a', 201));
    }

    #[Test]
    public function readsASecret(): void
    {
        self::assertSame('s3cret', Read::secret('s3cret', 'reply')->reveal());
    }

    #[Test]
    public function readsAPage(): void
    {
        $read = Read::page(Read::string(...));

        self::assertSame(
            ['items' => ['a'], 'totalCount' => 3, 'pageCount' => 2],
            $read(Decode::body('{"data":["a"],"total_count":3,"page_count":2}'), 'reply'),
        );
    }

    /** @return iterable<string, array{string}> */
    public static function pagesWithoutCounts(): iterable
    {
        yield 'a list' => ['["a","b"]'];
        yield 'only data' => ['{"data":["a","b"]}'];
        yield 'counts that are null' => [
            '{"data":["a","b"],"total_count":null,"page_count":null,"other":1}',
        ];
    }

    #[Test]
    #[DataProvider('pagesWithoutCounts')]
    public function readsAPageWithoutCounts(string $json): void
    {
        $body = Decode::body($json);

        self::assertSame(
            ['items' => ['a', 'b'], 'totalCount' => null, 'pageCount' => null],
            Read::page(Read::string(...))($body, 'reply'),
        );
        self::assertSame(['a', 'b'], Read::items(Read::string(...))($body, 'reply'));
    }

    /** @return iterable<string, array{string, string}> */
    public static function brokenPages(): iterable
    {
        yield 'no data' => ['{"total_count":1}', 'reply.data is missing'];
        yield 'data that is null' => ['{"data":null}', 'reply.data is null'];
        yield 'data that is no list' => ['{"data":{}}', 'reply.data is not a list'];
        yield 'an item of another type' => ['{"data":["a",1]}', 'reply.data[1] is not a text'];
        yield 'an item of a plain list' => ['["a",1]', 'reply[1] is not a text'];
        yield 'a text' => ['"a"', 'reply is not a list or a page'];
        yield 'a count that is a text' => [
            '{"data":[],"total_count":"1"}',
            'reply.total_count is not an integer of 64 bits',
        ];
    }

    #[Test]
    #[DataProvider('brokenPages')]
    public function refusesABrokenPage(string $json, string $message): void
    {
        $this->expectExceptionObject(new InvalidReply($message));

        Read::page(Read::string(...))(Decode::body($json), 'reply');
    }

    #[Test]
    public function keepsASecretOutOfTheTrace(): void
    {
        $reply = Decode::body('{"data":[{"a":{"secret":"' . Values::SECRET . '"},"b":1}]}');
        $broken = Read::items(Read::mapOf(Read::mapOf(Read::string(...))));
        $traces = [
            Values::trace(static fn(): mixed => Read::secret([Values::SECRET], 'reply')),
            Values::trace(static fn(): mixed => Read::object([Values::SECRET], 'reply')),
            Values::trace(static fn(): mixed => $broken($reply, 'reply')),
        ];

        self::assertStringNotContainsString(Values::SECRET, implode('', $traces));
    }
}
